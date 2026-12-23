<?php

namespace App\Services\Elabel\Dynamic;

use InvalidArgumentException;
use RuntimeException;

/**
 * Generator & verifikator QR Code lokal standar ISO/IEC 18004 (Pure PHP, tanpa layanan eksternal).
 *
 * Mendukung QR Code Versi 1–10, Mode Byte (UTF-8 / ASCII), Error Correction Level M (~15%),
 * Reed-Solomon GF(256) polinomial 0x11D, evaluasi 8 mask penalti ISO, dan keluaran SVG
 * monokrom hemat tinta dengan quiet zone 4 modul.
 *
 * Dirancang untuk pengkodean identitas box (barcode_code) Arsip Bidang yang kompatibel
 * dengan pemindaian QR kamera/scanner pada Stock Opname (A6.3).
 */
class ArchiveQrCodeService
{
    /**
     * Spesifikasi ECC Level M untuk Versi 1–10:
     * [version => [totalCodewords, ecCodewordsPerBlock, [group1Blocks, group1DataCw], [group2Blocks, group2DataCw]]]
     *
     * @var array<int, array{0: int, 1: int, 2: array{0: int, 1: int}, 3: array{0: int, 1: int}}>
     */
    private const VERSION_SPECS_M = [
        1 => [26, 10, [1, 16], [0, 0]],
        2 => [44, 16, [1, 28], [0, 0]],
        3 => [70, 26, [1, 44], [0, 0]],
        4 => [100, 18, [2, 32], [0, 0]],
        5 => [134, 24, [2, 43], [0, 0]],
        6 => [172, 16, [4, 27], [0, 0]],
        7 => [196, 18, [4, 31], [0, 0]],
        8 => [242, 22, [2, 38], [2, 39]],
        9 => [292, 22, [3, 36], [2, 37]],
        10 => [346, 26, [4, 43], [1, 44]],
    ];

    /**
     * Koordinat pusat alignment pattern untuk Versi 1–10.
     *
     * @var array<int, array<int, int>>
     */
    private const ALIGNMENT_CENTERS = [
        1 => [],
        2 => [6, 18],
        3 => [6, 22],
        4 => [6, 26],
        5 => [6, 30],
        6 => [6, 34],
        7 => [6, 22, 38],
        8 => [6, 24, 42],
        9 => [6, 26, 46],
        10 => [6, 28, 50],
    ];

    /**
     * Format info 15-bit (BCH(15,5) XOR 0x5412) untuk ECC Level M (indicator 00) dan mask 0–7.
     *
     * @var array<int, int>
     */
    private const FORMAT_INFO_M = [
        0 => 0x5412,
        1 => 0x5125,
        2 => 0x5E7C,
        3 => 0x5B4B,
        4 => 0x45F9,
        5 => 0x40CE,
        6 => 0x4F97,
        7 => 0x4AA0,
    ];

    /**
     * Version info 18-bit (BCH(18,6)) untuk Versi 7–10.
     *
     * @var array<int, int>
     */
    private const VERSION_INFO = [
        7 => 0x07C94,
        8 => 0x085BC,
        9 => 0x09A99,
        10 => 0x0A4D3,
    ];

    /** @var array<int, int>|null */
    private static ?array $gfExp = null;

    /** @var array<int, int>|null */
    private static ?array $gfLog = null;

    /**
     * Kembalikan pesan galat validasi payload QR (berbasis panjang byte UTF-8 <= 128
     * dan bebas karakter kontrol), atau null jika sah. String "0" dianggap sah.
     */
    public function validatePayloadError(?string $payload): ?string
    {
        if ($payload === null) {
            return 'Kode identifikasi box untuk QR tidak boleh kosong.';
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $payload) === 1) {
            return 'Kode identifikasi box tidak boleh mengandung karakter kontrol.';
        }

        $clean = trim($payload);
        if ($clean === '') {
            return 'Kode identifikasi box untuk QR tidak boleh kosong.';
        }

