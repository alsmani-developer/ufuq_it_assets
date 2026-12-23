<?php

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function flash_set(string $type, string $msg): void
{
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function flash_get(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

function is_installed(): bool
{
    return is_file(dirname(__DIR__) . '/config/installed.lock');
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function location_display_name(array $location): string
{
    if (lang() === 'ar') {
        return $location['name_ar'] !== '' ? $location['name_ar'] : $location['name_en'];
    }
    return $location['name_en'] !== '' ? $location['name_en'] : $location['name_ar'];
}

function parse_appendix($value): array
{
    if (is_array($value)) {
        return array_values(array_filter(array_map('strval', $value)));
    }
    if (!is_string($value) || $value === '') {
        return [];
    }
    return array_values(array_filter(array_map('trim', explode(',', $value))));
}

function format_appendix(array $items): string
{
    $labels = [];
    $opts = appendix_options();
    foreach ($items as $key) {
        if (isset($opts[$key])) {
            $labels[] = t($opts[$key]);
        }
    }
    return implode(', ', $labels);
}

function current_script(): string
{
    return basename(parse_url($_SERVER['SCRIPT_NAME'] ?? '', PHP_URL_PATH) ?: '');
}

function lang_url(string $lang): string
{
    $query = $_GET;
    $query['lang'] = $lang;
    $script = current_script() ?: 'index.php';
    return $script . '?' . http_build_query($query);
}

function nav_active(string $file): string
{
    return current_script() === $file ? ' is-active' : '';
}

function nav_places_active(): string
{
    return current_script() === 'locations.php' ? ' is-active' : '';
}

function post(string $key, $default = '')
{
    return $_POST[$key] ?? $default;
}

function get_param(string $key, $default = '')
{
    return $_GET[$key] ?? $default;
}
