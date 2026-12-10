<?php
/**
 * QrCodeSvg — Saf PHP ISO/IEC 18004 QR Code (SVG) Üreteci
 * ─────────────────────────────────────────────────────────────
 * Harici kütüphane veya dış API gerektirmez; tamamen sunucu tarafında
 * vektörel SVG karekod üretir (Byte Modu, ECC Seviyesi M, Sürüm 1–6).
 * 106 byte'a kadar tüm metin ve URL'leri destekler.
 */

class QrCodeSvg
{
    /**
     * Sürüm 1–6 için ECC Level M tablosu (ISO/IEC 18004 Tablo 9):
     * [size, blocks, dataPerBlock, eccPerBlock, alignmentCenters]
     */
    private const VERSIONS_M = [
        1 => [21, 1, 16, 10, []],
        2 => [25, 1, 28, 16, [6, 18]],
        3 => [29, 1, 44, 26, [6, 22]],
        4 => [33, 2, 32, 18, [6, 26]],
        5 => [37, 2, 43, 24, [6, 30]],
        6 => [41, 4, 27, 16, [6, 34]],
    ];

    /** @var array<int, int> */
    private static array $gfExp = [];
    /** @var array<int, int> */
    private static array $gfLog = [];

    /**
     * Verilen metin/URL için inline SVG QR kodu üretir.
     */
    public static function render(string $text, int $pixelSize = 128, string $fg = '#0f172a', string $bg = '#ffffff'): string
    {
        $matrix = self::encodeMatrix($text);
        $size   = count($matrix);
        $quiet  = 4;
        $total  = $size + ($quiet * 2);

        $path = [];
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($matrix[$y][$x] === 1) {
                    $px = $x + $quiet;
                    $py = $y + $quiet;
                    $path[] = "M{$px},{$py}h1v1h-1z";
                }
            }
        }

        $d    = implode('', $path);
        $alt  = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        $fgEsc = htmlspecialchars($fg, ENT_QUOTES, 'UTF-8');
        $bgEsc = htmlspecialchars($bg, ENT_QUOTES, 'UTF-8');

        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $pixelSize . '" height="' . $pixelSize . '" '
             . 'viewBox="0 0 ' . $total . ' ' . $total . '" shape-rendering="crispEdges" role="img" aria-label="QR: ' . $alt . '">'
             . '<rect width="100%" height="100%" fill="' . $bgEsc . '"/>'
             . '<path d="' . $d . '" fill="' . $fgEsc . '"/>'
             . '</svg>';
    }

    /**
     * Verilen metin için 0/1 modül matrisini döndürür.
     *
     * @return array<int, array<int, int>>
     */
    public static function encodeMatrix(string $text): array
    {
        self::initGalois();

        $bytes   = array_values(unpack('C*', $text) ?: []);
        $byteLen = count($bytes);

        // Uygun en küçük sürümü seç (Byte modu: 4 bit mod + 8 bit uzunluk = 12 bit başlık)
        $version = null;
        foreach (self::VERSIONS_M as $v => [$sz, $blocks, $dataPerBlock]) {
            $totalDataBytes = $blocks * $dataPerBlock;
            if (($byteLen + 2) <= $totalDataBytes) {
                $version = $v;
                break;
            }
        }
        if ($version === null) {
            throw new InvalidArgumentException('QR metni desteklenen maksimum uzunluğu (106 byte) aşıyor.');
        }

        [$size, $numBlocks, $dataPerBlock, $eccPerBlock, $alignCenters] = self::VERSIONS_M[$version];
        $totalDataBytes = $numBlocks * $dataPerBlock;

        // 1. Veri bit dizisini oluştur (Mode=0100, Count=8-bit, Payload, Terminator, Pad)
        $bits = [];
        self::pushBits($bits, 0b0100, 4);
        self::pushBits($bits, $byteLen, 8);
        foreach ($bytes as $b) {
            self::pushBits($bits, $b, 8);
        }

        $maxDataBits = $totalDataBytes * 8;
        $termLen     = min(4, $maxDataBits - count($bits));
        self::pushBits($bits, 0, $termLen);

        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $dataCodewords = [];
        for ($i = 0, $n = count($bits); $i < $n; $i += 8) {
            $val = 0;
            for ($k = 0; $k < 8; $k++) {
                $val = ($val << 1) | $bits[$i + $k];
            }
            $dataCodewords[] = $val;
        }

        $padBytes = [0xEC, 0x11];
        $padIdx   = 0;
        while (count($dataCodewords) < $totalDataBytes) {
            $dataCodewords[] = $padBytes[$padIdx % 2];
            $padIdx++;
        }

        // 2. Bloklara böl ve Reed-Solomon ECC hesapla
        $dataBlocks = [];
        $eccBlocks  = [];
        $genPoly    = self::rsGeneratorPoly($eccPerBlock);

        for ($b = 0; $b < $numBlocks; $b++) {
            $slice        = array_slice($dataCodewords, $b * $dataPerBlock, $dataPerBlock);
            $dataBlocks[] = $slice;
            $eccBlocks[]  = self::rsRemainder($slice, $genPoly, $eccPerBlock);
        }

        // 3. Interleave (Veri + ECC)
        $finalBytes = [];
        for ($i = 0; $i < $dataPerBlock; $i++) {
            for ($b = 0; $b < $numBlocks; $b++) {
                $finalBytes[] = $dataBlocks[$b][$i];
            }
        }
        for ($i = 0; $i < $eccPerBlock; $i++) {
            for ($b = 0; $b < $numBlocks; $b++) {
                $finalBytes[] = $eccBlocks[$b][$i];
            }
        }

        $finalBits = [];
        foreach ($finalBytes as $fb) {
            self::pushBits($finalBits, $fb, 8);
        }
        // Sürüm 2–6 için 7 remainder sıfır biti
        if ($version >= 2) {
            self::pushBits($finalBits, 0, 7);
        }

        // 4. Matris ve fonksiyon desenlerini kur
        $base     = array_fill(0, $size, array_fill(0, $size, 0));
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        self::placeFinder($base, $reserved, 0, 0, $size);
        self::placeFinder($base, $reserved, $size - 7, 0, $size);
        self::placeFinder($base, $reserved, 0, $size - 7, $size);

        // Timing patterns
        for ($i = 8; $i < $size - 8; $i++) {
            $v = ($i % 2 === 0) ? 1 : 0;
            $base[6][$i]     = $v;
            $reserved[6][$i] = true;
            $base[$i][6]     = $v;
            $reserved[$i][6] = true;
        }

        // Alignment patterns
        if (!empty($alignCenters)) {
            foreach ($alignCenters as $cy) {
                foreach ($alignCenters as $cx) {
                    if ($reserved[$cy][$cx]) {
                        continue;
                    }
                    self::placeAlignment($base, $reserved, $cx, $cy);
                }
            }
        }

        // Dark module
        $base[4 * $version + 9][8]     = 1;
        $reserved[4 * $version + 9][8] = true;

        // Format info alanlarını rezerve et
        for ($i = 0; $i < 9; $i++) {
            if ($i !== 6) {
                $reserved[8][$i] = true;
                $reserved[$i][8] = true;
            }
        }
        for ($i = $size - 8; $i < $size; $i++) {
            $reserved[8][$i] = true;
        }
        for ($i = $size - 7; $i < $size; $i++) {
            $reserved[$i][8] = true;
        }

        // 5. Veri bitlerini zikzak yerleştir
        $bitIdx = 0;
        $bitTot = count($finalBits);
        $upward = true;
        for ($col = $size - 1; $col >= 1; $col -= 2) {
            if ($col === 6) {
                $col--;
            }
            for ($step = 0; $step < $size; $step++) {
                $row = $upward ? ($size - 1 - $step) : $step;
                for ($dx = 0; $dx <= 1; $dx++) {
                    $c = $col - $dx;
                    if (!$reserved[$row][$c]) {
                        $base[$row][$c] = ($bitIdx < $bitTot) ? $finalBits[$bitIdx++] : 0;
                    }
                }
            }
            $upward = !$upward;
        }

        // 6. En iyi maskeyi (0–7) seç
        $bestMatrix  = null;
        $bestPenalty = PHP_INT_MAX;

        for ($mask = 0; $mask < 8; $mask++) {
            $cand = $base;
            for ($r = 0; $r < $size; $r++) {
                for ($c = 0; $c < $size; $c++) {
                    if (!$reserved[$r][$c] && self::maskBit($mask, $r, $c)) {
                        $cand[$r][$c] ^= 1;
                    }
                }
            }
            self::applyFormatBits($cand, $mask, $size);
            $penalty = self::penaltyScore($cand, $size);
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestMatrix  = $cand;
            }
        }

        return $bestMatrix ?? $base;
    }

    private static function pushBits(array &$bits, int $val, int $len): void
    {
        for ($i = $len - 1; $i >= 0; $i--) {
            $bits[] = ($val >> $i) & 1;
        }
    }

    private static function initGalois(): void
    {
        if (!empty(self::$gfExp)) {
            return;
        }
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

    private static function rsGeneratorPoly(int $degree): array
    {
        $poly = [1];
        for ($i = 0; $i < $degree; $i++) {
            $factor = [1, self::$gfExp[$i]];
            $next   = array_fill(0, count($poly) + 1, 0);
            for ($a = 0, $na = count($poly); $a < $na; $a++) {
                for ($b = 0; $b < 2; $b++) {
                    $next[$a + $b] ^= self::gfMul($poly[$a], $factor[$b]);
                }
            }
            $poly = $next;
        }
        return $poly;
    }

    private static function rsRemainder(array $data, array $genPoly, int $eccLen): array
    {
        $msg = array_merge($data, array_fill(0, $eccLen, 0));
        $n   = count($data);
        for ($i = 0; $i < $n; $i++) {
            $coef = $msg[$i];
            if ($coef !== 0) {
                for ($j = 1; $j <= $eccLen; $j++) {
                    $msg[$i + $j] ^= self::gfMul($genPoly[$j], $coef);
                }
            }
        }
        return array_slice($msg, $n);
    }

    private static function placeFinder(array &$m, array &$res, int $x0, int $y0, int $size): void
    {
        for ($dy = -1; $dy <= 7; $dy++) {
            for ($dx = -1; $dx <= 7; $dx++) {
                $x = $x0 + $dx;
                $y = $y0 + $dy;
                if ($x < 0 || $y < 0 || $x >= $size || $y >= $size) {
                    continue;
                }
                $inBox  = ($dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6);
                $border = ($dx === 0 || $dx === 6 || $dy === 0 || $dy === 6);
                $center = ($dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4);
                $m[$y][$x]   = ($inBox && ($border || $center)) ? 1 : 0;
                $res[$y][$x] = true;
            }
        }
    }

    private static function placeAlignment(array &$m, array &$res, int $cx, int $cy): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $dist = max(abs($dx), abs($dy));
                $m[$cy + $dy][$cx + $dx]   = ($dist === 2 || $dist === 0) ? 1 : 0;
                $res[$cy + $dy][$cx + $dx] = true;
            }
        }
    }

    private static function maskBit(int $mask, int $r, int $c): bool
    {
        return match ($mask) {
            0 => (($r + $c) % 2) === 0,
            1 => ($r % 2) === 0,
            2 => ($c % 3) === 0,
            3 => (($r + $c) % 3) === 0,
            4 => (((int) floor($r / 2) + (int) floor($c / 3)) % 2) === 0,
            5 => ((($r * $c) % 2) + (($r * $c) % 3)) === 0,
            6 => (((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0,
            7 => (((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0,
            default => false,
        };
    }

    private static function applyFormatBits(array &$m, int $mask, int $size): void
    {
        // ECC Level M = 0b00 (2 bit) + Mask (3 bit)
        $data = (0b00 << 3) | ($mask & 0b111);
        $rem  = $data << 10;
        for ($i = 14; $i >= 10; $i--) {
            if ((($rem >> $i) & 1) !== 0) {
                $rem ^= (0x537 << ($i - 10));
            }
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        // Kopya 1 (sol-üst çevresi, bit 14 -> bit 0)
        $coords1 = [
            [8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
            [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8],
        ];
        // Kopya 2 (sol-alt dikey + sağ-üst yatay, bit 14 -> bit 0)
        $coords2 = [
            [$size - 1, 8], [$size - 2, 8], [$size - 3, 8], [$size - 4, 8],
            [$size - 5, 8], [$size - 6, 8], [$size - 7, 8],
            [8, $size - 8], [8, $size - 7], [8, $size - 6], [8, $size - 5],
            [8, $size - 4], [8, $size - 3], [8, $size - 2], [8, $size - 1],
        ];

        for ($i = 0; $i < 15; $i++) {
            $bit = ($bits >> (14 - $i)) & 1;
            $m[$coords1[$i][0]][$coords1[$i][1]] = $bit;
            $m[$coords2[$i][0]][$coords2[$i][1]] = $bit;
        }
    }

    private static function penaltyScore(array $m, int $size): int
    {
        $penalty = 0;

        // N1: Satır ve sütunlarda 5+ ardışık aynı renk
        for ($i = 0; $i < $size; $i++) {
            $runRow = 1;
            $runCol = 1;
            for ($j = 1; $j < $size; $j++) {
                if ($m[$i][$j] === $m[$i][$j - 1]) {
                    $runRow++;
                    if ($runRow === 5) $penalty += 3;
                    elseif ($runRow > 5) $penalty += 1;
                } else {
                    $runRow = 1;
                }

                if ($m[$j][$i] === $m[$j - 1][$i]) {
                    $runCol++;
                    if ($runCol === 5) $penalty += 3;
                    elseif ($runCol > 5) $penalty += 1;
                } else {
                    $runCol = 1;
                }
            }
        }

        // N2: 2x2 aynı renk bloklar
        for ($r = 0; $r < $size - 1; $r++) {
            for ($c = 0; $c < $size - 1; $c++) {
                $v = $m[$r][$c];
                if ($v === $m[$r][$c + 1] && $v === $m[$r + 1][$c] && $v === $m[$r + 1][$c + 1]) {
                    $penalty += 3;
                }
            }
        }

        // N3: Finder benzeri desenler (10111010000 veya 00001011101)
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c <= $size - 11; $c++) {
                if (
                    ($m[$r][$c] === 1 && $m[$r][$c+1] === 0 && $m[$r][$c+2] === 1 && $m[$r][$c+3] === 1 && $m[$r][$c+4] === 1 && $m[$r][$c+5] === 0 && $m[$r][$c+6] === 1 && $m[$r][$c+7] === 0 && $m[$r][$c+8] === 0 && $m[$r][$c+9] === 0 && $m[$r][$c+10] === 0) ||
                    ($m[$r][$c] === 0 && $m[$r][$c+1] === 0 && $m[$r][$c+2] === 0 && $m[$r][$c+3] === 0 && $m[$r][$c+4] === 1 && $m[$r][$c+5] === 0 && $m[$r][$c+6] === 1 && $m[$r][$c+7] === 1 && $m[$r][$c+8] === 1 && $m[$r][$c+9] === 0 && $m[$r][$c+10] === 1)
                ) {
                    $penalty += 40;
                }
            }
        }
        for ($c = 0; $c < $size; $c++) {
            for ($r = 0; $r <= $size - 11; $r++) {
                if (
                    ($m[$r][$c] === 1 && $m[$r+1][$c] === 0 && $m[$r+2][$c] === 1 && $m[$r+3][$c] === 1 && $m[$r+4][$c] === 1 && $m[$r+5][$c] === 0 && $m[$r+6][$c] === 1 && $m[$r+7][$c] === 0 && $m[$r+8][$c] === 0 && $m[$r+9][$c] === 0 && $m[$r+10][$c] === 0) ||
                    ($m[$r][$c] === 0 && $m[$r+1][$c] === 0 && $m[$r+2][$c] === 0 && $m[$r+3][$c] === 0 && $m[$r+4][$c] === 1 && $m[$r+5][$c] === 0 && $m[$r+6][$c] === 1 && $m[$r+7][$c] === 1 && $m[$r+8][$c] === 1 && $m[$r+9][$c] === 0 && $m[$r+10][$c] === 1)
                ) {
                    $penalty += 40;
                }
            }
        }

        // N4: Siyah/beyaz dengesi
        $dark = 0;
        for ($r = 0; $r < $size; $r++) {
            $dark += array_sum($m[$r]);
        }
        $pct  = ($dark * 100) / ($size * $size);
        $diff = (int) floor(abs($pct - 50) / 5);
        $penalty += $diff * 10;

        return $penalty;
    }
}
