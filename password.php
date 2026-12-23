<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require_login();
csrf_verify();

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $current = (string) post('current_password');
    $new = (string) post('new_password');
    $confirm = (string) post('confirm_password');

    $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $hash = (string) $stmt->fetchColumn();

    if (!password_verify($current, $hash)) {
        $error = t('password_wrong');
    } elseif (strlen($new) < 6) {
        $error = t('password_short');
    } elseif ($new !== $confirm) {
        $error = t('password_mismatch');
    } else {
        $upd = db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $upd->execute([password_hash($new, PASSWORD_DEFAULT), (int) $_SESSION['user_id']]);
        flash_set('ok', t('password_changed'));
        redirect('password.php');
    }
}

$pageTitle = t('change_password');
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
    <div>
        <h1><span class="mark"></span><?= e(t('change_password')) ?></h1>
    </div>
</div>
<div class="card" style="max-width:480px">
    <?php if ($error): ?><div class="flash flash-err"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
        <?= csrf_field() ?>
        <div class="field" style="margin-bottom:12px">
            <label><?= e(t('current_password')) ?></label>
            <input type="password" name="current_password" required>
        </div>
        <div class="field" style="margin-bottom:12px">
            <label><?= e(t('new_password')) ?></label>
            <input type="password" name="new_password" required minlength="6">
        </div>
        <div class="field" style="margin-bottom:16px">
            <label><?= e(t('confirm_password')) ?></label>
            <input type="password" name="confirm_password" required minlength="6">
        </div>
        <button class="btn" type="submit"><?= e(t('save')) ?></button>
    </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
