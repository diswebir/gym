<?php
declare(strict_types=1);

/**
 * PWA manifests (v4, ADR-019). Served by PHP so the club's name is in them and no host MIME setup
 * is needed; all URLs are relative to the app folder, so subfolder installs work. Two apps: staff
 * (starts at the dashboard) and the athlete portal (starts at the portal).
 */
final class PwaController
{
    public function manifest(): void
    {
        $portal = get_str('app', 10) === 'portal';
        $name = APP_NAME;
        $m = [
            'id' => $portal ? './?app=portal' : './?app=staff',
            'name' => $portal ? $name . ' — پنل ورزشکار' : $name . ' — مدیریت',
            'short_name' => mb_substr($portal ? 'پنل ' . $name : $name, 0, 24),
            'description' => $portal ? 'برنامه کلاس، حضور، پیشرفت و پرداخت شهریه' : 'مدیریت باشگاه: کلاس‌ها، ورزشکاران، حضور، شهریه و کیوسک ورود',
            'lang' => 'fa', 'dir' => 'rtl',
            'start_url' => $portal ? 'index.php?r=portal&source=pwa' : 'index.php?r=dashboard&source=pwa',
            'scope' => './',
            'display' => 'standalone',
            'orientation' => 'any',
            'background_color' => '#f4f2ec',
            'theme_color' => '#0b2a21',
            'icons' => [
                ['src' => 'assets/img/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => 'assets/img/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => 'assets/img/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ];
        if (!$portal) {
            $m['shortcuts'] = [
                ['name' => 'کیوسک ورود', 'url' => 'index.php?r=kiosk', 'icons' => [['src' => 'assets/img/icon-192.png', 'sizes' => '192x192']]],
                ['name' => 'ورزشکاران', 'url' => 'index.php?r=athletes'],
            ];
        }
        header('Content-Type: application/manifest+json; charset=UTF-8');
        header('Cache-Control: public, max-age=3600');
        echo json_encode($m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        exit;
    }
}
