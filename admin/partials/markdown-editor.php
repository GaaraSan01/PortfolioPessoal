<?php
// Editor compartilhado entre posts e projetos.
$mdId ??= 'markdownInput';
$mdName ??= 'content';
$mdLabel ??= 'Conteúdo em Markdown *';
$mdRows ??= 24;
$mdValue ??= $post['content'] ?? '';
$mdPreviewQuery ??= '';
?>
<!-- Editor Markdown com Preview -->
<div class="form-group">
    <div class="editor-header">
        <label for="<?= $mdId ?>"><?= $mdLabel ?></label>
        <div class="editor-tabs">
            <button type="button" class="tab-btn active" data-tab="write">Escrever</button>
            <button type="button" class="tab-btn" data-tab="preview">Preview</button>
        </div>
    </div>
    <div class="markdown-toolbar" role="toolbar" aria-label="Formatar Markdown">
        <button type="button" class="btn-sm" data-md="heading">Título</button>
        <button type="button" class="btn-sm" data-md="bold"><strong>Negrito</strong></button>
        <button type="button" class="btn-sm" data-md="italic"><em>Itálico</em></button>
        <button type="button" class="btn-sm" data-md="list">Lista</button>
        <button type="button" class="btn-sm" data-md="link">Link</button>
        <button type="button" class="btn-sm" data-media-pick="markdown">Imagem</button>
        <button type="button" class="btn-sm" data-md="code">Código</button>
        <button type="button" class="btn-sm" data-md="quote">Citação</button>
        <button type="button" class="btn-sm" data-md="tabs">Abas</button>
    </div>
    <div class="editor-container">
        <div class="editor-pane write-pane active">
            <textarea name="<?= $mdName ?>" id="<?= $mdId ?>" rows="<?= $mdRows ?>" placeholder="# Seu título

Seu conteúdo em Markdown aqui...

## Subtítulo

Parágrafo com **negrito** e *itálico*.

```javascript
console.log('Exemplo de código');
```"><?= htmlspecialchars((string)$mdValue) ?></textarea>
        </div>
        <div class="editor-pane preview-pane" id="markdownPreview">
            <div class="preview-content post-body" data-preview-url="<?= htmlspecialchars(admin_url('posts/preview.php') . $mdPreviewQuery, ENT_QUOTES, 'UTF-8') ?>"></div>
        </div>
    </div>
    <small>Suporte completo a Markdown: títulos, negrito, listas, links, código e blockquotes.
        Para criar abas, use <code>:::tabs Título</code>, inicie cada aba com <code>:::tab Nome</code> e termine com <code>:::</code>, cada marcador em sua própria linha.</small>
</div>

