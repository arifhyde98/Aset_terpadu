<?php

namespace App\Http\Controllers\Pemanfaatan;

use App\Enums\Pemanfaatan\StatusPemanfaatan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pemanfaatan\StorePembayaranRequest;
use App\Models\Activity;
use App\Models\Pemanfaatan\PemanfaatanBmd;
use App\Models\Pemanfaatan\PemanfaatanPembayaran;
use App\Services\Pemanfaatan\PemanfaatanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PemanfaatanPembayaranController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly PemanfaatanService $service
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            new Middleware('role:superadmin,admin', only: ['verify', 'cancel', 'destroy']),
        ];
    }

    /**
     * Buku bantu Penerimaan & Setoran RKUD (PAD) Pemanfaatan BMD.
     * P1-04: Realisasi HANYA menghitung setoran terverifikasi & tidak dibatalkan.
     */
    public function index(Request $request): View
    {
        $visibleIds = PemanfaatanBmd::pluck('id');

        $query = PemanfaatanPembayaran::with(['pemanfaatan.opd', 'pemanfaatan.mitra', 'verifier', 'canceller'])
            ->whereIn('pemanfaatan_id', $visibleIds);

        if ($request->filled('tahun')) {
            $query->where('periode_tahun', $request->integer('tahun'));
        }

        if ($request->filled('tahun_kas')) {
            $query->whereNotNull('verified_at')
                ->whereNull('cancelled_at')
                ->whereRaw('YEAR(COALESCE(tanggal_bayar, verified_at)) = ?', [$request->integer('tahun_kas')]);
        }

        if ($request->filled('status_bayar')) {
            $query->where('status_bayar', $request->string('status_bayar')->toString());
        }

        if ($request->filled('jenis_setoran')) {
            $query->where('jenis_setoran', $request->string('jenis_setoran')->toString());
        }

        if ($request->filled('search')) {
            $s = trim($request->string('search')->toString());
            $query->where(function ($q) use ($s) {
                $q->where('nomor_sts_ntpd', 'like', "%{$s}%")
                    ->orWhereHas('pemanfaatan', fn ($pq) => $pq->where('kode_pemanfaatan', 'like', "%{$s}%")
                        ->orWhere('judul_peruntukan', 'like', "%{$s}%"));
            });
        }

        $summary = [
            'total_tagihan' => (float) (clone $query)->whereNull('cancelled_at')->sum('nominal_tagihan'),
            'total_terbayar' => (float) (clone $query)->whereNotNull('verified_at')->whereNull('cancelled_at')->sum('nominal_terbayar'),
            'menunggu_verifikasi' => (float) (clone $query)->whereNull('verified_at')->whereNull('cancelled_at')->sum('nominal_terbayar'),
            'lunas_count' => (clone $query)->whereNotNull('verified_at')->whereNull('cancelled_at')->where('status_bayar', 'lunas')->count(),
            'belum_count' => (clone $query)->whereNull('cancelled_at')->whereIn('status_bayar', ['belum_bayar', 'menunggu_verifikasi', 'sebagian', 'terlambat'])->count(),
        ];

        $pembayarans = $query->orderByDesc('periode_tahun')->orderByDesc('id')->paginate(20)->withQueryString();
        $pemanfaatanList = PemanfaatanBmd::with('mitra')->orderByDesc('id')->get();
        $jenisSetoranList = PemanfaatanPembayaran::JENIS_SETORAN;
        $statusBayarList = PemanfaatanPembayaran::STATUS_BAYAR;

        return view('pemanfaatan.pembayaran.index', compact(
            'pembayarans',
            'summary',
            'pemanfaatanList',
            'jenisSetoranList',
            'statusBayarList'
        ));
    }

    /**
     * P1-04 & P1-05 R2: Status awal ditentukan server-side; kontrak yang sudah dibatalkan
     * tidak dapat menerima pencatatan tagihan/setoran baru biasa.
     */
    public function store(StorePembayaranRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $pemanfaatan = PemanfaatanBmd::findOrFail($data['pemanfaatan_id']);
        $this->service->checkOwnership($pemanfaatan, auth()->user());

        if ($pemanfaatan->cancelled_at !== null || $pemanfaatan->status === StatusPemanfaatan::DIBATALKAN) {
            return back()
                ->withErrors(['pemanfaatan_id' => 'Kontrak yang sudah dibatalkan tidak dapat menerima pencatatan tagihan/setoran baru.'])
                ->withInput();
        }

        unset($data['file_bukti']);
        if ($request->hasFile('file_bukti')) {
            $data['file_bukti_path'] = $request->file('file_bukti')->store("pemanfaatan/{$pemanfaatan->id}/bukti-setor", 'local');
        }

        $nominalTerbayar = (float) ($data['nominal_terbayar'] ?? 0);
        $data['nominal_terbayar'] = $nominalTerbayar;
        $data['status_bayar'] = $nominalTerbayar > 0 ? 'menunggu_verifikasi' : 'belum_bayar';
        $data['verified_by'] = null;
        $data['verified_at'] = null;
        $data['created_by'] = auth()->id();

        PemanfaatanPembayaran::create($data);
        $this->service->invalidateDashboardCache($pemanfaatan->opd_id, $pemanfaatan->sub_opd_id);

        return back()->with('success', 'Data tagihan/setoran berhasil dicatat (menunggu verifikasi Admin BPKAD untuk masuk realisasi RKUD).');
    }

    /**
     * P1-04 & P1-05 R2: Pengesahan setoran masuk RKUD oleh Admin/Superadmin dengan cek ulang status kontrak.
     */
    public function verify(PemanfaatanPembayaran $pembayaran): RedirectResponse
    {
        if ($pembayaran->isCancelled()) {
            return back()->with('error', 'Setoran yang sudah dibatalkan tidak dapat diverifikasi.');
        }

        $kontrak = $pembayaran->pemanfaatan;
        if (!$kontrak || $kontrak->cancelled_at !== null || $kontrak->status === StatusPemanfaatan::DIBATALKAN) {
            return back()->with('error', 'Setoran pada kontrak yang sudah dibatalkan tidak dapat diverifikasi.');
        }

        if ((float) $pembayaran->nominal_terbayar <= 0) {
            return back()->with('error', 'Nominal terbayar harus lebih dari Rp 0 untuk diverifikasi masuk RKUD.');
        }

        $isLunas = (float) $pembayaran->nominal_terbayar >= (float) $pembayaran->nominal_tagihan
            && (float) $pembayaran->nominal_tagihan > 0;

        $pembayaran->update([
            'verified_by' => auth()->id(),
            'verified_at' => now(),
            'tanggal_bayar' => $pembayaran->tanggal_bayar ?? now()->toDateString(),
            'status_bayar' => $isLunas ? 'lunas' : 'sebagian',
        ]);

        Activity::log(
            "Memverifikasi setoran RKUD [{$pembayaran->nomor_sts_ntpd}] Rp " . number_format((float) $pembayaran->nominal_terbayar, 0, ',', '.'),
            'update',
            Activity::MODULE_SIPAT,
            'pemanfaatan',
            null,
            $pembayaran->toArray()
        );

        $this->service->invalidateDashboardCache($pembayaran->pemanfaatan?->opd_id, $pembayaran->pemanfaatan?->sub_opd_id);

        return back()->with('success', 'Setoran RKUD telah diverifikasi dan masuk ke perhitungan realisasi PAD.');
    }

    /**
     * P1-05: Pembatalan setoran ber-alasan tanpa menghapus berkas bukti fisik.
     */
    public function cancel(Request $request, PemanfaatanPembayaran $pembayaran): RedirectResponse
    {
        $validated = $request->validate([
            'cancel_reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $oldData = $pembayaran->toArray();

        $pembayaran->update([
            'status_bayar' => 'dibatalkan',
            'cancelled_at' => now(),
            'cancelled_by' => auth()->id(),
            'cancel_reason' => $validated['cancel_reason'],
        ]);

        Activity::log(
            "Membatalkan setoran RKUD #{$pembayaran->id}: {$validated['cancel_reason']}",
            'update',
            Activity::MODULE_SIPAT,
            'pemanfaatan',
            $oldData,
            $pembayaran->fresh()->toArray()
        );

        $this->service->invalidateDashboardCache($pembayaran->pemanfaatan?->opd_id, $pembayaran->pemanfaatan?->sub_opd_id);

        return back()->with('success', 'Setoran telah dibatalkan dengan jejak audit dan bukti berkas tetap dipertahankan.');
    }

    public function viewBukti(PemanfaatanPembayaran $pembayaran): StreamedResponse
    {
        $pemanfaatan = $pembayaran->pemanfaatan;
        if (!$pemanfaatan) {
            abort(404);
        }

        $this->service->checkOwnership($pemanfaatan, auth()->user());

        if (empty($pembayaran->file_bukti_path) || !Storage::disk('local')->exists($pembayaran->file_bukti_path)) {
            abort(404, 'Berkas bukti setor tidak ditemukan.');
        }

        return Storage::disk('local')->response($pembayaran->file_bukti_path, basename($pembayaran->file_bukti_path));
    }

    /**
     * P1-05: Setoran terverifikasi atau yang sudah dibatalkan tidak boleh dihapus permanen.
     */
    public function destroy(PemanfaatanPembayaran $pembayaran): RedirectResponse
    {
        if ($pembayaran->verified_at !== null || $pembayaran->cancelled_at !== null) {
            return back()->with('error', 'Setoran yang sudah diverifikasi atau dibatalkan tidak dapat dihapus permanen demi integritas audit. Gunakan mekanisme Pembatalan.');
        }

        $opdId = $pembayaran->pemanfaatan?->opd_id;
        $subOpdId = $pembayaran->pemanfaatan?->sub_opd_id;

        if (!empty($pembayaran->file_bukti_path) && Storage::disk('local')->exists($pembayaran->file_bukti_path)) {
            Storage::disk('local')->delete($pembayaran->file_bukti_path);
        }

        $pembayaran->delete();
        $this->service->invalidateDashboardCache($opdId, $subOpdId);

        return back()->with('success', 'Draf tagihan belum terverifikasi berhasil dihapus.');
    }
}
