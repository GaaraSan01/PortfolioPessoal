<?php if ($list['pages'] > 1): ?>
<nav class="admin-pagination" aria-label="Paginação">
    <?php if ($list['page'] > 1): ?>
        <a class="btn-sm" href="?<?= admin_e(admin_list_query($list, $list['page'] - 1)) ?>">← Anterior</a>
    <?php endif; ?>
    <span>Página <?= $list['page'] ?> de <?= $list['pages'] ?></span>
    <?php if ($list['page'] < $list['pages']): ?>
        <a class="btn-sm" href="?<?= admin_e(admin_list_query($list, $list['page'] + 1)) ?>">Próxima →</a>
    <?php endif; ?>
</nav>
<?php endif; ?>
