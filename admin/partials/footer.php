<?php

?>
<?php if (empty($hide_layout)): ?>
        </div> <!-- fechamento admin-content -->
    </main> <!-- fechamento admin-main -->
<?php endif; ?>

<?php if (empty($hide_layout)): ?>
<dialog class="media-dialog" id="media-dialog" aria-labelledby="media-dialog-title"
    data-url="<?= admin_e(admin_url('media.php')) ?>"
    data-uploads="<?= admin_e(uploads('')) ?>"
    data-csrf="<?= admin_e(csrf_token()) ?>">
    <div class="media-dialog-header">
        <h2 id="media-dialog-title">Biblioteca de mídia</h2>
        <button type="button" class="btn-sm" data-media-close>Fechar</button>
    </div>
    <div class="form-group">
        <label for="media-dialog-search">Buscar imagem</label>
        <input type="search" id="media-dialog-search">
    </div>
    <div class="form-group">
        <label for="media-dialog-upload">Enviar nova imagem</label>
        <input type="file" id="media-dialog-upload" accept="image/jpeg,image/png,image/gif,image/webp,image/avif">
        <small><?= Media::limitText() ?></small>
    </div>
    <div class="form-group" data-media-alt hidden>
        <label for="media-dialog-alt">Descrição da imagem</label>
        <input type="text" id="media-dialog-alt" placeholder="Descreva a imagem para quem não pode vê-la">
    </div>
    <p id="media-dialog-status" role="status"></p>
    <div class="media-grid" id="media-dialog-grid"></div>
</dialog>
<?php endif; ?>
<div id="admin-state" hidden
    data-user="<?= admin_e($_SESSION['admin_user_id'] ?? '') ?>"
    data-saved="<?= admin_e($_SESSION['admin_saved_form'] ?? '') ?>"
    data-uploads="<?= admin_e(uploads('')) ?>"
    data-max-file="<?= (int)Media::limits()['file'] ?>"
    data-max-post="<?= (int)Media::limits()['post'] ?>"
    data-limit-text="<?= admin_e(Media::limitText()) ?>"></div>
<?php unset($_SESSION['admin_saved_form']); ?>

<?php if (!empty($extra_js)): ?>
    <?= $extra_js ?>
<?php endif; ?>
<script src="<?= BASE_URL ?>/admin/assets/js/admin.js?v=<?= filemtime(ADMIN_PATH . '/assets/js/admin.js') ?>"></script>
<?php if (empty($hide_layout)): ?>
<script src="<?= BASE_URL ?>/admin/assets/js/admin-extra.js?v=<?= filemtime(ADMIN_PATH . '/assets/js/admin-extra.js') ?>"></script>
<?php endif; ?>
</body>
</html>
