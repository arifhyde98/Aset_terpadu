<?php

namespace App\Imports;

use App\Http\Requests\Elabel\StoreElabelBpkbRequest;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\IOFactory;

class BpkbImport
{
    public const HEADERS = [
        'No', 'No. Polisi', 'No. BPKB', 'Nibar', 'No. Rangka', 'No. Mesin', 'Merek',
        'Tipe', 'Isi Silinder', 'Warna', 'Pengguna', 'Tahun', 'Jenis',
    ];

    private const FIELDS = [
        'plate_number', 'no_bpkb', 'nibar', 'no_rangka', 'no_mesin', 'merek',
        'tipe', 'isi_silinder', 'warna', 'pengguna', 'year', 'vehicle_type',
    ];

    public const MAX_ROWS = 1000;

    /** @return array<int, array<string, string>> Nomor baris asli dipakai untuk pesan kesalahan. */
    public function rows(UploadedFile $file, ?string $context): array
    {
        $format = match (strtolower($file->getClientOriginalExtension())) {
            'xlsx' => 'Xlsx',
            'xls' => 'Xls',
            'csv' => 'Csv',
            default => throw new DomainException('Gunakan berkas XLSX, XLS, atau CSV.'),
        };

        try {
            $reader = IOFactory::createReader($format);
            $path = $file->getPathname();
            if (!$reader->canRead($path)) {
                throw new DomainException('Isi berkas tidak sesuai dengan format yang dipilih.');
            }
            $sheets = $reader->listWorksheetInfo($path);
            if (count($sheets) !== 1 || $sheets[0]['totalColumns'] !== count(self::HEADERS)) {
                throw new DomainException('Gunakan satu lembar dengan 13 kolom sesuai template BPKB.');
            }
            if ($sheets[0]['totalRows'] > self::MAX_ROWS + 1) {
                throw new DomainException('Maksimal '.self::MAX_ROWS.' baris data per impor.');
            }
            $book = $reader->setReadDataOnly(true)->load($path);
            $sheet = $book->getSheet(0);
            // Jangan mengevaluasi rumus dari berkas unggahan.
            $values = $sheet->rangeToArray('A1:M'.$sheet->getHighestDataRow(), null, false, false);
        } catch (DomainException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new DomainException('Berkas tidak dapat dibaca. Gunakan template BPKB yang tersedia.', 0, $e);
        } finally {
            if (isset($book)) {
                $book->disconnectWorksheets();
            }
        }

        $rows = [];
        $rules = StoreElabelBpkbRequest::catalogRules();
        foreach ($values as $index => $cells) {
            $line = $index + 1;
            $cells = array_map(static fn ($value) => trim((string) $value), $cells);
            if ($index === 0) {
                if ($cells !== self::HEADERS) {
                    throw new DomainException('Nama atau urutan kolom berbeda dari template BPKB.');
                }
                continue;
            }
            if (implode('', $cells) === '') {
                continue;
            }
            $data = array_combine(self::FIELDS, array_slice($cells, 1));
            foreach ($data as $value) {
                if (str_starts_with($value, '=')) {
                    throw new DomainException("Baris $line mengandung rumus. Gunakan nilai biasa.");
                }
            }
            $data['vehicle_type'] = match (strtolower($data['vehicle_type'])) {
                'motor', 'r2' => 'R2',
                'mobil', 'r4' => 'R4',
                '' => $context ?? '',
                default => $data['vehicle_type'],
            };
            $validator = Validator::make($data, $rules);
            if ($validator->fails()) {
                throw new DomainException("Baris $line gagal. ".$validator->errors()->first());
            }
            $rows[$line] = $data;
        }
        if (!$rows) {
            throw new DomainException('Tidak ada data BPKB untuk diimpor.');
        }

        return $rows;
    }
}
