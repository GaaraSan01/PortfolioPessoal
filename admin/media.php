<?php
require_once __DIR__ . '/auth.php';
admin_auth_check();

$pdo = Database::getInstance();
$ajax = ($_POST['ajax'] ?? '') === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $errors = [];
    if (!is_string($_POST['csrf_token'] ?? null) || !csrf_check()) {
        $errors[] = admin_upload_overflow()
            ? 'O envio excedeu o tamanho permitido. ' . Media::limitText()
            : 'Token inválido. Tente novamente.';
    } elseif (($_POST['action'] ?? '') === 'upload') {
        $uploaded = [];
        $files = $_FILES['media'] ?? null;
        if ($files && is_array($files['name'] ?? null)) {
            foreach ($files['name'] as $i => $name) {
                $_FILES['_media'] = [
                    'name' => $name,
                    'type' => $files['type'][$i] ?? '',
                    'tmp_name' => $files['tmp_name'][$i] ?? '',
                    'error' => $files['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                    'size' => $files['size'][$i] ?? 0,
                ];
                $file = upload_image('_media', 'media_', $errors);
                if ($file) $uploaded[] = $file;
            }
            unset($_FILES['_media']);
        }
        if (!$uploaded && !$errors) $errors[] = 'Selecione ao menos uma imagem.';
        if ($ajax) {
            $selected = null;
            foreach (Media::files() as $item) {
                if ($uploaded && $item['name'] === $uploaded[0]) $selected = $item;
            }
            json(['files' => Media::files(), 'uploaded' => $selected, 'errors' => $errors], $errors && !$uploaded ? 422 : 200);
        }
        if ($uploaded) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => count($uploaded) . ' imagem(ns) enviada(s).'];
        }
    } elseif (($_POST['action'] ?? '') === 'delete') {
        $name = $_POST['name'] ?? '';
        if (!is_string($name) || !Media::validName($name) || !is_file(UPLOADS_PATH . '/' . $name)) {
            $errors[] = 'Imagem não encontrada.';
        } elseif (Media::inUse($pdo, $name)) {
            $errors[] = 'Esta imagem está em uso. Remova-a do conteúdo antes de excluí-la.';
        } else {
            Media::remove($name);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Imagem excluída.'];
        }
    } else {
        $errors[] = 'Ação inválida.';
    }

    if ($ajax) json(['errors' => $errors], 400);
    if ($errors) {
        $previous = $_SESSION['flash'] ?? null;
        $_SESSION['flash'] = [
            'type' => 'error',
            'msg' => implode(' ', $errors) . ($previous && $previous['type'] === 'success' ? ' ' . $previous['msg'] : ''),
        ];
    }
    header('Location: ' . admin_url('media.php'));
    exit;
}

$files = Media::files();
if (($_GET['format'] ?? '') === 'json') {
    header('Cache-Control: no-store');
    json(['files' => $files]);
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
if ($q !== '') {
    $files = array_values(array_filter($files, fn($f) => mb_stripos($f['name'], $q) !== false));
}
$pages = max(1, (int)ceil(count($files) / 24));
$page = max(1, min($pages, is_scalar($_GET['page'] ?? null) ? (int)$_GET['page'] : 1));
$visible = array_slice($files, ($page - 1) * 24, 24);

$pageTitle = 'Biblioteca de mídia';
$page_title = $pageTitle . ' — Admin VH';
$body_class = 'admin-body';
include __DIR__ . '/partials/header.php';
?>
<div class="page-header">
    <div>
        <h2>Biblioteca de mídia</h2>
        <p><?= count($files) ?> imagem(ns). Envie imagens para usar em projetos, posts e no compartilhamento do site.</p>
    </div>
</div>

<?php if ($flash): ?>
    <div class="admin-alert <?= admin_e($flash['type']) ?>"><?= admin_e($flash['msg']) ?></div>
<?php endif; ?>

<form method="POST" class="admin-form form-section" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <input type="hidden" name="action" value="upload">
    <div class="form-group">
        <label for="media-upload">Enviar imagens</label>
        <input type="file" id="media-upload" name="media[]" accept="image/jpeg,image/png,image/gif,image/webp,image/avif" multiple required>
        <small><?= Media::limitText() ?> As imagens são otimizadas automaticamente quando o servidor oferece suporte.</small>
    </div>
    <button type="submit" class="btn-primary">Enviar</button>
</form>

<form method="GET" class="admin-filters" role="search">
    <div class="form-group">
        <label for="media-q">Buscar pelo nome do arquivo</label>
        <input type="search" id="media-q" name="q" value="<?= admin_e($q) ?>">
    </div>
    <div class="admin-filters-actions">
        <button type="submit" class="btn-primary">Buscar</button>
        <?php if ($q !== ''): ?><a class="btn-secondary" href="<?= admin_url('media.php') ?>">Limpar</a><?php endif; ?>
    </div>
</form>

<?php if (!$visible): ?>
    <div class="empty-state"><p><?= $q !== '' ? 'Nenhuma imagem encontrada.' : 'Nenhuma imagem enviada ainda.' ?></p></div>
<?php else: ?>
<div class="media-grid">
    <?php foreach ($visible as $file): $used = Media::inUse($pdo, $file['name']); ?>
    <article class="media-card">
        <a href="<?= admin_e($file['url']) ?>" target="_blank" rel="noopener">
            <img src="<?= admin_e($file['thumb']) ?>" alt="<?= admin_e($file['name']) ?>" loading="lazy">
        </a>
        <div class="media-card-info">
            <strong title="<?= admin_e($file['name']) ?>"><?= admin_e($file['name']) ?></strong>
            <small><?= Media::size($file['size']) ?> · <?= $used ? 'Em uso' : 'Sem uso' ?></small>
            <div class="media-actions">
                <button type="button" class="btn-sm" data-copy="<?= admin_e($file['name']) ?>">Copiar nome</button>
                <?php if (!$used): ?>
                <form method="POST" data-confirm="Excluir esta imagem permanentemente?">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="name" value="<?= admin_e($file['name']) ?>">
                    <button type="submit" class="btn-sm danger">Excluir</button>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </article>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($pages > 1): ?>
<nav class="admin-pagination" aria-label="Paginação">
    <?php if ($page > 1): ?><a class="btn-sm" href="?<?= admin_e(http_build_query(['q' => $q, 'page' => $page - 1])) ?>">← Anterior</a><?php endif; ?>
    <span>Página <?= $page ?> de <?= $pages ?></span>
    <?php if ($page < $pages): ?><a class="btn-sm" href="?<?= admin_e(http_build_query(['q' => $q, 'page' => $page + 1])) ?>">Próxima →</a><?php endif; ?>
</nav>
<?php endif; ?>
<?php include __DIR__ . '/partials/footer.php'; ?>
