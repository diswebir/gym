<?php
declare(strict_types=1);

/** One-click schema upgrade after new files were uploaded over an older install. */
final class SystemController
{
    public function upgrade(): void
    {
        if (!Migrator::pending()) {
            redirect('dashboard');
        }
        view('system/upgrade', [
            'title' => 'به‌روزرسانی پایگاه داده', 'nav' => '',
            'current' => Migrator::current(), 'latest' => Migrator::LATEST, 'steps' => array_keys(Migrator::steps()),
        ], 'layout/guest');
    }

    public function migrate(): void
    {
        require_post();
        try {
            $applied = Migrator::run();
            Activity::log('system.upgrade', 'پایگاه داده به نسخه ' . Migrator::LATEST . ' به‌روزرسانی شد');
            flash('success', $applied
                ? 'به‌روزرسانی انجام شد. نسخه پایگاه داده: ' . fa((string)Migrator::LATEST)
                : 'پایگاه داده از قبل به‌روز بود.');
            redirect('dashboard');
        } catch (Throwable $e) {
            error_log('Migration failed: ' . $e->getMessage());
            flash('error', 'به‌روزرسانی کامل نشد: ' . mb_substr($e->getMessage(), 0, 200) . ' — اطلاعات شما حذف نشده است؛ مشکل را برطرف و دوباره اجرا کنید.');
            redirect('system/upgrade');
        }
    }
}
