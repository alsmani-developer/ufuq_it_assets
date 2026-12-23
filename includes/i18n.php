<?php

function lang(): string
{
    return ($_SESSION['lang'] ?? 'en') === 'ar' ? 'ar' : 'en';
}

function is_rtl(): bool
{
    return lang() === 'ar';
}

function t(string $key, array $replace = []): string
{
    static $dict = null;
    if ($dict === null) {
        $file = dirname(__DIR__) . '/lang/' . lang() . '.php';
        $dict = is_file($file) ? require $file : [];
    }
    $text = $dict[$key] ?? $key;
    foreach ($replace as $k => $v) {
        $text = str_replace(':' . $k, (string) $v, $text);
    }
    return $text;
}

function apply_language_switch(): void
{
    if (!isset($_GET['lang'])) {
        return;
    }
    $_SESSION['lang'] = ($_GET['lang'] === 'ar') ? 'ar' : 'en';
    $query = $_GET;
    unset($query['lang']);
    $script = basename(parse_url($_SERVER['SCRIPT_NAME'] ?? '', PHP_URL_PATH) ?: 'index.php');
    $target = $script . ($query ? ('?' . http_build_query($query)) : '');
    header('Location: ' . $target);
    exit;
}
