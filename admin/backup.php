<?php
require_once __DIR__ . '/auth.php';
admin_auth_check();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf_token'] ?? null) || !csrf_check()) {
        $errors[] = 'Token inválido. Tente novamente.';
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
<form method="POST" class="admin-form form-section">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <p class="form-section-hint">O arquivo ZIP contém os projetos, posts, galerias, configurações e mensagens em <code>database.json</code>, além das imagens na pasta <code>uploads/</code>.</p>
    <p class="form-section-hint">Guarde o arquivo em local seguro, pois ele contém dados pessoais das mensagens. A conta de administrador e as configurações do arquivo <code>.env</code> não fazem parte deste backup.</p>
    <button type="submit" class="btn-primary">Baixar backup</button>
</form>
<?php include __DIR__ . '/partials/footer.php'; ?>
