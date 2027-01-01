<?php
declare(strict_types=1);

/**
 * Server-rendered SVG charts (no JS library, no CDN, CSP-safe: geometry attributes only).
 * - Time runs right-to-left to match RTL reading: the newest point is on the LEFT.
 * - Every data point carries data-tip-* attributes that app.js turns into a tooltip on
 *   hover/focus, and a <title> so screen readers and no-JS users still get the value.
 */
final class Chart
{
    /** "Nice" axis ticks covering [0|min, max]. @return float[] */
    public static function ticks(float $min, float $max, int $count = 4): array
    {
        if ($max - $min < 1e-9) {
            $max = $min + 1;
        }
        $raw = ($max - $min) / $count;
        $mag = 10 ** floor(log10($raw));
        $norm = $raw / $mag;
        $step = ($norm <= 1 ? 1 : ($norm <= 2 ? 2 : ($norm <= 2.5 ? 2.5 : ($norm <= 5 ? 5 : 10)))) * $mag;
        $lo = floor($min / $step) * $step;
        $hi = ceil($max / $step) * $step;
        $out = [];
        for ($v = $lo; $v <= $hi + $step / 2; $v += $step) {
            $out[] = round($v, 6);
        }
        return $out;
    }

    /** Divisor + unit word for money axes, so ticks stay short ("۲٫۵" with "میلیون"). */
    public static function moneyScale(int $max): array
    {
        $unit = currency_label();
        $v = currency_unit() === 'rial' ? $max * 10 : $max;
        if ($v >= 1000000) {
            return [1000000 / (currency_unit() === 'rial' ? 10 : 1), 'میلیون ' . $unit];
        }
        if ($v >= 1000) {
            return [1000 / (currency_unit() === 'rial' ? 10 : 1), 'هزار ' . $unit];
        }
        return [currency_unit() === 'rial' ? 0.1 : 1, $unit];
    }

    /**
     * Vertical bar chart. $items: [['label' => 'دی', 'value' => 123, 'tip' => 'دی ۱۴۰۵', 'tipValue' => '۱۲۳ تومان',
     * 'value2' => optional ghost bar, 'current' => bool], ...] in chronological order.
     */
    public static function bars(array $items, string $title, array $opt = []): string
    {
        $n = count($items);
        if ($n === 0) {
            return '';
        }
        $W = (int)($opt['width'] ?? 640);
        $H = (int)($opt['height'] ?? 240);
        $padStart = 44; // axis labels on the right (RTL start)
        $padEnd = 8;
        $padTop = 12;
        $padBottom = 28;
        $divisor = (float)($opt['divisor'] ?? 1);
        $max = 0.0;
        foreach ($items as $it) {
            $max = max($max, (float)$it['value'], (float)($it['value2'] ?? 0));
        }
        $ticks = self::ticks(0, max($max / $divisor, 1), 4);
        $top = end($ticks) * $divisor;
        $plotW = $W - $padStart - $padEnd;
        $plotH = $H - $padTop - $padBottom;
        $slot = $plotW / $n;
        $bw = min(34, $slot * (isset($items[0]['value2']) ? 0.34 : 0.56));
        $id = 'b' . substr(md5($title . $n), 0, 8);

        $svg = '<svg class="chart" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-labelledby="' . $id . '" xmlns="http://www.w3.org/2000/svg">'
            . '<title id="' . $id . '">' . e($title) . '</title>';
        foreach ($ticks as $tv) {
            $y = round($padTop + $plotH - ($tv * $divisor / $top) * $plotH, 1);
            $svg .= '<line class="' . ($tv == 0 ? 'chart-base' : 'chart-grid') . '" x1="' . $padEnd . '" x2="' . ($W - $padStart) . '" y1="' . $y . '" y2="' . $y . '"/>'
                . '<text class="chart-axis" x="' . ($W - $padStart + 8) . '" y="' . ($y + 4) . '" text-anchor="start">' . e(fa(self::num($tv))) . '</text>';
        }
        $labelEvery = max(1, (int)ceil($n / (int)($opt['maxLabels'] ?? 12)));
        foreach ($items as $i => $it) {
            // RTL: item 0 (oldest) sits at the right edge.
            $cx = $W - $padStart - $slot * ($i + 0.5);
            $v = (float)$it['value'];
            $h = $top > 0 ? ($v / $top) * $plotH : 0;
            $h = $v > 0 ? max(2, $h) : 2;
            $tip = ' data-tip-title="' . e($it['tip'] ?? $it['label']) . '" data-tip-value="' . e($it['tipValue'] ?? fa((string)$v)) . '"'
                . (isset($it['tipExtra']) ? ' data-tip-extra="' . e($it['tipExtra']) . '"' : '');
            $svg .= '<g class="chart-pt" tabindex="0"' . $tip . '>'
                . '<rect class="chart-hover-col" x="' . round($cx - $slot / 2, 1) . '" y="' . $padTop . '" width="' . round($slot, 1) . '" height="' . $plotH . '" rx="6"/>';
            if (isset($it['value2'])) {
                $v2 = (float)$it['value2'];
                $h2 = $v2 > 0 ? max(2, ($v2 / $top) * $plotH) : 0;
                if ($h2 > 0) {
                    $svg .= '<rect class="chart-bar-2" x="' . round($cx, 1) . '" y="' . round($padTop + $plotH - $h2, 1) . '" width="' . round($bw, 1) . '" height="' . round($h2, 1) . '" rx="3"/>';
                }
                $bx = $cx - $bw;
            } else {
                $bx = $cx - $bw / 2;
            }
            $svg .= '<rect class="chart-bar' . ($v <= 0 ? ' is-zero' : '') . (!empty($it['current']) ? ' is-current' : '') . '" x="' . round($bx, 1) . '" y="' . round($padTop + $plotH - $h, 1) . '" width="' . round($bw, 1) . '" height="' . round($h, 1) . '" rx="3"/>'
                . '<title>' . e(($it['tip'] ?? $it['label']) . ': ' . ($it['tipValue'] ?? fa((string)$v))) . '</title></g>';
            if ($i % $labelEvery === 0 || $i === $n - 1) {
                $svg .= '<text class="chart-axis" x="' . round($cx, 1) . '" y="' . ($H - 8) . '" text-anchor="middle">' . e($it['label']) . '</text>';
            }
        }
        return $svg . '</svg>';
    }

