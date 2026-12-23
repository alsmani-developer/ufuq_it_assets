<?php
$pageTitle = $pageTitle ?? t('app_name');
$authPage = $authPage ?? false;
$printPage = $printPage ?? false;
$currentType = (string) get_param('type');
if ($currentType === '' && isset($location) && is_array($location) && !empty($location['type'])) {
    $currentType = (string) $location['type'];
}
?><!DOCTYPE html>
<html lang="<?= e(lang()) ?>" dir="<?= is_rtl() ? 'rtl' : 'ltr' ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> — UFUQ</title>
    <link rel="icon" href="assets/img/logo.jpg">
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="<?= $authPage ? 'is-auth' : '' ?><?= $printPage ? ' is-print' : '' ?>">
<?php if (!$authPage && !$printPage): ?>
<header class="topbar">
    <a class="brand" href="index.php">
        <img src="assets/img/logo.jpg" alt="UFUQ">
        <span>
            <strong><?= e(t('brand_ar')) ?> / <?= e(t('brand')) ?></strong>
            <small><?= e(t('app_name')) ?></small>
        </span>
    </a>
    <nav class="nav">
        <a class="<?= nav_active('index.php') ?>" href="index.php"><?= e(t('dashboard')) ?></a>
        <div class="nav-drop">
            <a class="nav-parent<?= nav_places_active() ?>" href="locations.php?type=branch"><?= e(t('places_menu')) ?></a>
            <div class="nav-menu">
                <?php foreach (location_types() as $key => $_label): ?>
                    <a class="<?= $currentType === $key && current_script() === 'locations.php' ? 'is-active' : '' ?>" href="<?= e(locations_url($key)) ?>"><?= e(t('screen_' . $key)) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <a class="<?= nav_active('inventory.php') ?>" href="inventory.php"><?= e(t('inventory')) ?></a>
        <a class="<?= nav_active('reports.php') ?>" href="reports.php"><?= e(t('reports')) ?></a>
    </nav>
    <div class="top-tools">
        <a class="lang<?= lang() === 'en' ? ' is-on' : '' ?>" href="<?= e(lang_url('en')) ?>">EN</a>
        <a class="lang<?= lang() === 'ar' ? ' is-on' : '' ?>" href="<?= e(lang_url('ar')) ?>">ع</a>
        <a href="password.php"><?= e(t('change_password')) ?></a>
        <span class="who"><?= e(current_username()) ?></span>
        <a class="btn btn-ghost" href="logout.php"><?= e(t('logout')) ?></a>
    </div>
</header>
<?php endif; ?>
<main class="wrap<?= $authPage ? ' wrap-auth' : '' ?><?= $printPage ? ' wrap-print' : '' ?>">
<?php if ($flash = flash_get()): ?>
    <div class="flash flash-<?= e($flash['type']) ?>"><?= e($flash['msg']) ?></div>
<?php endif; ?>
