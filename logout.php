<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
logout_user();
session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'use_strict_mode' => true,
]);
redirect('login.php');
