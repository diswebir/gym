<?php
declare(strict_types=1);

/**
 * QR code as inline SVG (printable, no JS, CSP-safe). Encoding is done by the bundled MIT-licensed
 * QR generator by Kazuhiko Arase (app/lib/qrcode.php); this wrapper only draws the module matrix
 * as one SVG path so the card prints crisply at any size.
 */
final class Qr
{
    public static function svg(string $data, string $label = '', int $margin = 4): string
    {
        if (!class_exists('QRCode', false)) {
            require_once APP_PATH . '/lib/qrcode.php';
        }
        $qr = QRCode::getMinimumQRCode($data, QR_ERROR_CORRECT_LEVEL_M);
        $n = $qr->getModuleCount();
        $size = $n + 2 * $margin;
        $d = '';
        for ($r = 0; $r < $n; $r++) {
            $run = 0;
            for ($c = 0; $c <= $n; $c++) {
                $dark = $c < $n && $qr->isDark($r, $c);
                if ($dark) {
                    $run++;
                    continue;
                }
                if ($run > 0) {
                    $d .= 'M' . ($c - $run + $margin) . ' ' . ($r + $margin) . 'h' . $run . 'v1h-' . $run . 'z';
                    $run = 0;
                }
            }
        }
        return '<svg class="qr" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $size . ' ' . $size . '" shape-rendering="crispEdges"'
            . ($label !== '' ? ' role="img" aria-label="' . e($label) . '"' : ' aria-hidden="true"') . '>'
            . '<rect width="' . $size . '" height="' . $size . '" fill="#fff"/><path fill="#000" d="' . $d . '"/></svg>';
    }
}
