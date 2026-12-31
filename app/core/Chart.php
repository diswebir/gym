<?php
declare(strict_types=1);

/**
 * Server-rendered SVG line chart (no JS, no CDN, CSP-safe: presentation attributes only).
 * Time runs right-to-left to match the RTL reading direction: newest point on the left.
 */
final class Chart
{
    /** @param array<int, array{0:string,1:float}> $points [sqlDate, value], oldest first */
    public static function line(array $points, string $label): string
    {
        $n = count($points);
        if ($n === 0) {
            return '';
        }
        $W = 480;
        $H = 220;
        $padX = 52;
        $padTop = 18;
        $padBottom = 34;
        $vals = array_column($points, 1);
        $min = min($vals);
        $max = max($vals);
        if ($max - $min < 1e-9) {
            $min -= 1;
            $max += 1;
        }
        $range = $max - $min;
        $min -= $range * 0.1;
        $max += $range * 0.1;
        $range = $max - $min;
        $plotW = $W - 2 * $padX;
        $plotH = $H - $padTop - $padBottom;

        $coords = [];
        foreach ($points as $i => [$d, $v]) {
            // RTL: index 0 (oldest) at the right edge.
            $x = $n === 1 ? $W / 2 : $W - $padX - ($plotW * $i / ($n - 1));
            $y = $padTop + $plotH - (($v - $min) / $range) * $plotH;
            $coords[] = [round($x, 1), round($y, 1), $d, $v];
        }

        $id = 'c' . substr(md5($label), 0, 8);
        $svg = '<svg class="chart" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-labelledby="' . $id . '-t" xmlns="http://www.w3.org/2000/svg">';
        $svg .= '<title id="' . $id . '-t">' . e($label . ': روند ' . fa($n) . ' اندازه‌گیری') . '</title>';

        // Gridlines + Y labels (3 ticks).
        for ($k = 0; $k <= 2; $k++) {
            $v = $min + $range * $k / 2;
            $y = round($padTop + $plotH - ($plotH * $k / 2), 1);
            $svg .= '<line class="chart-grid" x1="' . $padX . '" x2="' . ($W - $padX) . '" y1="' . $y . '" y2="' . $y . '"/>';
            $svg .= '<text class="chart-axis" x="' . ($W - $padX + 8) . '" y="' . ($y + 4) . '" text-anchor="start">' . e(fa(self::num($v))) . '</text>';
        }

        if ($n > 1) {
            $path = '';
            $area = '';
            foreach ($coords as $i => [$x, $y]) {
                $path .= ($i === 0 ? 'M' : 'L') . $x . ' ' . $y . ' ';
            }
            $base = $padTop + $plotH;
            $area = $path . 'L' . $coords[$n - 1][0] . ' ' . $base . ' L' . $coords[0][0] . ' ' . $base . ' Z';
            $svg .= '<path class="chart-area" d="' . trim($area) . '"/>';
            $svg .= '<path class="chart-line" d="' . trim($path) . '" fill="none"/>';
        }

        $labelEvery = max(1, (int)ceil($n / 6));
        foreach ($coords as $i => [$x, $y, $d, $v]) {
            $svg .= '<circle class="chart-dot" cx="' . $x . '" cy="' . $y . '" r="4"><title>'
                . e(fa(Jdate::fromSql($d)) . ' — ' . fa(self::num($v))) . '</title></circle>';
            if ($i % $labelEvery === 0 || $i === $n - 1) {
                $svg .= '<text class="chart-axis" x="' . $x . '" y="' . ($H - 10) . '" text-anchor="middle">'
                    . e(fa(substr(Jdate::fromSql($d), 2))) . '</text>';
            }
        }
        $svg .= '</svg>';
        return $svg;
    }

    private static function num(float $v): string
    {
        return abs($v - round($v)) < 0.05 ? (string)(int)round($v) : number_format($v, 1, '.', '');
    }
}
