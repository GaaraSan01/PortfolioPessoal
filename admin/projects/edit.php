<?php
require_once dirname(__DIR__) . '/auth.php';
admin_auth_check();

$id = $_GET['id'] ?? null;
$project = null;
$isEdit = false;
$errors = [];

// Carregar para edição
if ($id) {
    $pdo = Database::getInstance();
    $stmt = $pdo->prepare("SELECT * FROM projects WHERE id = ?");
    $stmt->execute([$id]);
    $project = $stmt->fetch();
    if ($project) {
        $project['technologies'] = json_decode($project['technologies'] ?? '[]', true) ?: [];
        $isEdit = true;
    } else {
        header('Location: ' . admin_url('projects/index.php'));
        exit;
    }
}

$display = ProjectDisplay::get(Database::getInstance(), $isEdit ? $id : null);
$originalGallery = $isEdit
    ? ProjectGallery::get(Database::getInstance(), $id)
    : ['mode' => 'grid', 'images' => []];

// Processar POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors[] = admin_upload_overflow()
            ? 'O envio excedeu o tamanho permitido. ' . Media::limitText()
            : 'Token inválido. Tente novamente.';
        goto render;
    }

    $title = trim($_POST['title'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $year = trim($_POST['year'] ?? date('Y'));
    $description = trim($_POST['description'] ?? '');
    $long_desc = trim($_POST['long_description'] ?? '');
    $image = trim($_POST['image'] ?? '');
    $url = trim($_POST['url'] ?? '');
    $technologies = array_filter(array_map('trim', explode(',', $_POST['technologies'] ?? '')));
    $status = in_array($_POST['status'] ?? '', ['published', 'draft'], true) ? $_POST['status'] : 'draft';
    $oldImage = $project['image'] ?? null;
    $uploaded = false;

    if (!$title)
        $errors[] = 'Título é obrigatório.';
    if (!$category)
        $errors[] = 'Categoria é obrigatória.';
    if (!valid_project_url($url))
        $errors[] = 'URL inválida: use um endereço http:// ou https://.';

    if (isset($_POST['display_present'])) {
        $order = $_POST['sort_order'] ?? '0';
        $order = $order === '' ? '0' : $order;
        if (!is_string($order) || !ctype_digit($order) || (int)$order > 99999) {
            $errors[] = 'A ordem do projeto deve ser um número entre 0 e 99999.';
        } else {
            $display = ['featured' => !empty($_POST['featured']) ? 1 : 0, 'sort_order' => (int)$order];
        }
    }

    $newGalleryFiles = [];
    $gallery = $originalGallery;
    if (empty($errors)) {
        $gallery = project_gallery_from_post($originalGallery, $errors, $newGalleryFiles);
    }

    if (empty($errors) && ($file = upload_image('image_file', 'proj_', $errors))) {
        $image = $file;
        $uploaded = true;
    }

    if (!empty($errors)) {
        foreach ($newGalleryFiles as $file) {
            Media::remove($file);
        }
    }

    if (empty($errors)) {
        $projectSaved = false;
        try {
            $pdo = Database::getInstance();
            $pdo->beginTransaction();
            if ($isEdit) {
                // Atualizar existente
                // Slug fica fixo na edição para não quebrar URLs já publicadas
                $stmt = $pdo->prepare("UPDATE projects SET title = ?, category = ?, year = ?, image = ?, description = ?, long_description = ?, technologies = ?, url = ?, status = ? WHERE id = ?");
                $stmt->execute([
                    $title,
                    $category,
                    $year,
                    $image,
                    $description,
                    $long_desc,
                    json_encode(array_values($technologies)),
                    $url,
                    $status,
                    $id
                ]);
            } else {
                // Novo projeto (id gerado pelo banco)
                $stmt = $pdo->prepare("INSERT INTO projects (slug, title, category, year, image, description, long_description, technologies, url, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    unique_slug($pdo, 'projects', generate_slug($title)),
                    $title,
                    $category,
                    $year,
                    $image,
                    $description,
                    $long_desc,
                    json_encode(array_values($technologies)),
                    $url,
                    $status,
                    date('Y-m-d H:i:s')
                ]);
                $id = $pdo->lastInsertId();
            }
            ProjectGallery::save($pdo, $id, $gallery);
            ProjectDisplay::save($pdo, $id, $display['featured'], $display['sort_order']);
            Seo::save(seo_fields_from_post("project.$id"));
            $pdo->commit();
            $projectSaved = true;

            if ($isEdit && $uploaded && $oldImage && $oldImage !== $image) {
                delete_upload($pdo, $oldImage);
            }
            $remaining = array_column($gallery['images'], 'src');
            foreach (array_unique(array_column($originalGallery['images'], 'src')) as $oldGalleryImage) {
                if (!in_array($oldGalleryImage, $remaining, true)) {
                    delete_upload($pdo, $oldGalleryImage);
                }
            }

            $_SESSION['admin_saved_form'] = 'projects:' . ($isEdit ? $id : 'new');
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Projeto salvo com sucesso.'];
            header('Location: ' . admin_url('projects/index.php'));
            exit;
        } catch (Exception $e) {
            if (!$projectSaved) {
                if (isset($pdo) && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                foreach ($newGalleryFiles as $file) {
                    Media::remove($file);
                }
                if ($uploaded) {
                    Media::remove($image);
                }
                if (!$isEdit) {
                    $id = null;
                }
            }
            error_log('Admin projects save: ' . $e->getMessage());
            $errors[] = 'Erro ao salvar no banco de dados.';
        }
    }
}

render:
// Em erro, mantém o que foi digitado
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $project = $_POST + ($project ?? []);
    $project['technologies'] = array_map('trim', explode(',', $_POST['technologies'] ?? ''));
}
$pageTitle = $isEdit ? 'Editar Projeto' : 'Novo Projeto';
?>
<?php
$page_title = $pageTitle . ' — Admin VH';
$body_class = 'admin-body';
$extra_head = '<link rel="stylesheet" href="' . htmlspecialchars(asset('css/blog-tabs.css'), ENT_QUOTES, 'UTF-8') . '">';
include dirname(__DIR__) . '/partials/header.php';
?>

