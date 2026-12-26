<?php
// Self-check do site público (SQLite em memória). Uso: php dev/check-site.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

define('ROOT', dirname(__DIR__));
require ROOT . '/config/config.php';
$n = 0;
function check(bool $ok): void { global $n; $n++; if (!$ok) { fwrite(STDERR, "FALHOU: check #$n\n"); exit(1); } }

// Troca o banco do singleton por um SQLite em memória
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db = (new ReflectionClass(Database::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(Database::class, 'pdo'))->setValue($db, $pdo);
(new ReflectionProperty(Database::class, 'instance'))->setValue(null, $db);

$pdo->exec("CREATE TABLE posts (id INTEGER PRIMARY KEY, slug TEXT, title TEXT, excerpt TEXT, category TEXT, content TEXT, date_iso TEXT, status TEXT)");
for ($i = 1; $i <= 8; $i++) {
    $pdo->prepare("INSERT INTO posts (slug, title, content, date_iso, status) VALUES (?, ?, ?, ?, 'published')")
        ->execute(["p$i", "Post $i", $i === 3 ? 'fala de Redis' : 'texto', sprintf('2024-01-%02d', $i)]);
}
$pdo->exec("INSERT INTO posts (slug, title, date_iso, status) VALUES ('rascunho', 'Rascunho', '2025-01-01', 'draft')");

// Expõe os helpers protegidos do Controller
$c = new class extends Controller {
    public function __call($m, $a) { return $this->$m(...$a); }
};

// Rascunho: 404 para visitante, visível para admin com sessão ativa, 404 com sessão expirada
check($c->findPublishedBySlug('posts', 'p1')['title'] === 'Post 1');
check($c->findPublishedBySlug('posts', 'rascunho') === null);
check($c->findPublishedBySlug('posts', 'nao-existe') === null);
$_SESSION = ['admin_logged_in' => true, 'admin_last_seen' => time()];
check($c->findPublishedBySlug('posts', 'rascunho')['title'] === 'Rascunho');
$_SESSION['admin_last_seen'] = time() - ADMIN_IDLE_TIMEOUT - 1;
check($c->findPublishedBySlug('posts', 'rascunho') === null);
$_SESSION = [];

// Paginação no SQL: 8 publicados (rascunho fora), 6 por página, mais novo primeiro
[$rows, $page, $total, $count] = $c->paginate('posts', "status = 'published'", [], 'date_iso DESC', 6);
check($count === 8 && count($rows) === 6 && $page === 1 && $total === 2 && $rows[0]['slug'] === 'p8');
$_GET['page'] = '2';
[$rows, $page] = $c->paginate('posts', "status = 'published'", [], 'date_iso DESC', 6);
check(count($rows) === 2 && $page === 2);
$_GET['page'] = '99'; // página além do fim cai na última
[, $page] = $c->paginate('posts', "status = 'published'", [], 'date_iso DESC', 6);
check($page === 2);
$_GET = [];
[$rows, , $total] = $c->paginate('posts', "status = 'published' AND content LIKE ?", ['%redis%'], 'date_iso DESC', 6);
check(count($rows) === 1 && $rows[0]['slug'] === 'p3' && $total === 1);

// Autoload: core, model e lib sem require manual
check(class_exists('Database') && class_exists('ContactModel') && class_exists('Parsedown'));

// asset(): versão pelo filemtime quando o arquivo existe
check(str_ends_with(asset('css/style.css'), '?v=' . filemtime(ROOT . '/public/assets/css/style.css')));
check(!str_contains(asset('nao/existe.css'), '?v='));

// Índice do post: ids únicos, sem acento, nunca começando por número
[$html, $toc] = BlogController::addHeadingIds('<h2>Introdução</h2><h3>Introdução</h3><h2>2024</h2>');
check(array_column($toc, 'id') === ['introducao', 'introducao-2', 's-2024']);
check(str_contains($html, '<h3 id="introducao-2">'));

// Rotas: só ações públicas; privados, herdados, estáticos e construtor dão 404
check(App::isAction(new BlogController, 'post') && App::isAction(new ContactController, 'send'));
foreach (['getProjects', 'redirect', 'nada'] as $m) check(!App::isAction(new HomeController, $m));
foreach (['addHeadingIds', '__construct'] as $m) check(!App::isAction(new BlogController, $m));

// Contato: apóstrofo no nome é válido (a mensagem curta impede o envio do e-mail)
$contact = new class extends ContactController {
    protected function json($data, $statusCode = 200) { throw new Error(json_encode($data)); }
};
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$_POST = ['nome' => "Joana D'Arc", 'number' => '(41) 99999-1234', 'email' => 'a@b.com', 'mensagem' => 'curta'];
try { $contact->send(); check(false); } catch (Error $e) {
    check(array_keys(json_decode($e->getMessage(), true)['errors']) === ['mensagem']);
}

// Erro fatal no envio (ex.: mail() desativado): responde JSON, guarda a mensagem e registra o motivo
$stub = new class extends ContactModel {
    public $logged = [];
    public function sendEmail($data) { throw new Error('mail indisponivel'); }
    public function logSubmission($data, $success) { $this->logged[] = [$data['mensagem'], $success]; }
};
$contact = new class($stub) extends ContactController {
    public function __construct(private $stub) { parent::__construct(); }
    protected function model($model) { return $this->stub; }
    protected function json($data, $statusCode = 200) { throw new Error((string)$statusCode); }
};
$oldLog = ini_set('error_log', $log = tempnam(sys_get_temp_dir(), 'vh'));
try { $contact->send(); check(false); } catch (Error $e) { check($e->getMessage() === '400'); }
$_POST['mensagem'] = 'mensagem valida';
try { $contact->send(); check(false); } catch (Error $e) { check($e->getMessage() === '500'); }
ini_set('error_log', (string)$oldLog);
check($stub->logged === [['mensagem valida', false]]);
check(str_contains(file_get_contents($log), 'mail indisponivel'));
unlink($log);

// Mensagens salvas no painel, inclusive quando o e-mail falha
Database::ensureSchema($pdo);
$_SESSION = [];
try { $contact->send(); check(false); } catch (Error $e) { check($e->getMessage() === '200'); }
$savedMessage = $pdo->query('SELECT * FROM contact_messages')->fetch();
check($savedMessage['message'] === 'mensagem valida' && (int)$savedMessage['email_sent'] === 0);
$pdo->exec("UPDATE contact_messages SET created_at = '2000-01-01 00:00:00'");
ContactModel::prune($pdo);
check((int)$pdo->query('SELECT COUNT(*) FROM contact_messages')->fetchColumn() === 0);
$_SESSION = [];

// E-mail: texto do visitante escapado uma única vez
$html = (new ReflectionMethod(ContactModel::class, 'getEmailTemplate'))->invoke(new ContactModel, ['mensagem' => '<b>oi</b>'] + $_POST);
check(str_contains($html, 'Joana D&#039;Arc') && str_contains($html, '&lt;b&gt;oi') && !str_contains($html, '&amp;'));

// Abas no Markdown do blog
$plain = "## Título\n\nTexto com [link](https://example.com).\n\n| A | B |\n|---|---|\n| 1 | 2 |";
$parser = new Parsedown();
$parser->setSafeMode(true);
check(BlogMarkdown::render($plain) === $parser->text($plain));

$tabsMd = "Antes [externo][ref].\n\n:::tabs Como publicar\nEscolha uma etapa.\n:::tab Preparar\n### Primeiro passo\n\nVeja o [link][ref].\n\n| A | B |\n|---|---|\n| 1 | 2 |\n:::tab Publicar\nSegundo conteúdo.\n:::\n\nEntre os blocos.\n\n:::tabs Outro\n:::tab Única\nTerceiro conteúdo.\n:::\n\nDepois.\n\n[ref]: https://example.com/ref";
$rendered = BlogMarkdown::render($tabsMd);
check(substr_count($rendered, 'data-md-tabs') === 2);
check(substr_count($rendered, 'role="tab"') === 3);
check(str_contains($rendered, '<table>') && str_contains($rendered, 'Escolha uma etapa.'));
check(substr_count($rendered, 'href="https://example.com/ref"') === 2);
check(str_contains($rendered, 'id="md-tabs-2-panel-1"'));
check(BlogMarkdown::render(str_replace("\n", "\r\n", $tabsMd)) === $rendered);
[$withIds, $tabsToc] = BlogController::addHeadingIds(BlogMarkdown::render("## md-tabs-1-panel-1\n\n" . $tabsMd));
check(!in_array('md-tabs-1-panel-1', array_column($tabsToc, 'id'), true));

// Blocos de código preservam a sintaxe como exemplo
$fenced = "````markdown\n:::tabs Exemplo\n```\n:::tab A\n:::\n````";
check(BlogMarkdown::render($fenced) === $parser->text($fenced));
$tilde = "~~~\n:::tabs Exemplo\n:::tab A\n:::\n~~~";
check(BlogMarkdown::render($tilde) === $parser->text($tilde));
$innerCode = ":::tabs Código\n:::tab A\n```\n:::\n:::tab B\n```\n:::" ;
check(substr_count(BlogMarkdown::render($innerCode), 'role="tab"') === 1);
check(str_contains(BlogMarkdown::render($innerCode), '<pre><code>'));

// Sintaxe incompleta preserva o conteúdo original
foreach ([
    ":::tabs Sem fim\n:::tab A\nConteúdo",
    ":::tabs Sem abas\nConteúdo\n:::",
    ":::tabs Nome vazio\n:::tab\nConteúdo\n:::",
    ":::tabs Teste\n:::tab Solta",
] as $invalid) {
    check(BlogMarkdown::render($invalid) === $parser->text($invalid));
}
$recovered = BlogMarkdown::render(":::tabs Incompleto\nTexto\n:::tabs Válido\n:::tab A\nConteúdo\n:::");
check(substr_count($recovered, 'data-md-tabs') === 1 && str_contains($recovered, ':::tabs Incompleto'));

// Títulos, abas e conteúdo continuam protegidos contra XSS
$unsafe = BlogMarkdown::render(":::tabs <script>alert(1)</script>\n:::tab <img src=x onerror=alert(1)>\n<script>alert(2)</script>\n\n[clique](javascript:alert(3))\n:::");
check(!str_contains($unsafe, '<script>') && !str_contains($unsafe, '<img') && !str_contains($unsafe, 'href="javascript:'));
check(str_contains($unsafe, '&lt;script&gt;'));

// Markdown nas descrições dos projetos
$projectsController = new class extends ProjectsController {
    public array $captured = [];
    protected function view($view, $data = []) { $this->captured = [$view, $data]; }
};
$projectPage = function (string $slug) use ($projectsController): array {
    $projectsController->show($slug);
    [$view, $data] = $projectsController->captured;
    $render = function ($view, $data) {
        extract($data);
        ob_start();
        require VIEWS_PATH . '/pages/' . $view . '.php';
        return ob_get_clean();
    };
    return [$render($view, $data), $data];
};
$insertProject = $pdo->prepare("INSERT INTO projects (slug, title, category, year, image, description, long_description, technologies, status) VALUES (?, ?, 'Web', '2026', '', ?, ?, '[]', 'published')");
$insertProject->execute(['md-antigo', 'Antigo', 'Texto simples & direto.', "Primeira linha\nSegunda linha\n\nOutro parágrafo com 2 < 3."]);
[$page, $data] = $projectPage('md-antigo');
check(str_contains($page, '<p>Primeira linha<br />'));
check(str_contains($page, '<p>Outro parágrafo com 2 &lt; 3.</p>'));
check($data['metaDescription'] === 'Texto simples & direto.');
check(!str_contains(BlogMarkdown::render("Primeira linha\nSegunda linha"), '<br'));

$projectMd = "## Arquitetura\n\nTexto **forte** e [link](https://example.com).\n\n- Item um\n- Item dois\n\n![Tela](/public/uploads/projeto-md.png)\n\n```\nlinha 1\nlinha 2\n```\n\n:::tabs Etapas\n:::tab Design\nPrimeira etapa\n:::tab Desenvolvimento\nSegunda etapa\n:::\n\n<script>alert(1)</script>\n\n[inseguro](javascript:alert(2))";
$insertProject->execute(['md-novo', 'Novo', 'Projeto **forte** com [PHP](https://php.net) <b>seguro</b>', $projectMd]);
[$page, $data] = $projectPage('md-novo');
check(str_contains($page, '<h2 id="arquitetura">Arquitetura</h2>'));
check(str_contains($page, '<strong>forte</strong>') && str_contains($page, '<li>Item um</li>'));
check(str_contains($page, '<pre><code>linha 1' . "\n" . 'linha 2</code></pre>'));
check(str_contains($page, 'data-md-tabs'));
check(!str_contains($page, '<script>alert(1)</script>') && !str_contains($page, 'href="javascript:'));
check(str_contains($page, '&lt;script&gt;alert(1)&lt;/script&gt;'));
check($data['metaDescription'] === 'Projeto forte com PHP <b>seguro</b>');
check(str_contains($page, 'Projeto forte com PHP &lt;b&gt;seguro&lt;/b&gt;'));
check(Media::inUse($pdo, 'projeto-md.png') && !Media::inUse($pdo, 'ausente.png'));

$projectsController->index();
[, $listData] = $projectsController->captured;
$listHtml = (function ($data) {
    extract($data);
    ob_start();
    require VIEWS_PATH . '/pages/projects.php';
    return ob_get_clean();
})($listData);
check(str_contains($listHtml, '<p>Projeto forte com PHP &lt;b&gt;seguro&lt;/b&gt;</p>'));
check(!str_contains($listHtml, '**forte**'));

$pdo->exec("UPDATE projects SET long_description = '' WHERE slug = 'md-novo'");
[$page] = $projectPage('md-novo');
check(str_contains($page, '<strong>forte</strong>'));
$pdo->exec("UPDATE projects SET long_description = NULL WHERE slug = 'md-novo'");
[$page] = $projectPage('md-novo');
check(str_contains($page, '<strong>forte</strong>'));

check(BlogMarkdown::plainText('![Tela inicial](https://example.com/a.png)') === 'Tela inicial');
check(BlogMarkdown::plainText(":::tabs Etapas\n:::tab Design\nPrimeira etapa\n:::") === 'Etapas Primeira etapa');
$fallbackSeo = Seo::projectDescription(['description' => '', 'long_description' => str_repeat('á', 200)]);
check(mb_strlen($fallbackSeo, 'UTF-8') === 160 && str_ends_with($fallbackSeo, '…'));
check(Seo::projectDescription(['description' => null, 'long_description' => null]) === '');
$pdo->exec("DELETE FROM projects WHERE slug IN ('md-antigo', 'md-novo')");

// .htaccess: pastas ocultas bloqueadas, .well-known e assets liberados
preg_match('/RewriteRule (\^\(app\S+)/', file_get_contents(ROOT . '/.htaccess'), $m);
foreach (['.git/config', '.claude/launch.json', 'core/App.php'] as $p) check(preg_match("#$m[1]#", $p) === 1);
foreach (['.well-known/acme-challenge/x', 'public/assets/css/style.css'] as $p) check(preg_match("#$m[1]#", $p) === 0);

echo "OK: $n checks\n";
