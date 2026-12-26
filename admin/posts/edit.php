<?php
require_once dirname(__DIR__) . '/auth.php';
admin_auth_check();

$id     = $_GET['id'] ?? null;
$post   = null;
$isEdit = false;
$errors = [];

if ($id) {
    $pdo = Database::getInstance();
    $stmt = $pdo->prepare("SELECT * FROM posts WHERE id = ?");
    $stmt->execute([$id]);
    $post = $stmt->fetch();
    if ($post) {
        $isEdit = true;
    } else {
        header('Location: ' . admin_url('posts/index.php')); exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) { $errors[] = admin_upload_overflow() ? 'O envio excedeu o tamanho permitido. ' . Media::limitText() : 'Token inválido.'; goto render; }

    $title        = trim($_POST['title'] ?? '');
    $category     = trim($_POST['category'] ?? '');
    $date_iso     = trim($_POST['date_iso'] ?? date('Y-m-d'));
    $date_display = format_post_date($date_iso);
    $excerpt      = trim($_POST['excerpt'] ?? '');
    $content      = $_POST['content'] ?? '';
    $reading_time = admin_reading_time(is_string($content) ? $content : '');
    $status       = in_array($_POST['status'] ?? '', ['published', 'draft'], true) ? $_POST['status'] : 'draft';

    if (!$title)   $errors[] = 'Título é obrigatório.';
    if (!$date_display) $errors[] = 'Data inválida.';
    if (!$excerpt) $errors[] = 'Resumo é obrigatório.';
    if (!$content) $errors[] = 'Conteúdo é obrigatório.';

    if (empty($errors)) {
        try {
            $pdo = Database::getInstance();
            $pdo->beginTransaction();
            if ($isEdit) {
                // Slug fica fixo na edição para não quebrar URLs já publicadas
                $stmt = $pdo->prepare("UPDATE posts SET title = ?, category = ?, date = ?, date_iso = ?, excerpt = ?, content = ?, reading_time = ?, status = ? WHERE id = ?");
                $stmt->execute([
                    $title,
                    $category,
                    $date_display,
                    $date_iso,
                    $excerpt,
                    $content,
                    $reading_time,
                    $status,
                    $id
                ]);
            } else {
                // id gerado pelo banco
                $stmt = $pdo->prepare("INSERT INTO posts (slug, title, category, date, date_iso, excerpt, content, reading_time, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    unique_slug($pdo, 'posts', generate_slug($title)),
                    $title,
                    $category,
                    $date_display,
                    $date_iso,
                    $excerpt,
                    $content,
                    $reading_time,
                    $status,
                    date('Y-m-d H:i:s')
                ]);
                $id = $pdo->lastInsertId();
            }
            Seo::save(seo_fields_from_post("post.$id"));
            $pdo->commit();
            $_SESSION['admin_saved_form'] = 'posts:' . ($isEdit ? $id : 'new');
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Post salvo com sucesso.'];
            header('Location: ' . admin_url('posts/index.php'));
            exit;
        } catch (Exception $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            if (!$isEdit) $id = null;
            error_log('Admin posts save: ' . $e->getMessage());
            $errors[] = 'Erro ao salvar no banco de dados.';
        }
    }
}