<div class="page-header">
    <div>
        <a href="<?= admin_url('projects/index.php') ?>" class="back-link-admin">← Projetos</a>
        <h2><?= htmlspecialchars($pageTitle) ?></h2>
    </div>
</div>

<?php if ($errors): ?>
    <div class="admin-alert error"><?= implode('<br>', array_map('htmlspecialchars', $errors)) ?></div>
<?php endif; ?>

<form method="POST" class="admin-form" enctype="multipart/form-data" data-autosave="projects:<?= $isEdit ? (int)$id : 'new' ?>">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">

    <div class="form-grid-2">
        <div class="form-group">
            <label for="project-title">Título *</label>
            <input type="text" id="project-title" name="title" value="<?= htmlspecialchars($project['title'] ?? '') ?>" required>
        </div>
        <div class="form-group">
            <label for="project-category">Categoria *</label>
            <input type="text" id="project-category" name="category" placeholder="Ex: Web Design / Development"
                value="<?= htmlspecialchars($project['category'] ?? '') ?>" required>
        </div>
        <div class="form-group">
            <label for="project-year">Ano</label>
            <input type="text" id="project-year" name="year" value="<?= htmlspecialchars($project['year'] ?? date('Y')) ?>">
        </div>
        <div class="form-group">
            <label for="project-status">Status</label>
            <select id="project-status" name="status">
                <option value="published" <?= ($project['status'] ?? ($isEdit ? 'published' : 'draft')) === 'published' ? 'selected' : '' ?>>
                    Publicado</option>
                <option value="draft" <?= ($project['status'] ?? ($isEdit ? 'published' : 'draft')) === 'draft' ? 'selected' : '' ?>>Rascunho</option>
            </select>
        </div>
    </div>

    <fieldset class="form-group gallery-admin">
        <legend>Exibição no site</legend>
        <input type="hidden" name="display_present" value="1">
        <label class="form-check">
            <input type="checkbox" name="featured" value="1" <?= $display['featured'] ? 'checked' : '' ?>>
            <span>Destacar este projeto <small>Projetos em destaque aparecem primeiro na página inicial e na lista de projetos.</small></span>
        </label>
        <label for="sort_order">Ordem de exibição</label>
        <input type="number" id="sort_order" name="sort_order" min="0" max="99999"
            value="<?= (int)($_SERVER['REQUEST_METHOD'] === 'POST' && is_scalar($_POST['sort_order'] ?? null) ? $_POST['sort_order'] : $display['sort_order']) ?>">
        <small>Números menores aparecem primeiro. Use 0 para ordenar automaticamente pela data de criação, depois dos projetos com ordem definida.</small>
    </fieldset>

    <div class="form-group">
        <label for="project-image">Imagem (nome do arquivo ou URL)</label>
        <?php $cover = is_string($project['image'] ?? null) ? $project['image'] : ''; ?>
        <img class="cover-preview" data-cover-preview alt="Prévia da imagem principal"
            <?php if ($cover !== ''): ?>src="<?= admin_e(ProjectGallery::url($cover)) ?>"<?php else: ?>hidden<?php endif; ?>>
        <input type="text" id="project-image" name="image" placeholder="https://... ou projeto.avif"
            value="<?= admin_e($cover) ?>" style="margin-bottom: 8px;">
        <input type="file" name="image_file" accept="image/*" aria-label="Enviar imagem principal">
        <div class="media-actions">
            <button type="button" class="btn-sm" data-media-pick="image">Escolher da biblioteca</button>
        </div>
        <small>Faça upload de uma nova imagem ou deixe em branco para manter a URL/nome especificado acima. <?= Media::limitText() ?></small>
    </div>

    <?php
    if (!empty($projectSaved)) {
        $originalGallery = ProjectGallery::get(Database::getInstance(), $id);
    }
    $galleryRetry = $_SERVER['REQUEST_METHOD'] === 'POST' && empty($projectSaved)
        && !empty($_POST['gallery_present'])
        && ($_POST['gallery_version'] ?? '') === project_gallery_version($originalGallery);
    $galleryMode = $galleryRetry ? ($_POST['gallery_mode'] ?? 'grid') : $originalGallery['mode'];
    ?>
    <fieldset class="form-group gallery-admin">
        <legend>Galeria de imagens</legend>
        <input type="hidden" name="gallery_present" value="1">
        <input type="hidden" name="gallery_version" value="<?= project_gallery_version($originalGallery) ?>">

        <label for="gallery_mode">Exibição na página do projeto</label>
        <select id="gallery_mode" name="gallery_mode">
            <option value="grid" <?= $galleryMode === 'grid' ? 'selected' : '' ?>>Galeria em grade</option>
            <option value="slider" <?= $galleryMode === 'slider' ? 'selected' : '' ?>>Slider</option>
        </select>

        <?php if ($originalGallery['images']): ?>
        <div class="gallery-admin-list">
            <?php foreach ($originalGallery['images'] as $i => $item):
                $caption = $galleryRetry ? ($_POST['gallery_caption'][$i] ?? $item['caption']) : $item['caption'];
                $order = $galleryRetry ? ($_POST['gallery_order'][$i] ?? ($i + 1)) : ($i + 1);
                $removed = $galleryRetry && !empty($_POST['gallery_remove'][$i]);
            ?>
            <div class="gallery-admin-item">
                <img src="<?= htmlspecialchars(ProjectGallery::url($item['src']), ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy">
                <div class="gallery-admin-fields">
                    <label for="gallery-caption-<?= $i ?>">Legenda da imagem <?= $i + 1 ?></label>
                    <input type="text" id="gallery-caption-<?= $i ?>" name="gallery_caption[<?= $i ?>]" maxlength="200"
                        value="<?= htmlspecialchars(is_string($caption) ? $caption : '', ENT_QUOTES, 'UTF-8') ?>" placeholder="Descreva a imagem (opcional)">
                </div>
                <div class="gallery-admin-order">
                    <label for="gallery-order-<?= $i ?>">Ordem</label>
                    <input type="number" id="gallery-order-<?= $i ?>" name="gallery_order[<?= $i ?>]" min="1" max="99"
                        value="<?= (int)(is_scalar($order) ? $order : $i + 1) ?>">
                </div>
                <label class="gallery-admin-remove">
                    <input type="checkbox" name="gallery_remove[<?= $i ?>]" value="1" <?= $removed ? 'checked' : '' ?>>
                    Remover
                </label>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="gallery-admin-add">
            <label for="gallery_files">Adicionar imagens</label>
            <input type="file" id="gallery_files" name="gallery_files[]" accept="image/jpeg,image/png,image/gif,image/webp,image/avif" multiple>
            <small>Selecione uma ou mais imagens. Limite de <?= ProjectGallery::MAX_IMAGES ?> imagens por projeto. <?= Media::limitText() ?></small>
            <div class="media-actions">
                <button type="button" class="btn-sm" data-media-pick="gallery">Escolher da biblioteca</button>
            </div>
            <div class="media-selected" data-gallery-library>
                <?php if ($galleryRetry && is_array($_POST['gallery_library'] ?? null)): ?>
                    <?php foreach ($_POST['gallery_library'] as $libraryImage): ?>
                        <?php if (is_string($libraryImage) && Media::validName($libraryImage)): ?>
                        <span class="media-selected-item">
                            <input type="hidden" name="gallery_library[]" value="<?= admin_e($libraryImage) ?>">
                            <img src="<?= admin_e(Media::thumb($libraryImage)) ?>" alt="">
                            <button type="button" class="btn-sm" data-remove-library aria-label="Remover <?= admin_e($libraryImage) ?>">×</button>
                        </span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="gallery-admin-add">
            <label for="gallery_urls">Adicionar imagens por URL</label>
            <textarea id="gallery_urls" name="gallery_urls" rows="2" placeholder="https://exemplo.com/imagem.jpg"><?= $galleryRetry && is_string($_POST['gallery_urls'] ?? null) ? htmlspecialchars($_POST['gallery_urls'], ENT_QUOTES, 'UTF-8') : '' ?></textarea>
            <small>Uma URL por linha.</small>
        </div>
    </fieldset>

    <div class="form-group">
        <label for="project-url">URL do Projeto (opcional)</label>
        <input type="url" id="project-url" name="url" placeholder="https://..." value="<?= htmlspecialchars($project['url'] ?? '') ?>">
    </div>

    <div class="form-group">
        <label for="project-description">Descrição Curta (aparece no card da listagem)</label>
        <textarea id="project-description" name="description" rows="3"><?= htmlspecialchars($project['description'] ?? '') ?></textarea>
        <small>Resumo exibido nos cards, no topo do projeto e nos buscadores. Se usar Markdown, ele será convertido em texto simples nesses locais.</small>
    </div>

    <?php
    $mdId = 'markdownInput';
    $mdName = 'long_description';
    $mdLabel = 'Descrição Completa em Markdown (aparece na página do projeto)';
    $mdRows = 14;
    $mdValue = $project['long_description'] ?? '';
    $mdPreviewQuery = '?type=project';
    include dirname(__DIR__) . '/partials/markdown-editor.php';
    ?>

    <div class="form-group">
        <label for="project-technologies">Tecnologias (separadas por vírgula)</label>
        <input type="text" id="project-technologies" name="technologies" placeholder="React, PHP, PostgreSQL"
            value="<?= htmlspecialchars(implode(', ', $project['technologies'] ?? [])) ?>">
    </div>

    <?php
    $seoKey = $isEdit ? "project.$id" : null;
    $seoUrl = rtrim(BASE_URL, '/') . '/projects/show/' . ($project['slug'] ?? '…');
    $seoTitleSuffix = ' | Projetos';
    $seoDescFallback = 'description';
    include dirname(__DIR__) . '/partials/seo-fields.php';
    ?>

    <div class="form-actions">
        <button type="submit" class="btn-primary"><?= $isEdit ? 'Salvar Alterações' : 'Criar Projeto' ?></button>
        <a href="<?= admin_url('projects/index.php') ?>" class="btn-secondary">Cancelar</a>
    </div>
</form>

<?php
$extra_js = '<script src="' . htmlspecialchars(asset('js/blog-tabs.js'), ENT_QUOTES, 'UTF-8') . '"></script>';
include dirname(__DIR__) . '/partials/footer.php';
?>