<?php
require_once dirname(__DIR__) . '/auth.php';
admin_auth_check();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check()) {
    header('Location: ' . admin_url('projects/index.php')); exit;
}

$id = $_POST['id'] ?? null;

if ($id) {
    try {
        $pdo = Database::getInstance();
        $img = $pdo->prepare("SELECT image FROM projects WHERE id = ?");
        $img->execute([$id]);
        $image = $img->fetchColumn();
        $gallery = ProjectGallery::get($pdo, $id);

        $pdo->beginTransaction();
        $stmt = $pdo->prepare("DELETE FROM projects WHERE id = ?");
        $stmt->execute([$id]);
        $deleted = $stmt->rowCount() > 0;
        if ($deleted) {
            ProjectGallery::delete($pdo, $id);
            ProjectDisplay::delete($pdo, $id);
        }
        $pdo->commit();

        if ($deleted) {
            delete_upload($pdo, $image ?: null);
            foreach (array_unique(array_column($gallery['images'], 'src')) as $galleryImage) {
                delete_upload($pdo, $galleryImage);
            }
            Seo::deletePrefix("project.$id.");
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Projeto excluído com sucesso.'];
        } else {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Projeto não encontrado.'];
        }
    } catch (Exception $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Erro ao excluir projeto.'];
    }
} else {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'ID não fornecido.'];
}

header('Location: ' . admin_url('projects/index.php'));
exit;
