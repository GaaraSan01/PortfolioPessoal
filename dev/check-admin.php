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

echo "OK ($n checks)\n";