        if (strlen($clean) > 128) {
            return 'Kode identifikasi box melebihi batas maksimal 128 byte untuk QR Code.';
        }

        return null;
    }

    /**
     * Validasi dan normalisasi payload identitas box sebelum dikodekan ke QR.
     */
    public function validatePayload(string $payload): string
    {
        $error = $this->validatePayloadError($payload);
        if ($error !== null) {
            throw new InvalidArgumentException($error);
        }

        return trim($payload);
    }

    /**
     * Hasilkan SVG QR Code inline lokal (monokrom, hemat tinta, quiet zone 4 modul).
     */
    public function toSvg(string $payload, int $sizePx = 148): string
    {
        $clean = $this->validatePayload($payload);
        $matrix = $this->encodeMatrix($clean);
        $n = count($matrix);
        $quiet = 4;
        $viewSize = $n + ($quiet * 2);

        $pathParts = [];
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                if ($matrix[$y][$x] === 1) {
                    $px = $x + $quiet;
                    $py = $y + $quiet;
                    $pathParts[] = "M{$px},{$py}h1v1h-1z";
                }
            }
        }

        $d = implode('', $pathParts);
        $ariaLabel = htmlspecialchars("QR Code {$clean}", ENT_QUOTES, 'UTF-8');

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" width="%d" height="%d" role="img" aria-label="%s" shape-rendering="crispEdges"><rect width="%d" height="%d" fill="#ffffff"/><path d="%s" fill="#000000"/></svg>',
            $viewSize,
            $viewSize,
            $sizePx,
            $sizePx,
            $ariaLabel,
            $viewSize,
            $viewSize,
            $d
        );
    }

    /**
     * Hasilkan matriks modul QR (0 = terang, 1 = gelap) berdimensi NxN sesuai ISO/IEC 18004.
     *
     * @return array<int, array<int, int>>
     */
    public function encodeMatrix(string $payload): array
    {
        $clean = $this->validatePayload($payload);
        $bytes = array_values(unpack('C*', $clean) ?: []);
        $byteLen = count($bytes);

        $version = $this->selectVersion($byteLen);
        $spec = self::VERSION_SPECS_M[$version];
        $totalDataCw = ($spec[2][0] * $spec[2][1]) + ($spec[3][0] * $spec[3][1]);

        $dataCodewords = $this->buildDataCodewords($bytes, $version, $totalDataCw);
        $allCodewords = $this->interleaveBlocks($dataCodewords, $spec);

        $size = 17 + (4 * $version);
        $base = array_fill(0, $size, array_fill(0, $size, 0));
        $isFunction = array_fill(0, $size, array_fill(0, $size, false));

        $this->placeFunctionPatterns($base, $isFunction, $version);
        $this->placeDataBits($base, $isFunction, $allCodewords);

        $bestMask = 0;
        $bestScore = PHP_INT_MAX;
        $bestMatrix = $base;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = $this->applyMask($base, $isFunction, $mask);
            $this->placeFormatInfo($candidate, $mask);
            if ($version >= 7) {
                $this->placeVersionInfo($candidate, $version);
            }
            $score = $this->evaluatePenalty($candidate);
            if ($score < $bestScore) {
                $bestScore = $score;
                $bestMask = $mask;
                $bestMatrix = $candidate;
            }
        }

        // Pastikan format info final sesuai mask terbaik
        $this->placeFormatInfo($bestMatrix, $bestMask);

        return $bestMatrix;
    }

    /**
     * Dekode ulang SVG QR Code yang dihasilkan oleh layanan ini untuk memverifikasi
     * keterbacaan standar ISO/IEC 18004, sindrom Reed-Solomon (= 0), dan keutuhan payload.
     */
    public function decodeSvg(string $svg): string
    {
        if (! preg_match('/viewBox="0 0 (\d+) (\d+)"/', $svg, $vb)) {
            throw new RuntimeException('SVG QR tidak memiliki atribut viewBox yang valid.');
        }

        $viewSize = (int) $vb[1];
        $quiet = 4;
        $n = $viewSize - ($quiet * 2);
        if ($n < 21 || (($n - 17) % 4) !== 0) {
            throw new RuntimeException("Dimensi modul QR tidak valid: {$n}.");
        }

        $matrix = array_fill(0, $n, array_fill(0, $n, 0));
        if (preg_match('/<path d="([^"]+)"/', $svg, $pm)) {
            preg_match_all('/M(\d+),(\d+)h1v1h-1z/', $pm[1], $mods, PREG_SET_ORDER);
            foreach ($mods as $m) {
                $x = (int) $m[1] - $quiet;
                $y = (int) $m[2] - $quiet;
                if ($x >= 0 && $x < $n && $y >= 0 && $y < $n) {
                    $matrix[$y][$x] = 1;
                }
            }
        }

        return $this->decodeMatrix($matrix);
    }

    /**
     * Dekode matriks QR Code NxN: validasi finder/timing/format info, unmasking,
     * verifikasi sindrom Reed-Solomon (= 0), dan pembacaan Byte mode.
     *
     * @param  array<int, array<int, int>>  $matrix
     */
    public function decodeMatrix(array $matrix): string
    {
        $n = count($matrix);
        $version = intdiv($n - 17, 4);
        if (! isset(self::VERSION_SPECS_M[$version])) {
            throw new RuntimeException("Versi QR tidak didukung: {$version}.");
        }

        // Verifikasi 3 finder pattern (sudut kiri-atas, kanan-atas, kiri-bawah)
        foreach ([[0, 0], [$n - 7, 0], [0, $n - 7]] as [$fx, $fy]) {
            if ($matrix[$fy + 3][$fx + 3] !== 1 || $matrix[$fy + 1][$fx + 1] !== 0 || $matrix[$fy][$fx] !== 1) {
                throw new RuntimeException('Finder pattern QR tidak valid.');
            }
        }

        // Baca format info 15-bit dari top-left
        $fmtBits = 0;
        $coords = [
            [0, 8], [1, 8], [2, 8], [3, 8], [4, 8], [5, 8], [7, 8], [8, 8],
            [8, 7], [8, 5], [8, 4], [8, 3], [8, 2], [8, 1], [8, 0],
        ];
        foreach ($coords as [$x, $y]) {
            $fmtBits = ($fmtBits << 1) | ($matrix[$y][$x] & 1);
        }

        $mask = array_search($fmtBits, self::FORMAT_INFO_M, true);
        if ($mask === false) {
            throw new RuntimeException(sprintf('Format info QR tidak valid: 0x%04X.', $fmtBits));
        }

        // Bangun peta function pattern untuk membaca hanya modul data
        $dummy = array_fill(0, $n, array_fill(0, $n, 0));
        $isFunction = array_fill(0, $n, array_fill(0, $n, false));
        $this->placeFunctionPatterns($dummy, $isFunction, $version);

        $unmasked = $this->applyMask($matrix, $isFunction, (int) $mask);

        // Ekstrak bit data sesuai zigzag ISO/IEC 18004
        $bits = [];
        $upward = true;
        for ($col = $n - 1; $col >= 1; $col -= 2) {
            if ($col === 6) {
                $col--;
            }
            for ($i = 0; $i < $n; $i++) {
                $row = $upward ? ($n - 1 - $i) : $i;
                for ($dx = 0; $dx < 2; $dx++) {
                    $c = $col - $dx;
                    if (! $isFunction[$row][$c]) {
                        $bits[] = $unmasked[$row][$c] & 1;
                    }
                }
            }
            $upward = ! $upward;
        }

        $spec = self::VERSION_SPECS_M[$version];
        $totalCw = $spec[0];
        $codewords = [];
        for ($i = 0; $i < $totalCw; $i++) {
            $val = 0;
            for ($b = 0; $b < 8; $b++) {
                $val = ($val << 1) | ($bits[($i * 8) + $b] ?? 0);
            }
            $codewords[] = $val;
        }

        // De-interleave & verifikasi Reed-Solomon syndrome == 0 untuk setiap blok
        $ecPerBlock = $spec[1];
        $g1Blocks = $spec[2][0];
        $g1Data = $spec[2][1];
        $g2Blocks = $spec[3][0];
        $g2Data = $spec[3][1];
        $totalBlocks = $g1Blocks + $g2Blocks;

        $blocksData = array_fill(0, $totalBlocks, []);
        $blocksEc = array_fill(0, $totalBlocks, []);
        $maxDataLen = max($g1Data, $g2Data);

        $pos = 0;
        for ($i = 0; $i < $maxDataLen; $i++) {
            for ($b = 0; $b < $totalBlocks; $b++) {
                $limit = $b < $g1Blocks ? $g1Data : $g2Data;
                if ($i < $limit) {
                    $blocksData[$b][] = $codewords[$pos++];
                }
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            for ($b = 0; $b < $totalBlocks; $b++) {
                $blocksEc[$b][] = $codewords[$pos++];
            }
        }

        $dataCw = [];
        for ($b = 0; $b < $totalBlocks; $b++) {
            $expectedEc = $this->reedSolomonCompute($blocksData[$b], $ecPerBlock);
            if ($expectedEc !== $blocksEc[$b]) {
                throw new RuntimeException("Verifikasi Reed-Solomon gagal pada blok {$b}.");
            }
            array_push($dataCw, ...$blocksData[$b]);
        }

        // Baca bit stream: 4-bit mode (0100 = Byte), 8-bit length (V1–9) atau 16-bit (V10)
        $bitStr = '';
        foreach ($dataCw as $cw) {
            $bitStr .= str_pad(decbin($cw), 8, '0', STR_PAD_LEFT);
        }

        $mode = bindec(substr($bitStr, 0, 4));
        if ($mode !== 0b0100) {
            throw new RuntimeException("Mode QR bukan Byte mode (ditemukan: {$mode}).");
        }

        $lenBits = $version >= 10 ? 16 : 8;
        $charCount = bindec(substr($bitStr, 4, $lenBits));
        $offset = 4 + $lenBits;

        $out = '';
        for ($i = 0; $i < $charCount; $i++) {
            $out .= chr(bindec(substr($bitStr, $offset + ($i * 8), 8)));
        }

        return $out;
    }

    private function selectVersion(int $byteLen): int
    {
        foreach (self::VERSION_SPECS_M as $version => $spec) {
            $totalDataCw = ($spec[2][0] * $spec[2][1]) + ($spec[3][0] * $spec[3][1]);
            $headerBits = 4 + ($version >= 10 ? 16 : 8);
            $capacityBytes = intdiv(($totalDataCw * 8) - $headerBits, 8);
            if ($byteLen <= $capacityBytes) {
                return $version;
            }
        }

        throw new InvalidArgumentException('Data QR melebihi kapasitas versi 10.');
    }

    /**
     * @param  array<int, int>  $bytes
     * @return array<int, int>
     */
    private function buildDataCodewords(array $bytes, int $version, int $totalDataCw): array
    {
        $bits = '0100'; // Byte mode
        $lenBits = $version >= 10 ? 16 : 8;
        $bits .= str_pad(decbin(count($bytes)), $lenBits, '0', STR_PAD_LEFT);

        foreach ($bytes as $b) {
            $bits .= str_pad(decbin($b), 8, '0', STR_PAD_LEFT);
        }

        $maxBits = $totalDataCw * 8;
        $terminatorLen = min(4, $maxBits - strlen($bits));
        $bits .= str_repeat('0', $terminatorLen);

        $rem = strlen($bits) % 8;
        if ($rem !== 0) {
            $bits .= str_repeat('0', 8 - $rem);
        }

        $codewords = [];
        for ($i = 0, $len = strlen($bits); $i < $len; $i += 8) {
            $codewords[] = bindec(substr($bits, $i, 8));
        }

        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($codewords) < $totalDataCw) {
            $codewords[] = $padBytes[$padIdx % 2];
            $padIdx++;
        }

        return $codewords;
    }

    /**
     * @param  array<int, int>  $dataCw
     * @param  array{0: int, 1: int, 2: array{0: int, 1: int}, 3: array{0: int, 1: int}}  $spec
     * @return array<int, int>
     */
    private function interleaveBlocks(array $dataCw, array $spec): array
    {
        $ecPerBlock = $spec[1];
        $blocksData = [];
        $blocksEc = [];
        $offset = 0;

        foreach ([$spec[2], $spec[3]] as [$numBlocks, $blockDataLen]) {
            for ($b = 0; $b < $numBlocks; $b++) {
                $slice = array_slice($dataCw, $offset, $blockDataLen);
                $offset += $blockDataLen;
                $blocksData[] = $slice;
                $blocksEc[] = $this->reedSolomonCompute($slice, $ecPerBlock);
            }
        }

        $result = [];
        $maxDataLen = max(array_map('count', $blocksData));
        for ($i = 0; $i < $maxDataLen; $i++) {
            foreach ($blocksData as $blk) {
                if (isset($blk[$i])) {
                    $result[] = $blk[$i];
                }
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            foreach ($blocksEc as $ec) {
                $result[] = $ec[$i];
            }
        }

        return $result;
    }

    /**
     * @param  array<int, array<int, int>>  $matrix
     * @param  array<int, array<int, bool>>  $isFunction
     */
    private function placeFunctionPatterns(array &$matrix, array &$isFunction, int $version): void
    {
        $n = count($matrix);

        // Finder patterns + 1-modul separator
        foreach ([[0, 0], [$n - 7, 0], [0, $n - 7]] as [$fx, $fy]) {
            for ($dy = -1; $dy <= 7; $dy++) {
                for ($dx = -1; $dx <= 7; $dx++) {
                    $x = $fx + $dx;
                    $y = $fy + $dy;
                    if ($x < 0 || $x >= $n || $y < 0 || $y >= $n) {
                        continue;
                    }
                    $inOuter = $dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6;
                    $isDark = $inOuter && (
                        $dx === 0 || $dx === 6 || $dy === 0 || $dy === 6
                        || ($dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4)
                    );
                    $matrix[$y][$x] = $isDark ? 1 : 0;
                    $isFunction[$y][$x] = true;
                }
            }
        }

        // Alignment patterns
        $centers = self::ALIGNMENT_CENTERS[$version];
        $cLen = count($centers);
        for ($i = 0; $i < $cLen; $i++) {
            for ($j = 0; $j < $cLen; $j++) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $cLen - 1) || ($i === $cLen - 1 && $j === 0)) {
                    continue;
                }
                $cx = $centers[$i];
                $cy = $centers[$j];
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $dist = max(abs($dx), abs($dy));
                        $matrix[$cy + $dy][$cx + $dx] = ($dist === 2 || $dist === 0) ? 1 : 0;
                        $isFunction[$cy + $dy][$cx + $dx] = true;
                    }
                }
            }
        }

        // Timing patterns
        for ($i = 8; $i < $n - 8; $i++) {
            $bit = ($i % 2 === 0) ? 1 : 0;
            $matrix[6][$i] = $bit;
            $isFunction[6][$i] = true;
            $matrix[$i][6] = $bit;
            $isFunction[$i][6] = true;
        }

        // Dark module
        $matrix[(4 * $version) + 9][8] = 1;
        $isFunction[(4 * $version) + 9][8] = true;

        // Reserve format info areas
        for ($i = 0; $i <= 8; $i++) {
            if ($i !== 6) {
                $isFunction[8][$i] = true;
                $isFunction[$i][8] = true;
            }
        }
        for ($i = $n - 8; $i < $n; $i++) {
            $isFunction[8][$i] = true;
            $isFunction[$i][8] = true;
        }

        // Reserve version info areas (V7+)
        if ($version >= 7) {
            for ($i = 0; $i < 6; $i++) {
                for ($j = 0; $j < 3; $j++) {
                    $isFunction[$i][$n - 11 + $j] = true;
                    $isFunction[$n - 11 + $j][$i] = true;
                }
            }
        }
    }

    /**
     * @param  array<int, array<int, int>>  $matrix
     * @param  array<int, array<int, bool>>  $isFunction
     * @param  array<int, int>  $codewords
     */
    private function placeDataBits(array &$matrix, array $isFunction, array $codewords): void
    {
        $n = count($matrix);
        $totalBits = count($codewords) * 8;
        $bitIdx = 0;
        $upward = true;

        for ($col = $n - 1; $col >= 1; $col -= 2) {
            if ($col === 6) {
                $col--;
            }
            for ($i = 0; $i < $n; $i++) {
                $row = $upward ? ($n - 1 - $i) : $i;
                for ($dx = 0; $dx < 2; $dx++) {
                    $c = $col - $dx;
                    if (! $isFunction[$row][$c]) {
                        $bit = 0;
                        if ($bitIdx < $totalBits) {
                            $cw = $codewords[intdiv($bitIdx, 8)];
                            $bit = ($cw >> (7 - ($bitIdx % 8))) & 1;
                        }
                        $matrix[$row][$c] = $bit;
                        $bitIdx++;
                    }
                }
            }
            $upward = ! $upward;
        }
    }

    /**
     * @param  array<int, array<int, int>>  $matrix
     * @param  array<int, array<int, bool>>  $isFunction
     * @return array<int, array<int, int>>
     */
    private function applyMask(array $matrix, array $isFunction, int $mask): array
    {
        $n = count($matrix);
        $out = $matrix;

        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if ($isFunction[$r][$c]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => (($r + $c) % 2) === 0,
                    1 => ($r % 2) === 0,
                    2 => ($c % 3) === 0,
                    3 => (($r + $c) % 3) === 0,
                    4 => ((intdiv($r, 2) + intdiv($c, 3)) % 2) === 0,
                    5 => ((($r * $c) % 2) + (($r * $c) % 3)) === 0,
                    6 => ((((($r * $c) % 2) + (($r * $c) % 3)) % 2)) === 0,
                    7 => ((((($r + $c) % 2) + (($r * $c) % 3)) % 2)) === 0,
                    default => false,
                };
                if ($invert) {
                    $out[$r][$c] ^= 1;
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<int, array<int, int>>  $matrix
     */
    private function placeFormatInfo(array &$matrix, int $mask): void
    {
        $n = count($matrix);
        $bits = self::FORMAT_INFO_M[$mask];

        $topLeft = [
            [0, 8], [1, 8], [2, 8], [3, 8], [4, 8], [5, 8], [7, 8], [8, 8],
            [8, 7], [8, 5], [8, 4], [8, 3], [8, 2], [8, 1], [8, 0],
        ];
        $second = [
            [8, $n - 1], [8, $n - 2], [8, $n - 3], [8, $n - 4], [8, $n - 5], [8, $n - 6], [8, $n - 7],
            [$n - 8, 8], [$n - 7, 8], [$n - 6, 8], [$n - 5, 8], [$n - 4, 8], [$n - 3, 8], [$n - 2, 8], [$n - 1, 8],
        ];

        for ($i = 0; $i < 15; $i++) {
            $b = ($bits >> (14 - $i)) & 1;
            [$x1, $y1] = $topLeft[$i];
            $matrix[$y1][$x1] = $b;
            [$x2, $y2] = $second[$i];
            $matrix[$y2][$x2] = $b;
        }
    }

    /**
     * @param  array<int, array<int, int>>  $matrix
     */
    private function placeVersionInfo(array &$matrix, int $version): void
    {
        $n = count($matrix);
        $bits = self::VERSION_INFO[$version];

        for ($i = 0; $i < 18; $i++) {
            $b = ($bits >> $i) & 1;
            $row = intdiv($i, 3);
            $col = $n - 11 + ($i % 3);
            $matrix[$row][$col] = $b;
            $matrix[$col][$row] = $b;
        }
    }

    /**
     * @param  array<int, array<int, int>>  $matrix
     */
    private function evaluatePenalty(array $matrix): int
    {
        $n = count($matrix);
        $penalty = 0;

        // Rule 1: runs of 5+ same color in rows & columns
        for ($r = 0; $r < $n; $r++) {
            $runColor = $matrix[$r][0];
            $runLen = 1;
            for ($c = 1; $c < $n; $c++) {
                if ($matrix[$r][$c] === $runColor) {
                    $runLen++;
                } else {
                    if ($runLen >= 5) {
                        $penalty += 3 + ($runLen - 5);
                    }
                    $runColor = $matrix[$r][$c];
                    $runLen = 1;
                }
            }
            if ($runLen >= 5) {
                $penalty += 3 + ($runLen - 5);
            }
        }

        for ($c = 0; $c < $n; $c++) {
            $runColor = $matrix[0][$c];
            $runLen = 1;
            for ($r = 1; $r < $n; $r++) {
                if ($matrix[$r][$c] === $runColor) {
                    $runLen++;
                } else {
                    if ($runLen >= 5) {
                        $penalty += 3 + ($runLen - 5);
                    }
                    $runColor = $matrix[$r][$c];
                    $runLen = 1;
                }
            }
            if ($runLen >= 5) {
                $penalty += 3 + ($runLen - 5);
            }
        }

        // Rule 2: 2x2 blocks of same color
        for ($r = 0; $r < $n - 1; $r++) {
            for ($c = 0; $c < $n - 1; $c++) {
                $v = $matrix[$r][$c];
                if ($v === $matrix[$r][$c + 1] && $v === $matrix[$r + 1][$c] && $v === $matrix[$r + 1][$c + 1]) {
                    $penalty += 3;
                }
            }
        }

        // Rule 4: balance of dark modules
        $dark = 0;
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                $dark += $matrix[$r][$c];
            }
        }
        $total = $n * $n;
        $k = intdiv(abs(($dark * 20) - ($total * 10)), $total);
        $penalty += $k * 10;

        return $penalty;
    }

    /**
     * Hitung Reed-Solomon ECC codewords atas GF(256) (polinomial 0x11D).
     *
     * @param  array<int, int>  $data
     * @return array<int, int>
     */
    private function reedSolomonCompute(array $data, int $ecCount): array
    {
        self::initGaloisField();

        $gen = [1];
        for ($i = 0; $i < $ecCount; $i++) {
            $next = array_fill(0, count($gen) + 1, 0);
            $factor = self::$gfExp[$i];
            for ($j = 0, $gLen = count($gen); $j < $gLen; $j++) {
                $next[$j] ^= $gen[$j];
                $next[$j + 1] ^= self::gfMul($gen[$j], $factor);
            }
            $gen = $next;
        }

        $rem = array_fill(0, $ecCount, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($rem);
            $rem[] = 0;
            if ($factor !== 0) {
                for ($j = 0; $j < $ecCount; $j++) {
                    $rem[$j] ^= self::gfMul($gen[$j + 1], $factor);
                }
            }
        }

        return $rem;
    }

    private static function initGaloisField(): void
    {
        if (self::$gfExp !== null) {
            return;
        }
        self::$gfExp = array_fill(0, 512, 0);
        self::$gfLog = array_fill(0, 256, 0);
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            self::$gfExp[$i] = $x;
            self::$gfLog[$x] = $i;
            $x <<= 1;
            if (($x & 0x100) !== 0) {
                $x ^= 0x11D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            self::$gfExp[$i] = self::$gfExp[$i - 255];
        }
    }

    private static function gfMul(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }

        return self::$gfExp[self::$gfLog[$a] + self::$gfLog[$b]];
    }
}
