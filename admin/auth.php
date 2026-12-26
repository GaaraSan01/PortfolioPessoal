<?php

define('ADMIN_PATH', __DIR__);
define('ROOT', dirname(__DIR__));

// Carregar config global do site para usar constantes (BASE_URL, etc.)
require_once ROOT . '/config/config.php';

// Credenciais agora são validadas através do banco de dados (tabela users)

const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_WINDOW = 900; // 15 min

function admin_auth_check() {
    $expired = isset($_SESSION['admin_last_seen']) && time() - $_SESSION['admin_last_seen'] > ADMIN_IDLE_TIMEOUT;
    if ($expired) {
        session_destroy();
    }
    if ($expired || empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
        header('Location: ' . BASE_URL . '/admin/index.php');
        exit;
    }
    $_SESSION['admin_last_seen'] = time();
}

// Tentativas ficam no banco: um limite na sessão some ao descartar o cookie.
function login_throttled(PDO $pdo, string $ip): bool {
    $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (ip VARCHAR(64) NOT NULL, attempted_at INTEGER NOT NULL)");
    $pdo->prepare("DELETE FROM login_attempts WHERE attempted_at < ?")->execute([time() - LOGIN_WINDOW]);
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE ip = ?");
    $stmt->execute([$ip]);
    return (int)$stmt->fetchColumn() >= LOGIN_MAX_ATTEMPTS;
}

function login_failed(PDO $pdo, string $ip): void {
    $pdo->prepare("INSERT INTO login_attempts (ip, attempted_at) VALUES (?, ?)")->execute([$ip, time()]);
}

function login_succeeded(PDO $pdo, string $ip): void {
    $pdo->prepare("DELETE FROM login_attempts WHERE ip = ?")->execute([$ip]);
}

function unique_slug(PDO $pdo, string $table, string $base, ?int $ignoreId = null): string {
    if (!in_array($table, ['projects', 'posts'], true)) {
        throw new InvalidArgumentException('Tabela inválida');
    }
    $base = $base !== '' ? $base : 'item';
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM $table WHERE slug = ? AND id != ?");
    for ($slug = $base, $n = 2; ; $slug = "$base-" . $n++) {
        $stmt->execute([$slug, $ignoreId ?? 0]);
        if ((int)$stmt->fetchColumn() === 0) return $slug;
    }
}

// Apaga só arquivos locais dentro de UPLOADS_PATH que nenhum conteúdo ainda usa; URLs externas são ignoradas.
function delete_upload(PDO $pdo, ?string $image): void {
    if (!$image || filter_var($image, FILTER_VALIDATE_URL)) return;
    // Imagens enviadas pela biblioteca permanecem disponíveis até serem excluídas nela.
    if (str_starts_with(basename($image), 'media_')) return;
    if (Media::inUse($pdo, $image)) return;
    Media::remove($image);
}

/** Move o upload do campo $field para UPLOADS_PATH; retorna o nome do arquivo ou null (sem arquivo / erro em $errors). */
function upload_image(string $field, string $prefix, array &$errors): ?string {
    $file = $_FILES[$field] ?? null;
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) return null;
    if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        $errors[] = 'Imagem muito grande. ' . Media::limitText();
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Erro ao fazer upload da imagem.';
        return null;
    }
    $filename = uniqid($prefix) . bin2hex(random_bytes(3)) . '_' . preg_replace('/[^a-zA-Z0-9.\-_]/', '', basename($file['name']));
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    unset($finfo);

    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true) || strpos($mime, 'image/') !== 0) {
        $errors[] = 'Apenas arquivos de imagem são permitidos (JPG, PNG, GIF, WEBP, AVIF).';
        return null;
    }
    if (!is_dir(UPLOADS_PATH)) mkdir(UPLOADS_PATH, 0755, true);
    if (!move_uploaded_file($file['tmp_name'], UPLOADS_PATH . '/' . $filename)) {
        $errors[] = 'Erro ao fazer upload da imagem.';
        return null;
    }
    return Media::optimize($filename);
}

function admin_e($value): string {
    return htmlspecialchars(is_scalar($value) ? (string)$value : '', ENT_QUOTES, 'UTF-8');
}

function admin_status($status): string {
    return ($status ?? 'draft') === 'published' ? 'Publicado' : 'Rascunho';
}

function admin_reading_time(string $content): int {
    $text = strip_tags(BlogMarkdown::render($content));
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    return max(1, (int)ceil(count($words) / 200));
}

