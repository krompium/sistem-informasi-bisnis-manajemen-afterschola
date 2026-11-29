<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Pure-PHP ISO/IEC 18004 QR Code encoder (Byte mode, Error Correction Level L, Versions 1..10).
 * Produces crisp SVG markup and base64 SVG data URIs (compatible with DomPDF and browsers) with zero external packages.
 */
class QrCodeSvg
{
    /** @var array<int, array{size: int, totalData: int, ecPerBlock: int, groups: array<int, array{0: int, 1: int}>, align: array<int, int>}> */
    private const VERSIONS = [
        1 => ['size' => 21, 'totalData' => 19, 'ecPerBlock' => 7, 'groups' => [[1, 19]], 'align' => []],
        2 => ['size' => 25, 'totalData' => 34, 'ecPerBlock' => 10, 'groups' => [[1, 34]], 'align' => [6, 18]],
        3 => ['size' => 29, 'totalData' => 55, 'ecPerBlock' => 15, 'groups' => [[1, 55]], 'align' => [6, 22]],
        4 => ['size' => 33, 'totalData' => 80, 'ecPerBlock' => 20, 'groups' => [[1, 80]], 'align' => [6, 26]],
        5 => ['size' => 37, 'totalData' => 108, 'ecPerBlock' => 26, 'groups' => [[1, 108]], 'align' => [6, 30]],
        6 => ['size' => 41, 'totalData' => 136, 'ecPerBlock' => 18, 'groups' => [[2, 68]], 'align' => [6, 34]],
        7 => ['size' => 45, 'totalData' => 156, 'ecPerBlock' => 20, 'groups' => [[2, 78]], 'align' => [6, 22, 38]],
        8 => ['size' => 49, 'totalData' => 194, 'ecPerBlock' => 24, 'groups' => [[2, 97]], 'align' => [6, 24, 42]],
        9 => ['size' => 53, 'totalData' => 232, 'ecPerBlock' => 30, 'groups' => [[2, 116]], 'align' => [6, 26, 46]],
        10 => ['size' => 57, 'totalData' => 274, 'ecPerBlock' => 18, 'groups' => [[2, 68], [2, 69]], 'align' => [6, 28, 50]],
    ];

    /** @var array<int, int>|null */
    private static ?array $gfExp = null;

    /** @var array<int, int>|null */
    private static ?array $gfLog = null;

