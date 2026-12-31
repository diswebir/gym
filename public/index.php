<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once ROOT_DIR . '/app/controllers.php';

$route = trim((string)($_GET['r'] ?? ''), '/');
if ($route === '') {
    $route = is_installed() ? 'dashboard' : 'install';
}

// The installer is the only public route until installation is complete.
if (!is_installed() && $route !== 'install') {
    $route = 'install';
}
if (is_installed() && $route === 'install') {
    $allowCompletion = !empty($_SESSION['install_complete']) && (int)($_GET['step'] ?? 0) === 4;
    if (!$allowCompletion) {
        redirect('dashboard');
    }
}

handle_route($route);
