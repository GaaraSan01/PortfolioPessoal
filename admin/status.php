<?php
require_once __DIR__ . '/auth.php';
admin_auth_check();

$type = $_POST['type'] ?? '';
if (!in_array($type, ['projects', 'posts'], true)) {
    header('Location: ' . admin_url('dashboard.php'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($_POST['csrf_token'] ?? null) || !csrf_check()) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Token inválido. Tente novamente.'];
} else {
    $id = $_POST['id'] ?? '';
    $status = $_POST['status'] ?? '';
    if (!is_string($id) || !ctype_digit($id) || !in_array($status, ['published', 'draft'], true)) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Alteração de status inválida.'];
    } else {
        try {
            $pdo = Database::getInstance();
            $stmt = $pdo->prepare("SELECT id FROM $type WHERE id = ?");
            $stmt->execute([(int)$id]);
            if (!$stmt->fetchColumn()) {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Conteúdo não encontrado.'];
            } else {
                $pdo->prepare("UPDATE $type SET status = ? WHERE id = ?")->execute([$status, (int)$id]);
                $_SESSION['flash'] = ['type' => 'success', 'msg' => $status === 'published' ? 'Conteúdo publicado.' : 'Conteúdo movido para rascunho.'];
            }
        } catch (Exception $e) {
            error_log('Admin status: ' . $e->getMessage());
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Erro ao alterar o status.'];
        }
    }
}

parse_str(is_string($_POST['return'] ?? null) ? $_POST['return'] : '', $params);
$_GET = $params;
$query = admin_list_query(admin_list([]));
// A lista vazia sempre tem uma página; preserva a página solicitada separadamente.
if (isset($params['page']) && is_string($params['page']) && ctype_digit($params['page']) && (int)$params['page'] > 1) {
    $query .= ($query !== '' ? '&' : '') . 'page=' . (int)$params['page'];
}
header('Location: ' . admin_url($type . '/index.php') . ($query !== '' ? '?' . $query : ''));
exit;