function admin_upload_overflow(): bool {
    return $_SERVER['REQUEST_METHOD'] === 'POST'
        && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0
        && Media::bytes((string)ini_get('post_max_size')) > 0
        && (int)$_SERVER['CONTENT_LENGTH'] > Media::bytes((string)ini_get('post_max_size'));
}

/** Busca, filtro por status e paginação das listas do painel. */
function admin_list(array $items, int $perPage = 10): array {
    $q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
    $status = is_string($_GET['status'] ?? null) && in_array($_GET['status'], ['published', 'draft'], true) ? $_GET['status'] : '';
    $normalize = function (string $text): string {
        $text = mb_strtolower($text, 'UTF-8');
        return strtr($text, ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e','í'=>'i','ì'=>'i','î'=>'i','ï'=>'i','ó'=>'o','ò'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c']);
    };
    $needle = $normalize($q);
    $filtered = array_values(array_filter($items, function ($item) use ($needle, $status, $normalize) {
        if ($status !== '' && ($item['status'] ?? 'draft') !== $status) return false;
        if ($needle === '') return true;
        $tech = $item['technologies'] ?? [];
        $haystack = implode(' ', [$item['title'] ?? '', $item['category'] ?? '', $item['year'] ?? '', is_array($tech) ? implode(' ', $tech) : '']);
        return str_contains($normalize($haystack), $needle);
    }));
    $pages = max(1, (int)ceil(count($filtered) / $perPage));
    $page = is_scalar($_GET['page'] ?? null) ? (int)$_GET['page'] : 1;
    $page = max(1, min($pages, $page));
    return [
        'items' => array_slice($filtered, ($page - 1) * $perPage, $perPage),
        'q' => $q, 'status' => $status, 'page' => $page, 'pages' => $pages, 'total' => count($filtered),
    ];
}

function admin_list_query(array $list, ?int $page = null): string {
    return http_build_query(array_filter([
        'q' => $list['q'],
        'status' => $list['status'],
        'page' => ($page ?? $list['page']) > 1 ? ($page ?? $list['page']) : null,
    ], fn($v) => $v !== '' && $v !== null));
}

function project_gallery_version(array $gallery): string {
    return hash('sha256', json_encode($gallery));
}

/** Monta a galeria enviada pelo formulário. As imagens existentes são identificadas pela posição salva. */
function project_gallery_from_post(array $existing, array &$errors, array &$newFiles): array {
    if (empty($_POST['gallery_present'])) return $existing;

    $mode = $_POST['gallery_mode'] ?? 'grid';
    if (!in_array($mode, ['grid', 'slider'], true)) {
        $errors[] = 'Formato de exibição da galeria inválido.';
        $mode = 'grid';
    }

    if (($_POST['gallery_version'] ?? '') !== project_gallery_version($existing)) {
        $errors[] = 'A galeria foi alterada em outra página. Recarregue o projeto e tente novamente.';
        return $existing;
    }

    $captions = is_array($_POST['gallery_caption'] ?? null) ? $_POST['gallery_caption'] : [];
    $orders = is_array($_POST['gallery_order'] ?? null) ? $_POST['gallery_order'] : [];
    $remove = is_array($_POST['gallery_remove'] ?? null) ? $_POST['gallery_remove'] : [];
    $images = [];

    foreach ($existing['images'] as $i => $item) {
        if (!empty($remove[$i])) continue;
        $caption = $captions[$i] ?? ($item['caption'] ?? '');
        $caption = is_string($caption) ? trim($caption) : '';
        if (mb_strlen($caption, 'UTF-8') > 200) {
            $errors[] = 'A legenda de cada imagem pode ter até 200 caracteres.';
        }
        $item['caption'] = $caption;
        $order = $orders[$i] ?? ($i + 1);
        $images[] = ['item' => $item, 'order' => is_scalar($order) ? (int)$order : $i + 1, 'index' => $i];
    }
    usort($images, fn($a, $b) => [$a['order'], $a['index']] <=> [$b['order'], $b['index']]);
    $images = array_column($images, 'item');

    $urls = $_POST['gallery_urls'] ?? '';
    if (!is_string($urls)) {
        $errors[] = 'URLs da galeria inválidas.';
        $urls = '';
    }
    foreach (preg_split('/\R/', $urls) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        if (!ProjectGallery::isExternal($line) || strlen($line) > 2000) {
            $errors[] = 'URL de imagem inválida: use um endereço http:// ou https:// com até 2000 caracteres.';
            continue;
        }
        $images[] = ['src' => $line, 'caption' => ''];
    }

    $library = $_POST['gallery_library'] ?? [];
    if (!is_array($library)) {
        $errors[] = 'Imagens da biblioteca inválidas.';
        $library = [];
    }
    foreach ($library as $name) {
        if (!is_string($name) || !Media::validName($name) || !is_file(UPLOADS_PATH . '/' . $name)) {
            $errors[] = 'Uma imagem selecionada da biblioteca não existe mais.';
            continue;
        }
        $images[] = ['src' => $name, 'caption' => ''];
    }

    $files = $_FILES['gallery_files'] ?? null;
    $pending = [];
    if ($files && is_array($files['name'] ?? null)) {
        foreach ($files['name'] as $i => $name) {
            $error = $files['error'][$i] ?? UPLOAD_ERR_NO_FILE;
            if ($error === UPLOAD_ERR_NO_FILE) continue;
            $pending[] = [
                'name' => $name,
                'type' => $files['type'][$i] ?? '',
                'tmp_name' => $files['tmp_name'][$i] ?? '',
                'error' => $error,
                'size' => $files['size'][$i] ?? 0,
            ];
        }
    }

    if (count($images) + count($pending) > ProjectGallery::MAX_IMAGES) {
        $errors[] = 'Cada projeto pode ter até ' . ProjectGallery::MAX_IMAGES . ' imagens na galeria.';
    }

    if (empty($errors)) {
        foreach ($pending as $file) {
            $_FILES['_gallery_upload'] = $file;
            $uploaded = upload_image('_gallery_upload', 'gal_', $errors);
            unset($_FILES['_gallery_upload']);
            if ($uploaded) {
                $newFiles[] = $uploaded;
                $images[] = ['src' => $uploaded, 'caption' => ''];
            }
        }
    }

    return ['mode' => $mode, 'images' => $images];
}

