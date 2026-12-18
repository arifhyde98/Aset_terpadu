<?php

namespace App\Http\Controllers\Elabel;

use App\Http\Controllers\Controller;
use App\Http\Requests\Elabel\StoreElabelSertifikatRequest;
use App\Http\Requests\Elabel\UpdateElabelSertifikatRequest;
use App\Models\Elabel\ElabelActivityLog;
use App\Models\Elabel\ElabelSertifikat;
use App\Models\Elabel\ElabelSertifikatBox;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ElabelSertifikatController extends Controller implements HasMiddleware
{
    private const MAX_SERTIFIKAT_PER_BOX = 40;

    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            new Middleware('role:superadmin,admin'),
        ];
    }

    public function index(Request $request): View
    {
        $query = trim((string) $request->get('q'));
        $builder = ElabelSertifikat::with('box')->orderBy('id', 'desc');

        if ($query !== '') {
            $builder->where(function ($q) use ($query) {
                $q->where('no_sertipikat', 'LIKE', "%{$query}%")
                  ->orWhere('nibar', 'LIKE', "%{$query}%")
                  ->orWhere('nama_pemilik', 'LIKE', "%{$query}%")
                  ->orWhere('lokasi', 'LIKE', "%{$query}%")
                  ->orWhere('dinas', 'LIKE', "%{$query}%")
                  ->orWhere('status_penggunaan', 'LIKE', "%{$query}%");
            });
        }

        $totalSertifikatCount = (clone $builder)->count();
        $totalSertifikatWithFileCount = (clone $builder)->whereNotNull('pdf_path')->where('pdf_path', '!=', '')->count();
        $totalSertifikatWithNibarCount = (clone $builder)->whereNotNull('nibar')->where('nibar', '!=', '')->count();

        $items = $builder->get();

        return view('elabel.sertifikat.index', [
            'items'                         => $items,
            'searchQuery'                   => $query,
            'activeMenu'                    => 'sertifikat',
            'totalSertifikatCount'          => $totalSertifikatCount,
            'totalSertifikatWithFileCount'  => $totalSertifikatWithFileCount,
            'totalSertifikatWithNibarCount' => $totalSertifikatWithNibarCount,
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $user = auth()->user();
        $nibar = $request->get('nibar');
        $aset = null;

        if (!empty($nibar)) {
            $aset = \App\Models\AsetTanah::withoutGlobalScopes()->with(['latestProses.statusProses', 'opdSipat', 'wilayahKecamatan'])->where('kode_aset', $nibar)->first();
        }

        // Jika role pengguna adalah admin, wajib mendaftar lewat SIPAT
        if ($user->role->value === 'admin') {
            if (empty($nibar)) {
                return redirect()->route('elabel.sertifikat.index')
                    ->with('error', 'Role Admin wajib mendaftarkan sertifikat melalui modul SIPAT.');
            }

            if (!$aset) {
                return redirect()->route('elabel.sertifikat.index')
                    ->with('error', 'Kode aset (NIBAR) ' . $nibar . ' tidak ditemukan di SIPAT. Admin wajib mendaftarkan lewat SIPAT.');
            }

            $isBersertifikat = false;
            if ($aset->latestProses && $aset->latestProses->statusProses) {
                $status = $aset->latestProses->statusProses;
                if ($status->hasCategory('bersertifikat')) {
                    $isBersertifikat = true;
                }
            }
            
            if (!$isBersertifikat) {
                return redirect()->route('elabel.sertifikat.index')
                    ->with('error', 'Aset tanah ' . $nibar . ' belum berstatus Bersertifikat / Selesai pada modul SIPAT.');
            }
        } else {
            // Untuk superadmin (atau role lain jika ada), opsional melakukan pengecekan jika nibar disertakan
            if ($nibar && $aset) {
                $isBersertifikat = false;
                if ($aset->latestProses && $aset->latestProses->statusProses) {
                    $status = $aset->latestProses->statusProses;
                    if ($status->hasCategory('bersertifikat')) {
                        $isBersertifikat = true;
                    }
                }
                
                if (!$isBersertifikat) {
                    return redirect()->route('elabel.sertifikat.index')
                        ->with('error', 'Aset tanah ' . $nibar . ' belum berstatus Bersertifikat / Selesai pada modul SIPAT.');
                }
            }
        }

        $tanggalSertifikatAset = null;
        if ($aset && $aset->latestProses && $aset->latestProses->statusProses) {
            $status = $aset->latestProses->statusProses;
            if ($status->hasCategory('bersertifikat')) {
                $tanggalSertifikatAset = $aset->latestProses->tgl_selesai ?? $aset->latestProses->tanggal_proses ?? null;
            }
        }

        $item = [
            'no_sertipikat'      => $request->get('no_sertipikat') ?: ($aset->no_sertifikat ?? null),
            'tanggal_sertifikat' => $request->get('tanggal_sertifikat') ?: $tanggalSertifikatAset,
            'nibar'              => $request->get('nibar') ?: ($aset ? $aset->kode_aset : null),
            'spesifikasi'        => $request->get('spesifikasi') ?: ($request->get('nama') ?: ($aset ? $aset->nama_aset : null)),
            'dinas'              => $request->get('dinas') ?: ($request->get('opd') ?: ($aset ? ($aset->opdSipat->nama ?? $aset->opd) : null)),
            'sipat_opd_id'       => $request->get('sipat_opd_id') ?: ($aset ? $aset->opd_id : null),
            'nama_pemilik'       => $request->get('nama_pemilik') ?: ($aset ? 'Pemerintah Kabupaten Donggala' : null),
            'luas'               => $request->get('luas') ?: ($aset ? $aset->luas : null),
            'tanggal_perolehan'  => $request->get('tanggal_perolehan') ?: ($aset ? $aset->tanggal_perolehan : null),
            'nilai_perolehan'    => $request->get('nilai_perolehan') ?: ($aset ? $aset->harga_perolehan : null),
            'cara_perolehan'     => $request->get('cara_perolehan') ?: ($aset ? $aset->dasar_perolehan : null),
            'alamat'             => $request->get('alamat') ?: ($aset ? $aset->alamat : null),
            'lokasi'             => $request->get('lokasi') ?: ($aset?->wilayahKecamatan?->nama ?: null),
            'status_penggunaan'  => $request->get('status_penggunaan') ?: ($request->get('peruntukan') ?: ($aset ? $aset->peruntukan : null)),
        ];

        $opds = \App\Models\Opd::where('aktif', 1)->orderBy('nama', 'asc')->get();
        $kecamatans = \App\Models\Kecamatan::orderBy('nama', 'asc')->get();

        return view('elabel.sertifikat.create', [
            'item'       => $item,
            'opds'       => $opds,
            'kecamatans' => $kecamatans,
            'activeMenu' => 'sertifikat',
        ]);
    }

    public function store(StoreElabelSertifikatRequest $request): RedirectResponse
    {
        $payload = $request->validated();
        $user = auth()->user();
        $nibar = $payload['nibar'] ?? null;
        
        // Jika role pengguna adalah admin, wajib mendaftar lewat SIPAT
        if ($user->role->value === 'admin') {
            if (empty($nibar)) {
                return redirect()->back()->withInput()->with('error', 'Role Admin wajib mendaftarkan sertifikat melalui modul SIPAT.');
            }

            $aset = \App\Models\AsetTanah::withoutGlobalScopes()->with('latestProses.statusProses')->where('kode_aset', $nibar)->first();
            if (!$aset) {
                return redirect()->back()->withInput()->with('error', 'Kode aset (NIBAR) ' . $nibar . ' tidak ditemukan di SIPAT. Admin wajib mendaftarkan lewat SIPAT.');
            }

            $isBersertifikat = false;
            if ($aset->latestProses && $aset->latestProses->statusProses) {
                $status = $aset->latestProses->statusProses;
                if ($status->kategori === 'bersertifikat' || 
                    str_contains(strtolower($status->nama_status), 'sertifikat') || 
                    str_contains(strtolower($status->nama_status), 'selesai')) {
                    $isBersertifikat = true;
                }
            }
            
            if (!$isBersertifikat) {
                return redirect()->back()->withInput()->with('error', 'Aset tanah ' . $nibar . ' belum berstatus Bersertifikat / Selesai pada modul SIPAT.');
            }
        } else {
            // Untuk superadmin (atau role lain jika ada), opsional melakukan pengecekan jika nibar disertakan
            if ($nibar) {
                $aset = \App\Models\AsetTanah::withoutGlobalScopes()->with('latestProses.statusProses')->where('kode_aset', $nibar)->first();
                if ($aset) {
                    $isBersertifikat = false;
                    if ($aset->latestProses && $aset->latestProses->statusProses) {
                        $status = $aset->latestProses->statusProses;
                        if ($status->kategori === 'bersertifikat' || 
                            str_contains(strtolower($status->nama_status), 'sertifikat') || 
                            str_contains(strtolower($status->nama_status), 'selesai')) {
                            $isBersertifikat = true;
                        }
                    }
                    
                    if (!$isBersertifikat) {
                        return redirect()->back()->withInput()->with('error', 'Aset tanah ' . $nibar . ' belum berstatus Bersertifikat / Selesai pada modul SIPAT.');
                    }
                }
            }
        }

        $duplicate = $this->findDuplicateSertifikat($payload);
        if ($duplicate !== null) {
            return redirect()->back()->withInput()->with('error', $this->duplicateSertifikatMessage($duplicate));
        }

        if (!empty($payload['sipat_opd_id'])) {
            $opd = \App\Models\Opd::find($payload['sipat_opd_id']);
            if ($opd) {
                $payload['dinas'] = $opd->nama;
            }
        }

        $payload['box_id'] = $this->resolveSertifikatBoxId($payload['lokasi'] ?? null);

        if ($request->hasFile('pdf') && $request->file('pdf')->isValid()) {
            $payload['pdf_path'] = $this->storeUploadedPdf($request->file('pdf'), $payload);
        }

        $sertifikat = ElabelSertifikat::create($payload);

        $this->logActivity('create', 'Sertipikat Tanah', 'Menambahkan sertipikat ' . ($sertifikat->no_sertipikat ?? '-') . '.', 'sertifikat_tanah', $sertifikat->id, null, $sertifikat->toArray());

        return redirect()->route('elabel.sertifikat.index')->with('success', 'Data sertipikat berhasil ditambahkan.');
    }

    public function edit(int $id): View|RedirectResponse
    {
        $item = ElabelSertifikat::with(['box', 'asetTanah.opdSipat'])->find($id);
        if (!$item) {
            return redirect()->route('elabel.sertifikat.index')->with('error', 'Data sertipikat tidak ditemukan.');
        }

        $opds = \App\Models\Opd::where('aktif', 1)->orderBy('nama', 'asc')->get();
        $kecamatans = \App\Models\Kecamatan::orderBy('nama', 'asc')->get();

        return view('elabel.sertifikat.edit', [
            'item'       => $item,
            'opds'       => $opds,
            'kecamatans' => $kecamatans,
            'activeMenu' => 'sertifikat',
        ]);
    }

    public function show(int $id): View|RedirectResponse
    {
        $item = ElabelSertifikat::with('box')->find($id);
        if (!$item) {
            return redirect()->route('elabel.sertifikat.index')->with('error', 'Data sertipikat tidak ditemukan.');
        }

        return view('elabel.sertifikat.show', [
            'item'       => $item,
            'activeMenu' => 'sertifikat',
        ]);
    }

    public function update(UpdateElabelSertifikatRequest $request, int $id): RedirectResponse
    {
        $item = ElabelSertifikat::find($id);
        if (!$item) {
            return redirect()->route('elabel.sertifikat.index')->with('error', 'Data sertipikat tidak ditemukan.');
        }

        $payload = $request->validated();
        $duplicate = $this->findDuplicateSertifikat($payload, $id);
        if ($duplicate !== null) {
            return redirect()->back()->withInput()->with('error', $this->duplicateSertifikatMessage($duplicate));
        }

        if (!empty($payload['sipat_opd_id'])) {
            $opd = \App\Models\Opd::find($payload['sipat_opd_id']);
            if ($opd) {
                $payload['dinas'] = $opd->nama;
            }
        }

        $payload['box_id'] = $this->resolveSertifikatBoxId($payload['lokasi'] ?? null, $id, $item->box_id);

        if ($request->hasFile('pdf') && $request->file('pdf')->isValid()) {
            if ($item->pdf_path) {
                if (Storage::disk('local')->exists($item->pdf_path)) {
                    Storage::disk('local')->delete($item->pdf_path);
                }
                if (Storage::disk('public')->exists($item->pdf_path)) {
                    Storage::disk('public')->delete($item->pdf_path);
                }
            }
            $payload['pdf_path'] = $this->storeUploadedPdf($request->file('pdf'), $payload);
        }

        $oldSertifikat = $item->toArray();
        $item->update($payload);

        $this->logActivity('update', 'Sertipikat Tanah', 'Mengubah sertipikat ' . ($item->no_sertipikat ?? '-') . '.', 'sertifikat_tanah', $id, $oldSertifikat, $item->fresh()->toArray());

        return redirect()->route('elabel.sertifikat.index')->with('success', 'Data sertipikat berhasil diperbarui.');
    }

    public function viewPdf(int $id)
    {
        $item = ElabelSertifikat::find($id);
        if (!$item || !$item->pdf_path) {
            return redirect()->back()->with('error', 'File PDF sertipikat tidak ditemukan.');
        }



        $fullPath = null;
        if (Storage::disk('local')->exists($item->pdf_path)) {
            $fullPath = Storage::disk('local')->path($item->pdf_path);
        } elseif (Storage::disk('public')->exists($item->pdf_path)) {
            $fullPath = Storage::disk('public')->path($item->pdf_path);
        }

        if (!$fullPath) {
            return redirect()->back()->with('error', 'File PDF sertipikat tidak ditemukan.');
        }

        return response()->file($fullPath, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="sertipikat-' . $id . '.pdf"',
        ]);
    }

    public function destroy(int $id): RedirectResponse
    {
        $item = ElabelSertifikat::find($id);
        if (!$item) {
            return redirect()->route('elabel.sertifikat.index')->with('error', 'Data sertipikat tidak ditemukan.');
        }

        if ($item->pdf_path) {
            if (Storage::disk('local')->exists($item->pdf_path)) {
                Storage::disk('local')->delete($item->pdf_path);
            }
            if (Storage::disk('public')->exists($item->pdf_path)) {
                Storage::disk('public')->delete($item->pdf_path);
            }
        }

        $oldSertifikat = $item->toArray();
        $noSert = $item->no_sertipikat;
        $item->delete();

        $this->logActivity('delete', 'Sertipikat Tanah', 'Menghapus sertipikat ' . ($noSert ?? '-') . '.', 'sertifikat_tanah', $id, $oldSertifikat, null);

        return redirect()->route('elabel.sertifikat.index')->with('success', 'Data sertipikat berhasil dihapus.');
    }

    public function export(): StreamedResponse
    {
        $items = ElabelSertifikat::with('opd')->orderBy('id', 'desc')->get();
        $filename = 'sertifikat-tanah-' . date('Ymd') . '.xlsx';

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data Sertipikat');

        $sheet->fromArray([[
            'No', 'No. Sertipikat', 'Tanggal Sertifikat', 'NIBAR', 'Status Penggunaan', 'Spesifikasi', 'Luas',
            'Tanggal Perolehan', 'Nilai Perolehan', 'Nama Pemilik', 'Cara Perolehan', 'Alamat', 'Lokasi', 'Dinas',
        ]], null, 'A1');

        $rowIndex = 2;
        $i = 1;
        foreach ($items as $item) {
            $sheet->fromArray([[
                $i++,
                $item->no_sertipikat ?? '',
                $item->tanggal_sertifikat ? $item->tanggal_sertifikat->format('Y-m-d') : '',
                $item->nibar ?? '',
                $item->status_penggunaan ?? '',
                $item->spesifikasi ?? '',
                $item->luas ?? '',
                $item->tanggal_perolehan ? $item->tanggal_perolehan->format('Y-m-d') : '',
                $item->nilai_perolehan ?? '',
                $item->nama_pemilik ?? '',
                $item->cara_perolehan ?? '',
                $item->alamat ?? '',
                $item->lokasi ?? '',
                $item->opd?->nama ?? $item->dinas ?? '',
            ]], null, 'A' . $rowIndex);
            $rowIndex++;
        }

        $writer = new Xlsx($spreadsheet);
        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function downloadImportTemplate(): StreamedResponse
    {
        $filename = 'format-import-sertifikat-tanah.xlsx';

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Import Sertipikat');
        $sheet->fromArray([
            ['No', 'No. Sertipikat', 'Tanggal Sertifikat', 'NIBAR', 'Status Penggunaan', 'Spesifikasi', 'Luas', 'Tanggal Perolehan', 'Nilai Perolehan', 'Nama Pemilik', 'Cara Perolehan', 'Alamat', 'Lokasi', 'Dinas'],
            [1, '123/ABC/2024', '2024-02-20', 'NBR-001', 'Dipakai', 'Hak Pakai', '250.50', '2024-01-15', '150000000', 'Pemerintah Kabupaten Donggala', 'Pembelian', 'Jl. Contoh No.1', 'Donggala', 'BPKAD'],
        ], null, 'A1');

        foreach (range('A', 'N') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);
        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'import_file' => ['required', 'file', 'mimes:xlsx,xls'],
        ]);

        try {
            $file = $request->file('import_file');
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getRealPath());
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray(null, true, true, true);

            $imported = 0;
            $skipped = 0;

            $first = true;
            foreach ($rows as $row) {
                if ($first) {
                    $first = false;
                    continue;
                }

                $noSert = trim((string) ($row['B'] ?? ''));
                if ($noSert === '') {
                    $skipped++;
                    continue;
                }

                if (ElabelSertifikat::where('no_sertipikat', $noSert)->exists()) {
                    $skipped++;
                    continue;
                }

                $parseDate = function ($val) {
                    if (empty($val)) return null;
                    try {
                        if (is_numeric($val)) {
                            return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($val)->format('Y-m-d');
                        }
                        return \Carbon\Carbon::parse($val)->format('Y-m-d');
                    } catch (\Throwable $e) {
                        return null;
                    }
                };

                $colC = trim((string) ($row['C'] ?? ''));
                $colD = trim((string) ($row['D'] ?? ''));

                // Jika format 14 kolom (ada kolom N atau kolom C berbentuk tanggal)
                if (isset($row['N']) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $colC) || (is_numeric($colC) && (int)$colC > 10000)) {
                    $tglSertifikat = $parseDate($colC);
                    $nibar = $colD ?: null;
                    $statusPenggunaan = trim((string) ($row['E'] ?? '')) ?: null;
                    $spesifikasi = trim((string) ($row['F'] ?? '')) ?: null;
                    $luas = is_numeric($row['G'] ?? null) ? (float) $row['G'] : null;
                    $tglPerolehan = $parseDate($row['H'] ?? null);
                    $nilaiPerolehan = is_numeric($row['I'] ?? null) ? (float) $row['I'] : null;
                    $namaPemilik = trim((string) ($row['J'] ?? '')) ?: null;
                    $caraPerolehan = trim((string) ($row['K'] ?? '')) ?: null;
                    $alamat = trim((string) ($row['L'] ?? '')) ?: null;
                    $lokasi = trim((string) ($row['M'] ?? '')) ?: null;
                    $dinas = trim((string) ($row['N'] ?? '')) ?: null;
                } else {
                    $tglSertifikat = null;
                    $nibar = $colC ?: null;
                    $statusPenggunaan = $colD ?: null;
                    $spesifikasi = trim((string) ($row['E'] ?? '')) ?: null;
                    $luas = is_numeric($row['F'] ?? null) ? (float) $row['F'] : null;
                    $tglPerolehan = $parseDate($row['G'] ?? null);
                    $nilaiPerolehan = is_numeric($row['H'] ?? null) ? (float) $row['H'] : null;
                    $namaPemilik = trim((string) ($row['I'] ?? '')) ?: null;
                    $caraPerolehan = trim((string) ($row['J'] ?? '')) ?: null;
                    $alamat = trim((string) ($row['K'] ?? '')) ?: null;
                    $lokasi = trim((string) ($row['L'] ?? '')) ?: null;
                    $dinas = trim((string) ($row['M'] ?? '')) ?: null;
                }

                $boxId = $this->resolveSertifikatBoxId($lokasi);

                ElabelSertifikat::create([
                    'no_sertipikat'      => $noSert,
                    'tanggal_sertifikat' => $tglSertifikat,
                    'nibar'              => $nibar,
                    'status_penggunaan'  => $statusPenggunaan,
                    'spesifikasi'        => $spesifikasi,
                    'luas'               => $luas,
                    'tanggal_perolehan'  => $tglPerolehan,
                    'nilai_perolehan'    => $nilaiPerolehan,
                    'nama_pemilik'       => $namaPemilik,
                    'cara_perolehan'     => $caraPerolehan,
                    'alamat'             => $alamat,
                    'lokasi'             => $lokasi,
                    'dinas'              => $dinas,
                    'box_id'             => $boxId,
                ]);

                $imported++;
            }

            $this->logActivity('import', 'Sertipikat Tanah', "Mengimpor {$imported} data sertipikat tanah dari file Excel.");

            return redirect()->route('elabel.sertifikat.index')
                ->with('success', "Proses import selesai. Berhasil diimpor: {$imported}, Dilewati: {$skipped}.");
        } catch (\Throwable $e) {
            return redirect()->route('elabel.sertifikat.index')
                ->with('error', 'Gagal memproses file import: ' . $e->getMessage());
        }
    }

    private function resolveSertifikatBoxId(?string $lokasi, ?int $excludeSertifikatId = null, ?int $preferredBoxId = null): ?int
    {
        $lokasi = trim((string) $lokasi);
        if ($lokasi === '') return null;

        // 1. Cari dulu Box yang lokasinya MATCH PERSIS (Exact Match)
        $exactBoxes = ElabelSertifikatBox::whereRaw('LOWER(TRIM(lokasi)) = ?', [mb_strtolower($lokasi)])
            ->orderBy('id', 'asc')
            ->get();

        if ($preferredBoxId !== null) {
            $prefBox = $exactBoxes->firstWhere('id', $preferredBoxId);
            if ($prefBox) {
                $count = ElabelSertifikat::where('box_id', $preferredBoxId)
                    ->when($excludeSertifikatId !== null, fn($q) => $q->where('id', '!=', $excludeSertifikatId))
                    ->count();
                if ($count < self::MAX_SERTIFIKAT_PER_BOX) {
                    return $preferredBoxId;
                }
            }
        }

        foreach ($exactBoxes as $box) {
            $count = ElabelSertifikat::where('box_id', $box->id)
                ->when($excludeSertifikatId !== null, fn($q) => $q->where('id', '!=', $excludeSertifikatId))
                ->count();
            if ($count < self::MAX_SERTIFIKAT_PER_BOX) {
                return $box->id;
            }
        }

        // 2. Jika tidak ada Exact Match, cari Box dengan kriteria Standalone Word Match (misal "Labuan, Tanantovea")
        $allBoxes = ElabelSertifikatBox::where('lokasi', 'LIKE', "%{$lokasi}%")->orderBy('id', 'asc')->get();

        $wordMatchBoxes = $allBoxes->filter(function ($box) use ($lokasi) {
            $parts = array_map('trim', explode(',', mb_strtolower($box->lokasi)));
            return in_array(mb_strtolower($lokasi), $parts, true);
        });

        foreach ($wordMatchBoxes as $box) {
            $count = ElabelSertifikat::where('box_id', $box->id)
                ->when($excludeSertifikatId !== null, fn($q) => $q->where('id', '!=', $excludeSertifikatId))
                ->count();
            if ($count < self::MAX_SERTIFIKAT_PER_BOX) {
                return $box->id;
            }
        }

        // 3. Fallback jika tidak ada exact/word match
        foreach ($allBoxes as $box) {
            $count = ElabelSertifikat::where('box_id', $box->id)
                ->when($excludeSertifikatId !== null, fn($q) => $q->where('id', '!=', $excludeSertifikatId))
                ->count();
            if ($count < self::MAX_SERTIFIKAT_PER_BOX) {
                return $box->id;
            }
        }

        // 4. Buat Box Baru jika kapasitas box sebelumnya penuh
        $parentBox = $exactBoxes->first() ?: ($wordMatchBoxes->isNotEmpty() ? $wordMatchBoxes->first() : ($allBoxes->first() ?: null));
        $targetLokasi = $parentBox ? $parentBox->lokasi : $lokasi;

        if ($parentBox) {
            $newCode = $this->nextBoxCodeSuffix($parentBox->box_code);
        } else {
            $newCode = $this->generateNextNewBoxCode();
        }

        $newBox = ElabelSertifikatBox::create([
            'box_code'   => $newCode,
            'lokasi'     => $targetLokasi,
            'created_by' => Auth::id() ?: 1,
        ]);

        return $newBox->id;
    }

    private function generateNextNewBoxCode(): string
    {
        $boxes = ElabelSertifikatBox::select('box_code')->get();
        $maxNum = 1;
        foreach ($boxes as $box) {
            if (preg_match('/^ST-(\d+)/i', (string) $box->box_code, $m)) {
                $maxNum = max($maxNum, (int) $m[1]);
            }
        }
        $nextNum = $maxNum + 1;
        return sprintf('ST-%02d', $nextNum);
    }

    private function nextBoxCodeSuffix(string $baseCode): string
    {
        $baseCode = preg_replace('/ \(\d+\)$/', '', trim($baseCode)) ?: trim($baseCode);
        $existing = ElabelSertifikatBox::select('box_code')
            ->where('box_code', 'LIKE', $baseCode . '%')
            ->orderBy('box_code', 'asc')
            ->get();

        $max = 1;
        foreach ($existing as $row) {
            $code = (string) $row->box_code;
            if (preg_match('/^' . preg_quote($baseCode, '/') . ' \((\d+)\)$/', $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        return $baseCode . ' (' . ($max + 1) . ')';
    }

    private function storeUploadedPdf($file, array $data): string
    {
        // 1. Always save local copy as local backup
        $extension = strtolower($file->getClientOriginalExtension()) ?: 'pdf';
        $baseName = $this->filenameToken((string) ($data['no_sertipikat'] ?? 'sertifikat'));
        $newName = $baseName . '.' . $extension;

        $path = 'elabel/sertifikat/' . $newName;
        $counter = 2;
        while (Storage::disk('local')->exists($path) || Storage::disk('public')->exists($path)) {
            $path = 'elabel/sertifikat/' . $baseName . '-' . $counter . '.' . $extension;
            $counter++;
        }

        $file->storeAs('elabel/sertifikat', basename($path), 'local');



        return $path;
    }

    private function filenameToken(string $value): string
    {
        $value = trim($value);
        $value = preg_replace('/[^A-Za-z0-9]+/', '-', $value) ?: '';
        return substr(trim($value, '-'), 0, 80);
    }

    private function findDuplicateSertifikat(array $identity, ?int $excludeId = null): ?array
    {
        $noSert = strtoupper(trim((string) ($identity['no_sertipikat'] ?? '')));
        if ($noSert !== '') {
            $query = ElabelSertifikat::where('no_sertipikat', $noSert);
            if ($excludeId !== null) $query->where('id', '!=', $excludeId);
            if ($duplicate = $query->first()) {
                return ['field' => 'no_sertipikat', 'value' => $noSert];
            }
        }
        return null;
    }

    private function duplicateSertifikatMessage(array $duplicate): string
    {
        return 'No. Sertipikat "' . $duplicate['value'] . '" sudah terdaftar pada data Sertifikat Tanah.';
    }

    private function logActivity(string $action, string $module, string $description, ?string $refType = null, ?int $refId = null, ?array $oldData = null, ?array $newData = null): void
    {
        ElabelActivityLog::create([
            'user_id'        => Auth::id() ?: 1,
            'action'         => $action,
            'module'         => $module,
            'description'    => $description,
            'old_data'       => !is_null($oldData) ? json_encode($oldData) : null,
            'new_data'       => !is_null($newData) ? json_encode($newData) : null,
            'reference_type' => $refType,
            'reference_id'   => $refId,
            'ip_address'     => request()->ip(),
            'user_agent'     => request()->userAgent(),
            'created_at'     => now(),
        ]);
    }
}
