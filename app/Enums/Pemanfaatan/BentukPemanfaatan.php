<?php

namespace App\Enums\Pemanfaatan;

/**
 * Bentuk-bentuk Pemanfaatan BMD sesuai Permendagri No. 19 Tahun 2016
 * jo. Permendagri No. 7 Tahun 2024 tentang Pedoman Pengelolaan BMD.
 */
enum BentukPemanfaatan: string
{
    case SEWA = 'sewa';
    case PINJAM_PAKAI = 'pinjam_pakai';
    case KSP = 'ksp';
    case BGS = 'bgs';
    case BSG = 'bsg';
    case KSPI = 'kspi';
    case KETUPI = 'ketupi';

    public function label(): string
    {
        return match ($this) {
            self::SEWA => 'Sewa BMD',
            self::PINJAM_PAKAI => 'Pinjam Pakai',
            self::KSP => 'Kerja Sama Pemanfaatan (KSP)',
            self::BGS => 'Bangun Guna Serah (BGS)',
            self::BSG => 'Bangun Serah Guna (BSG)',
            self::KSPI => 'Kerja Sama Penyediaan Infrastruktur (KSPI)',
            self::KETUPI => 'Kerja Sama Terbatas Pembiayaan Infrastruktur (KETUPI)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::SEWA => 'Sewa',
            self::PINJAM_PAKAI => 'Pinjam Pakai',
            self::KSP => 'KSP',
            self::BGS => 'BGS',
            self::BSG => 'BSG',
            self::KSPI => 'KSPI',
            self::KETUPI => 'KETUPI',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::SEWA => 'primary',
            self::PINJAM_PAKAI => 'info',
            self::KSP => 'success',
            self::BGS => 'warning',
            self::BSG => 'warning',
            self::KSPI => 'dark',
            self::KETUPI => 'secondary',
        };
    }

    /**
     * Batas maksimal jangka waktu standar (dalam tahun) per Permendagri.
     */
    public function maxTahunStandar(): int
    {
        return match ($this) {
            self::SEWA, self::PINJAM_PAKAI => 5,
            self::KSP, self::BGS, self::BSG => 30,
            self::KSPI, self::KETUPI => 50,
        };
    }

    /**
     * Batas maksimal jangka waktu maksimal (untuk infrastruktur / karakteristik khusus).
     */
    public function maxTahunAbsolut(): int
    {
        return match ($this) {
            self::PINJAM_PAKAI => 5,
            self::SEWA => 50, // Dapat > 5 tahun untuk kerja sama infrastruktur / karakteristik usaha khusus
            self::KSP => 50,
            self::BGS, self::BSG => 30,
            self::KSPI, self::KETUPI => 50,
        };
    }

    /**
     * Batas jumlah perpanjangan sesuai Permendagri 19/2016 jo. Permendagri 7/2024 Pasal 155.
     * Null = dapat diperpanjang dengan pertimbangan; 0 = tidak dapat diperpanjang (BGS/BSG).
     */
    public function maxPerpanjangan(): ?int
    {
        return match ($this) {
            self::BGS, self::BSG => 0,
            default => null,
        };
    }

    /**
     * Tenggat pengajuan perpanjangan (dalam bulan sebelum tanggal berakhir).
     * Pasal 155 Permendagri 7/2024: Pinjam Pakai paling lambat 2 bulan sebelum berakhir.
     */
    public function tenggatPerpanjanganBulan(): int
    {
        return match ($this) {
            self::PINJAM_PAKAI => 2,
            default => 0,
        };
    }

    /**
     * Apakah bentuk pemanfaatan ini menghasilkan penerimaan/imbalan ke RKUD.
     */
    public function hasImbalan(): bool
    {
        return $this !== self::PINJAM_PAKAI;
    }

    /**
     * Ringkasan aturan Permendagri untuk ditampilkan sebagai panduan di form.
     */
    public function aturanSingkat(): string
    {
        return match ($this) {
            self::SEWA => 'Imbalan uang tunai ke RKUD. Maks. 5 tahun (dapat >5 th untuk infrastruktur/karakteristik khusus) & dapat diperpanjang.',
            self::PINJAM_PAKAI => 'Antar Pemerintah Pusat/Daerah tanpa imbalan (Rp 0). Maks. 5 tahun & dapat diperpanjang dengan pertimbangan; permohonan paling lambat 2 bulan sebelum berakhir (Pasal 155 Permendagri 7/2024).',
            self::KSP => 'Kontribusi tetap + pembagian keuntungan ke RKUD. Maks. 30 tahun (50 th infrastruktur) & dapat diperpanjang.',
            self::BGS => 'Khusus tanah KIB A: mitra bangun, kelola, lalu serahkan ke Pemda. Maks. 30 tahun, hanya 1 kali (tidak dapat diperpanjang).',
            self::BSG => 'Khusus tanah KIB A: mitra bangun, serahkan ke Pemda, lalu kelola. Maks. 30 tahun, hanya 1 kali (tidak dapat diperpanjang).',
            self::KSPI => 'Penyediaan infrastruktur bersama badan usaha. Maks. 50 tahun & dapat diperpanjang.',
            self::KETUPI => 'Optimalisasi aset infrastruktur untuk pembiayaan infrastruktur lain (Permendagri 7/2024). Maks. 50 tahun & dapat diperpanjang.',
        };
    }
}
