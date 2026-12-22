<?php

namespace App\Services\Elabel;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveType;
use Illuminate\Http\Request;

class ArchiveNavigation
{
    public function __construct(private DynamicArchiveService $archives) {}

    public function groups(Request $request, array $data): array
    {
        $user = $request->user();
        if (!in_array($user?->role, [UserRole::SUPERADMIN, UserRole::ADMIN], true)) {
            return [];
        }

        $superadmin = $user->role === UserRole::SUPERADMIN;
        $typeId = $request->integer('type_id');
        if (($data['item'] ?? null) instanceof ArchiveItem) {
            $typeId = $data['item']->archive_type_id;
        } elseif (($data['box'] ?? null) instanceof ArchiveBox) {
            $typeId = $data['box']->archive_type_id;
        } elseif (($data['selectedType'] ?? null) instanceof ArchiveType) {
            $typeId = $data['selectedType']->id;
        }

        $review = $request->routeIs('elabel.bpkb.index') && $request->query('ocr_status') === 'pending';
        $scanner = $request->routeIs('elabel.bpkb.smart-extractor.*');
        $catalog = [
            $this->link('Katalog BPKB', 'bi-journal-check', 'bpkb.index', $request->routeIs('elabel.bpkb.*') && !$scanner && !$review),
            $this->link('Katalog Sertifikat', 'bi-patch-check', 'sertifikat.index', $request->routeIs('elabel.sertifikat.*')),
            $this->link('Surat Penyerahan', 'bi-file-earmark-text', 'surat-penyerahan.index', $request->routeIs('elabel.surat-penyerahan.*')),
        ];
        $storage = [
            $this->link('Box BPKB', 'bi-box-seam', 'boxes.index', $request->routeIs('elabel.boxes.*')),
            $this->link('Box Sertifikat Tanah', 'bi-box-seam', 'sertifikat-boxes.index', $request->routeIs('elabel.sertifikat-boxes.*')),
            $this->link('Box Surat Penyerahan', 'bi-box-seam', 'surat-penyerahan-boxes.index', $request->routeIs('elabel.surat-penyerahan-boxes.*')),
        ];

        $items = $request->routeIs('elabel.dynamic.items.*');
        $boxes = $request->routeIs('elabel.dynamic.boxes.*');
        foreach ($this->archives->getActiveTypesForSidebar($user) as $type) {
            $filter = ['type_id' => $type->id];
            $selected = $typeId == $type->id;
            $catalog[] = $this->link('Katalog '.$type->nama, $type->icon ?: 'bi-folder2', 'dynamic.items.index', $items && $selected, $filter);
            $storage[] = $this->link('Box '.$type->nama, 'bi-box-seam', 'dynamic.boxes.index', $boxes && $selected, $filter);
        }

        $loans = $request->routeIs('elabel.peminjaman.index');
        $physical = $request->query('loan_type') === 'pinjam_fisik';
        $scan = $request->query('loan_type') === 'scan_digital';
        $borrowed = $physical && $request->query('status') === 'Dipinjam';
        $returned = $physical && $request->query('status') === 'Dikembalikan';
        $services = [
            $this->link('Request Scan & Pinjam BPKB', 'bi-clock-history', 'peminjaman.index', $loans && !$physical && !$scan),
            $this->link('Permintaan Scan BPKB', 'bi-file-earmark-pdf', 'peminjaman.index', $loans && $scan, ['loan_type' => 'scan_digital']),
            $this->link('Pinjam Fisik BPKB', 'bi-arrow-left-right', 'peminjaman.index', $loans && $physical && !$borrowed && !$returned, ['loan_type' => 'pinjam_fisik']),
            $this->link('BPKB Dipinjamkan', 'bi-box-arrow-up-right', 'peminjaman.index', $loans && $borrowed, ['loan_type' => 'pinjam_fisik', 'status' => 'Dipinjam']),
            $this->link('Riwayat Pengembalian BPKB', 'bi-box-arrow-in-down', 'peminjaman.index', $loans && $returned, ['loan_type' => 'pinjam_fisik', 'status' => 'Dikembalikan']),
        ];
        if ($superadmin) {
            $catalog[] = $this->link('Semua Berkas Dinamis', 'bi-folder2-open', 'dynamic.items.index', $items && !$typeId);
            $storage[] = $this->link('Manajemen Box Dinamis', 'bi-boxes', 'dynamic.boxes.index', $boxes && !$typeId);
            $services[] = $this->link('Peminjaman Arsip Dinamis', 'bi-arrow-left-right', 'dynamic.loans.index', $request->routeIs('elabel.dynamic.loans.*'));
        }

        $groups = [
            'catalog' => $this->group('Katalog Dokumen', 'bi-folder2-open', $catalog),
            'storage' => $this->group('Penyimpanan Fisik', 'bi-box-seam', $storage),
            'services' => $this->group('Layanan Arsip', 'bi-arrow-left-right', $services),
            'outgoing' => $this->group('Arsip Keluar', 'bi-box-arrow-up-right', [
                $this->link('BPKB Keluar', 'bi-archive', 'bpkb-deleted.index', $request->routeIs('elabel.bpkb-deleted.*')),
            ]),
            'digital' => $this->group('Digitalisasi', 'bi-upc-scan', [
                $this->link('Smart Folder Scanner', 'bi-folder-symlink', 'bpkb.smart-extractor.index', $scanner),
                $this->link('Verifikasi OCR BPKB', 'bi-file-earmark-check', 'bpkb.index', $review, ['ocr_status' => 'pending']),
            ]),
        ];
        if ($superadmin) {
            $groups['settings'] = $this->group('Pengaturan', 'bi-sliders', [
                $this->link('Master Kategori & Form', 'bi-ui-checks', 'dynamic.types.index', $request->routeIs('elabel.dynamic.types.*')),
            ]);
        }

        return $groups;
    }

    private function link(string $label, string $icon, string $route, bool $active, array $query = []): array
    {
        $url = route('elabel.'.$route, $query);

        return compact('label', 'icon', 'url', 'active');
    }

    private function group(string $title, string $icon, array $links): array
    {
        $active = in_array(true, array_column($links, 'active'), true);

        return compact('title', 'icon', 'links', 'active');
    }
}
