<?php
/**
 * نمودارهای سبک SVG (بدون کتابخانه خارجی)
 */

function svg_bar_chart(array $labels, array $values, string $color = '#0d9488'): string
{
    $n = count($labels);
    if ($n === 0) {
        return '<p class="empty-state">داده‌ای برای نمایش وجود ندارد.</p>';
    }
    $w = 620; $h = 190;
    $padR = 18; $padL = 34; $padT = 20; $padB = 34;
    $plotW = $w - $padR - $padL;
    $plotH = $h - $padT - $padB;
    $max = max(1, max($values));
    $step = $plotW / $n;
    $barW = min(46, $step * 0.6);

    $svg = '<svg viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="نمودار میله‌ای">';
    for ($i = 0; $i <= 4; $i++) {
        $y = $padT + $plotH - ($plotH * $i / 4);
        $val = (int) round($max * $i / 4);
        $svg .= '<line x1="' . $padL . '" y1="' . $y . '" x2="' . ($w - $padR) . '" y2="' . $y . '" stroke="#e2e8f0" stroke-dasharray="3 3"/>';
        $svg .= '<text x="' . ($padL - 7) . '" y="' . ($y + 4) . '" text-anchor="start" font-size="10" fill="#94a3b8">' . $val . '</text>';
    }
    foreach ($values as $i => $v) {
        $bh = ($v / $max) * $plotH;
        $x = $padL + $step * $i + ($step - $barW) / 2;
        $y = $padT + $plotH - $bh;
        $svg .= '<rect x="' . round($x, 1) . '" y="' . round($y, 1) . '" width="' . round($barW, 1)
            . '" height="' . round(max(1, $bh), 1) . '" rx="5" fill="' . $color . '" opacity="' . ($i === $n - 1 ? '1' : '.78') . '"/>';
        $svg .= '<text x="' . round($x + $barW / 2, 1) . '" y="' . round($y - 5, 1) . '" text-anchor="middle" font-size="11" font-weight="600" fill="#334155">' . (int) $v . '</text>';
        $svg .= '<text x="' . round($x + $barW / 2, 1) . '" y="' . ($h - 10) . '" text-anchor="middle" font-size="10.5" fill="#64748b">' . e($labels[$i]) . '</text>';
    }
    return $svg . '</svg>';
}

function svg_line_chart(array $labels, array $series, $fixedMin = null, $fixedMax = null): string
{
    $n = count($labels);
    if ($n === 0 || empty($series)) {
        return '<p class="empty-state">داده‌ای برای نمایش وجود ندارد.</p>';
    }
    $all = [];
    foreach ($series as $s) {
        foreach ($s['data'] as $v) {
            if ($v !== null && $v !== '') {
                $all[] = (float) $v;
            }
        }
    }
    if (!$all) {
        return '<p class="empty-state">داده‌ای برای نمایش وجود ندارد.</p>';
    }
    $min = $fixedMin !== null ? (float) $fixedMin : floor(min($all) * 0.9);
    $max = $fixedMax !== null ? (float) $fixedMax : ceil(max($all) * 1.1);
    if ($max <= $min) {
        $max = $min + 1;
    }

    $w = 640; $h = 210;
    $padR = 20; $padL = 42; $padT = 18; $padB = 32;
    $plotW = $w - $padR - $padL;
    $plotH = $h - $padT - $padB;

    $svg = '<svg viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="نمودار خطی">';
    for ($i = 0; $i <= 4; $i++) {
        $y = $padT + $plotH - ($plotH * $i / 4);
        $val = round($min + ($max - $min) * $i / 4, 1);
        $svg .= '<line x1="' . $padL . '" y1="' . $y . '" x2="' . ($w - $padR) . '" y2="' . $y . '" stroke="#e2e8f0" stroke-dasharray="3 3"/>';
        $svg .= '<text x="' . ($padL - 6) . '" y="' . ($y + 4) . '" text-anchor="start" font-size="10" fill="#94a3b8">' . $val . '</text>';
    }

    $xOf = function ($i) use ($n, $padL, $plotW) {
        return $n === 1 ? ($padL + $plotW / 2) : ($padL + $plotW * $i / ($n - 1));
    };
    $yOf = function ($v) use ($min, $max, $padT, $plotH) {
        return $padT + $plotH - (((float) $v - $min) / ($max - $min)) * $plotH;
    };

    foreach ($series as $s) {
        $color = $s['color'] ?? '#0d9488';
        $pts = [];
        foreach ($s['data'] as $i => $v) {
            if ($v === null || $v === '') continue;
            $pts[] = round($xOf($i), 1) . ',' . round($yOf($v), 1);
        }
        if (count($pts) > 1) {
            $svg .= '<polyline fill="none" stroke="' . $color . '" stroke-width="2.6" stroke-linejoin="round" stroke-linecap="round" points="' . implode(' ', $pts) . '"/>';
        }
        foreach ($s['data'] as $i => $v) {
            if ($v === null || $v === '') continue;
            $x = $xOf($i); $y = $yOf($v);
            $svg .= '<circle cx="' . round($x, 1) . '" cy="' . round($y, 1) . '" r="3.8" fill="#fff" stroke="' . $color . '" stroke-width="2.2"><title>' . e($s['name'] . ': ' . $v . ' (' . $labels[$i] . ')') . '</title></circle>';
        }
    }

    foreach ($labels as $i => $lbl) {
        $svg .= '<text x="' . round($xOf($i), 1) . '" y="' . ($h - 8) . '" text-anchor="middle" font-size="10" fill="#64748b">' . e($lbl) . '</text>';
    }
    $svg .= '</svg>';

    $legend = '<div class="legend">';
    foreach ($series as $s) {
        $legend .= '<span><i style="background:' . e($s['color'] ?? '#0d9488') . '"></i>' . e($s['name']) . '</span>';
    }
    return '<div class="chart-box">' . $svg . '</div>' . $legend;
}
