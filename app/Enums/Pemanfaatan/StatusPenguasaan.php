<?php

namespace App\Enums\Pemanfaatan;

/**
 * Status penguasaan objek BMD sesuai Permendagri 19/2016 jo. 7/2024.
 */
enum StatusPenguasaan: string
{
    case PENGELOLA_BARANG = 'pengelola_barang';
    case PENGGUNA_BARANG = 'pengguna_barang';

    public function label(): string
    {
        return match ($this) {
            self::PENGELOLA_BARANG => 'Pada Pengelola Barang (Sekda / BPKAD)',
            self::PENGGUNA_BARANG => 'Pada Pengguna Barang (OPD)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::PENGELOLA_BARANG => 'Pengelola Barang',
            self::PENGGUNA_BARANG => 'Pengguna Barang',
        };
    }
}
