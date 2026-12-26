<?php
require_once __DIR__ . '/auth.php';
admin_auth_check();

$errors = [];
$success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf_token'] ?? null) || !csrf_check()) {
        $errors[] = admin_upload_overflow()
            ? 'O envio excedeu o tamanho permitido. ' . Media::limitText()
            : 'Token inválido. Tente novamente.';
    } elseif (isset($_FILES['backup'])) {
        $file = $_FILES['backup'];
        try {
            if (!is_array($file) || ($file['error'] ?? null) !== UPLOAD_ERR_OK
                || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
                throw new DomainException('Selecione um arquivo ZIP de backup dentro do limite de envio.');
            }
            Backup::restore(Database::getInstance(), $file['tmp_name']);
            $success = 'Backup restaurado com sucesso.';
        } catch (DomainException $e) {
            $errors[] = $e->getMessage();
        } catch (Throwable $e) {
            error_log('Admin restore: ' . $e->getMessage());
            $errors[] = 'Não foi possível restaurar o backup.';
        }
    } else {
        try {
            $path = Backup::create(Database::getInstance());
            session_write_close();
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="portfolio-backup-' . date('Y-m-d-His') . '.zip"');
            header('Content-Length: ' . filesize($path));
            header('Cache-Control: no-store');
            readfile($path);
            @unlink($path);
            exit;
        } catch (Throwable $e) {
            error_log('Admin backup: ' . $e->getMessage());
            $errors[] = 'Não foi possível gerar o backup. Tente novamente.';
        }
    }
}

$pageTitle = 'Backup';
$page_title = 'Backup — Admin VH';
$body_class = 'admin-body';
include __DIR__ . '/partials/header.php';
?>
<div class="page-header">
    <div>
        <h2>Backup</h2>
        <p>Baixe uma cópia do conteúdo e das imagens do portfólio.</p>
    </div>
</div>
<?php if ($errors): ?><div class="admin-alert error" role="alert"><?= admin_e(implode(' ', $errors)) ?></div><?php endif; ?>
<?php if ($success): ?><div class="admin-alert success" role="status"><?= admin_e($success) ?></div><?php endif; ?>
<form method="POST" class="admin-form form-section">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <p class="form-section-hint">O arquivo ZIP contém os projetos, posts, galerias, configurações e mensagens em <code>database.json</code>, além das imagens na pasta <code>uploads/</code>.</p>
    <p class="form-section-hint">Guarde o arquivo em local seguro, pois ele contém dados pessoais das mensagens. A conta de administrador e as configurações do arquivo <code>.env</code> não fazem parte deste backup.</p>
    <button type="submit" class="btn-primary">Baixar backup</button>
</form>
<form method="POST" class="admin-form form-section" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <div class="form-group">
        <label for="backup-file">Restaurar backup</label>
        <input type="file" id="backup-file" name="backup" accept=".zip,application/zip" required>
        <small>Envie o ZIP gerado por este painel. A restauração só é permitida em um site sem conteúdo e mantém a conta de administrador atual. Limite de <?= Media::size(Media::limits()['file']) ?>.</small>
    </div>
    <button type="submit" class="btn-primary">Restaurar backup</button>
</form>
<?php include __DIR__ . '/partials/footer.php'; ?>
