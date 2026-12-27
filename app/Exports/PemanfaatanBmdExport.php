<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class PemanfaatanBmdExport implements FromCollection, WithHeadings, WithMapping, ShouldAutoSize
{
    private int $rowNumber = 0;

    public function __construct(
        private readonly Collection $items
    ) {}

    public function collection(): Collection
    {
        return $this->items;
    }

    public function headings(): array
    {
        return [
            'No',
            'Kode Pemanfaatan',
            'OPD / Pengguna Barang',
            'Status Penguasaan',
            'Bentuk Pemanfaatan',
            'Mitra Pemanfaatan',
            'Peruntukan / Judul',
            'Objek Aset',
            'No. SK Persetujuan',
            'No. Perjanjian',
            'Tanggal Mulai',
            'Tanggal Selesai',
            'Jangka Waktu (Bulan)',
            'Nilai Sewa / Kontribusi (Rp)',
            'Realisasi Setoran RKUD (Rp)',
            'Status',
        ];
    }

    public function map($item): array
    {
        $this->rowNumber++;

        $objekNames = $item->objek->map(function ($o) {
            $kode = $o->kode_aset_snapshot ? "[{$o->kode_aset_snapshot}] " : '';
            return $kode . $o->nama_objek_snapshot;
        })->implode('; ');

        return [
            $this->rowNumber,
            $item->kode_pemanfaatan,
            $item->opd?->nama ?? '-',
            $item->status_penguasaan?->shortLabel() ?? '-',
            $item->bentuk_pemanfaatan?->label() ?? '-',
            $item->mitra?->nama_mitra ?? '-',
            $item->judul_peruntukan,
            $objekNames ?: '-',
            $item->nomor_sk_persetujuan ?? '-',
            $item->nomor_perjanjian ?? '-',
            $item->tanggal_mulai?->format('Y-m-d') ?? '-',
            $item->tanggal_selesai?->format('Y-m-d') ?? '-',
            $item->jangka_waktu_bulan,
            (float) $item->nilai_sewa_atau_kontribusi,
            (float) ($item->total_terbayar ?? 0),
            $item->status?->label() ?? '-',
        ];
    }
}
