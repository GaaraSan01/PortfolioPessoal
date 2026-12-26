<form method="GET" class="admin-filters" role="search">
    <div class="form-group">
        <label for="filter-q">Buscar</label>
        <input type="search" id="filter-q" name="q" value="<?= admin_e($list['q']) ?>" placeholder="Título ou categoria">
    </div>
    <div class="form-group">
        <label for="filter-status">Status</label>
        <select id="filter-status" name="status">
            <option value="">Todos</option>
            <option value="published" <?= $list['status'] === 'published' ? 'selected' : '' ?>>Publicado</option>
            <option value="draft" <?= $list['status'] === 'draft' ? 'selected' : '' ?>>Rascunho</option>
        </select>
    </div>
    <div class="admin-filters-actions">
        <button type="submit" class="btn-primary">Filtrar</button>
        <?php if ($list['q'] !== '' || $list['status'] !== ''): ?>
            <a href="<?= admin_e(strtok($_SERVER['REQUEST_URI'], '?')) ?>" class="btn-secondary">Limpar</a>
        <?php endif; ?>
    </div>
</form>
<?php if ($list['q'] !== '' || $list['status'] !== ''): ?>
    <p class="admin-filter-count"><?= $list['total'] ?> resultado(s)</p>
<?php endif; ?>
