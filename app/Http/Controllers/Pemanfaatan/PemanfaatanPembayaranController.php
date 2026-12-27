<?php

namespace App\Http\Controllers\Pemanfaatan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pemanfaatan\StorePembayaranRequest;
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
            new Middleware('role:superadmin,admin', only: ['verify', 'destroy']),
        ];
    }

    /**
     * Buku bantu Penerimaan & Setoran RKUD (PAD) Pemanfaatan BMD.
     */
    public function index(Request $request): View
    {
        $visibleIds = PemanfaatanBmd::pluck('id');

        $query = PemanfaatanPembayaran::with(['pemanfaatan.opd', 'pemanfaatan.mitra', 'verifier'])
            ->whereIn('pemanfaatan_id', $visibleIds);

        if ($request->filled('tahun')) {
            $query->where('periode_tahun', $request->integer('tahun'));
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
            'total_tagihan' => (float) (clone $query)->sum('nominal_tagihan'),
            'total_terbayar' => (float) (clone $query)->sum('nominal_terbayar'),
            'lunas_count' => (clone $query)->where('status_bayar', 'lunas')->count(),
            'belum_count' => (clone $query)->whereIn('status_bayar', ['belum_bayar', 'sebagian', 'terlambat'])->count(),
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

    public function store(StorePembayaranRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $pemanfaatan = PemanfaatanBmd::findOrFail($data['pemanfaatan_id']);
        $this->service->checkOwnership($pemanfaatan, auth()->user());

        unset($data['file_bukti']);
        if ($request->hasFile('file_bukti')) {
            $data['file_bukti_path'] = $request->file('file_bukti')->store("pemanfaatan/{$pemanfaatan->id}/bukti-setor", 'local');
        }

        $data['nominal_terbayar'] = $data['nominal_terbayar'] ?? 0;
        $data['created_by'] = auth()->id();

        PemanfaatanPembayaran::create($data);
        $this->service->invalidateDashboardCache($pemanfaatan->opd_id, $pemanfaatan->sub_opd_id);

        return back()->with('success', 'Data tagihan/setoran RKUD berhasil dicatat.');
    }

    public function verify(PemanfaatanPembayaran $pembayaran): RedirectResponse
    {
        $pembayaran->update([
            'verified_by' => auth()->id(),
            'verified_at' => now(),
            'status_bayar' => ((float) $pembayaran->nominal_terbayar >= (float) $pembayaran->nominal_tagihan && (float) $pembayaran->nominal_tagihan > 0)
                ? 'lunas'
                : $pembayaran->status_bayar,
        ]);

        $this->service->invalidateDashboardCache($pembayaran->pemanfaatan?->opd_id, $pembayaran->pemanfaatan?->sub_opd_id);

        return back()->with('success', 'Setoran RKUD telah diverifikasi.');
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

    public function destroy(PemanfaatanPembayaran $pembayaran): RedirectResponse
    {
        $opdId = $pembayaran->pemanfaatan?->opd_id;
        $subOpdId = $pembayaran->pemanfaatan?->sub_opd_id;

        if (!empty($pembayaran->file_bukti_path) && Storage::disk('local')->exists($pembayaran->file_bukti_path)) {
            Storage::disk('local')->delete($pembayaran->file_bukti_path);
        }

        $pembayaran->delete();
        $this->service->invalidateDashboardCache($opdId, $subOpdId);

        return back()->with('success', 'Catatan setoran RKUD berhasil dihapus.');
    }
}
