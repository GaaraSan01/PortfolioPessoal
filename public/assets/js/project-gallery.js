(function () {
    var gallery = document.querySelector('[data-project-gallery]');
    if (!gallery) return;

    var links = Array.from(gallery.querySelectorAll('[data-gallery-open]'));
    var count = links.length;
    var wrap = function (i) { return (i + count) % count; };
    var reduced = window.matchMedia('(prefers-reduced-motion: reduce)');

    function direction(e) {
        if (e.altKey || e.ctrlKey || e.metaKey) return 0;
        if (e.key === 'ArrowLeft') return -1;
        if (e.key === 'ArrowRight') return 1;
        return 0;
    }

    var isSlider = gallery.classList.contains('project-gallery--slider');
    var track = gallery.querySelector('[data-gallery-track]');
    var current = 0;
    var showSlide = function () {};

    if (isSlider && count > 1) {
        var status = gallery.querySelector('[data-gallery-status]');
        var thumbs = Array.from(gallery.querySelectorAll('[data-gallery-thumb]'));
        var slides = Array.from(gallery.querySelectorAll('.project-gallery-item'));

        var update = function (index) {
            current = index;
            status.textContent = (index + 1) + ' / ' + count;
            thumbs.forEach(function (thumb, i) {
                if (i === index) thumb.setAttribute('aria-current', 'true');
                else thumb.removeAttribute('aria-current');
            });
            slides.forEach(function (slide, i) {
                if (i !== index && slide.contains(document.activeElement)) {
                    track.focus({ preventScroll: true });
                }
                slide.inert = i !== index;
            });
        };

        showSlide = function (index, instant) {
            index = wrap(index);
            update(index);
            track.scrollTo({
                left: index * track.clientWidth,
                behavior: instant || reduced.matches ? 'instant' : 'smooth'
            });
        };

        gallery.querySelectorAll('[data-gallery-controls]').forEach(function (el) { el.hidden = false; });
        gallery.querySelector('[data-gallery-prev]').addEventListener('click', function () { showSlide(current - 1); });
        gallery.querySelector('[data-gallery-next]').addEventListener('click', function () { showSlide(current + 1); });
        thumbs.forEach(function (thumb, i) {
            thumb.addEventListener('click', function () { showSlide(i); });
        });

        // Atualiza após o usuário deslizar, sem sobrescrever a navegação por botões durante a animação.
        var timer;
        track.addEventListener('scroll', function () {
            clearTimeout(timer);
            timer = setTimeout(function () {
                if (!track.clientWidth) return;
                var index = Math.max(0, Math.min(count - 1, Math.round(track.scrollLeft / track.clientWidth)));
                if (index !== current) update(index);
            }, 150);
        }, { passive: true });

        gallery.addEventListener('keydown', function (e) {
            if (e.target.closest('dialog')) return;
            var d = direction(e);
            if (d) {
                e.preventDefault();
                showSlide(current + d);
            } else if (e.target === track && (e.key === 'Home' || e.key === 'End')) {
                e.preventDefault();
                showSlide(e.key === 'Home' ? 0 : count - 1);
            }
        });

        window.addEventListener('resize', function () { showSlide(current, true); });
        update(0);
    }

    var dialog = gallery.querySelector('[data-gallery-dialog]');
    if (!dialog || typeof dialog.showModal !== 'function') return;

    var dialogImage = dialog.querySelector('[data-gallery-dialog-image]');
    var dialogCaption = dialog.querySelector('[data-gallery-dialog-caption]');
    var dialogStatus = dialog.querySelector('[data-gallery-dialog-status]');
    var dialogIndex = 0;
    var opener = null;

    function showDialogImage(index) {
        dialogIndex = wrap(index);
        var link = links[dialogIndex];
        var image = link.querySelector('img');
        var caption = link.closest('figure').querySelector('figcaption');
        dialogImage.src = link.href;
        dialogImage.alt = image.alt;
        dialogCaption.textContent = caption ? caption.textContent : '';
        if (dialogStatus) dialogStatus.textContent = (dialogIndex + 1) + ' / ' + count;
    }

    links.forEach(function (link, i) {
        link.addEventListener('click', function (e) {
            if (e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
            e.preventDefault();
            opener = link;
            showDialogImage(i);
            dialog.showModal();
        });
    });

    dialog.querySelector('[data-gallery-close]').addEventListener('click', function () { dialog.close(); });
    dialog.addEventListener('click', function (e) {
        if (e.target === dialog) dialog.close();
    });
    dialog.addEventListener('close', function () {
        if (isSlider && count > 1 && dialogIndex !== current) {
            showSlide(dialogIndex, true);
            opener = links[dialogIndex];
        }
        if (opener) opener.focus({ preventScroll: true });
    });

    if (count > 1) {
        dialog.querySelector('[data-gallery-dialog-prev]').addEventListener('click', function () { showDialogImage(dialogIndex - 1); });
        dialog.querySelector('[data-gallery-dialog-next]').addEventListener('click', function () { showDialogImage(dialogIndex + 1); });
        dialog.addEventListener('keydown', function (e) {
            var d = direction(e);
            if (d) {
                e.preventDefault();
                showDialogImage(dialogIndex + d);
            }
        });

        var startX = null;
        var startY = null;
        dialogImage.addEventListener('pointerdown', function (e) {
            startX = e.clientX;
            startY = e.clientY;
        });
        dialogImage.addEventListener('pointerup', function (e) {
            if (startX === null) return;
            var dx = e.clientX - startX;
            var dy = e.clientY - startY;
            startX = null;
            if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy)) {
                showDialogImage(dialogIndex + (dx < 0 ? 1 : -1));
            }
        });
        dialogImage.addEventListener('pointercancel', function () { startX = null; });
    }
})();
