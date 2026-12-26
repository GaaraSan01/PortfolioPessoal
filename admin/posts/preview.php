<?php
require_once dirname(__DIR__) . '/auth.php';
admin_auth_check();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    json(['error' => 'Método não permitido.'], 405);
}
if (!is_string($_POST['csrf_token'] ?? null) || !csrf_check()) {
    json(['error' => 'Token inválido. Recarregue a página.'], 403);
}
if (!isset($_POST['content']) || !is_string($_POST['content'])) {
    json(['error' => 'Conteúdo inválido.'], 400);
}

header('Cache-Control: no-store');
$isProject = ($_GET['type'] ?? '') === 'project';
[$html] = BlogController::addHeadingIds(BlogMarkdown::render($_POST['content'], $isProject));
json(['html' => $html]);