    public static function svg(string $payload, int $pixelSize = 140, int $quietZone = 3): string
    {
        $matrix = self::encodeMatrix($payload);
        $n = count($matrix);
        $viewBox = $n + ($quietZone * 2);
        $paths = [];

        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if ($matrix[$r][$c] === 1) {
                    $x = $c + $quietZone;
                    $y = $r + $quietZone;
                    $paths[] = "M{$x},{$y}h1v1h-1z";
                }
            }
        }

        $d = implode('', $paths);

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$viewBox.' '.$viewBox.'" width="'.$pixelSize.'" height="'.$pixelSize.'" shape-rendering="crispEdges">'
            .'<rect width="100%" height="100%" fill="#ffffff"/>'
            .'<path d="'.$d.'" fill="#0B2A5B"/>'
            .'</svg>';
    }

    public static function dataUri(string $payload, int $pixelSize = 140): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::svg($payload, $pixelSize));
    }

    /** @return array<int, array<int, int>> */
    public static function encodeMatrix(string $payload): array
    {
        $bytes = array_values(unpack('C*', $payload) ?: []);
        $len = count($bytes);
        $version = self::pickVersion($len);
        $spec = self::VERSIONS[$version];
        $n = $spec['size'];

        $codewords = self::buildCodewords($bytes, $version, $spec);
        [$base, $reserved] = self::initFunctionPatterns($n, $version, $spec['align']);
        self::placeDataBits($base, $reserved, $codewords, $n);

        $bestMatrix = null;
        $bestPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = self::applyMask($base, $reserved, $n, $mask);
            self::writeFormatInfo($candidate, $n, $mask);
            if ($version >= 7) {
                self::writeVersionInfo($candidate, $n, $version);
            }
            $penalty = self::evaluatePenalty($candidate, $n);
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestMatrix = $candidate;
            }
        }

        return $bestMatrix;
    }

    private static function pickVersion(int $byteLength): int
    {
        foreach (self::VERSIONS as $v => $spec) {
            $countBits = $v >= 10 ? 16 : 8;
            $requiredBits = 4 + $countBits + ($byteLength * 8);
            if ($requiredBits <= $spec['totalData'] * 8) {
                return $v;
            }
        }

        throw new InvalidArgumentException('QR payload melebihi kapasitas maksimum (271 byte).');
    }

    /** @param array<int, int> $bytes @return array<int, int> */
    private static function buildCodewords(array $bytes, int $version, array $spec): array
    {
        $bits = [];
        $pushBits = static function (int $value, int $count) use (&$bits): void {
            for ($i = $count - 1; $i >= 0; $i--) {
                $bits[] = ($value >> $i) & 1;
            }
        };

        // Byte mode indicator (0100) + character count indicator.
        $pushBits(0b0100, 4);
        $pushBits(count($bytes), $version >= 10 ? 16 : 8);
        foreach ($bytes as $b) {
            $pushBits($b, 8);
        }

        $capacityBits = $spec['totalData'] * 8;
        $terminator = min(4, $capacityBits - count($bits));
        $pushBits(0, $terminator);

        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $data = [];
        for ($i = 0, $m = count($bits); $i < $m; $i += 8) {
            $val = 0;
            for ($j = 0; $j < 8; $j++) {
                $val = ($val << 1) | $bits[$i + $j];
            }
            $data[] = $val;
        }

        $pad = [0xEC, 0x11];
        $padIdx = 0;
        while (count($data) < $spec['totalData']) {
            $data[] = $pad[$padIdx % 2];
            $padIdx++;
        }

        // Split into RS blocks, compute EC bytes, and interleave.
        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;
        foreach ($spec['groups'] as [$blockCount, $blockLen]) {
            for ($b = 0; $b < $blockCount; $b++) {
                $slice = array_slice($data, $offset, $blockLen);
                $offset += $blockLen;
                $dataBlocks[] = $slice;
                $ecBlocks[] = self::rsComputeEc($slice, $spec['ecPerBlock']);
            }
        }

        $result = [];
        $maxDataLen = max(array_map('count', $dataBlocks));
        for ($i = 0; $i < $maxDataLen; $i++) {
            foreach ($dataBlocks as $block) {
                if (isset($block[$i])) {
                    $result[] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < $spec['ecPerBlock']; $i++) {
            foreach ($ecBlocks as $ec) {
                $result[] = $ec[$i];
            }
        }

        return $result;
    }

    private static function initGf(): void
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
            if ($x & 0x100) {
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
        self::initGf();

        return self::$gfExp[self::$gfLog[$a] + self::$gfLog[$b]];
    }

    /** @param array<int, int> $data @return array<int, int> */
    private static function rsComputeEc(array $data, int $ecCount): array
    {
        self::initGf();
        $gen = [1];
        for ($i = 0; $i < $ecCount; $i++) {
            $next = array_fill(0, count($gen) + 1, 0);
            $root = self::$gfExp[$i];
            for ($j = 0, $m = count($gen); $j < $m; $j++) {
                $next[$j] ^= $gen[$j];
                $next[$j + 1] ^= self::gfMul($gen[$j], $root);
            }
            $gen = $next;
        }

        $rem = array_fill(0, $ecCount, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($rem);
            $rem[] = 0;
            if ($factor !== 0) {
                for ($i = 0; $i < $ecCount; $i++) {
                    $rem[$i] ^= self::gfMul($gen[$i + 1], $factor);
                }
            }
        }

        return $rem;
    }

    /** @return array{0: array<int, array<int, int>>, 1: array<int, array<int, bool>>} */
    private static function initFunctionPatterns(int $n, int $version, array $alignCoords): array
    {
        $m = array_fill(0, $n, array_fill(0, $n, 0));
        $res = array_fill(0, $n, array_fill(0, $n, false));

        $set = static function (int $r, int $c, int $v) use (&$m, &$res, $n): void {
            if ($r >= 0 && $r < $n && $c >= 0 && $c < $n) {
                $m[$r][$c] = $v;
                $res[$r][$c] = true;
            }
        };

        // Three 7x7 finder patterns + 1-module white separator.
        foreach ([[0, 0], [0, $n - 7], [$n - 7, 0]] as [$tr, $tc]) {
            for ($dr = -1; $dr <= 7; $dr++) {
                for ($dc = -1; $dc <= 7; $dc++) {
                    $inFinder = $dr >= 0 && $dr <= 6 && $dc >= 0 && $dc <= 6;
                    $dark = $inFinder && (
                        $dr === 0 || $dr === 6 || $dc === 0 || $dc === 6
                        || ($dr >= 2 && $dr <= 4 && $dc >= 2 && $dc <= 4)
                    );
                    $set($tr + $dr, $tc + $dc, $dark ? 1 : 0);
                }
            }
        }

        // Timing patterns on row 6 and column 6.
        for ($i = 8; $i < $n - 8; $i++) {
            $bit = ($i % 2 === 0) ? 1 : 0;
            $set(6, $i, $bit);
            $set($i, 6, $bit);
        }

        // Alignment patterns (5x5).
        $last = count($alignCoords) - 1;
        foreach ($alignCoords as $ri => $ar) {
            foreach ($alignCoords as $ci => $ac) {
                if (($ri === 0 && $ci === 0) || ($ri === 0 && $ci === $last) || ($ri === $last && $ci === 0)) {
                    continue;
                }
                for ($dr = -2; $dr <= 2; $dr++) {
                    for ($dc = -2; $dc <= 2; $dc++) {
                        $dark = max(abs($dr), abs($dc)) !== 1;
                        $set($ar + $dr, $ac + $dc, $dark ? 1 : 0);
                    }
                }
            }
        }

        // Reserve format info strips + fixed dark module.
        for ($i = 0; $i <= 8; $i++) {
            if ($i !== 6) {
                $res[8][$i] = true;
                $res[$i][8] = true;
            }
        }
        for ($i = 0; $i < 8; $i++) {
            $res[8][$n - 1 - $i] = true;
            $res[$n - 1 - $i][8] = true;
        }
        $set($n - 8, 8, 1);

        // Reserve version info areas for V >= 7.
        if ($version >= 7) {
            for ($i = 0; $i < 6; $i++) {
                for ($j = 0; $j < 3; $j++) {
                    $res[$i][$n - 11 + $j] = true;
                    $res[$n - 11 + $j][$i] = true;
                }
            }
        }

        return [$m, $res];
    }

    private static function placeDataBits(array &$m, array $res, array $codewords, int $n): void
    {
        $bitIdx = 0;
        $totalBits = count($codewords) * 8;
        $upward = true;

        for ($col = $n - 1; $col > 0; $col -= 2) {
            if ($col === 6) {
                $col--;
            }
            for ($step = 0; $step < $n; $step++) {
                $r = $upward ? ($n - 1 - $step) : $step;
                for ($dx = 0; $dx < 2; $dx++) {
                    $c = $col - $dx;
                    if ($res[$r][$c]) {
                        continue;
                    }
                    $bit = 0;
                    if ($bitIdx < $totalBits) {
                        $byte = $codewords[intdiv($bitIdx, 8)];
                        $bit = ($byte >> (7 - ($bitIdx % 8))) & 1;
                        $bitIdx++;
                    }
                    $m[$r][$c] = $bit;
                }
            }
            $upward = ! $upward;
        }
    }

    private static function applyMask(array $base, array $res, int $n, int $mask): array
    {
        $out = $base;
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if ($res[$r][$c]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => (($r + $c) % 2) === 0,
                    1 => ($r % 2) === 0,
                    2 => ($c % 3) === 0,
                    3 => (($r + $c) % 3) === 0,
                    4 => ((intdiv($r, 2) + intdiv($c, 3)) % 2) === 0,
                    5 => (($r * $c) % 2) + (($r * $c) % 3) === 0,
                    6 => (((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0,
                    default => (((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0,
                };
                if ($invert) {
                    $out[$r][$c] ^= 1;
                }
            }
        }

        return $out;
    }

    private static function writeFormatInfo(array &$m, int $n, int $mask): void
    {
        // EC Level L = 01.
        $data = (0b01 << 3) | $mask;
        $rem = $data << 10;
        for ($i = 14; $i >= 10; $i--) {
            if (($rem >> $i) & 1) {
                $rem ^= (0x537 << ($i - 10));
            }
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        $coords1 = [
            [8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
            [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8],
        ];
        $coords2 = [
            [$n - 1, 8], [$n - 2, 8], [$n - 3, 8], [$n - 4, 8], [$n - 5, 8], [$n - 6, 8], [$n - 7, 8],
            [8, $n - 8], [8, $n - 7], [8, $n - 6], [8, $n - 5], [8, $n - 4], [8, $n - 3], [8, $n - 2], [8, $n - 1],
        ];

        for ($i = 0; $i < 15; $i++) {
            $bit = ($bits >> (14 - $i)) & 1;
            $m[$coords1[$i][0]][$coords1[$i][1]] = $bit;
            $m[$coords2[$i][0]][$coords2[$i][1]] = $bit;
        }
    }

    private static function writeVersionInfo(array &$m, int $n, int $version): void
    {
        $rem = $version << 12;
        for ($i = 17; $i >= 12; $i--) {
            if (($rem >> $i) & 1) {
                $rem ^= (0x1F25 << ($i - 12));
            }
        }
        $bits = ($version << 12) | $rem;

        for ($i = 0; $i < 18; $i++) {
            $bit = ($bits >> $i) & 1;
            $r = intdiv($i, 3);
            $c = $n - 11 + ($i % 3);
            $m[$r][$c] = $bit;
            $m[$c][$r] = $bit;
        }
    }

    private static function evaluatePenalty(array $m, int $n): int
    {
        $penalty = 0;
        // Rule 1: runs of 5+ same-color modules in rows and columns.
        for ($r = 0; $r < $n; $r++) {
            $runRow = 1; $runCol = 1;
            for ($c = 1; $c < $n; $c++) {
                if ($m[$r][$c] === $m[$r][$c - 1]) { $runRow++; } else {
                    if ($runRow >= 5) $penalty += 3 + ($runRow - 5);
                    $runRow = 1;
                }
                if ($m[$c][$r] === $m[$c - 1][$r]) { $runCol++; } else {
                    if ($runCol >= 5) $penalty += 3 + ($runCol - 5);
                    $runCol = 1;
                }
            }
            if ($runRow >= 5) $penalty += 3 + ($runRow - 5);
            if ($runCol >= 5) $penalty += 3 + ($runCol - 5);
        }
        // Rule 2: 2x2 same-color blocks.
        for ($r = 0; $r < $n - 1; $r++) {
            for ($c = 0; $c < $n - 1; $c++) {
                $v = $m[$r][$c];
                if ($v === $m[$r][$c + 1] && $v === $m[$r + 1][$c] && $v === $m[$r + 1][$c + 1]) {
                    $penalty += 3;
                }
            }
        }
        // Rule 4: dark/light balance.
        $dark = 0;
        for ($r = 0; $r < $n; $r++) {
            $dark += array_sum($m[$r]);
        }
        $pct = ($dark * 100) / ($n * $n);
        $penalty += (int) (abs($pct - 50) / 5) * 10;

        return $penalty;
    }
}
