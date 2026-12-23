<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'use_strict_mode' => true,
    ]);
}

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/categories.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

apply_language_switch();

$script = current_script();
$isInstall = $script === 'install.php';

if (!defined('UFUQ_INSTALL')) {
    if (!is_installed() && !$isInstall) {
        redirect('install.php');
    }
}

if (is_installed() && !$isInstall) {
    require_once __DIR__ . '/migrate.php';
    migrate_schema();
}