render:
// Em erro, mantém o que foi digitado
if ($_SERVER['REQUEST_METHOD'] === 'POST') $post = $_POST + ($post ?? []);
$pageTitle = $isEdit ? 'Editar Post' : 'Novo Post';
?>
<?php
$page_title = $pageTitle . ' — Admin VH';
$body_class = 'admin-body';
$extra_head = '<link rel="stylesheet" href="' . htmlspecialchars(asset('css/blog-tabs.css'), ENT_QUOTES, 'UTF-8') . '">';
include dirname(__DIR__) . '/partials/header.php';
?>

        <div class="page-header">
            <div>
                <a href="<?= admin_url('posts/index.php') ?>" class="back-link-admin">← Posts</a>
                <h2><?= htmlspecialchars($pageTitle) ?></h2>
            </div>
        </div>

        <?php if ($errors): ?>
        <div class="admin-alert error"><?= implode('<br>', array_map('htmlspecialchars', $errors)) ?></div>
        <?php endif; ?>

        <form method="POST" class="admin-form" id="postForm" data-autosave="posts:<?= $isEdit ? (int)$id : 'new' ?>">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">

            <div class="form-grid-2">
                <div class="form-group" style="grid-column: 1/-1;">
                    <label for="post-title">Título *</label>
                    <input type="text" id="post-title" name="title" value="<?= htmlspecialchars($post['title'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label for="post-category">Categoria</label>
                    <input type="text" id="post-category" name="category" placeholder="Tecnologia, Design, Dev..." value="<?= htmlspecialchars($post['category'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="post-status">Status</label>
                    <select id="post-status" name="status">
                        <option value="published" <?= ($post['status'] ?? ($isEdit ? 'published' : 'draft')) === 'published' ? 'selected' : '' ?>>Publicado</option>
                        <option value="draft"     <?= ($post['status'] ?? ($isEdit ? 'published' : 'draft')) === 'draft' ? 'selected' : '' ?>>Rascunho</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="post-date_iso">Data de publicação</label>
                    <input type="date" id="post-date_iso" name="date_iso" value="<?= htmlspecialchars($post['date_iso'] ?? date('Y-m-d')) ?>">
                </div>
                <div class="form-group">
                    <label for="post-reading_time">Tempo de leitura (minutos)</label>
                    <input type="number" id="post-reading_time" name="reading_time" readonly value="<?= admin_reading_time(is_string($post['content'] ?? null) ? $post['content'] : '') ?>">
                    <small>Calculado automaticamente ao salvar.</small>
                </div>
            </div>

            <div class="form-group">
                <label for="post-excerpt">Resumo / Excerpt *</label>
                <textarea id="post-excerpt" name="excerpt" rows="3"><?= htmlspecialchars($post['excerpt'] ?? '') ?></textarea>
            </div>

            <!-- Editor Markdown com Preview -->
            <div class="form-group">
                <div class="editor-header">
                    <label for="markdownInput">Conteúdo em Markdown *</label>
                    <div class="editor-tabs">
                        <button type="button" class="tab-btn active" data-tab="write">Escrever</button>
                        <button type="button" class="tab-btn" data-tab="preview">Preview</button>
                    </div>
                </div>
                <div class="markdown-toolbar" role="toolbar" aria-label="Formatar Markdown">
                    <button type="button" class="btn-sm" data-md="heading">Título</button>
                    <button type="button" class="btn-sm" data-md="bold"><strong>Negrito</strong></button>
                    <button type="button" class="btn-sm" data-md="italic"><em>Itálico</em></button>
                    <button type="button" class="btn-sm" data-md="list">Lista</button>
                    <button type="button" class="btn-sm" data-md="link">Link</button>
                    <button type="button" class="btn-sm" data-media-pick="markdown">Imagem</button>
                    <button type="button" class="btn-sm" data-md="code">Código</button>
                    <button type="button" class="btn-sm" data-md="quote">Citação</button>
                    <button type="button" class="btn-sm" data-md="tabs">Abas</button>
                </div>
                <div class="editor-container">
                    <div class="editor-pane write-pane active">
                        <textarea name="content" id="markdownInput" rows="24" placeholder="# Seu título

Seu conteúdo em Markdown aqui...

## Subtítulo

Parágrafo com **negrito** e *itálico*.

```javascript
console.log('Exemplo de código');
```"><?= htmlspecialchars($post['content'] ?? '') ?></textarea>
                    </div>
                    <div class="editor-pane preview-pane" id="markdownPreview">
                        <div class="preview-content post-body" data-preview-url="<?= htmlspecialchars(admin_url('posts/preview.php'), ENT_QUOTES, 'UTF-8') ?>"></div>
                    </div>
                </div>
                <small>Suporte completo a Markdown: títulos, negrito, listas, links, código e blockquotes.
                    Para criar abas, use <code>:::tabs Título</code>, inicie cada aba com <code>:::tab Nome</code> e termine com <code>:::</code>, cada marcador em sua própria linha.</small>
            </div>

            <?php
            $seoKey = $isEdit ? "post.$id" : null;
            $seoUrl = rtrim(BASE_URL, '/') . '/blog/post/' . ($post['slug'] ?? '…');
            $seoTitleSuffix = ' | Blog';
            $seoDescFallback = 'excerpt';
            include dirname(__DIR__) . '/partials/seo-fields.php';
            ?>

            <div class="form-actions">
                <button type="submit" class="btn-primary"><?= $isEdit ? 'Salvar Alterações' : 'Salvar Post' ?></button>
                <a href="<?= admin_url('posts/index.php') ?>" class="btn-secondary">Cancelar</a>
            </div>
        </form>
<?php 
$extra_js = '<script src="' . htmlspecialchars(asset('js/blog-tabs.js'), ENT_QUOTES, 'UTF-8') . '"></script>';
include dirname(__DIR__) . '/partials/footer.php'; 
?>