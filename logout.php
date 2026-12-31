<?php
require_once __DIR__ . '/app/bootstrap.php';

$token = (string) ($_GET['t'] ?? '');
if ($token !== '' && !empty($_SESSION['_csrf']) && hash_equals($_SESSION['_csrf'], $token)) {
    logout_user();
    session_start();
    flash_success('از حساب کاربری خارج شدید.');
}
redirect('login.php');
