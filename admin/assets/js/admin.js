
document.addEventListener('DOMContentLoaded', () => {
    const tabBtns = document.querySelectorAll('.tab-btn');
    const writePanes = document.querySelectorAll('.write-pane');
    const previewPanes = document.querySelectorAll('.preview-pane');
    const mdInput = document.getElementById('markdownInput');
    const previewEl = document.querySelector('.preview-content');

    let previewRequest = 0;

    async function renderPreview() {
        if (!mdInput || !previewEl) return;
        const request = ++previewRequest;
        const form = mdInput.closest('form');
        const body = new FormData();
        body.append('content', mdInput.value);
        body.append('csrf_token', form.querySelector('[name="csrf_token"]').value);
        previewEl.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(previewEl.dataset.previewUrl, {
                method: 'POST',
                body: body,
                credentials: 'same-origin'
            });
            if (!response.ok || response.redirected) throw new Error('Falha na prévia');
            const data = await response.json();
            if (request !== previewRequest) return;

            // HTML gerado pelo mesmo renderizador seguro da página pública.
            previewEl.innerHTML = data.html;
            previewEl.querySelectorAll('table').forEach(table => {
                const wrapper = document.createElement('div');
                wrapper.className = 'table-wrapper';
                table.replaceWith(wrapper);
                wrapper.appendChild(table);
            });
            if (window.initBlogTabs) window.initBlogTabs(previewEl);
        } catch (error) {
            if (request !== previewRequest) return;
            previewEl.textContent = 'Não foi possível carregar a prévia. Tente novamente ou recarregue a página.';
        } finally {
            if (request === previewRequest) previewEl.removeAttribute('aria-busy');
        }
    }

    tabBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            tabBtns.forEach(b => b.classList.remove('active'));
            btn.classList.add('active');

            const tab = btn.dataset.tab;

            if (tab === 'write') {
                writePanes.forEach(p => p.classList.add('active'));
                previewPanes.forEach(p => p.classList.remove('active'));
            } else {
                writePanes.forEach(p => p.classList.remove('active'));
                previewPanes.forEach(p => p.classList.add('active'));
                renderPreview();
            }
        });
    });

    // Atualizar preview ao digitar (debounce 300ms)
    if (mdInput) {
        let debounceTimer;
        mdInput.addEventListener('input', () => {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => {
                // Só re-renderiza se preview estiver visível
                const previewVisible = document.querySelector('.preview-pane.active');
                if (previewVisible) renderPreview();
            }, 300);
        });
    }

    
    const alerts = document.querySelectorAll('.admin-alert.success');
    alerts.forEach(alert => {
        setTimeout(() => {
            alert.style.transition = 'opacity 0.5s';
            alert.style.opacity = '0';
            setTimeout(() => alert.remove(), 500);
        }, 4000);
    });

    
    // Contador de caracteres: <input data-counter="160">
    document.querySelectorAll('[data-counter]').forEach(field => {
        const max = Number(field.dataset.counter);
        const counter = document.createElement('small');
        counter.className = 'char-counter';
        counter.setAttribute('aria-live', 'polite');
        field.insertAdjacentElement('afterend', counter);
        const update = () => {
            const len = field.value.length;
            counter.textContent = `${len} / ${max} caracteres` + (len > max ? ' (será cortado no Google)' : '');
            counter.classList.toggle('is-over', len > max);
        };
        field.addEventListener('input', update);
        update();
    });

    // Prévia no Google: usa o campo de SEO ou, vazio, o campo de conteúdo equivalente
    document.querySelectorAll('.serp-preview').forEach(box => {
        const pick = (sel) => sel ? document.querySelector(sel) : null;
        const title = pick(box.dataset.title), titleFb = pick(box.dataset.titleFallback);
        const desc = pick(box.dataset.desc), descFb = pick(box.dataset.descFallback);
        const cut = (s, n) => s.length > n ? s.slice(0, n - 1).trimEnd() + '…' : s;
        const markdown = box.dataset.descMarkdown === '1';
        const longDesc = markdown ? document.querySelector('[name="long_description"]') : null;
        const plain = (s) => s
            .replace(/^:::(?:tabs?.*)?$/gm, '')
            .replace(/!\[([^\]]*)\]\([^)]*\)/g, '$1')
            .replace(/\[([^\]]+)\]\([^)]*\)/g, '$1')
            .replace(/^\s{0,3}(?:#{1,6}\s+|>\s?|[-*+]\s+|\d+\.\s+)/gm, '')
            .replace(/(\*\*|__|~~)(.+?)\1/g, '$2')
            .replace(/(`+)(.*?)\1/g, '$2')
            .replace(/\*([^*\n]+)\*/g, '$1')
            .replace(/\s+/g, ' ')
            .trim();
        const update = () => {
            // Igual ao Seo::meta: título próprio substitui "Conteúdo | Seção"; o nome do site vai sempre no fim
            const t = (title?.value.trim() || (titleFb?.value.trim() || 'Sem título') + (box.dataset.titleSuffix || '')) + (box.dataset.siteSuffix || '');
            const fallback = markdown
                ? plain(descFb?.value || '') || plain(longDesc?.value || '')
                : descFb?.value.trim();
            const d = desc?.value.trim() || fallback || 'Sem descrição: o Google vai escolher um trecho da página.';
            box.querySelector('.serp-title').textContent = cut(t, 60);
            box.querySelector('.serp-desc').textContent = cut(d, 160);
        };
        [title, titleFb, desc, descFb, longDesc].forEach(el => el?.addEventListener('input', update));
        update();
    });

    document.querySelectorAll('form[data-confirm]').forEach(form => {
        form.addEventListener('submit', (e) => {
            if (!confirm(form.dataset.confirm)) {
                e.preventDefault();
            }
        });
    });
});
