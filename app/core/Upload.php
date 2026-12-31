<?php
declare(strict_types=1);

/**
 * Athlete photo upload. Files live in storage/uploads (web access denied) and are
 * streamed by the photo route after an authorization check.
 */
final class Upload
{
    private const MAX_BYTES = 2097152; // 2 MB
    private const TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];

    /**
     * @return array{0: ?string, 1: ?string} [storedFileName, errorMessage]; both null when no file was sent.
     */
    public static function photo(string $field): array
    {
        if (empty($_FILES[$field]) || !is_array($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return [null, null];
        }
        $f = $_FILES[$field];
        if (!is_int($f['error']) || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            return [null, t('v.photo')];
        }
        if ($f['size'] <= 0 || $f['size'] > self::MAX_BYTES) {
            return [null, t('v.photo')];
        }
        $info = @getimagesize($f['tmp_name']);
        if ($info === false || !isset(self::TYPES[$info[2]]) || $info[0] < 16 || $info[1] < 16 || $info[0] > 6000 || $info[1] > 6000) {
            return [null, t('v.photo')];
        }
        if (function_exists('finfo_open')) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            $mime = $fi ? finfo_file($fi, $f['tmp_name']) : '';
            if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                return [null, t('v.photo')];
            }
        }
        $ext = self::TYPES[$info[2]];
        $name = bin2hex(random_bytes(16)) . '.' . $ext;
        $dest = STORAGE_PATH . '/uploads/' . $name;

        // Re-encode with GD when available: strips metadata and any embedded payload, and shrinks big photos.
        if (self::reencode($f['tmp_name'], $info, $dest)) {
            return [$name, null];
        }
        if (!move_uploaded_file($f['tmp_name'], $dest)) {
            return [null, t('v.photo')];
        }
        @chmod($dest, 0644);
        return [$name, null];
    }

    private static function reencode(string $src, array $info, string $dest): bool
    {
        if (!function_exists('imagecreatetruecolor')) {
            return false;
        }
        $type = $info[2];
        $img = null;
        if ($type === IMAGETYPE_JPEG && function_exists('imagecreatefromjpeg')) {
            $img = @imagecreatefromjpeg($src);
        } elseif ($type === IMAGETYPE_PNG && function_exists('imagecreatefrompng')) {
            $img = @imagecreatefrompng($src);
        } elseif ($type === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp')) {
            $img = @imagecreatefromwebp($src);
        }
        if (!$img) {
            return false;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $max = 600;
        $scale = min(1, $max / max($w, $h));
        $nw = max(1, (int)round($w * $scale));
        $nh = max(1, (int)round($h * $scale));
        $out = imagecreatetruecolor($nw, $nh);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $ok = false;
        $ext = pathinfo($dest, PATHINFO_EXTENSION);
        if ($ext === 'jpg') {
            $ok = imagejpeg($out, $dest, 85);
        } elseif ($ext === 'png') {
            $ok = imagepng($out, $dest, 6);
        } elseif ($ext === 'webp' && function_exists('imagewebp')) {
            $ok = imagewebp($out, $dest, 85);
        }
        imagedestroy($img);
        imagedestroy($out);
        return (bool)$ok;
    }

    public static function delete(?string $name): void
    {
        if ($name && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name)) {
            $p = STORAGE_PATH . '/uploads/' . $name;
            if (is_file($p)) {
                @unlink($p);
            }
        }
    }
}
