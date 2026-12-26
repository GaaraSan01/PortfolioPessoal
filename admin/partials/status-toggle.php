<form method="POST" action="<?= admin_url('status.php') ?>">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <input type="hidden" name="type" value="<?= admin_e($toggleType) ?>">
    <input type="hidden" name="id" value="<?= (int)$toggleItem['id'] ?>">
    <input type="hidden" name="status" value="<?= ($toggleItem['status'] ?? 'draft') === 'published' ? 'draft' : 'published' ?>">
    <input type="hidden" name="return" value="<?= admin_e(admin_list_query($list)) ?>">
    <button type="submit" class="btn-sm"><?= ($toggleItem['status'] ?? 'draft') === 'published' ? 'Despublicar' : 'Publicar' ?></button>
</form>