    /** @param array<int, array{0:string,1:float}> $points [sqlDate, value], oldest first */
    public static function line(array $points, string $label): string
    {
        $n = count($points);
        if ($n === 0) {
            return '';
        }
        $W = 480;
        $H = 220;
        $padStart = 44;
        $padEnd = 16;
        $padTop = 16;
        $padBottom = 30;
        $vals = array_column($points, 1);
        $ticks = self::ticks(min($vals), max($vals), 3);
        $min = $ticks[0];
        $max = end($ticks);
        $range = max($max - $min, 1e-9);
        $plotW = $W - $padStart - $padEnd;
        $plotH = $H - $padTop - $padBottom;

        $coords = [];
        foreach ($points as $i => [$d, $v]) {
            $x = $n === 1 ? $padEnd + $plotW / 2 : $W - $padStart - ($plotW * $i / ($n - 1));
            $y = $padTop + $plotH - (($v - $min) / $range) * $plotH;
            $coords[] = [round($x, 1), round($y, 1), $d, $v];
        }
        $id = 'c' . substr(md5($label), 0, 8);
        $svg = '<svg class="chart" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-labelledby="' . $id . '-t" xmlns="http://www.w3.org/2000/svg">';
        $svg .= '<title id="' . $id . '-t">' . e($label . ': روند ' . fa($n) . ' اندازه‌گیری') . '</title>';
        foreach ($ticks as $tv) {
            $y = round($padTop + $plotH - (($tv - $min) / $range) * $plotH, 1);
            $svg .= '<line class="chart-grid" x1="' . $padEnd . '" x2="' . ($W - $padStart) . '" y1="' . $y . '" y2="' . $y . '"/>';
            $svg .= '<text class="chart-axis" x="' . ($W - $padStart + 8) . '" y="' . ($y + 4) . '" text-anchor="start">' . e(fa(self::num($tv))) . '</text>';
        }
        if ($n > 1) {
            $path = '';
            foreach ($coords as $i => [$x, $y]) {
                $path .= ($i === 0 ? 'M' : 'L') . $x . ' ' . $y . ' ';
            }
            $base = $padTop + $plotH;
            $area = $path . 'L' . $coords[$n - 1][0] . ' ' . $base . ' L' . $coords[0][0] . ' ' . $base . ' Z';
            $svg .= '<path class="chart-area" d="' . trim($area) . '"/>';
            $svg .= '<path class="chart-line" d="' . trim($path) . '"/>';
        }
        $labelEvery = max(1, (int)ceil($n / 6));
        foreach ($coords as $i => [$x, $y, $d, $v]) {
            $svg .= '<g class="chart-pt" tabindex="0" data-tip-title="' . e(fa(Jdate::longFromSql($d))) . '" data-tip-value="' . e(fa(self::num($v))) . '">'
                . '<circle class="chart-hit" cx="' . $x . '" cy="' . $y . '" r="14"/>'
                . '<circle class="chart-dot" cx="' . $x . '" cy="' . $y . '" r="4"/><title>'
                . e(fa(Jdate::fromSql($d)) . ' — ' . fa(self::num($v))) . '</title></g>';
            if ($i % $labelEvery === 0 || $i === $n - 1) {
                $svg .= '<text class="chart-axis" x="' . $x . '" y="' . ($H - 8) . '" text-anchor="middle">'
                    . e(fa(substr(Jdate::fromSql($d), 2))) . '</text>';
            }
        }
        return $svg . '</svg>';
    }

    /** Tiny trend line for KPI tiles. $values oldest first. */
    public static function spark(array $values, string $label): string
    {
        $n = count($values);
        if ($n < 2) {
            return '';
        }
        $W = 160;
        $H = 36;
        $max = max(max($values), 1);
        $pts = [];
        foreach ($values as $i => $v) {
            $x = round($W - ($W * $i / ($n - 1)), 1); // RTL: newest on the left
            $y = round($H - 3 - ((float)$v / $max) * ($H - 6), 1);
            $pts[] = [$x, $y];
        }
        $d = '';
        foreach ($pts as $i => [$x, $y]) {
            $d .= ($i ? 'L' : 'M') . $x . ' ' . $y . ' ';
        }
        $last = end($pts);
        return '<svg class="spark" viewBox="0 0 ' . $W . ' ' . $H . '" preserveAspectRatio="none" role="img" aria-label="' . e($label) . '">'
            . '<path class="spark-area" d="' . $d . 'L' . $last[0] . ' ' . $H . ' L' . $W . ' ' . $H . ' Z"/>'
            . '<path class="spark-line" d="' . trim($d) . '" vector-effect="non-scaling-stroke"/>'
            . '<circle class="spark-end" cx="' . $last[0] . '" cy="' . $last[1] . '" r="2.5"/></svg>';
    }

    public static function num(float $v): string
    {
        if (abs($v - round($v)) < 0.05) {
            return (string)(int)round($v);
        }
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }
}
