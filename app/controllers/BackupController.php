<?php
declare(strict_types=1);

/** Full SQL backup download and restore-from-upload (admin only, ADR-013). */
final class BackupController
{
    private const MAX_UPLOAD = 64 * 1024 * 1024;
    public const CONFIRM_WORD = 'بازیابی';

    public function index(): void
    {
        $tables = [];
        foreach (Backup::existingTables() as $t) {
            $tables[$t] = (int)DB::value('SELECT COUNT(*) FROM {' . $t . '}');
        }
        $safety = [];
        foreach (array_slice(array_reverse(glob(Backup::dir() . '/pre-restore-*') ?: []), 0, 5) as $f) {
            $safety[] = ['name' => basename($f), 'size' => filesize($f), 'time' => date('Y-m-d H:i:s', (int)filemtime($f))];
        }
        view('backup/index', [
            'title' => 'پشتیبان و داده', 'nav' => 'backup', 'tables' => $tables, 'gzip' => Backup::gzipAvailable(),
            'lastBackup' => (string)setting('last_backup_at', ''), 'lastRestore' => (string)setting('last_restore_at', ''),
            'safety' => $safety, 'maxUpload' => min(self::MAX_UPLOAD, self::iniBytes((string)ini_get('upload_max_filesize')), self::iniBytes((string)ini_get('post_max_size'))),
            'classes' => DB::all('SELECT id, title FROM {classes} ORDER BY is_active DESC, title'),
        ]);
    }

    public function download(): void
    {
        require_post();
        @set_time_limit(300);
        $gz = Backup::gzipAvailable();
        $tmp = self::tmpDir() . '/dl-' . bin2hex(random_bytes(8)) . ($gz ? '.sql.gz' : '.sql');
        try {
            $rows = Backup::toFile($tmp);
        } catch (Throwable $e) {
            @unlink($tmp);
            error_log('backup failed: ' . $e->getMessage());
            flash('error', 'ساخت فایل پشتیبان ناموفق بود: ' . mb_substr($e->getMessage(), 0, 150));
            redirect('backup');
        }
        set_setting('last_backup_at', now_sql());
        Activity::log('backup.download', 'پشتیبان کامل پایگاه داده دانلود شد (' . fa((string)$rows) . ' ردیف)', 'backup');
        $name = 'gym-backup-' . date('Ymd-Hi') . ($gz ? '.sql.gz' : '.sql');
        header_remove('Content-Security-Policy');
        header('Content-Type: ' . ($gz ? 'application/gzip' : 'application/sql'));
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . filesize($tmp));
        header('Cache-Control: private, no-store');
        header("Content-Security-Policy: default-src 'none'");
        readfile($tmp);
        @unlink($tmp);
        exit;
    }

    public function restore(): void
    {
        require_post();
        @set_time_limit(600);
        $f = $_FILES['file'] ?? null;
        $confirm = normalize_fa(is_string($_POST['confirm'] ?? null) ? $_POST['confirm'] : '');
        if (!$f || !is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name'])) {
            $err = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
            flash('error', in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'حجم فایل از حد مجاز هاست بیشتر است.' : 'فایل پشتیبان انتخاب نشده یا بارگذاری نشد.');
            redirect('backup');
        }
        if ((int)$f['size'] > self::MAX_UPLOAD) {
            flash('error', 'حجم فایل بیش از حد مجاز است.');
            redirect('backup');
        }
        if ($confirm !== self::CONFIRM_WORD || !isset($_POST['ack'])) {
            flash('error', 'برای بازیابی، کلمه «' . self::CONFIRM_WORD . '» را تایپ و تیک تأیید را بزنید.');
            redirect('backup');
        }
        $path = self::tmpDir() . '/up-' . bin2hex(random_bytes(8)) . '.sql';
        if (!move_uploaded_file((string)$f['tmp_name'], $path)) {
            flash('error', 'ذخیره موقت فایل ممکن نشد (دسترسی نوشتن در storage را بررسی کنید).');
            redirect('backup');
        }
        try {
            $info = Backup::inspect($path);
        } catch (Throwable $e) {
            @unlink($path);
            flash('error', 'فایل معتبر نیست: ' . mb_substr($e->getMessage(), 0, 200) . ' هیچ تغییری انجام نشد.');
            redirect('backup');
        }
        $me = Auth::user();
        $safety = Backup::dir() . '/pre-restore-' . date('Ymd-His') . (Backup::gzipAvailable() ? '.sql.gz' : '.sql');
        try {
            Backup::toFile($safety);
        } catch (Throwable $e) {
            @unlink($path);
            flash('error', 'نسخه ایمنی قبل از بازیابی ساخته نشد؛ بازیابی انجام نشد. (' . mb_substr($e->getMessage(), 0, 120) . ')');
            redirect('backup');
        }
        try {
            $n = Backup::restore($path);
        } catch (Throwable $e) {
            error_log('restore failed: ' . $e->getMessage());
            $rolled = false;
            try {
                Backup::restore($safety);
                $rolled = true;
            } catch (Throwable $e2) {
                error_log('rollback failed: ' . $e2->getMessage());
            }
            @unlink($path);
            flash('error', 'بازیابی کامل نشد: ' . mb_substr($e->getMessage(), 0, 150) . ($rolled ? ' — اطلاعات قبلی به‌طور خودکار برگردانده شد.' : ' — نسخه ایمنی در storage/backups/' . basename($safety) . ' نگه داشته شد.'));
            redirect('backup');
        }
        @unlink($path);
        Backup::prune();
        set_setting('last_restore_at', now_sql());
        Activity::log('backup.restore', 'پایگاه داده از فایل پشتیبان (' . mb_substr((string)$info['created'], 0, 19) . '، نسخه ' . fa((string)$info['schema']) . ') بازیابی شد توسط ' . ($me['full_name'] ?? ''), 'backup');
        // The restored users table may not contain this admin any more: start a fresh sign-in.
        Auth::logout();
        session_start();
        flash('success', 'بازیابی انجام شد (' . fa((string)$n) . ' دستور). لطفاً دوباره وارد شوید.' . ((int)$info['schema'] < Migrator::LATEST ? ' فایل مربوط به نسخه قدیمی‌تر است؛ پس از ورود، به‌روزرسانی پایگاه داده را اجرا کنید.' : ''));
        redirect('auth/login');
    }

    public static function tmpDir(): string
    {
        $d = STORAGE_PATH . '/tmp';
        if (!is_dir($d)) {
            @mkdir($d, 0750, true);
        }
        // Clean up leftovers older than a day.
        foreach (glob($d . '/*') ?: [] as $f) {
            if (is_file($f) && filemtime($f) < time() - 86400) {
                @unlink($f);
            }
        }
        return $d;
    }

    private static function iniBytes(string $v): int
    {
        $v = trim($v);
        if ($v === '' || $v === '-1' || $v === '0') {
            return PHP_INT_MAX;
        }
        $n = (int)$v;
        switch (strtolower(substr($v, -1))) {
            case 'g':
                $n *= 1024;
                // no break
            case 'm':
                $n *= 1024;
                // no break
            case 'k':
                $n *= 1024;
        }
        return $n;
    }
}
