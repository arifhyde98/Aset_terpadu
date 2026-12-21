<?php

namespace App\Services\Erandis;

use App\Models\Activity;
use App\Models\EbmdVehicle;
use App\Models\Elabel\ElabelBpkb;
use App\Models\Opd;
use App\Models\Vehicle;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Service untuk Rekonsiliasi Data Kendaraan Segitiga (3-Way):
 * e-BMD (KIB B) <-> Real Fisik (eRANDIS) <-> Berkas BPKB (e-Label)
 * 
 * Melakukan normalisasi karakter khusus & spasi, pencocokan berbasis No. Rangka, No. Mesin, No. Polisi,
 * dan memfasilitasi inisialisasi NIBAR terpadu.
 */
class Vehicle3WayReconciliationService
{
    /**
     * Membersihkan dan menormalisasi string kunci:
     * - Mengubah ke huruf besar (UPPERCASE)
     * - Menghilangkan seluruh spasi, tab, enter
     * - Menghilangkan tanda baca dan karakter khusus (*, -, ., /, #, _, dll.)
     * 
     * Contoh: "*MH1JF512-CK123456*" -> "MH1JF512CK123456"
     *         "KT 1234 AB"           -> "KT1234AB"
     *         "JF51E - 1234567"      -> "JF51E1234567"
     */
    public static function cleanKey(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        // Hapus karakter non-alfanumerik (hanya pertahankan A-Z dan 0-9)
        return preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($value)));
    }

    /**
     * Menjalankan analisis rekonsiliasi 3-arah.
     *
     * @param array $filters ['opd_id' => int|null, 'status' => string|null, 'search' => string|null]
     * @return array
     */
    public function analyze(array $filters = []): array
    {
        $opdId = !empty($filters['opd_id']) ? (int)$filters['opd_id'] : null;
        $statusFilter = $filters['status'] ?? 'all';
        $search = trim($filters['search'] ?? '');

        // 1. Ambil data e-BMD
        $ebmdQuery = EbmdVehicle::withoutGlobalScopes()->with('opdRelation');
        if ($opdId) {
            $ebmdQuery->where('opd_id', $opdId);
        }
        $ebmdItems = $ebmdQuery->get();

        // 2. Ambil data Real Fisik
        $vehicleQuery = Vehicle::withoutGlobalScopes()->with(['opdRelation', 'vehicleType']);
        if ($opdId) {
            $vehicleQuery->where('opd_id', $opdId);
        }
        $vehicleItems = $vehicleQuery->get();

        // 3. Ambil data BPKB (e-Label)
        $bpkbQuery = ElabelBpkb::active()->with(['box', 'opd']);
        if ($opdId) {
            $bpkbQuery->where('sipat_opd_id', $opdId);
        }
        $bpkbItems = $bpkbQuery->get();

        // 4. Bangun indeks pencarian cepat berbasis kunci normalisasi
        // Real Fisik Indexes
        $vehicleByRangka = [];
        $vehicleByMesin = [];
        $vehicleByNopol = [];
        $usedVehicleIds = [];

        foreach ($vehicleItems as $v) {
            $r = self::cleanKey($v->no_rangka);
            $m = self::cleanKey($v->no_mesin);
            $p = self::cleanKey($v->no_polisi);

            if ($r !== '') $vehicleByRangka[$r][] = $v;
            if ($m !== '') $vehicleByMesin[$m][] = $v;
            if ($p !== '') $vehicleByNopol[$p][] = $v;
        }

        // BPKB Indexes
        $bpkbByRangka = [];
        $bpkbByMesin = [];
        $bpkbByNopol = [];
        $usedBpkbIds = [];

        foreach ($bpkbItems as $b) {
            $r = self::cleanKey($b->no_rangka);
            $m = self::cleanKey($b->no_mesin);
            $p = self::cleanKey($b->plate_number);

            if ($r !== '') $bpkbByRangka[$r][] = $b;
            if ($m !== '') $bpkbByMesin[$m][] = $b;
            if ($p !== '') $bpkbByNopol[$p][] = $b;
        }

        $results = [];

        // Tahap 1: Iterasi seluruh data e-BMD sebagai jangkar aset utama
        foreach ($ebmdItems as $ebmd) {
            $eRangka = self::cleanKey($ebmd->no_rangka);
            $eMesin = self::cleanKey($ebmd->no_mesin);
            $eNopol = self::cleanKey($ebmd->no_polisi);

            $matchedVehicle = null;
            $matchedBpkb = null;

            // Cari match di Real Fisik
            $matchedVehicle = $this->findBestMatch($eRangka, $eMesin, $eNopol, $vehicleByRangka, $vehicleByMesin, $vehicleByNopol, $usedVehicleIds);
            if ($matchedVehicle) {
                $usedVehicleIds[$matchedVehicle->id] = true;
            }

            // Cari match di BPKB
            $matchedBpkb = $this->findBestMatch($eRangka, $eMesin, $eNopol, $bpkbByRangka, $bpkbByMesin, $bpkbByNopol, $usedBpkbIds);
            if ($matchedBpkb) {
                $usedBpkbIds[$matchedBpkb->id] = true;
            }

            $classification = $this->classifyMatch($ebmd, $matchedVehicle, $matchedBpkb);

            $results[] = [
                'id'              => 'ebmd_' . $ebmd->id,
                'ebmd'            => $ebmd,
                'vehicle'         => $matchedVehicle,
                'bpkb'            => $matchedBpkb,
                'suggested_nibar' => $this->determineSuggestedNibar($ebmd, $matchedVehicle, $matchedBpkb),
                'status'          => $classification['status'],
                'status_label'    => $classification['label'],
                'badge_class'     => $classification['badge_class'],
                'notes'           => $classification['notes'],
                'is_synced'       => $classification['is_synced'],
            ];
        }

        // Tahap 2: Sisir Real Fisik yang belum terhubung ke e-BMD
        foreach ($vehicleItems as $v) {
            if (isset($usedVehicleIds[$v->id])) {
                continue;
            }

            $vRangka = self::cleanKey($v->no_rangka);
            $vMesin = self::cleanKey($v->no_mesin);
            $vNopol = self::cleanKey($v->no_polisi);

            $matchedBpkb = $this->findBestMatch($vRangka, $vMesin, $vNopol, $bpkbByRangka, $bpkbByMesin, $bpkbByNopol, $usedBpkbIds);
            if ($matchedBpkb) {
                $usedBpkbIds[$matchedBpkb->id] = true;
            }

            $usedVehicleIds[$v->id] = true;

            $classification = $this->classifyMatch(null, $v, $matchedBpkb);

            $results[] = [
                'id'              => 'veh_' . $v->id,
                'ebmd'            => null,
                'vehicle'         => $v,
                'bpkb'            => $matchedBpkb,
                'suggested_nibar' => $this->determineSuggestedNibar(null, $v, $matchedBpkb),
                'status'          => $classification['status'],
                'status_label'    => $classification['label'],
                'badge_class'     => $classification['badge_class'],
                'notes'           => $classification['notes'],
                'is_synced'       => $classification['is_synced'],
            ];
        }

        // Tahap 3: Sisir BPKB yang belum terhubung ke e-BMD maupun Real Fisik
        foreach ($bpkbItems as $b) {
            if (isset($usedBpkbIds[$b->id])) {
                continue;
            }

            $classification = $this->classifyMatch(null, null, $b);

            $results[] = [
                'id'              => 'bpkb_' . $b->id,
                'ebmd'            => null,
                'vehicle'         => null,
                'bpkb'            => $b,
                'suggested_nibar' => $this->determineSuggestedNibar(null, null, $b),
                'status'          => $classification['status'],
                'status_label'    => $classification['label'],
                'badge_class'     => $classification['badge_class'],
                'notes'           => $classification['notes'],
                'is_synced'       => $classification['is_synced'],
            ];
        }

        // Filter berdasarkan teks pencarian (search)
        if ($search !== '') {
            $cleanSearch = self::cleanKey($search);
            $searchLower = strtolower($search);

            $results = array_filter($results, function ($item) use ($searchLower, $cleanSearch) {
                // Periksa e-BMD
                if ($item['ebmd']) {
                    if (str_contains(strtolower($item['ebmd']->no_polisi ?? ''), $searchLower) ||
                        str_contains(strtolower($item['ebmd']->merk ?? ''), $searchLower) ||
                        str_contains(strtolower($item['ebmd']->nomor_register ?? ''), $searchLower) ||
                        str_contains(self::cleanKey($item['ebmd']->no_rangka), $cleanSearch) ||
                        str_contains(self::cleanKey($item['ebmd']->no_mesin), $cleanSearch)) {
                        return true;
                    }
                }
                // Periksa Real Fisik
                if ($item['vehicle']) {
                    if (str_contains(strtolower($item['vehicle']->no_polisi ?? ''), $searchLower) ||
                        str_contains(strtolower($item['vehicle']->merk ?? ''), $searchLower) ||
                        str_contains(strtolower($item['vehicle']->nomor_register ?? ''), $searchLower) ||
                        str_contains(strtolower($item['vehicle']->pemegang ?? ''), $searchLower) ||
                        str_contains(self::cleanKey($item['vehicle']->no_rangka), $cleanSearch) ||
                        str_contains(self::cleanKey($item['vehicle']->no_mesin), $cleanSearch)) {
                        return true;
                    }
                }
                // Periksa BPKB
                if ($item['bpkb']) {
                    if (str_contains(strtolower($item['bpkb']->plate_number ?? ''), $searchLower) ||
                        str_contains(strtolower($item['bpkb']->no_bpkb ?? ''), $searchLower) ||
                        str_contains(strtolower($item['bpkb']->nibar ?? ''), $searchLower) ||
                        str_contains(self::cleanKey($item['bpkb']->no_rangka), $cleanSearch) ||
                        str_contains(self::cleanKey($item['bpkb']->no_mesin), $cleanSearch)) {
                        return true;
                    }
                }

                return false;
            });
        }

        // Filter status
        if ($statusFilter !== 'all') {
            $results = array_filter($results, function ($item) use ($statusFilter) {
                return $item['status'] === $statusFilter;
            });
        }

        // Hitung Ringkasan Statistik
        $stats = [
            'total_ebmd'         => $ebmdItems->count(),
            'total_vehicle'      => $vehicleItems->count(),
            'total_bpkb'         => $bpkbItems->count(),
            'count_triple_match' => 0,
            'count_dual_match'   => 0,
            'count_discrepancy'  => 0,
            'count_unmatched'    => 0,
            'count_nibar_synced' => 0,
            'count_need_sync'    => 0,
        ];

        foreach ($results as $r) {
            if ($r['status'] === 'triple_match') $stats['count_triple_match']++;
            elseif (str_starts_with($r['status'], 'dual_')) $stats['count_dual_match']++;
            elseif ($r['status'] === 'discrepancy') $stats['count_discrepancy']++;
            elseif ($r['status'] === 'unmatched') $stats['count_unmatched']++;

            if ($r['is_synced']) {
                $stats['count_nibar_synced']++;
            } else {
                $stats['count_need_sync']++;
            }
        }

        return [
            'stats'   => $stats,
            'results' => array_values($results),
        ];
    }

    /**
     * Mencari pasangan terbaik menggunakan triangulasi kunci normalisasi.
     */
    protected function findBestMatch(
        string $rangka,
        string $mesin,
        string $nopol,
        array $mapRangka,
        array $mapMesin,
        array $mapNopol,
        array $usedIds
    ): mixed {
        // Prioritas 1: No. Rangka DAN No. Mesin keduanya cocok persis (100% Core Hardware)
        if ($rangka !== '' && $mesin !== '' && isset($mapRangka[$rangka])) {
            foreach ($mapRangka[$rangka] as $candidate) {
                if (!isset($usedIds[$candidate->id])) {
                    $cMesin = self::cleanKey($candidate->no_mesin);
                    if ($cMesin === $mesin) {
                        return $candidate;
                    }
                }
            }
        }

        // Prioritas 2: No. Rangka cocok persis
        if ($rangka !== '' && isset($mapRangka[$rangka])) {
            foreach ($mapRangka[$rangka] as $candidate) {
                if (!isset($usedIds[$candidate->id])) {
                    return $candidate;
                }
            }
        }

        // Prioritas 3: No. Mesin cocok persis
        if ($mesin !== '' && isset($mapMesin[$mesin])) {
            foreach ($mapMesin[$mesin] as $candidate) {
                if (!isset($usedIds[$candidate->id])) {
                    return $candidate;
                }
            }
        }

        // Prioritas 4: No. Polisi cocok persis (jika rangka & mesin tidak ada)
        if ($nopol !== '' && isset($mapNopol[$nopol])) {
            foreach ($mapNopol[$nopol] as $candidate) {
                if (!isset($usedIds[$candidate->id])) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    /**
     * Menentukan klasifikasi status kecocokan 3-arah.
     */
    protected function classifyMatch(?EbmdVehicle $ebmd, ?Vehicle $veh, ?ElabelBpkb $bpkb): array
    {
        $hasEbmd = $ebmd !== null;
        $hasVeh = $veh !== null;
        $hasBpkb = $bpkb !== null;

        // Data NIBAR
        $ebmdNibar = trim((string)($ebmd?->nomor_register ?? ''));
        $vehNibar = trim((string)($veh?->nomor_register ?? ''));
        $bpkbNibar = trim((string)($bpkb?->nibar ?? ''));

        // Cek sinkronisasi NIBAR: semua entitas yang ada harus memiliki NIBAR yang sama dan tidak kosong
        $activeNibars = array_filter([$ebmdNibar, $vehNibar, $bpkbNibar]);
        $uniqueNibars = array_unique($activeNibars);
        $totalEntities = ($hasEbmd ? 1 : 0) + ($hasVeh ? 1 : 0) + ($hasBpkb ? 1 : 0);

        $isSynced = count($activeNibars) === $totalEntities && count($uniqueNibars) === 1 && !empty($uniqueNibars[0]);

        // Skenario 1: Lengkap 3 Entitas (e-BMD, Real Fisik, BPKB)
        if ($hasEbmd && $hasVeh && $hasBpkb) {
            $eRangka = self::cleanKey($ebmd->no_rangka);
            $vRangka = self::cleanKey($veh->no_rangka);
            $bRangka = self::cleanKey($bpkb->no_rangka);

            $eMesin = self::cleanKey($ebmd->no_mesin);
            $vMesin = self::cleanKey($veh->no_mesin);
            $bMesin = self::cleanKey($bpkb->no_mesin);

            $eNopol = self::cleanKey($ebmd->no_polisi);
            $vNopol = self::cleanKey($veh->no_polisi);
            $bNopol = self::cleanKey($bpkb->plate_number);

            $isRangkaMatch = ($eRangka !== '' && $eRangka === $vRangka && $vRangka === $bRangka);
            $isMesinMatch = ($eMesin !== '' && $eMesin === $vMesin && $vMesin === $bMesin);
            $isNopolMatch = ($eNopol !== '' && $eNopol === $vNopol && $vNopol === $bNopol);

            if (($isRangkaMatch && $isMesinMatch) || ($isRangkaMatch && $isNopolMatch) || ($isMesinMatch && $isNopolMatch)) {
                if (!$isNopolMatch) {
                    return [
                        'status'      => 'discrepancy',
                        'label'       => 'Cocok Rangka/Mesin (Beda Nopol)',
                        'badge_class' => 'bg-warning text-dark',
                        'notes'       => 'Hardware mesin & rangka cocok, namun nomor polisi ada perbedaan (kemungkinan mutasi nopol).',
                        'is_synced'   => $isSynced,
                    ];
                }

                return [
                    'status'      => 'triple_match',
                    'label'       => 'Match Sempurna (100%)',
                    'badge_class' => 'bg-success',
                    'notes'       => 'e-BMD, Real Fisik, dan Dokumen BPKB terverifikasi 100% identik.',
                    'is_synced'   => $isSynced,
                ];
            }

            return [
                'status'      => 'discrepancy',
                'label'       => 'Selisih Karakter / Review',
                'badge_class' => 'bg-info text-dark',
                'notes'       => 'Ditemukan kemiripan data tetapi terdapat ketidakcocokan minor pada no rangka/mesin.',
                'is_synced'   => $isSynced,
            ];
        }

        // Skenario 2: e-BMD + Real Fisik (BPKB belum ada)
        if ($hasEbmd && $hasVeh && !$hasBpkb) {
            return [
                'status'      => 'dual_ebmd_veh',
                'label'       => 'e-BMD & Fisik Cocok (Belum Ada BPKB)',
                'badge_class' => 'bg-primary',
                'notes'       => 'Unit fisik cocok dengan catatan e-BMD, namun berkas BPKB belum diunggah/di-scan.',
                'is_synced'   => $isSynced,
            ];
        }

        // Skenario 3: Real Fisik + BPKB (Belum tercatat di e-BMD)
        if (!$hasEbmd && $hasVeh && $hasBpkb) {
            return [
                'status'      => 'dual_veh_bpkb',
                'label'       => 'Fisik & BPKB Cocok (Belum Link e-BMD)',
                'badge_class' => 'bg-secondary',
                'notes'       => 'Unit fisik dan BPKB ada, tetapi belum terhubung ke daftar master e-BMD.',
                'is_synced'   => $isSynced,
            ];
        }

        // Skenario 4: e-BMD + BPKB (Fisik belum ada di eRANDIS)
        if ($hasEbmd && !$hasVeh && $hasBpkb) {
            return [
                'status'      => 'dual_ebmd_bpkb',
                'label'       => 'e-BMD & BPKB Cocok (Fisik Belum Terdata)',
                'badge_class' => 'bg-dark',
                'notes'       => 'Catatan e-BMD dan arsip BPKB ada, tetapi data operasional fisik belum diinput di eRANDIS.',
                'is_synced'   => $isSynced,
            ];
        }

        // Skenario 5: Yatim Piatu (Hanya 1 entitas saja)
        return [
            'status'      => 'unmatched',
            'label'       => 'Data Tunggal / Belum Berpasangan',
            'badge_class' => 'bg-light text-muted border',
            'notes'       => 'Aset hanya tercatat pada satu sumber, tidak ditemukan pasangan di sumber lain.',
            'is_synced'   => false,
        ];
    }

    /**
     * Menentukan usulan NIBAR terbaik berdasarkan data yang tersedia.
     */
    protected function determineSuggestedNibar(?EbmdVehicle $ebmd, ?Vehicle $veh, ?ElabelBpkb $bpkb): string
    {
        // 1. Prioritas utama: Nomor Register resmi dari e-BMD
        if (!empty($ebmd?->nomor_register)) {
            return trim((string)$ebmd->nomor_register);
        }

        // 2. Prioritas kedua: NIBAR yang sudah ada di Real Fisik
        if (!empty($veh?->nomor_register)) {
            return trim((string)$veh->nomor_register);
        }

        // 3. Prioritas ketiga: NIBAR yang ada di BPKB
        if (!empty($bpkb?->nibar)) {
            return trim((string)$bpkb->nibar);
        }

        // 4. Fallback: Nopol bersih jika NIBAR belum dibuat sama sekali
        $nopol = self::cleanKey($ebmd?->no_polisi ?? $veh?->no_polisi ?? $bpkb?->plate_number);
        return $nopol !== '' ? 'NIBAR-' . $nopol : '';
    }

    /**
     * Mengeksekusi Inisialisasi NIBAR untuk satu pasangan data secara transaksional.
     *
     * @param array $payload ['ebmd_id', 'vehicle_id', 'bpkb_id', 'nibar']
     * @param int $userId
     * @return array
     */
    public function initializeNibar(array $payload, int $userId): array
    {
        $nibar = trim((string)($payload['nibar'] ?? ''));
        if (empty($nibar)) {
            throw new \InvalidArgumentException('Nilai NIBAR target tidak boleh kosong.');
        }

        $ebmdId = !empty($payload['ebmd_id']) ? (int)$payload['ebmd_id'] : null;
        $vehicleId = !empty($payload['vehicle_id']) ? (int)$payload['vehicle_id'] : null;
        $bpkbId = !empty($payload['bpkb_id']) ? (int)$payload['bpkb_id'] : null;

        if (!$ebmdId && !$vehicleId && !$bpkbId) {
            throw new \InvalidArgumentException('Minimal harus memilih salah satu entitas (e-BMD, Real Fisik, atau BPKB).');
        }

        return DB::transaction(function () use ($ebmdId, $vehicleId, $bpkbId, $nibar, $userId) {
            $updatedLogs = [];

            // 1. Validasi keunikan nomor_register pada tabel vehicles (jika tabel punya unique index)
            if ($vehicleId) {
                $duplicateVehicle = Vehicle::withoutGlobalScopes()
                    ->where('nomor_register', $nibar)
                    ->where('id', '!=', $vehicleId)
                    ->first();

                if ($duplicateVehicle) {
                    throw new \RuntimeException("NIBAR [{$nibar}] telah digunakan oleh kendaraan fisik lain: Plat [{$duplicateVehicle->no_polisi}] (ID: #{$duplicateVehicle->id}).");
                }

                $veh = Vehicle::withoutGlobalScopes()->findOrFail($vehicleId);
                $oldNibar = $veh->nomor_register;
                $veh->nomor_register = $nibar;
                $veh->save();

                $updatedLogs[] = "Real Fisik (ID #{$veh->id}, Plat: {$veh->no_polisi}) [{$oldNibar} -> {$nibar}]";
            }

            // 2. Update e-BMD
            if ($ebmdId) {
                $ebmd = EbmdVehicle::withoutGlobalScopes()->findOrFail($ebmdId);
                $oldNibar = $ebmd->nomor_register;
                $ebmd->nomor_register = $nibar;
                $ebmd->is_synced = true;
                $ebmd->save();

                $updatedLogs[] = "e-BMD (ID #{$ebmd->id}, Plat: {$ebmd->no_polisi}) [{$oldNibar} -> {$nibar}]";
            }

            // 3. Update BPKB (e-Label)
            if ($bpkbId) {
                $bpkb = ElabelBpkb::active()->lockForUpdate()->findOrFail($bpkbId);
                $oldNibar = $bpkb->nibar;
                $bpkb->nibar = $nibar;
                $bpkb->save();

                $updatedLogs[] = "BPKB (ID #{$bpkb->id}, No: {$bpkb->no_bpkb}) [{$oldNibar} -> {$nibar}]";
            }

            // 4. Catat Audit Log Activity
            Activity::create([
                'user_id'     => $userId,
                'action'      => 'RECON_VEHICLE_NIBAR_INITIALIZED',
                'description' => "Inisialisasi NIBAR [{$nibar}] berhasil: " . implode('; ', $updatedLogs),
            ]);

            return [
                'success' => true,
                'message' => "Inisialisasi NIBAR [{$nibar}] berhasil diterapkan.",
                'nibar'   => $nibar,
                'details' => $updatedLogs,
            ];
        });
    }

    /**
     * Mengeksekusi Inisialisasi NIBAR massal (Batch Sync) untuk data terpilih.
     *
     * @param array $items Array of ['ebmd_id', 'vehicle_id', 'bpkb_id', 'nibar']
     * @param int $userId
     * @return array
     */
    public function batchInitializeNibar(array $items, int $userId): array
    {
        $successCount = 0;
        $failedCount = 0;
        $errors = [];

        foreach ($items as $index => $item) {
            try {
                $this->initializeNibar($item, $userId);
                $successCount++;
            } catch (\Throwable $e) {
                $failedCount++;
                $nibar = $item['nibar'] ?? "Baris #" . ($index + 1);
                $errors[] = "NIBAR [{$nibar}]: " . $e->getMessage();
                Log::warning("Gagal batch initialize NIBAR kendaraan: " . $e->getMessage(), ['item' => $item]);
            }
        }

        return [
            'success_count' => $successCount,
            'failed_count'  => $failedCount,
            'errors'        => $errors,
        ];
    }
}
