document.addEventListener('DOMContentLoaded', () => {
    const state = document.getElementById('admin-state');
    if (!state) return;

    // Menu em telas pequenas
    const sidebar = document.getElementById('admin-sidebar');
    const menu = document.querySelector('.admin-menu-toggle');
    if (sidebar && menu) {
        document.body.classList.add('admin-menu-ready');
        const setMenu = (open) => {
            sidebar.classList.toggle('is-open', open);
            menu.setAttribute('aria-expanded', String(open));
        };
        menu.addEventListener('click', () => setMenu(!sidebar.classList.contains('is-open')));
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && sidebar.classList.contains('is-open')) {
                setMenu(false);
                menu.focus();
            }
        });
        document.addEventListener('click', (e) => {
            if (sidebar.classList.contains('is-open') && !sidebar.contains(e.target) && !menu.contains(e.target)) setMenu(false);
        });
    }

    // Rótulos das colunas para exibir tabelas como cartões no celular
    document.querySelectorAll('.admin-table').forEach(table => {
        const headers = Array.from(table.querySelectorAll('thead th')).map(th => th.textContent.trim());
        table.querySelectorAll('tbody tr').forEach(row => {
            Array.from(row.children).forEach((cell, i) => {
                if (headers[i]) cell.dataset.label = headers[i];
            });
        });
    });

    const storage = {
        get(key) { try { return JSON.parse(localStorage.getItem(key)); } catch (_) { return null; } },
        set(key, value) { try { localStorage.setItem(key, JSON.stringify(value)); return true; } catch (_) { return false; } },
        remove(key) { try { localStorage.removeItem(key); } catch (_) {} }
    };
    const draftKey = name => `admin-draft:${state.dataset.user}:${name}`;
    if (state.dataset.saved) storage.remove(draftKey(state.dataset.saved));

    const form = document.querySelector('form[data-autosave]');
    let changed = () => {};

    // Editor Markdown
    const markdown = document.getElementById('markdownInput');
    const reading = document.querySelector('[name="reading_time"]');
    const updateReading = () => {
        if (!markdown || !reading) return;
        const words = markdown.value.trim().split(/\s+/).filter(Boolean).length;
        reading.value = Math.max(1, Math.ceil(words / 200));
    };
    if (markdown) markdown.addEventListener('input', updateReading);

    function insertMarkdown(text, selectStart = text.length, selectEnd = selectStart) {
        if (!markdown) return;
        document.querySelector('.tab-btn[data-tab="write"]')?.click();
        const start = markdown.selectionStart;
        markdown.setRangeText(text, start, markdown.selectionEnd, 'end');
        markdown.focus();
        markdown.setSelectionRange(start + selectStart, start + selectEnd);
        markdown.dispatchEvent(new Event('input', { bubbles: true }));
    }

    document.querySelectorAll('[data-md]').forEach(button => {
        button.addEventListener('click', () => {
            const selected = markdown.value.slice(markdown.selectionStart, markdown.selectionEnd);
            const wrap = (before, after, fallback) => {
                const content = selected || fallback;
                insertMarkdown(before + content + after, before.length, before.length + content.length);
            };
            const block = (text) => {
                const before = markdown.value.slice(0, markdown.selectionStart);
                const after = markdown.value.slice(markdown.selectionEnd);
                const prefix = before && !before.endsWith('\n\n') ? (before.endsWith('\n') ? '\n' : '\n\n') : '';
                const suffix = after.startsWith('\n\n') ? '' : (after.startsWith('\n') ? '\n' : '\n\n');
                insertMarkdown(prefix + text + suffix);
            };
            switch (button.dataset.md) {
                case 'heading': block('## ' + (selected || 'Título')); break;
                case 'bold': wrap('**', '**', 'texto em negrito'); break;
                case 'italic': wrap('*', '*', 'texto em itálico'); break;
                case 'list': block((selected || 'Item').split('\n').map(line => '- ' + line).join('\n')); break;
                case 'link': {
                    const label = selected || 'texto do link';
                    const prefix = '[' + label + '](';
                    insertMarkdown(prefix + 'https://)', prefix.length, prefix.length + 8);
                    break;
                }
                case 'code':
                    if (selected.includes('\n')) block('```\n' + selected + '\n```');
                    else wrap('`', '`', 'código');
                    break;
                case 'quote': block((selected || 'Citação').split('\n').map(line => '> ' + line).join('\n')); break;
                case 'tabs': block(':::tabs ' + (selected || 'Título') + '\n:::tab Primeira etapa\nConteúdo da primeira etapa.\n:::tab Segunda etapa\nConteúdo da segunda etapa.\n:::'); break;
            }
        });
    });

    // Prévia da capa
    const cover = document.querySelector('form[data-autosave^="projects:"] [name="image"]');
    const coverPreview = document.querySelector('[data-cover-preview]');
    function showCover(src) {
        if (!coverPreview) return;
        coverPreview.hidden = !src;
        if (src) coverPreview.src = src;
        else coverPreview.removeAttribute('src');
    }
    function updateCover() {
        if (!cover) return;
        const file = form?.querySelector('[name="image_file"]')?.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = () => {
                if (form.querySelector('[name="image_file"]').files[0] === file) showCover(reader.result);
            };
            reader.readAsDataURL(file);
            return;
        }
        const value = cover.value.trim();
        if (/^https?:\/\//i.test(value)) showCover(value);
        else showCover(value ? state.dataset.uploads + encodeURIComponent(value.replace(/^\/+/, '')) : '');
    }
    if (cover) {
        cover.addEventListener('input', updateCover);
        form.querySelector('[name="image_file"]')?.addEventListener('change', updateCover);
    }

    // Biblioteca de mídia
    const dialog = document.getElementById('media-dialog');
    const library = document.querySelector('[data-gallery-library]');

    function addLibraryImage(name, thumb) {
        if (!library) return;
        if (Array.from(library.querySelectorAll('input')).some(input => input.value === name)) return;
        const item = document.createElement('span');
        item.className = 'media-selected-item';
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'gallery_library[]';
        input.value = name;
        const img = document.createElement('img');
        img.src = thumb || state.dataset.uploads + encodeURIComponent(name);
        img.alt = '';
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'btn-sm';
        remove.dataset.removeLibrary = '';
        remove.setAttribute('aria-label', 'Remover ' + name);
        remove.textContent = '×';
        item.append(input, img, remove);
        library.append(item);
    }
    library?.addEventListener('click', (e) => {
        const button = e.target.closest('[data-remove-library]');
        if (button) {
            button.closest('.media-selected-item').remove();
            changed();
        }
    });

    if (dialog) {
        const grid = document.getElementById('media-dialog-grid');
        const search = document.getElementById('media-dialog-search');
        const upload = document.getElementById('media-dialog-upload');
        const status = document.getElementById('media-dialog-status');
        const alt = document.getElementById('media-dialog-alt');
        let files = [];
        let target = '';

        function choose(file) {
            if (target === 'markdown') {
                const description = alt.value.trim().replace(/[\[\]\n]/g, ' ');
                const url = new URL(file.url, location.href).pathname;
                dialog.close();
                insertMarkdown(`![${description}](${url})`);
            } else if (target === 'gallery') {
                addLibraryImage(file.name, file.thumb);
                changed();
                dialog.close();
            } else {
                const input = target === 'og'
                    ? document.querySelector('[name="seo[site.og_image]"]')
                    : document.querySelector('[name="image"]');
                if (input) {
                    input.value = file.name;
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                }
                dialog.close();
            }
        }

        function render() {
            grid.replaceChildren();
            const q = search.value.trim().toLocaleLowerCase('pt-BR');
            const visible = files.filter(file => file.name.toLocaleLowerCase('pt-BR').includes(q));
            visible.forEach(file => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'media-choice';
                const img = document.createElement('img');
                img.src = file.thumb;
                img.alt = '';
                img.loading = 'lazy';
                const name = document.createElement('span');
                name.textContent = file.name;
                button.append(img, name);
                button.addEventListener('click', () => choose(file));
                grid.append(button);
            });
            if (!visible.length) status.textContent = files.length ? 'Nenhuma imagem encontrada.' : 'Nenhuma imagem enviada ainda.';
        }

        document.querySelectorAll('[data-media-pick]').forEach(button => {
            button.addEventListener('click', async () => {
                target = button.dataset.mediaPick;
                dialog.querySelector('[data-media-alt]').hidden = target !== 'markdown';
                alt.value = target === 'markdown' && markdown
                    ? markdown.value.slice(markdown.selectionStart, markdown.selectionEnd) : '';
                search.value = '';
                upload.value = '';
                files = [];
                grid.replaceChildren();
                status.textContent = 'Carregando imagens…';
                dialog.showModal();
                try {
                    const response = await fetch(dialog.dataset.url + '?format=json', { credentials: 'same-origin' });
                    if (!response.ok || response.redirected) throw new Error();
                    files = (await response.json()).files;
                    status.textContent = '';
                    render();
                } catch (_) {
                    status.textContent = 'Não foi possível carregar a biblioteca. Verifique se sua sessão continua ativa.';
                }
            });
        });

        search.addEventListener('input', () => { status.textContent = ''; render(); });
        dialog.querySelector('[data-media-close]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', e => { if (e.target === dialog) dialog.close(); });

        upload.addEventListener('change', async () => {
            const file = upload.files[0];
            if (!file) return;
            const max = Number(state.dataset.maxFile);
            if (max > 0 && file.size > max) {
                status.textContent = 'Imagem muito grande. ' + state.dataset.limitText;
                upload.value = '';
                return;
            }
            const body = new FormData();
            body.append('csrf_token', dialog.dataset.csrf);
            body.append('action', 'upload');
            body.append('ajax', '1');
            body.append('media[]', file);
            upload.disabled = true;
            status.textContent = 'Enviando imagem…';
            try {
                const response = await fetch(dialog.dataset.url, { method: 'POST', body, credentials: 'same-origin' });
                if (response.redirected) throw new Error();
                const data = await response.json();
                if (data.files) files = data.files;
                status.textContent = (data.errors || []).join(' ');
                search.value = '';
                render();
            } catch (_) {
                status.textContent = 'Não foi possível enviar a imagem.';
            } finally {
                upload.disabled = false;
                upload.value = '';
            }
        });
    }

    document.querySelectorAll('[data-copy]').forEach(button => {
        button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(button.dataset.copy);
                button.textContent = 'Copiado';
                setTimeout(() => { button.textContent = 'Copiar nome'; }, 1500);
            } catch (_) {
                window.prompt('Copie o nome do arquivo:', button.dataset.copy);
            }
        });
    });

    // Limites de upload
    function uploadError(targetForm) {
        const maxFile = Number(state.dataset.maxFile);
        const maxPost = Number(state.dataset.maxPost);
        let total = 0;
        for (const input of targetForm.querySelectorAll('input[type="file"]')) {
            for (const file of input.files) {
                total += file.size;
                if (maxFile > 0 && file.size > maxFile) return 'A imagem "' + file.name + '" é muito grande. ' + state.dataset.limitText;
            }
        }
        if (maxPost > 0 && total > maxPost) return 'O envio excedeu o tamanho permitido. ' + state.dataset.limitText;
        return '';
    }

    document.querySelectorAll('form').forEach(f => {
        f.addEventListener('submit', (e) => {
            const error = uploadError(f);
            if (!error) return;
            e.preventDefault();
            let alert = f.querySelector('[data-upload-error]');
            if (!alert) {
                alert = document.createElement('div');
                alert.className = 'admin-alert error';
                alert.setAttribute('role', 'alert');
                alert.dataset.uploadError = '';
                f.prepend(alert);
            }
            alert.textContent = error;
            alert.scrollIntoView({ block: 'center' });
        });
    });

    // Rascunho local: não altera o conteúdo publicado até o envio do formulário.
    if (form) {
        const key = draftKey(form.dataset.autosave);
        const version = form.querySelector('[name="gallery_version"]')?.value || '';
        const fields = () => Array.from(form.elements).filter(el =>
            el.name && !['file', 'submit', 'button', 'password'].includes(el.type) &&
            !['csrf_token', 'gallery_version', 'gallery_present', 'display_present', 'reading_time', 'gallery_library[]'].includes(el.name)
        );
        const snapshot = () => {
            const values = {};
            fields().forEach(el => {
                values[el.name] = (el.type === 'checkbox' || el.type === 'radio') ? el.checked : el.value;
            });
            if (library) values._library = Array.from(library.querySelectorAll('input')).map(input => input.value);
            return values;
        };
        const initial = JSON.stringify(snapshot());
        let submitting = false;
        let timer = null;
        let pending = storage.get(key);

        const indicator = document.createElement('p');
        indicator.className = 'autosave-status';
        indicator.setAttribute('role', 'status');
        indicator.textContent = 'As alterações são guardadas automaticamente neste navegador. Use Ctrl+S para salvar no site.';
        form.querySelector('.form-actions')?.before(indicator);

        const save = () => {
            clearTimeout(timer);
            if (pending) return;
            const current = snapshot();
            if (JSON.stringify(current) === initial) {
                storage.remove(key);
                return;
            }
            const ok = storage.set(key, { values: current, version, time: Date.now() });
            indicator.textContent = ok
                ? 'Rascunho guardado neste navegador às ' + new Date().toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' }) + '. Salve o formulário para aplicar no site.'
                : 'Não foi possível guardar o rascunho neste navegador. Salve o formulário para não perder as alterações.';
        };

        const isDirty = () => JSON.stringify(snapshot()) !== initial ||
            Array.from(form.querySelectorAll('input[type="file"]')).some(input => input.files.length > 0);

        changed = () => {
            clearTimeout(timer);
            timer = setTimeout(save, 600);
        };
        form.addEventListener('input', changed);
        form.addEventListener('change', changed);

        if (pending && (!pending.values || JSON.stringify(pending.values) === initial)) {
            if (!pending.values) storage.remove(key);
            pending = null;
        }

        if (pending) {
            const banner = document.createElement('div');
            banner.className = 'admin-alert draft-recovery';
            banner.setAttribute('role', 'status');
            const text = document.createElement('p');
            text.textContent = 'Há alterações não salvas deste formulário, guardadas neste navegador em ' +
                new Date(pending.time).toLocaleString('pt-BR') + '. Arquivos selecionados para envio precisam ser escolhidos novamente.';
            const restore = document.createElement('button');
            restore.type = 'button';
            restore.className = 'btn-sm';
            restore.textContent = 'Restaurar alterações';
            const discard = document.createElement('button');
            discard.type = 'button';
            discard.className = 'btn-sm';
            discard.textContent = 'Descartar';

            restore.addEventListener('click', () => {
                const sameGallery = pending.version === version;
                fields().forEach(el => {
                    if (!Object.prototype.hasOwnProperty.call(pending.values, el.name)) return;
                    if (!sameGallery && /^gallery_(caption|order|remove)\[/.test(el.name)) return;
                    const value = pending.values[el.name];
                    if (el.type === 'checkbox' || el.type === 'radio') el.checked = Boolean(value);
                    else el.value = value;
                    el.dispatchEvent(new Event('input', { bubbles: true }));
                    el.dispatchEvent(new Event('change', { bubbles: true }));
                });
                if (library && Array.isArray(pending.values._library)) {
                    library.replaceChildren();
                    pending.values._library.forEach(name => addLibraryImage(name));
                }
                pending = null;
                banner.remove();
                updateCover();
                updateReading();
                save();
                if (!sameGallery) indicator.textContent = 'A galeria foi alterada depois deste rascunho. Os demais campos foram restaurados; confira as imagens antes de salvar.';
            });
            discard.addEventListener('click', () => {
                pending = null;
                storage.remove(key);
                banner.remove();
                save();
            });
            banner.append(text, restore, discard);
            form.prepend(banner);
        }

        document.addEventListener('keydown', (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
                e.preventDefault();
                if (!dialog?.open) form.requestSubmit();
            }
        });

        form.addEventListener('submit', (e) => {
            if (e.defaultPrevented) return;
            // Ao enviar, substitui um rascunho antigo pelo conteúdo atual.
            pending = null;
            save();
            submitting = true;
        });
        window.addEventListener('beforeunload', (e) => {
            if (submitting) return;
            if (isDirty()) {
                save();
                e.preventDefault();
                e.returnValue = '';
            }
        });
        window.addEventListener('pageshow', () => { submitting = false; });
    }
});
