<?php
declare(strict_types=1);

/** In-app notification center for staff (v4). Every query is scoped to the signed-in user. */
final class NotificationsController
{
    public function index(): void
    {
        $uid = Auth::id();
        view('notifications/index', ['title' => 'اعلان‌ها', 'nav' => 'notifications', 'rows' => Notify::forUser($uid), 'unread' => Notify::unreadCount($uid)]);
    }

    /** Mark one (id) or all as read; with ?go=1 follow the notification's link afterwards. */
    public function read(): void
    {
        require_post();
        $uid = Auth::id();
        $id = (int)post_num('id');
        if ($id) {
            DB::run('UPDATE {notifications} SET read_at = COALESCE(read_at, ?) WHERE id = ? AND user_id = ?', [now_sql(), $id, $uid]);
            if (isset($_POST['go'])) {
                $link = DB::value('SELECT link FROM {notifications} WHERE id = ? AND user_id = ?', [$id, $uid]);
                header('Location: ' . Notify::href($link === null ? null : (string)$link), true, 303);
                exit;
            }
        } else {
            DB::run('UPDATE {notifications} SET read_at = ? WHERE user_id = ? AND read_at IS NULL', [now_sql(), $uid]);
        }
        if (wants_json()) {
            json_out(['ok' => true, 'unread' => Notify::unreadCount($uid)]);
        }
        redirect('notifications');
    }

    /** Unread count for the bell (polled by app.js every few minutes; also keeps kiosk sessions alive). */
    public function count(): void
    {
        json_out(['unread' => Notify::unreadCount(Auth::id())]);
    }
}
