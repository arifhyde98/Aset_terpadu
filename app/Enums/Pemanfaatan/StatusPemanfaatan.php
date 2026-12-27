<?php

namespace App\Enums\Pemanfaatan;

/**
 * Status siklus hidup perjanjian/usulan Pemanfaatan BMD.
 */
enum StatusPemanfaatan: string
{
    case DRAFT = 'draft';
    case DIUSULKAN = 'diusulkan';
    case VERIFIKASI = 'verifikasi';
    case PENILAIAN = 'penilaian';
    case DISETUJUI = 'disetujui';
    case AKTIF = 'aktif';
    case BERAKHIR = 'berakhir';
    case DIPERPANJANG = 'diperpanjang';
    case DIBATALKAN = 'dibatalkan';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Draf',
            self::DIUSULKAN => 'Diusulkan',
            self::VERIFIKASI => 'Penelitian / Verifikasi',
            self::PENILAIAN => 'Proses Penilaian (KJPP)',
            self::DISETUJUI => 'Disetujui (SK Terbit)',
            self::AKTIF => 'Aktif Berjalan',
            self::BERAKHIR => 'Berakhir / Dikembalikan',
            self::DIPERPANJANG => 'Diperpanjang',
            self::DIBATALKAN => 'Dibatalkan / Ditolak',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::DRAFT => 'secondary',
            self::DIUSULKAN => 'info',
            self::VERIFIKASI => 'primary',
            self::PENILAIAN => 'warning',
            self::DISETUJUI => 'primary',
            self::AKTIF => 'success',
            self::BERAKHIR => 'dark',
            self::DIPERPANJANG => 'info',
            self::DIBATALKAN => 'danger',
        };
    }
}
