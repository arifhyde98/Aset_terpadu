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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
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
            new Middleware('role:superadmin,admin', only: ['destroy', 'cancel', 'extend', 'terminate', 'destroyTahapan', 'destroyDokumen']),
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
            'nilai_kontrak' => (float) (clone $summaryQuery)->whereNull('cancelled_at')->sum('nilai_sewa_atau_kontribusi'),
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
            'pembayaran.canceller',
            'dokumen.uploader',
            'creator',
            'canceller',
        ]);

        $tahapList = PemanfaatanTahapan::TAHAP_LIST;
        $jenisDokumenList = PemanfaatanDokumen::JENIS_DOKUMEN;
        $jenisSetoranList = PemanfaatanPembayaran::JENIS_SETORAN;

        return view('pemanfaatan.show', compact(
            'pemanfaatan',
            'tahapList',
            'jenisDokumenList',
            'jenisSetoranList'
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

    public function edit(PemanfaatanBmd $pemanfaatan): View|RedirectResponse
    {
        $this->service->checkOwnership($pemanfaatan, auth()->user());

        // R5-01: Kontrak yang sudah dibatalkan terkunci dari pengeditan umum
        if ($pemanfaatan->isCancelled()) {
            return redirect()
                ->route('pemanfaatan.show', $pemanfaatan)
                ->with('error', 'Kontrak yang sudah dibatalkan tidak dapat diedit atau diaktifkan kembali.');
        }

        // P1-02: Kunci edit untuk OPD/KPB setelah usulan diproses/disetujui/aktif
        if (in_array(auth()->user()->role, [UserRole::OPD, UserRole::KPB], true) && !$pemanfaatan->isEditableByTenant()) {
            abort(403, 'Usulan yang sudah diproses, disetujui, atau aktif tidak dapat diubah oleh operator OPD/KPB.');
        }

        $pemanfaatan->load(['objek', 'mitra', 'opd', 'subOpd']);

        return view('pemanfaatan.edit', array_merge($this->formOptions($pemanfaatan), [
            'pemanfaatan' => $pemanfaatan,
        ]));
    }

    public function update(UpdatePemanfaatanRequest $request, PemanfaatanBmd $pemanfaatan): RedirectResponse
    {
        $this->service->checkOwnership($pemanfaatan, auth()->user());

        $validated = $request->validated();
        $objekItems = array_key_exists('objek', $validated) ? $validated['objek'] : null;
        unset($validated['objek']);

        $this->service->updatePemanfaatan($pemanfaatan, $validated, $objekItems, auth()->user());

        return redirect()
            ->route('pemanfaatan.show', $pemanfaatan)
            ->with('success', "Data Pemanfaatan BMD [{$pemanfaatan->kode_pemanfaatan}] berhasil diperbarui.");
    }

    /**
     * P1-05 & R6-02: Kontrak aktif/berakhir/diperpanjang, yang sudah dibatalkan (isCancelled),
     * atau yang memiliki setoran terverifikasi tidak boleh dihapus;
     * gunakan mekanisme pembatalan (cancel) agar histori & keterlacakan tetap terjaga.
     */
    public function destroy(PemanfaatanBmd $pemanfaatan): RedirectResponse
    {
        $result = DB::transaction(function () use ($pemanfaatan) {
            $locked = PemanfaatanBmd::withoutGlobalScopes()
                ->whereKey($pemanfaatan->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isCancelled()) {
                return [
                    'deleted' => false,
                    'message' => 'Kontrak yang sudah dibatalkan tidak dapat dihapus demi keterlacakan jejak audit.',
                ];
            }

            $hasVerifiedPayment = $locked->pembayaran()
                ->whereNotNull('verified_at')
                ->lockForUpdate()
                ->exists();

            if ($hasVerifiedPayment || in_array($locked->status, [StatusPemanfaatan::AKTIF, StatusPemanfaatan::BERAKHIR, StatusPemanfaatan::DIPERPANJANG], true)) {
                return [
                    'deleted' => false,
                    'message' => 'Kontrak yang aktif, berakhir, atau memiliki setoran terverifikasi tidak dapat dihapus. Gunakan fitur Pembatalan Kontrak dengan alasan agar histori rekonsiliasi tetap utuh.',
                ];
            }

            $kode = $locked->kode_pemanfaatan;
            $locked->delete();

            return [
                'deleted' => true,
                'kode' => $kode,
            ];
        });

        if (!$result['deleted']) {
            return back()->with('error', $result['message']);
        }

        return redirect()
            ->route('pemanfaatan.index')
            ->with('success', "Draf/usulan Pemanfaatan BMD [{$result['kode']}] berhasil dihapus.");
    }

    /**
     * P1-05: Pembatalan kontrak ber-alasan dengan pencatatan pelaku & waktu.
     */
    public function cancel(Request $request, PemanfaatanBmd $pemanfaatan): RedirectResponse
    {
        $validated = $request->validate([
            'cancel_reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $this->service->cancelPemanfaatan($pemanfaatan, $validated['cancel_reason'], auth()->user());

        return redirect()
            ->route('pemanfaatan.show', $pemanfaatan)
            ->with('success', "Kontrak [{$pemanfaatan->kode_pemanfaatan}] telah dibatalkan dengan jejak audit.");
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

    /**
     * R6-01: Lindungi histori tahapan kontrak yang sudah dibatalkan dari penghapusan permanen.
     */
    public function destroyTahapan(PemanfaatanBmd $pemanfaatan, PemanfaatanTahapan $tahapan): RedirectResponse
    {
        if ((int) $tahapan->pemanfaatan_id !== (int) $pemanfaatan->id) {
            abort(404);
        }

        $result = DB::transaction(function () use ($pemanfaatan, $tahapan) {
            $lockedContract = PemanfaatanBmd::withoutGlobalScopes()
                ->whereKey($pemanfaatan->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedTahapan = PemanfaatanTahapan::whereKey($tahapan->id)
                ->where('pemanfaatan_id', $lockedContract->id)
                ->lockForUpdate()
                ->first();

            if (!$lockedTahapan) {
                abort(404);
            }

            if ($lockedContract->isCancelled()) {
                return [
                    'deleted' => false,
                    'message' => 'Histori tahapan pada kontrak yang sudah dibatalkan tidak dapat dihapus demi keterlacakan jejak audit.',
                ];
            }

            $lockedTahapan->delete();

            return ['deleted' => true];
        });

        if (!$result['deleted']) {
            return back()->with('error', $result['message']);
        }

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
     * P1-06 & P1-07: Perpanjang kontrak Pemanfaatan BMD sesuai Pasal 155 Permendagri 7/2024.
     */
    public function extend(Request $request, PemanfaatanBmd $pemanfaatan): RedirectResponse
    {
        $validated = $request->validate([
            'tanggal_permohonan_perpanjangan' => ['required', 'date'],
            'alasan_perpanjangan' => ['required', 'string', 'min:5', 'max:1000'],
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
     * P2-02 & P1-01: Endpoint pencarian master aset terpaginasi dengan isolasi OPD & KPB.
     */
    public function lookupAset(Request $request): JsonResponse
    {
        $jenis = $request->string('jenis', 'tanah')->toString();
        $q = trim($request->string('q', '')->toString());
        $perPage = min(50, max(5, $request->integer('per_page', 20)));
        $user = auth()->user();

        if ($jenis === 'tanah' && Schema::hasTable('aset_tanah')) {
            $query = AsetTanah::select('id_aset as id', 'kode_aset as kode', 'nama_aset as nama', 'luas')
                ->when($q !== '', fn ($qb) => $qb->where(fn ($sub) => $sub->where('nama_aset', 'like', "%{$q}%")->orWhere('kode_aset', 'like', "%{$q}%")))
                ->orderBy('nama_aset');

            return response()->json($query->paginate($perPage));
        }

        if ($jenis === 'bangunan' && Schema::hasTable('aset_bangunan')) {
            $hasSubOpdCol = Schema::hasColumn('aset_bangunan', 'sub_opd_id');
            $query = Bangunan::select('id', 'kode_bangunan as kode', 'nama_bangunan as nama', 'luas_lantai as luas')
                ->when($user->role === UserRole::OPD, fn ($qb) => $user->opd_id ? $qb->where('opd_id', $user->opd_id) : $qb->whereRaw('1 = 0'))
                ->when($user->role === UserRole::KPB, fn ($qb) => ($hasSubOpdCol && $user->sub_opd_id) ? $qb->where('sub_opd_id', $user->sub_opd_id) : $qb->whereRaw('1 = 0'))
                ->when($q !== '', fn ($qb) => $qb->where(fn ($sub) => $sub->where('nama_bangunan', 'like', "%{$q}%")->orWhere('kode_bangunan', 'like', "%{$q}%")))
                ->orderBy('nama_bangunan');

            return response()->json($query->paginate($perPage));
        }

        if ($jenis === 'kendaraan' && Schema::hasTable('vehicles')) {
            $query = Vehicle::select('id', 'no_polisi as kode', 'merk', 'tipe')
                ->when($q !== '', fn ($qb) => $qb->where(fn ($sub) => $sub->where('no_polisi', 'like', "%{$q}%")->orWhere('merk', 'like', "%{$q}%")->orWhere('tipe', 'like', "%{$q}%")))
                ->orderBy('no_polisi');

            return response()->json($query->paginate($perPage));
        }

        return response()->json(['data' => [], 'total' => 0]);
    }

    /**
     * Daftar opsi dropdown formulir tambah/edit dengan isolasi penuh OPD/KPB (P1-01)
     * dan pemuatan aset tersimpan saat edit walaupun berada di luar 500 baris (P2-02).
     */
    private function formOptions(?PemanfaatanBmd $editing = null): array
    {
        $user = auth()->user();

        $savedTanahIds = $editing ? $editing->objek->pluck('aset_tanah_id')->filter()->all() : [];
        $savedBangunanIds = $editing ? $editing->objek->pluck('aset_bangunan_id')->filter()->all() : [];
        $savedVehicleIds = $editing ? $editing->objek->pluck('vehicle_id')->filter()->all() : [];

        $asetTanahList = collect();
        if (Schema::hasTable('aset_tanah')) {
            $asetTanahList = AsetTanah::select('id_aset', 'kode_aset', 'nama_aset', 'luas', 'alamat', 'opd_id')
                ->orderBy('nama_aset')->limit(500)->get();
            if (!empty($savedTanahIds)) {
                $missing = AsetTanah::select('id_aset', 'kode_aset', 'nama_aset', 'luas', 'alamat', 'opd_id')
                    ->whereIn('id_aset', $savedTanahIds)->get();
                $asetTanahList = $asetTanahList->merge($missing)->unique('id_aset')->values();
            }
        }

        $asetBangunanList = collect();
        if (Schema::hasTable('aset_bangunan')) {
            // P1-01: Filter Bangunan untuk OPD DAN KPB (sub_opd_id) secara ketat & fail-safe
            $hasSubOpdCol = Schema::hasColumn('aset_bangunan', 'sub_opd_id');
            $cols = ['id', 'kode_bangunan', 'nama_bangunan', 'luas_lantai', 'alamat', 'opd_id'];
            if ($hasSubOpdCol) {
                $cols[] = 'sub_opd_id';
            }
            $bangunanBase = Bangunan::select($cols)
                ->when($user->role === UserRole::OPD, fn ($qb) => $user->opd_id ? $qb->where('opd_id', $user->opd_id) : $qb->whereRaw('1 = 0'))
                ->when($user->role === UserRole::KPB, fn ($qb) => ($hasSubOpdCol && $user->sub_opd_id) ? $qb->where('sub_opd_id', $user->sub_opd_id) : $qb->whereRaw('1 = 0'));

            $asetBangunanList = (clone $bangunanBase)->orderBy('nama_bangunan')->limit(500)->get();
            if (!empty($savedBangunanIds)) {
                $missing = (clone $bangunanBase)->whereIn('id', $savedBangunanIds)->get();
                $asetBangunanList = $asetBangunanList->merge($missing)->unique('id')->values();
            }
        }

        $vehicleList = collect();
        if (Schema::hasTable('vehicles')) {
            $vehicleList = Vehicle::select('id', 'no_polisi', 'merk', 'tipe', 'opd_id')
                ->orderBy('no_polisi')->limit(500)->get();
            if (!empty($savedVehicleIds)) {
                $missing = Vehicle::select('id', 'no_polisi', 'merk', 'tipe', 'opd_id')
                    ->whereIn('id', $savedVehicleIds)->get();
                $vehicleList = $vehicleList->merge($missing)->unique('id')->values();
            }
        }

        $subOpds = Schema::hasTable('sub_opds')
            ? SubOpd::query()
                ->when($user->role === UserRole::OPD && $user->opd_id, fn ($qb) => $qb->where('opd_id', $user->opd_id))
                ->when($user->role === UserRole::KPB && $user->sub_opd_id, fn ($qb) => $qb->where('id', $user->sub_opd_id))
                ->orderBy('nama')->get()
            : collect();

        return [
            'opds' => Opd::orderBy('nama')->get(),
            'subOpds' => $subOpds,
            'mitras' => PemanfaatanMitra::where('aktif', true)->orderBy('nama_mitra')->get(),
            'bentukList' => BentukPemanfaatan::cases(),
            // R5-02: Sisihkan status dibatalkan dari formulir tambah/edit umum (wajib lewat aksi pembatalan resmi)
            'statusList' => array_values(array_filter(
                StatusPemanfaatan::cases(),
                static fn (StatusPemanfaatan $s): bool => $s !== StatusPemanfaatan::DIBATALKAN
            )),
            'penguasaanList' => StatusPenguasaan::cases(),
            'polaPembayaranList' => PemanfaatanBmd::POLA_PEMBAYARAN,
            'jenisAsetList' => PemanfaatanObjek::JENIS_ASET,
            'asetTanahList' => $asetTanahList,
            'asetBangunanList' => $asetBangunanList,
            'vehicleList' => $vehicleList,
        ];
    }
}
