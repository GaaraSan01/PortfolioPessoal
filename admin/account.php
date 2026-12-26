<?php
require_once __DIR__ . '/auth.php';
admin_auth_check();

$errors = [];
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
    $new = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
    $confirm = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

    if (!is_string($_POST['csrf_token'] ?? null) || !csrf_check()) {
        $errors[] = 'Token inválido. Tente novamente.';
    } else {
        try {
            $pdo = Database::getInstance();
            $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
            $stmt->execute([$_SESSION['admin_user_id'] ?? 0]);
            $hash = $stmt->fetchColumn();

            if (login_throttled($pdo, $ip)) {
                $errors[] = 'Muitas tentativas. Aguarde 15 minutos.';
            } elseif (!$hash || !password_verify($current, $hash)) {
                login_failed($pdo, $ip);
                $errors[] = 'A senha atual está incorreta.';
            } elseif (mb_strlen($new, 'UTF-8') < 12) {
                $errors[] = 'A nova senha deve ter pelo menos 12 caracteres.';
            } elseif ($new !== $confirm) {
                $errors[] = 'A confirmação não corresponde à nova senha.';
            } else {
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($new, PASSWORD_ARGON2ID), $_SESSION['admin_user_id']]);
                login_succeeded($pdo, $ip);
                session_regenerate_id(true);
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Senha alterada com sucesso.'];
                header('Location: ' . admin_url('account.php'));
                exit;
            }
        } catch (Exception $e) {
            error_log('Admin account: ' . $e->getMessage());
            $errors[] = 'Não foi possível alterar a senha.';
        }
    }
}

$pageTitle = 'Minha conta';
$page_title = 'Minha conta — Admin VH';
$body_class = 'admin-body';
include __DIR__ . '/partials/header.php';
?>
<div class="page-header">
    <div>
        <h2>Minha conta</h2>
        <p>Altere a senha de acesso ao painel.</p>
    </div>
</div>
<?php if ($flash): ?><div class="admin-alert <?= admin_e($flash['type']) ?>" role="status"><?= admin_e($flash['msg']) ?></div><?php endif; ?>
<?php if ($errors): ?><div class="admin-alert error" role="alert"><?= admin_e(implode(' ', $errors)) ?></div><?php endif; ?>
<form method="POST" class="admin-form">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <input type="text" name="username" value="<?= admin_e($_SESSION['admin_user'] ?? '') ?>" autocomplete="username" aria-label="Usuário" hidden>
    <div class="form-group">
        <label for="current-password">Senha atual</label>
        <input type="password" id="current-password" name="current_password" autocomplete="current-password" required>
    </div>
    <div class="form-group">
        <label for="new-password">Nova senha</label>
        <input type="password" id="new-password" name="new_password" autocomplete="new-password" minlength="12" required aria-describedby="password-help">
        <small id="password-help">Use pelo menos 12 caracteres.</small>
    </div>
    <div class="form-group">
        <label for="confirm-password">Confirmar nova senha</label>
        <input type="password" id="confirm-password" name="confirm_password" autocomplete="new-password" minlength="12" required>
    </div>
    <div class="form-actions"><button type="submit" class="btn-primary">Alterar senha</button></div>
</form>
<?php include __DIR__ . '/partials/footer.php'; ?>
