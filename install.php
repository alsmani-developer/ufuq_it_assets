<?php

declare(strict_types=1);

define('UFUQ_INSTALL', true);

require __DIR__ . '/includes/bootstrap.php';

$pageTitle = t('install_title');
$authPage = true;
$error = '';

if (is_installed()) {
    require __DIR__ . '/includes/header.php';
    echo '<div class="card auth-card">';
    echo '<img src="assets/img/logo.jpg" alt="UFUQ">';
    echo '<h1>UFUQ</h1>';
    echo '<p class="sub">' . e(t('already_installed')) . '</p>';
    echo '<a class="btn" href="login.php">' . e(t('go_login')) . '</a>';
    echo '</div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

function valid_ident(string $name): bool
{
    return (bool) preg_match('/^[A-Za-z0-9_]+$/', $name);
}

function mysql_statements(string $sql): array
{
    $sql = preg_replace('~/\*.*?\*/~s', '', $sql) ?? $sql;
    $buffer = '';
    $statements = [];
    foreach (explode("\n", $sql) as $line) {
        if (preg_match('/^\s*--/', $line)) {
            continue;
        }
        $buffer .= $line . "\n";
        if (str_ends_with(rtrim($line), ';')) {
            $statements[] = trim($buffer);
            $buffer = '';
        }
    }
    return array_values(array_filter($statements));
}

function write_php_config(array $config): void
{
    $export = var_export($config, true);
    $code = "<?php\nreturn {$export};\n";
    $ok = file_put_contents(__DIR__ . '/config/database.php', $code);
    if ($ok === false) {
        throw new RuntimeException('Cannot write config/database.php');
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verify();
    $host = trim((string) post('host', '127.0.0.1'));
    $port = trim((string) post('port', '3306'));
    $name = trim((string) post('name', 'ufuq_it_assets'));
    $user = trim((string) post('user', 'root'));
    $pass = (string) post('pass', '');
    $adminUser = trim((string) post('admin_user', 'admin'));
    $adminPass = (string) post('admin_pass', '');

    try {
        if (!extension_loaded('pdo_mysql')) {
            throw new RuntimeException(t('missing_pdo'));
        }
        if (!valid_ident($name)) {
            throw new RuntimeException(t('invalid_db_name'));
        }
        if ($adminUser === '' || strlen($adminPass) < 6) {
            throw new RuntimeException(t('password_short'));
        }

        $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
        $pdo = null;
        try {
            $pdo = new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", $user, $pass, $opts);
        } catch (Throwable $connectNamed) {
            $pdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, $opts);
            try {
                $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            } catch (Throwable $createErr) {
                throw new RuntimeException($connectNamed->getMessage());
            }
            $pdo->exec("USE `{$name}`");
        }

        $schema = file_get_contents(__DIR__ . '/sql/schema.sql');
        if ($schema === false) {
            throw new RuntimeException('schema.sql is missing');
        }
        foreach (mysql_statements($schema) as $stmt) {
            $pdo->exec($stmt);
        }

        $hash = password_hash($adminPass, PASSWORD_DEFAULT);
        $exists = $pdo->prepare('SELECT id FROM users WHERE username = ?');
        $exists->execute([$adminUser]);
        if ($exists->fetch()) {
            $upd = $pdo->prepare('UPDATE users SET password_hash = ? WHERE username = ?');
            $upd->execute([$hash, $adminUser]);
        } else {
            $ins = $pdo->prepare('INSERT INTO users (username, password_hash) VALUES (?, ?)');
            $ins->execute([$adminUser, $hash]);
        }

        write_php_config([
            'host' => $host,
            'port' => $port,
            'name' => $name,
            'user' => $user,
            'pass' => $pass,
            'charset' => 'utf8mb4',
        ]);
        file_put_contents(__DIR__ . '/config/installed.lock', date('c') . PHP_EOL);

        flash_set('ok', t('install_ok'));
        redirect('login.php');
    } catch (Throwable $e) {
        $error = t('install_error', ['error' => $e->getMessage()]);
    }
}

require __DIR__ . '/includes/header.php';
?>
<div class="card auth-card">
    <img src="assets/img/logo.jpg" alt="UFUQ">
    <h1>UFUQ / أفق</h1>
    <p class="sub"><?= e(t('install_hint')) ?></p>
    <?php if ($error): ?><div class="flash flash-err"><?= e($error) ?></div><?php endif; ?>
    <form method="post" autocomplete="off">
        <?= csrf_field() ?>
        <div class="field"><label><?= e(t('db_host')) ?></label><input name="host" value="<?= e(post('host', '127.0.0.1')) ?>" required></div>
        <div class="field"><label><?= e(t('db_port')) ?></label><input name="port" value="<?= e(post('port', '3306')) ?>" required></div>
        <div class="field"><label><?= e(t('db_name')) ?></label><input name="name" value="<?= e(post('name', 'ufuq_it_assets')) ?>" required></div>
        <div class="field"><label><?= e(t('db_user')) ?></label><input name="user" value="<?= e(post('user', 'root')) ?>" required></div>
        <div class="field"><label><?= e(t('db_pass')) ?></label><input name="pass" type="password" value="<?= e(post('pass')) ?>"></div>
        <div class="field"><label><?= e(t('admin_user')) ?></label><input name="admin_user" value="<?= e(post('admin_user', 'admin')) ?>" required></div>
        <div class="field"><label><?= e(t('admin_pass')) ?></label><input name="admin_pass" type="password" required minlength="6"></div>
        <button class="btn" type="submit"><?= e(t('install')) ?></button>
    </form>
    <div class="auth-langs">
        <a href="install.php?lang=en">English</a>
        <a href="install.php?lang=ar">العربية</a>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php';