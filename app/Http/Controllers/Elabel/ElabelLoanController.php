<?php

namespace App\Http\Controllers\Elabel;

use App\Http\Controllers\Controller;
use App\Models\Elabel\ElabelActivityLog;
use App\Models\Elabel\ElabelBpkb;
use App\Models\Elabel\ElabelLoan;
use App\Models\Elabel\ElabelLoanHistory;
use App\Models\Elabel\ElabelSertifikat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ElabelLoanController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            new Middleware('role:superadmin,admin'),
        ];
    }

    public function index(Request $request, string $documentType = 'bpkb'): View
    {
        $documentType = strtolower($documentType);
        if (!in_array($documentType, ['bpkb', 'sertifikat'], true)) {
            $documentType = 'bpkb';
        }

        $loanTypeFilter = (string) $request->get('loan_type', '');
        $statusFilter = (string) $request->get('status', '');
        $searchQuery = trim((string) $request->get('q', ''));

        $items = collect();
        $availableBpkb = collect();

        if ($documentType === 'bpkb') {
            $builder = ElabelLoan::with(['bpkb.box', 'requester', 'approver', 'returnedBy', 'opdSipat'])
                ->orderBy('requested_at', 'desc')
                ->orderBy('id', 'desc');

            if (in_array($loanTypeFilter, ['scan_digital', 'pinjam_fisik'], true)) {
                $builder->where('loan_type', $loanTypeFilter);
            }

            if ($statusFilter !== '') {
                $builder->where('status', $statusFilter);
            }

            if ($searchQuery !== '') {
                $builder->where(function ($q) use ($searchQuery) {
                    $q->where('requester_name', 'LIKE', "%{$searchQuery}%")
                        ->orWhere('requester_org', 'LIKE', "%{$searchQuery}%")
                        ->orWhere('note', 'LIKE', "%{$searchQuery}%")
                        ->orWhereHas('bpkb', function ($bq) use ($searchQuery) {
                            $bq->where('plate_number', 'LIKE', "%{$searchQuery}%")
                                ->orWhere('no_bpkb', 'LIKE', "%{$searchQuery}%");
                        });
                });
            }

            $items = $builder->get();

            $availableBpkb = ElabelBpkb::with('box')
                ->where('status', 'Tersedia')
                ->orderBy('plate_number', 'asc')
                ->get();
        }

        $opds = \App\Models\Opd::where('aktif', 1)->orderBy('nama', 'asc')->get();

        return view('elabel.loans.index', [
            'items'          => $items,
            'availableBpkb'  => $availableBpkb,
            'opds'           => $opds,
            'documentType'   => $documentType,
            'documentLabel'  => $documentType === 'sertifikat' ? 'Sertipikat Tanah' : 'BPKB',
            'loanTypeFilter' => $loanTypeFilter,
            'statusFilter'   => $statusFilter,
            'searchQuery'    => $searchQuery,
            'activeMenu'     => 'peminjaman',
        ]);
    }

    public function storeManual(Request $request): RedirectResponse
    {
        $request->validate([
            'bpkb_id'                 => ['required', 'integer', 'exists:elabel_bpkb,id'],
            'loan_type'               => ['nullable', 'in:scan_digital,pinjam_fisik'],
            'requester_name'          => ['required', 'string', 'min:3', 'max:100'],
            'requester_phone'         => ['nullable', 'string', 'max:30'],
            'requester_email'         => ['nullable', 'email', 'max:150'],
            'requester_org'           => ['nullable', 'string', 'max:150'],
            'requester_note'          => ['nullable', 'string', 'max:255'],
            'note'                    => ['nullable', 'string', 'max:255'],
            'sipat_opd_id'            => ['nullable', 'integer', 'exists:opds,id'],
            'tanggal_pinjam'          => ['nullable', 'date'],
            'tanggal_rencana_kembali' => array_filter([
                'nullable',
                'date',
                $request->filled('tanggal_pinjam') ? 'after_or_equal:tanggal_pinjam' : null,
            ]),
            'ba_pinjam'               => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $loanType = (string) ($request->get('loan_type') ?: 'scan_digital');
        $isPhysical = $loanType === 'pinjam_fisik';
        $bpkbId = (int) $request->get('bpkb_id');
        $item = ElabelBpkb::find($bpkbId);

        if (!$item || $item->status !== 'Tersedia') {
            return redirect()->back()->withInput()->with('error', $isPhysical
                ? 'BPKB tidak tersedia untuk dipinjam fisik (sedang dipinjam atau tidak aktif).'
                : 'BPKB tidak tersedia untuk diminta scan.');
        }

        $baPinjamPath = null;
        if ($isPhysical && $request->hasFile('ba_pinjam') && $request->file('ba_pinjam')->isValid()) {
            $baPinjamPath = $request->file('ba_pinjam')->store('elabel/loans/ba_pinjam', 'local');
        }

        $initialStatus = $isPhysical ? 'Dipinjam' : 'Disetujui';
        $defaultNote = $isPhysical
            ? 'Peminjaman fisik BPKB dicatat oleh admin.'
            : 'Permintaan scan manual oleh admin.';

        DB::beginTransaction();
        try {
            $loan = ElabelLoan::create([
                'bpkb_id'                 => $bpkbId,
                'loan_type'               => $loanType,
                'requester_id'            => null,
                'requester_name'          => (string) $request->get('requester_name'),
                'requester_phone'         => (string) $request->get('requester_phone') ?: null,
                'requester_email'         => (string) $request->get('requester_email') ?: null,
                'requester_org'           => (string) $request->get('requester_org') ?: null,
                'requester_note'          => (string) $request->get('requester_note') ?: null,
                'sipat_opd_id'            => $request->get('sipat_opd_id'),
                'requested_at'            => now(),
                'tanggal_pinjam'          => $isPhysical ? ($request->get('tanggal_pinjam') ?: now()->toDateString()) : null,
                'tanggal_rencana_kembali' => $isPhysical ? ($request->get('tanggal_rencana_kembali') ?: null) : null,
                'approved_by'             => Auth::id() ?: 1,
                'approved_at'             => now(),
                'status'                  => $initialStatus,
                'note'                    => (string) $request->get('note') ?: $defaultNote,
                'ba_pinjam_path'          => $baPinjamPath,
            ]);

            if ($isPhysical) {
                $item->update(['status' => 'Dipinjam']);
            }

            ElabelLoanHistory::create([
                'loan_id'    => $loan->id,
                'status'     => $initialStatus,
                'changed_by' => Auth::id() ?: 1,
                'changed_at' => now(),
                'note'       => $defaultNote,
            ]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            if ($baPinjamPath && Storage::disk('local')->exists($baPinjamPath)) {
                Storage::disk('local')->delete($baPinjamPath);
            }
            return redirect()->back()->withInput()->with('error', 'Permintaan gagal disimpan: ' . $e->getMessage());
        }

        $moduleLabel = $isPhysical ? 'Peminjaman Fisik BPKB' : 'Permintaan Scan';
        $desc = $isPhysical
            ? 'Mencatat peminjaman fisik BPKB ' . ($item->plate_number ?? '-') . ' oleh ' . $loan->requester_name . '.'
            : 'Menambahkan permintaan scan manual untuk BPKB ' . ($item->plate_number ?? '-') . '.';

        $this->logActivity('create', $moduleLabel, $desc, 'elabel_loans', $loan->id);

        $successMsg = $isPhysical
            ? 'Peminjaman fisik BPKB berhasil dicatat. Status BPKB kini Dipinjam.'
            : 'Permintaan scan manual berhasil ditambahkan.';

        if ($request->boolean('redirect_back')) {
            return redirect()->back()->with('success', $successMsg);
        }

        return redirect()->route('elabel.peminjaman.index')->with('success', $successMsg);
    }

    public function approve(int $id): RedirectResponse
    {
        $loan = ElabelLoan::with('bpkb')->find($id);
        if (!$loan) {
            return redirect()->route('elabel.peminjaman.index')->with('error', 'Data permintaan tidak ditemukan.');
        }

        if ($loan->status !== 'Menunggu') {
            return redirect()->route('elabel.peminjaman.index')->with('error', 'Status permintaan sudah diproses.');
        }

        $isPhysical = $loan->isPhysicalLoan();
        if ($isPhysical && (!$loan->bpkb || $loan->bpkb->status !== 'Tersedia')) {
            return redirect()->route('elabel.peminjaman.index')->with('error', 'BPKB tidak tersedia untuk dipinjam fisik.');
        }

        $targetStatus = $isPhysical ? 'Dipinjam' : 'Disetujui';

        DB::transaction(function () use ($loan, $isPhysical, $targetStatus, $id) {
            $loan->update([
                'status'         => $targetStatus,
                'tanggal_pinjam' => $isPhysical ? ($loan->tanggal_pinjam ?: now()->toDateString()) : $loan->tanggal_pinjam,
                'approved_by'    => Auth::id() ?: 1,
                'approved_at'    => now(),
            ]);

            if ($isPhysical && $loan->bpkb) {
                $loan->bpkb->update(['status' => 'Dipinjam']);
            }

            ElabelLoanHistory::create([
                'loan_id'    => $id,
                'status'     => $targetStatus,
                'changed_by' => Auth::id() ?: 1,
                'changed_at' => now(),
            ]);
        });

        $this->logActivity(
            'approve',
            $isPhysical ? 'Peminjaman Fisik BPKB' : 'Permintaan Scan',
            'Menyetujui ' . ($isPhysical ? 'peminjaman fisik' : 'permintaan scan') . ' BPKB ID ' . $loan->bpkb_id . '.',
            'elabel_loans',
            $id
        );

        return redirect()->route('elabel.peminjaman.index')->with('success', $isPhysical
            ? 'Peminjaman fisik BPKB disetujui. Status BPKB kini Dipinjam.'
            : 'Permintaan Scan disetujui.');
    }

    public function markReturned(Request $request, int $id): RedirectResponse
    {
        $request->validate([
            'return_note' => ['nullable', 'string', 'max:255'],
            'ba_kembali'  => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $loan = ElabelLoan::with('bpkb')->find($id);
        if (!$loan) {
            return redirect()->route('elabel.peminjaman.index')->with('error', 'Data peminjaman tidak ditemukan.');
        }

        if (!$loan->isPhysicalLoan() || $loan->status !== 'Dipinjam') {
            return redirect()->route('elabel.peminjaman.index')->with('error', 'Hanya peminjaman fisik berstatus Dipinjam yang dapat dikembalikan.');
        }

        $baKembaliPath = null;
        if ($request->hasFile('ba_kembali') && $request->file('ba_kembali')->isValid()) {
            $baKembaliPath = $request->file('ba_kembali')->store('elabel/loans/ba_kembali', 'local');
        }

        $returnNote = trim((string) $request->get('return_note')) ?: 'BPKB fisik dikembalikan ke rak arsip.';

        DB::beginTransaction();
        try {
            $loan->update([
                'status'                 => 'Dikembalikan',
                'tanggal_kembali_aktual' => now(),
                'returned_by'            => Auth::id() ?: 1,
                'return_note'            => $returnNote,
                'ba_kembali_path'        => $baKembaliPath ?: $loan->ba_kembali_path,
            ]);

            if ($loan->bpkb) {
                $loan->bpkb->update(['status' => 'Tersedia']);
            }

            ElabelLoanHistory::create([
                'loan_id'    => $loan->id,
                'status'     => 'Dikembalikan',
                'changed_by' => Auth::id() ?: 1,
                'changed_at' => now(),
                'note'       => $returnNote,
            ]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            if ($baKembaliPath && Storage::disk('local')->exists($baKembaliPath)) {
                Storage::disk('local')->delete($baKembaliPath);
            }
            return redirect()->back()->with('error', 'Pengembalian BPKB gagal diproses: ' . $e->getMessage());
        }

        $this->logActivity(
            'return',
            'Peminjaman Fisik BPKB',
            'Mengembalikan BPKB fisik ' . ($loan->bpkb->plate_number ?? ('ID ' . $loan->bpkb_id)) . ' dari ' . ($loan->requester_name ?? '-') . '.',
            'elabel_loans',
            $loan->id
        );

        return redirect()->route('elabel.peminjaman.index')->with('success', 'BPKB fisik berhasil ditandai dikembalikan. Status BPKB kembali Tersedia.');
    }

    public function viewBa(int $id, string $type)
    {
        $loan = ElabelLoan::find($id);
        if (!$loan || !in_array($type, ['pinjam', 'kembali'], true)) {
            return redirect()->back()->with('error', 'Dokumen tanda terima tidak ditemukan.');
        }

        $path = $type === 'pinjam' ? $loan->ba_pinjam_path : $loan->ba_kembali_path;
        if (!$path) {
            return redirect()->back()->with('error', 'Dokumen tanda terima belum diunggah.');
        }

        $fullPath = null;
        if (Storage::disk('local')->exists($path)) {
            $fullPath = Storage::disk('local')->path($path);
        } elseif (Storage::disk('public')->exists($path)) {
            $fullPath = Storage::disk('public')->path($path);
        }

        if (!$fullPath) {
            return redirect()->back()->with('error', 'Berkas tanda terima tidak ditemukan di penyimpanan.');
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            default => 'application/octet-stream',
        };

        return response()->file($fullPath, [
            'Content-Type'        => $mime,
            'Content-Disposition' => 'inline; filename="ba-' . $type . '-bpkb-' . $id . '.' . $ext . '"',
        ]);
    }

    public function reject(Request $request, int $id): RedirectResponse
    {
        $loan = ElabelLoan::find($id);
        if (!$loan) {
            return redirect()->route('elabel.peminjaman.index')->with('error', 'Data permintaan scan tidak ditemukan.');
        }

        if ($loan->status !== 'Menunggu') {
            return redirect()->route('elabel.peminjaman.index')->with('error', 'Status permintaan scan sudah diproses.');
        }

        $note = (string) $request->get('note');

        $loan->update([
            'status'      => 'Ditolak',
            'approved_by' => Auth::id() ?: 1,
            'approved_at' => now(),
            'note'        => $note ?: null,
        ]);

        ElabelLoanHistory::create([
            'loan_id'    => $id,
            'status'     => 'Ditolak',
            'changed_by' => Auth::id() ?: 1,
            'changed_at' => now(),
            'note'       => $note ?: null,
        ]);

        $this->logActivity('reject', 'Permintaan Scan', 'Menolak permintaan scan BPKB ID ' . $loan->bpkb_id . '.', 'elabel_loans', $id);

        return redirect()->route('elabel.peminjaman.index')->with('success', 'Permintaan Scan ditolak.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $loan = ElabelLoan::find($id);
        if (!$loan) {
            return redirect()->back()->with('error', 'Data permintaan scan tidak ditemukan.');
        }

        if ($loan->isPhysicalLoan() && $loan->status === 'Dipinjam') {
            return redirect()->back()->with('error', 'Peminjaman fisik yang masih berstatus Dipinjam tidak dapat dihapus. Proses pengembalian terlebih dahulu.');
        }

        if ($loan->requested_at && $loan->requested_at->gt(now()->subDays(7))) {
            return redirect()->back()->with('error', 'Permintaan scan hanya bisa dihapus setelah lebih dari 7 hari.');
        }

        DB::beginTransaction();
        try {
            ElabelLoanHistory::where('loan_id', $id)->delete();
            $loan->delete();
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Permintaan scan gagal dihapus.');
        }

        $this->logActivity('delete', 'Permintaan Scan', 'Menghapus permintaan scan ID ' . $id . '.', 'elabel_loans', $id);

        return redirect()->back()->with('success', 'Permintaan scan berhasil dihapus.');
    }

    public function download(int $id): \Symfony\Component\HttpFoundation\Response|RedirectResponse
    {
        $loan = ElabelLoan::with('bpkb')->find($id);
        if (!$loan) {
            return redirect()->back()->with('error', 'Data permintaan scan tidak ditemukan.');
        }

        if ($loan->status !== 'Disetujui') {
            return redirect()->back()->with('error', 'File scan hanya bisa didownload setelah permintaan disetujui.');
        }

        $bpkb = $loan->bpkb;
        if (!$bpkb || !$bpkb->pdf_path) {
            return redirect()->back()->with('error', 'File scan untuk data yang diminta belum tersedia atau tidak ditemukan.');
        }

        $sourcePath = null;
        if (Storage::disk('local')->exists($bpkb->pdf_path)) {
            $sourcePath = Storage::disk('local')->path($bpkb->pdf_path);
        } elseif (Storage::disk('public')->exists($bpkb->pdf_path)) {
            $sourcePath = Storage::disk('public')->path($bpkb->pdf_path);
        }

        if (!$sourcePath) {
            return redirect()->back()->with('error', 'File scan untuk data yang diminta belum tersedia atau tidak ditemukan.');
        }
        $watermarkedPath = $this->watermarkPdf($sourcePath, $loan);

        if ($watermarkedPath === null) {
            // Fallback: serve original if Ghostscript watermark unavailable
            return response()->file($sourcePath, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="scan-bpkb-' . $bpkb->plate_number . '.pdf"',
            ]);
        }

        $filename = 'scan-bpkb-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($bpkb->plate_number ?? 'dokumen')) . '.pdf';

        return response()->streamDownload(function () use ($watermarkedPath) {
            readfile($watermarkedPath);
            @unlink($watermarkedPath);
        }, $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    private function watermarkPdf(string $sourcePath, ElabelLoan $loan): ?string
    {
        $gsPath = trim((string) shell_exec('command -v gs 2>/dev/null'));
        if ($gsPath === '' || !is_executable($gsPath)) {
            return null;
        }

        $outputPath = tempnam(sys_get_temp_dir(), 'scan-watermark-');
        $scriptPath = tempnam(sys_get_temp_dir(), 'scan-watermark-ps-');
        if ($outputPath === false || $scriptPath === false) {
            return null;
        }

        $requesterName = strtoupper(trim((string) ($loan->requester_name ?? 'Pemohon')));
        $requestedDate = $loan->requested_at ? $loan->requested_at->format('d/m/Y H:i') : '-';

        $lineOne = 'DIMINTA OLEH: ' . $requesterName;
        $lineTwo = 'TANGGAL PENGAJUAN: ' . $requestedDate;

        $script = <<<PS
<<
  /EndPage {
    2 ne {
      pop
      gsave
        0 setgray
        /Helvetica-Bold findfont 9 scalefont setfont
        24 24 moveto ({$this->pdfString($lineOne)}) show
        /Helvetica findfont 8 scalefont setfont
        24 13 moveto ({$this->pdfString($lineTwo)}) show
      grestore
      true
    } {
      pop
      false
    } ifelse
  } bind
>> setpagedevice
PS;

        if (file_put_contents($scriptPath, $script) === false) {
            @unlink($outputPath);
            @unlink($scriptPath);
            return null;
        }

        $command = escapeshellarg($gsPath)
            . ' -q -dBATCH -dNOPAUSE -sDEVICE=pdfwrite -dCompatibilityLevel=1.4'
            . ' -sOutputFile=' . escapeshellarg($outputPath)
            . ' ' . escapeshellarg($scriptPath)
            . ' ' . escapeshellarg($sourcePath)
            . ' 2>&1';

        exec($command, $output, $exitCode);
        @unlink($scriptPath);

        if ($exitCode !== 0 || !is_file($outputPath) || filesize($outputPath) === 0) {
            @unlink($outputPath);
            return null;
        }

        return $outputPath;
    }

    private function pdfString(string $value): string
    {
        $value = str_replace(["\r", "\n"], ' ', $value);
        $value = preg_replace('/[^\x20-\x7E]/', '?', $value) ?: '';
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $value);
    }

    private function logActivity(string $action, string $module, string $description, ?string $refType = null, ?int $refId = null): void
    {
        ElabelActivityLog::create([
            'user_id'        => Auth::id() ?: 1,
            'action'         => $action,
            'module'         => $module,
            'description'    => $description,
            'reference_type' => $refType,
            'reference_id'   => $refId,
            'ip_address'     => request()->ip(),
            'user_agent'     => request()->userAgent(),
            'created_at'     => now(),
        ]);
    }
}
