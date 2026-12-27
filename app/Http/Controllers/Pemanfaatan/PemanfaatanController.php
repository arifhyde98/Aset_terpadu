<?php

namespace App\Http\Controllers\Pemanfaatan;

use App\Enums\Pemanfaatan\BentukPemanfaatan;
use App\Enums\Pemanfaatan\StatusPemanfaatan;
use App\Enums\Pemanfaatan\StatusPenguasaan;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pemanfaatan\StorePemanfaatanRequest;
use App\Http\Requests\Pemanfaatan\UpdatePemanfaatanRequest;
use App\Models\AsetTanah;
use App\Models\Bangunan;
use App\Models\Opd;
use App\Models\Pemanfaatan\PemanfaatanBmd;
use App\Models\Pemanfaatan\PemanfaatanDokumen;
use App\Models\Pemanfaatan\PemanfaatanMitra;
use App\Models\Pemanfaatan\PemanfaatanObjek;
use App\Models\Pemanfaatan\PemanfaatanPembayaran;
use App\Models\Pemanfaatan\PemanfaatanTahapan;
use App\Models\SubOpd;
use App\Models\Vehicle;
use App\Services\Pemanfaatan\PemanfaatanService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PemanfaatanController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly PemanfaatanService $service
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            new Middleware('role:superadmin,admin', only: ['destroy', 'extend', 'terminate', 'destroyTahapan', 'destroyDokumen']),
        ];
    }

    /**
     * Katalog utama Data Pemanfaatan BMD.
     */
    public function index(Request $request): View
    {
        $query = $this->service->buildQuery($request);
        $perPage = in_array((int) $request->input('per_page', 15), [15, 25, 50, 100], true)
            ? (int) $request->input('per_page', 15)
            : 15;

        $items = $query->paginate($perPage)->withQueryString();
        $opds = Opd::orderBy('nama')->get();
        $bentukList = BentukPemanfaatan::cases();
        $statusList = StatusPemanfaatan::cases();
        $penguasaanList = StatusPenguasaan::cases();

        $summaryQuery = $this->service->buildQuery($request);
        $summary = [
            'total' => (clone $summaryQuery)->count(),
            'aktif' => (clone $summaryQuery)->where('status', StatusPemanfaatan::AKTIF)->count(),
            'nilai_kontrak' => (float) (clone $summaryQuery)->sum('nilai_sewa_atau_kontribusi'),
        ];

        return view('pemanfaatan.index', compact(
            'items',
            'opds',
            'bentukList',
            'statusList',
            'penguasaanList',
            'summary',
            'perPage'
        ));
    }

    /**
     * Halaman Monitoring Jatuh Tempo Kontrak (<= 90 hari & Overdue).
     */
    public function jatuhTempo(Request $request): View
    {
        $hari = in_array((int) $request->input('hari', 90), [30, 60, 90, 180, 365], true)
            ? (int) $request->input('hari', 90)
            : 90;

        $query = $this->service->buildQuery($request)
            ->where('status', StatusPemanfaatan::AKTIF)
            ->whereNotNull('tanggal_selesai');

        $mode = $request->string('mode', 'semua')->toString();
        $today = Carbon::today();

        if ($mode === 'overdue') {
            $query->where('tanggal_selesai', '<', $today);
        } elseif ($mode === 'segera') {
            $query->whereBetween('tanggal_selesai', [$today, Carbon::today()->addDays($hari)]);
        } else {
            $query->where('tanggal_selesai', '<=', Carbon::today()->addDays($hari));
        }

        $items = $query->reorder('tanggal_selesai', 'asc')->paginate(20)->withQueryString();
        $opds = Opd::orderBy('nama')->get();
        $bentukList = BentukPemanfaatan::cases();

        $counts = [
            'overdue' => PemanfaatanBmd::where('status', StatusPemanfaatan::AKTIF)
                ->whereNotNull('tanggal_selesai')->where('tanggal_selesai', '<', $today)->count(),
            '30_hari' => PemanfaatanBmd::where('status', StatusPemanfaatan::AKTIF)
                ->whereNotNull('tanggal_selesai')->whereBetween('tanggal_selesai', [$today, Carbon::today()->addDays(30)])->count(),
            '90_hari' => PemanfaatanBmd::where('status', StatusPemanfaatan::AKTIF)
                ->whereNotNull('tanggal_selesai')->whereBetween('tanggal_selesai', [$today, Carbon::today()->addDays(90)])->count(),
        ];

        return view('pemanfaatan.jatuh_tempo', compact(
            'items',
            'opds',
            'bentukList',
            'hari',
            'mode',
            'counts'
        ));
    }

    public function create(): View
    {
        return view('pemanfaatan.create', $this->formOptions());
    }

    public function store(StorePemanfaatanRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $objekItems = $validated['objek'] ?? [];
        unset($validated['objek']);

        $pemanfaatan = $this->service->createPemanfaatan($validated, $objekItems, auth()->user());

        return redirect()
            ->route('pemanfaatan.show', $pemanfaatan)
            ->with('success', "Data Pemanfaatan BMD [{$pemanfaatan->kode_pemanfaatan}] berhasil disimpan.");
    }

    public function show(PemanfaatanBmd $pemanfaatan): View
    {
        $this->service->checkOwnership($pemanfaatan, auth()->user());

        $pemanfaatan->load([
            'opd',
            'subOpd',
            'mitra',
            'parent',
            'extensions',
            'objek.asetTanah',
            'objek.asetBangunan',
            'objek.vehicle',
            'tahapan.user',
            'pembayaran.verifier',
            'dokumen.uploader',
            'creator',
        ]);

        $tahapList = PemanfaatanTahapan::TAHAP_LIST;
        $jenisDokumenList = PemanfaatanDokumen::JENIS_DOKUMEN;
        $jenisSetoranList = PemanfaatanPembayaran::JENIS_SETORAN;
        $statusBayarList = PemanfaatanPembayaran::STATUS_BAYAR;

        return view('pemanfaatan.show', compact(
            'pemanfaatan',
            'tahapList',
            'jenisDokumenList',
            'jenisSetoranList',
            'statusBayarList'
        ));
    }

    /**
     * Partial modal lihat ringkas (mengikuti pola sipat/aset/modal.blade.php).
     */
    public function modal(PemanfaatanBmd $pemanfaatan): View
    {
        $this->service->checkOwnership($pemanfaatan, auth()->user());

        $pemanfaatan->load(['opd', 'subOpd', 'mitra', 'objek', 'tahapan.user', 'pembayaran', 'dokumen']);

        return view('pemanfaatan.modal', compact('pemanfaatan'));
    }

    public function edit(PemanfaatanBmd $pemanfaatan): View
    {
        $this->service->checkOwnership($pemanfaatan, auth()->user());
        $pemanfaatan->load(['objek', 'mitra', 'opd', 'subOpd']);

        return view('pemanfaatan.edit', array_merge($this->formOptions(), [
            'pemanfaatan' => $pemanfaatan,
        ]));
    }

    public function update(UpdatePemanfaatanRequest $request, PemanfaatanBmd $pemanfaatan): RedirectResponse
    {
        $this->service->checkOwnership($pemanfaatan, auth()->user());

        $validated = $request->validated();
        $objekItems = array_key_exists('objek', $validated) ? $validated['objek'] : null;
        unset($validated['objek']);

        // Operator OPD/KPB tidak boleh mengubah status ke disetujui/aktif secara sepihak
        if (in_array(auth()->user()->role, [UserRole::OPD, UserRole::KPB], true)) {
            $validated['status'] = $pemanfaatan->status->value;
        }

        $this->service->updatePemanfaatan($pemanfaatan, $validated, $objekItems, auth()->user());

        return redirect()
            ->route('pemanfaatan.show', $pemanfaatan)
            ->with('success', "Data Pemanfaatan BMD [{$pemanfaatan->kode_pemanfaatan}] berhasil diperbarui.");
    }

    public function destroy(PemanfaatanBmd $pemanfaatan): RedirectResponse
    {
        $kode = $pemanfaatan->kode_pemanfaatan;
        $pemanfaatan->delete();

        return redirect()
            ->route('pemanfaatan.index')
            ->with('success', "Data Pemanfaatan BMD [{$kode}] berhasil dihapus.");
    }

    /**
     * Tambah histori tahapan proses Pemanfaatan BMD.
     */
    public function storeTahapan(Request $request, PemanfaatanBmd $pemanfaatan): RedirectResponse
    {
        $this->service->checkOwnership($pemanfaatan, auth()->user());

        $validated = $request->validate([
            'tahap' => ['required', 'string', Rule::in(array_keys(PemanfaatanTahapan::TAHAP_LIST))],
            'tanggal_tahap' => ['required', 'date'],
            'nomor_surat' => ['nullable', 'string', 'max:150'],
            'keterangan' => ['nullable', 'string'],
        ]);

        PemanfaatanTahapan::create([
            'pemanfaatan_id' => $pemanfaatan->id,
            'tahap' => $validated['tahap'],
            'tanggal_tahap' => $validated['tanggal_tahap'],
            'nomor_surat' => $validated['nomor_surat'] ?? null,
            'keterangan' => $validated['keterangan'] ?? null,
            'user_id' => auth()->id(),
        ]);

        return back()->with('success', 'Histori tahapan pemanfaatan berhasil ditambahkan.');
    }

    public function destroyTahapan(PemanfaatanBmd $pemanfaatan, PemanfaatanTahapan $tahapan): RedirectResponse
    {
        if ((int) $tahapan->pemanfaatan_id !== (int) $pemanfaatan->id) {
            abort(404);
        }

        $tahapan->delete();

        return back()->with('success', 'Histori tahapan berhasil dihapus.');
    }

    /**
     * Unggah dokumen pendukung ke disk privat (storage/app/private/pemanfaatan/...).
     */
    public function storeDokumen(Request $request, PemanfaatanBmd $pemanfaatan): RedirectResponse
    {
        $this->service->checkOwnership($pemanfaatan, auth()->user());

        $validated = $request->validate([
            'jenis_dokumen' => ['required', 'string', Rule::in(array_keys(PemanfaatanDokumen::JENIS_DOKUMEN))],
            'nama_dokumen' => ['required', 'string', 'max:255'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240'],
        ]);

        $file = $request->file('file');
        $path = $file->store("pemanfaatan/{$pemanfaatan->id}", 'local');

        PemanfaatanDokumen::create([
            'pemanfaatan_id' => $pemanfaatan->id,
            'jenis_dokumen' => $validated['jenis_dokumen'],
            'nama_dokumen' => $validated['nama_dokumen'],
            'file_path' => $path,
            'mime_type' => $file->getClientMimeType(),
            'file_size' => $file->getSize() ?: 0,
            'uploaded_by' => auth()->id(),
        ]);

        return back()->with('success', 'Dokumen pendukung berhasil diunggah ke penyimpanan privat.');
    }

    /**
     * Streaming/unduh dokumen pendukung dari disk privat dengan otorisasi tenant.
     */
    public function viewDokumen(PemanfaatanBmd $pemanfaatan, PemanfaatanDokumen $dokumen): StreamedResponse
    {
        $this->service->checkOwnership($pemanfaatan, auth()->user());

        if ((int) $dokumen->pemanfaatan_id !== (int) $pemanfaatan->id) {
            abort(404);
        }

        if (!Storage::disk('local')->exists($dokumen->file_path)) {
            abort(404, 'Berkas dokumen tidak ditemukan.');
        }

        return Storage::disk('local')->response($dokumen->file_path, basename($dokumen->file_path));
    }

    public function destroyDokumen(PemanfaatanBmd $pemanfaatan, PemanfaatanDokumen $dokumen): RedirectResponse
    {
        if ((int) $dokumen->pemanfaatan_id !== (int) $pemanfaatan->id) {
            abort(404);
        }

        if (Storage::disk('local')->exists($dokumen->file_path)) {
            Storage::disk('local')->delete($dokumen->file_path);
        }

        $dokumen->delete();

        return back()->with('success', 'Dokumen pendukung berhasil dihapus.');
    }

    /**
     * Perpanjang kontrak Pemanfaatan BMD sesuai batasan Permendagri.
     */
    public function extend(Request $request, PemanfaatanBmd $pemanfaatan): RedirectResponse
    {
        $validated = $request->validate([
            'nomor_sk_persetujuan' => ['nullable', 'string', 'max:150'],
            'tanggal_sk_persetujuan' => ['nullable', 'date'],
            'nomor_perjanjian' => ['required', 'string', 'max:150'],
            'tanggal_perjanjian' => ['required', 'date'],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after:tanggal_mulai'],
            'nilai_sewa_atau_kontribusi' => ['nullable', 'numeric', 'min:0'],
            'keterangan' => ['nullable', 'string'],
        ]);

        $baru = $this->service->extendPemanfaatan($pemanfaatan, $validated, auth()->user());

        return redirect()
            ->route('pemanfaatan.show', $baru)
            ->with('success', "Perjanjian berhasil diperpanjang dengan kode baru [{$baru->kode_pemanfaatan}].");
    }

    /**
     * Akhiri Pemanfaatan BMD & catat BAST Pengembalian.
     */
    public function terminate(Request $request, PemanfaatanBmd $pemanfaatan): RedirectResponse
    {
        $validated = $request->validate([
            'nomor_bast_kembali' => ['required', 'string', 'max:150'],
            'tanggal_bast_kembali' => ['required', 'date'],
            'catatan_pengakhiran' => ['nullable', 'string'],
        ]);

        $this->service->terminatePemanfaatan($pemanfaatan, $validated, auth()->user());

        return redirect()
            ->route('pemanfaatan.show', $pemanfaatan)
            ->with('success', 'Pemanfaatan BMD telah diakhiri dan BAST Pengembalian berhasil dicatat.');
    }

    /**
     * Daftar opsi dropdown formulir tambah/edit.
     */
    private function formOptions(): array
    {
        $user = auth()->user();

        $asetTanahList = Schema::hasTable('aset_tanah')
            ? AsetTanah::select('id_aset', 'kode_aset', 'nama_aset', 'luas', 'alamat', 'opd_id')->orderBy('nama_aset')->limit(500)->get()
            : collect();

        $asetBangunanList = Schema::hasTable('aset_bangunan')
            ? Bangunan::select('id', 'kode_bangunan', 'nama_bangunan', 'luas_lantai', 'alamat', 'opd_id')->forUser($user)->orderBy('nama_bangunan')->limit(500)->get()
            : collect();

        $vehicleList = Schema::hasTable('vehicles')
            ? Vehicle::select('id', 'no_polisi', 'merk', 'tipe', 'opd_id')->orderBy('no_polisi')->limit(500)->get()
            : collect();

        $subOpds = Schema::hasTable('sub_opds')
            ? SubOpd::orderBy('nama')->get()
            : collect();

        return [
            'opds' => Opd::orderBy('nama')->get(),
            'subOpds' => $subOpds,
            'mitras' => PemanfaatanMitra::where('aktif', true)->orderBy('nama_mitra')->get(),
            'bentukList' => BentukPemanfaatan::cases(),
            'statusList' => StatusPemanfaatan::cases(),
            'penguasaanList' => StatusPenguasaan::cases(),
            'polaPembayaranList' => PemanfaatanBmd::POLA_PEMBAYARAN,
            'jenisAsetList' => PemanfaatanObjek::JENIS_ASET,
            'asetTanahList' => $asetTanahList,
            'asetBangunanList' => $asetBangunanList,
            'vehicleList' => $vehicleList,
        ];
    }
}
