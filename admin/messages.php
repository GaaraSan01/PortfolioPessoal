<?php
require_once __DIR__ . '/auth.php';
admin_auth_check();

$pdo = Database::getInstance();
ContactModel::prune($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = $_POST['id'] ?? '';
    $action = $_POST['action'] ?? '';
    if (!is_string($_POST['csrf_token'] ?? null) || !csrf_check()) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Token inválido. Tente novamente.'];
    } elseif (!is_string($id) || !ctype_digit($id)) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Mensagem inválida.'];
    } else {
        try {
            if ($action === 'delete') {
                $pdo->prepare('DELETE FROM contact_messages WHERE id = ?')->execute([(int)$id]);
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Mensagem excluída.'];
            } elseif (in_array($action, ['read', 'unread'], true)) {
                $pdo->prepare('UPDATE contact_messages SET is_read = ? WHERE id = ?')->execute([$action === 'read' ? 1 : 0, (int)$id]);
            } else {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Ação inválida.'];
            }
        } catch (Exception $e) {
            error_log('Admin messages: ' . $e->getMessage());
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Erro ao atualizar a mensagem.'];
        }
    }
    header('Location: ' . admin_url('messages.php'));
    exit;
}

$unreadOnly = ($_GET['filter'] ?? '') === 'unread';
$where = $unreadOnly ? ' WHERE is_read = 0' : '';
$total = (int)$pdo->query('SELECT COUNT(*) FROM contact_messages' . $where)->fetchColumn();
$unread = (int)$pdo->query('SELECT COUNT(*) FROM contact_messages WHERE is_read = 0')->fetchColumn();
$pages = max(1, (int)ceil($total / 10));
$page = max(1, min($pages, is_scalar($_GET['page'] ?? null) ? (int)$_GET['page'] : 1));
$offset = ($page - 1) * 10;
$messages = $pdo->query("SELECT * FROM contact_messages$where ORDER BY created_at DESC, id DESC LIMIT 10 OFFSET $offset")->fetchAll();

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$pageTitle = 'Mensagens';
$page_title = 'Mensagens — Admin VH';
$body_class = 'admin-body';
include __DIR__ . '/partials/header.php';
?>
<div class="page-header">
    <div>
        <h2>Mensagens</h2>
        <p><?= $unread ?> não lida(s). As mensagens são excluídas automaticamente após <?= ContactModel::RETENTION_DAYS ?> dias.</p>
    </div>
</div>

<?php if ($flash): ?>
    <div class="admin-alert <?= admin_e($flash['type']) ?>"><?= admin_e($flash['msg']) ?></div>
<?php endif; ?>

<nav class="admin-filters-actions" aria-label="Filtrar mensagens" style="margin-bottom: 1.5rem;">
    <a class="btn-sm" href="<?= admin_url('messages.php') ?>" <?= !$unreadOnly ? 'aria-current="page"' : '' ?>>Todas</a>
    <a class="btn-sm" href="<?= admin_url('messages.php?filter=unread') ?>" <?= $unreadOnly ? 'aria-current="page"' : '' ?>>Não lidas</a>
</nav>

<?php if (!$messages): ?>
    <div class="empty-state"><p><?= $unreadOnly ? 'Nenhuma mensagem não lida.' : 'Nenhuma mensagem recebida ainda.' ?></p></div>
<?php endif; ?>

<?php foreach ($messages as $m): ?>
<article class="message-card <?= $m['is_read'] ? '' : 'unread' ?>">
    <div class="message-header">
        <h3><?= admin_e($m['name']) ?></h3>
        <div class="media-actions">
            <?php if (!$m['is_read']): ?><span class="badge badge-warn">Não lida</span><?php endif; ?>
            <?php if (!$m['email_sent']): ?><span class="badge badge-gray">E-mail não enviado</span><?php endif; ?>
            <time datetime="<?= admin_e($m['created_at']) ?>"><?= admin_e(date('d/m/Y H:i', strtotime($m['created_at']))) ?></time>
        </div>
    </div>
    <p class="message-contact"><?= admin_e($m['email']) ?> · <?= admin_e($m['phone']) ?></p>
    <div class="message-body"><?= nl2br(admin_e($m['message'])) ?></div>
    <div class="media-actions">
        <a class="btn-sm" href="mailto:<?= admin_e($m['email']) ?>?subject=<?= rawurlencode('Resposta ao seu contato') ?>">Responder por e-mail</a>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
            <input type="hidden" name="action" value="<?= $m['is_read'] ? 'unread' : 'read' ?>">
            <button type="submit" class="btn-sm"><?= $m['is_read'] ? 'Marcar como não lida' : 'Marcar como lida' ?></button>
        </form>
        <form method="POST" data-confirm="Excluir esta mensagem permanentemente?">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
            <input type="hidden" name="action" value="delete">
            <button type="submit" class="btn-sm danger">Excluir</button>
        </form>
    </div>
</article>
<?php endforeach; ?>

<?php if ($pages > 1): ?>
<nav class="admin-pagination" aria-label="Paginação">
    <?php if ($page > 1): ?><a class="btn-sm" href="?<?= admin_e(http_build_query(['filter' => $unreadOnly ? 'unread' : '', 'page' => $page - 1])) ?>">← Anterior</a><?php endif; ?>
    <span>Página <?= $page ?> de <?= $pages ?></span>
    <?php if ($page < $pages): ?><a class="btn-sm" href="?<?= admin_e(http_build_query(['filter' => $unreadOnly ? 'unread' : '', 'page' => $page + 1])) ?>">Próxima →</a><?php endif; ?>
</nav>
<?php endif; ?>
<?php include __DIR__ . '/partials/footer.php'; ?>