/** Lê os campos de SEO de um post/projeto do formulário. */
function seo_fields_from_post(string $prefix): array {
    return [
        "$prefix.title"       => trim($_POST['seo_title'] ?? ''),
        "$prefix.description" => trim($_POST['seo_description'] ?? ''),
        "$prefix.noindex"     => !empty($_POST['seo_noindex']) ? '1' : '',
    ];
}

function format_post_date(string $iso): ?string {
    $d = DateTime::createFromFormat('!Y-m-d', $iso);
    if (!$d || $d->format('Y-m-d') !== $iso) return null;
    $months = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
    return $d->format('d') . ' ' . $months[(int)$d->format('n') - 1] . ', ' . $d->format('Y');
}

function valid_project_url(string $url): bool {
    return $url === '' || (filter_var($url, FILTER_VALIDATE_URL) && in_array(strtolower(parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true));
}

function admin_url($path = '') {
    return BASE_URL . '/admin/' . ltrim($path, '/');
}

function data_path($file) {
    return ROOT . '/app/data/' . $file;
}

// Helpers de dados PDO
function load_projects() {
    try {
        $pdo = Database::getInstance();
        $stmt = $pdo->query("SELECT * FROM projects ORDER BY " . ProjectDisplay::ORDER_SQL);
        $projects = $stmt->fetchAll();
        foreach ($projects as &$p) {
            $p['technologies'] = json_decode($p['technologies'] ?? '[]', true) ?: [];
        }
        return $projects;
    } catch (Exception $e) {
        error_log($e->getMessage());
        return [];
    }
}

function load_posts() {
    try {
        $pdo = Database::getInstance();
        $stmt = $pdo->query("SELECT * FROM posts ORDER BY date_iso DESC");
        return $stmt->fetchAll();
    } catch (Exception $e) {
        error_log($e->getMessage());
        return [];
    }
}

function generate_slug(string $text): string {
    $text = mb_strtolower($text, 'UTF-8');
    $text = preg_replace('/[àáâãäå]/u', 'a', $text);
    $text = preg_replace('/[èéêë]/u', 'e', $text);
    $text = preg_replace('/[ìíîï]/u', 'i', $text);
    $text = preg_replace('/[òóôõö]/u', 'o', $text);
    $text = preg_replace('/[ùúûü]/u', 'u', $text);
    $text = preg_replace('/[ç]/u', 'c', $text);
    $text = preg_replace('/[ñ]/u', 'n', $text);
    $text = preg_replace('/[^a-z0-9\s-]/u', '', $text);
    $text = preg_replace('/[\s-]+/', '-', $text);
    return trim($text, '-');
}

function csrf_token(): string {
    if (empty($_SESSION['admin_csrf'])) {
        $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['admin_csrf'];
}

function csrf_check(): bool {
    return isset($_POST['csrf_token']) && hash_equals($_SESSION['admin_csrf'] ?? '', $_POST['csrf_token']);
}
