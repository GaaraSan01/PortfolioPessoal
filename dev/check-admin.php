<?php
// Self-check dos helpers do admin (SQLite em memória). Uso: php dev/check-admin.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require dirname(__DIR__) . '/admin/auth.php';
$n = 0;
function check(bool $ok): void { global $n; $n++; if (!$ok) { fwrite(STDERR, "FALHOU: check #$n\n"); exit(1); } }

$schema = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
Database::ensureSchema($schema);
check((int)$schema->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name IN ('users', 'posts', 'projects', 'settings', 'login_attempts')")->fetchColumn() === 5);
$schema->query('SELECT id, username, password_hash FROM users LIMIT 1');
putenv('ADMIN_USERNAME=admin');
putenv('ADMIN_PASSWORD=secret-test');
Database::ensureAdmin($schema);
Database::ensureAdmin($schema); // segunda chamada não duplica
check((int)$schema->query('SELECT COUNT(*) FROM users')->fetchColumn() === 1);
check(password_verify('secret-test', $schema->query('SELECT password_hash FROM users')->fetchColumn()));
putenv('ADMIN_USERNAME');
putenv('ADMIN_PASSWORD');

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("CREATE TABLE projects (id INTEGER PRIMARY KEY AUTOINCREMENT, slug TEXT UNIQUE, image TEXT)");

// unique_slug: colisão vira -2, -3; o próprio registro é ignorado
check(unique_slug($pdo, 'projects', 'loja') === 'loja');
$pdo->exec("INSERT INTO projects (slug) VALUES ('loja'), ('loja-2')");
check(unique_slug($pdo, 'projects', 'loja') === 'loja-3');
check(unique_slug($pdo, 'projects', 'loja', 1) === 'loja');
// INSERT sem id funciona (bug original: uniqid() em INTEGER PRIMARY KEY)
$pdo->exec("INSERT INTO projects (slug) VALUES ('novo')");

// format_post_date
check(format_post_date('2024-04-24') === '24 Abr, 2024');
check(format_post_date('2024-02-30') === null);
check(format_post_date('lixo') === null);

// valid_project_url
check(valid_project_url(''));
check(valid_project_url('https://example.com'));
check(!valid_project_url('javascript:alert(1)'));

// limite de login: 5 falhas bloqueiam, sucesso limpa
$ip = '203.0.113.9';
for ($i = 0; $i < 5; $i++) { check(!login_throttled($pdo, $ip)); login_failed($pdo, $ip); }
check(login_throttled($pdo, $ip));
check(!login_throttled($pdo, '198.51.100.1'));
login_succeeded($pdo, $ip);
check(!login_throttled($pdo, $ip));

// Seo::meta: valor do admin > dado do controller > padrão do site; noindex por item ou global
$cache = new ReflectionProperty(Seo::class, 'cache');
$cache->setValue(null, array_merge(Seo::DEFAULTS, ['site.name' => 'VH', 'post.7.title' => 'Título SEO', 'post.8.noindex' => '1']));
$_SERVER['REQUEST_URI'] = '/blog/post/x?utm=1';
$m = Seo::meta(['title' => 'Post | Blog', 'metaDescription' => 'Resumo', 'seoKey' => 'post.7', 'ogType' => 'article']);
check($m['title'] === 'Título SEO | VH');
check($m['description'] === 'Resumo');
check($m['canonical'] === rtrim(BASE_URL, '/') . '/blog/post/x'); // sem query string
check($m['robots'] === 'index, follow' && $m['type'] === 'article');
check(Seo::meta(['seoKey' => 'post.8'])['robots'] === 'noindex, nofollow');
check(Seo::meta(['title' => 'A'])['description'] === Seo::DEFAULTS['site.description']);
$cache->setValue(null, array_merge(Seo::DEFAULTS, ['site.indexing' => '0']));
check(Seo::meta(['title' => 'A'])['robots'] === 'noindex, nofollow');
check(strpos(Seo::personJsonLd(), '</') === false); // JSON_HEX_TAG impede fechar o <script>

// Seo::issues
check(Seo::issues('Curto', '') === ['Sem descrição']);
check(Seo::issues(str_repeat('a', 61), str_repeat('d', 80), '') === ['Título longo (61)', 'Sem imagem']);
check(Seo::issues('Ok', str_repeat('d', 80)) === []);

// Galeria de projetos: persistência, ordem, remoção e validação
Database::ensureSchema($pdo);
check(ProjectGallery::get($pdo, 1) === ['mode' => 'grid', 'images' => []]);
$gallery = ['mode' => 'slider', 'images' => [
    ['src' => 'https://example.com/a.jpg', 'caption' => 'A'],
    ['src' => 'https://example.com/b.jpg', 'caption' => 'B'],
    ['src' => 'galeria-teste.png', 'caption' => 'C'],
]];
ProjectGallery::save($pdo, 1, $gallery);
check(ProjectGallery::get($pdo, 1) === $gallery);
check(ProjectGallery::uses($pdo, 'galeria-teste.png'));

$newFiles = [];
$galleryErrors = [];
$_POST = [];
check(project_gallery_from_post($gallery, $galleryErrors, $newFiles) === $gallery);
$_POST = [
    'gallery_present' => '1',
    'gallery_version' => project_gallery_version($gallery),
    'gallery_mode' => 'grid',
    'gallery_caption' => ['Alterada', 'B', 'C'],
    'gallery_order' => ['3', '1', '2'],
    'gallery_remove' => [2 => '1'],
    'gallery_urls' => "https://example.com/d.jpg\n",
];
$changed = project_gallery_from_post($gallery, $galleryErrors, $newFiles);
check($galleryErrors === []);
check(array_column($changed['images'], 'src') === ['https://example.com/b.jpg', 'https://example.com/a.jpg', 'https://example.com/d.jpg']);
check($changed['images'][1]['caption'] === 'Alterada' && $changed['mode'] === 'grid');

$_POST['gallery_urls'] = 'javascript:alert(1)';
project_gallery_from_post($gallery, $galleryErrors, $newFiles);
check(count($galleryErrors) === 1);

$galleryErrors = [];
$_POST['gallery_urls'] = '';
$_POST['gallery_version'] = 'antiga';
check(project_gallery_from_post($gallery, $galleryErrors, $newFiles) === $gallery && count($galleryErrors) === 1);

$galleryErrors = [];
$_POST['gallery_version'] = project_gallery_version($gallery);
$_POST['gallery_urls'] = str_repeat("https://example.com/x.jpg\n", ProjectGallery::MAX_IMAGES);
project_gallery_from_post($gallery, $galleryErrors, $newFiles);
check(count($galleryErrors) === 1);

ProjectGallery::delete($pdo, 1);
check(ProjectGallery::get($pdo, 1)['images'] === []);
$_POST = [];

// Melhorias do painel: ordem, filtros, mídia e backup
$schema->exec("INSERT INTO projects (slug, title, category, status, created_at) VALUES
 ('antigo','Projeto antigo','Web','published','2024-01-01 00:00:00'),
 ('novo','Projeto novo','Design','published','2025-01-01 00:00:00')");
ProjectDisplay::save($schema, 1, 1, 2);
check(ProjectDisplay::get($schema, 1) === ['featured' => 1, 'sort_order' => 2]);
check($schema->query('SELECT slug FROM projects ORDER BY ' . ProjectDisplay::ORDER_SQL)->fetchColumn() === 'antigo');
ProjectDisplay::delete($schema, 1);
check($schema->query('SELECT slug FROM projects ORDER BY ' . ProjectDisplay::ORDER_SQL)->fetchColumn() === 'novo');

$_GET = ['q' => 'clinica', 'status' => 'draft', 'page' => '9'];
$listItems = [];
for ($i = 0; $i < 12; $i++) $listItems[] = ['title' => 'Clínica ' . $i, 'category' => 'Web', 'status' => 'draft'];
$listItems[] = ['title' => 'Clínica publicada', 'category' => 'Web', 'status' => 'published'];
$listed = admin_list($listItems);
check($listed['total'] === 12 && $listed['pages'] === 2 && $listed['page'] === 2 && count($listed['items']) === 2);
$_GET = [];
check(admin_reading_time(str_repeat('palavra ', 401)) === 3);
check(admin_status('draft') === 'Rascunho' && admin_status('published') === 'Publicado');

$testImage = 'check-' . bin2hex(random_bytes(4)) . '.png';
if (extension_loaded('gd') && function_exists('imagewebp')) {
    $im = imagecreatetruecolor(1000, 500);
    imagepng($im, UPLOADS_PATH . '/' . $testImage);
    $optimized = Media::optimize($testImage);
    try {
        check(str_ends_with($optimized, '.webp'));
        check(is_file(UPLOADS_PATH . '/thumbs/' . $optimized . '.webp'));
        check(str_contains(Media::srcset($optimized), 'srcset='));
        $schema->prepare('INSERT INTO posts (slug, title, date, content) VALUES (?, ?, ?, ?)')->execute(['imagem', 'Imagem', '2026-01-01', '![](' . $optimized . ')']);
        delete_upload($schema, $optimized);
        check(is_file(UPLOADS_PATH . '/' . $optimized));
        $schema->exec("DELETE FROM posts WHERE slug = 'imagem'");
        delete_upload($schema, $optimized);
        check(!is_file(UPLOADS_PATH . '/' . $optimized));
        check(!is_file(UPLOADS_PATH . '/thumbs/' . $optimized . '.webp'));
    } finally {
        Media::remove($optimized);
        Media::remove($testImage);
    }
}
check(!Media::validName('../config.php') && !Media::validName('arquivo.php'));

$backupPath = Backup::create($schema);
try {
    $zip = file_get_contents($backupPath);
    check(substr($zip, 0, 4) === "PK\x03\x04" && str_contains($zip, 'database.json'));
    if (class_exists('ZipArchive')) {
        $archive = new ZipArchive();
        check($archive->open($backupPath) === true);
        $backupData = json_decode($archive->getFromName('database.json'), true);
        check(count($backupData['tables']['projects']) === 2);
        check(!isset($backupData['tables']['users']));
        $archive->close();
    }
} finally {
    @unlink($backupPath);
}

// Restauração de backup em um banco vazio
if (class_exists(ZipArchive::class) && function_exists('imagepng')) {
    $restoreDb = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    Database::ensureSchema($restoreDb);
    $restoreDb->exec("INSERT INTO users (username, password_hash) VALUES ('admin', 'hash')");
    $restoreImage = 'restore-' . bin2hex(random_bytes(4)) . '.png';
    $restorePath = tempnam(sys_get_temp_dir(), 'restore');
    $makeBackup = function (array $extra = []) use ($restorePath, $restoreImage): void {
        $im = imagecreatetruecolor(10, 10);
        ob_start();
        imagepng($im);
        $png = ob_get_clean();
        @unlink($restorePath);
        $zip = new ZipArchive();
        $zip->open($restorePath, ZipArchive::CREATE);
        $zip->addFromString('database.json', json_encode(['tables' => [
            'projects' => [['id' => 7, 'slug' => 'restaurado', 'title' => 'Restaurado', 'image' => $restoreImage, 'status' => 'published']],
            'project_galleries' => [['project_id' => 7, 'mode' => 'slider', 'images' => json_encode([['src' => $restoreImage, 'caption' => 'Imagem']])]],
        ]]));
        $zip->addFromString('uploads/' . $restoreImage, $png);
        foreach ($extra as $name => $content) $zip->addFromString($name, $content);
        $zip->close();
    };
    $fails = function () use ($restoreDb, $restorePath): bool {
        try { Backup::restore($restoreDb, $restorePath); return false; }
        catch (DomainException $e) { return true; }
    };
    try {
        $makeBackup(['uploads/malicioso.php' => '<?php echo 1;']);
        check($fails());
        $makeBackup(['uploads/../fora.png' => 'x']);
        check($fails());
        check((int)$restoreDb->query('SELECT COUNT(*) FROM projects')->fetchColumn() === 0);

        $makeBackup();
        Backup::restore($restoreDb, $restorePath);
        check($restoreDb->query('SELECT title FROM projects WHERE id = 7')->fetchColumn() === 'Restaurado');
        check(ProjectGallery::get($restoreDb, 7)['mode'] === 'slider');
        check(is_file(UPLOADS_PATH . '/' . $restoreImage));
        check($restoreDb->query('SELECT username FROM users')->fetchColumn() === 'admin');
        check($fails()); // não sobrescreve um site com conteúdo
        check(is_file(UPLOADS_PATH . '/' . $restoreImage));
    } finally {
        @unlink($restorePath);
        @unlink(UPLOADS_PATH . '/' . $restoreImage);
    }
}

echo "OK ($n checks)\n";
