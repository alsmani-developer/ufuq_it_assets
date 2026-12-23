<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

if (!empty($_SESSION['user_id'])) {
    redirect('index.php');
}

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verify();
    $username = trim((string) post('username'));
    $password = (string) post('password');
    if (!attempt_login($username, $password)) {
        $error = t('invalid_login');
    } else {
        redirect('index.php');
    }
}

$pageTitle = t('login_title');
$authPage = true;
require __DIR__ . '/includes/header.php';
?>
<div class="card auth-card">
    <img src="assets/img/logo.jpg" alt="UFUQ">
    <h1>UFUQ / أفق</h1>
    <p class="sub"><?= e(t('login_hint')) ?></p>
    <?php if ($error): ?><div class="flash flash-err"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
        <?= csrf_field() ?>
        <div class="field">
            <label><?= e(t('username')) ?></label>
            <input name="username" value="<?= e(post('username')) ?>" required autofocus>
        </div>
        <div class="field">
            <label><?= e(t('password')) ?></label>
            <input name="password" type="password" required>
        </div>
        <button class="btn" type="submit"><?= e(t('sign_in')) ?></button>
    </form>
    <div class="auth-langs">
        <a href="<?= e(lang_url('en')) ?>">English</a>
        <a href="<?= e(lang_url('ar')) ?>">العربية</a>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
