(function () {
    function activate(group, index, focus) {
        var tabs = Array.from(group.querySelectorAll(':scope > .md-tabs-grid > .md-tabs-list > [role="tab"]'));
        var panels = Array.from(group.querySelectorAll(':scope > .md-tabs-grid > .md-tabs-panels > .md-tabs-panel'));
        tabs.forEach(function (tab, i) {
            var selected = i === index;
            tab.setAttribute('aria-selected', selected ? 'true' : 'false');
            tab.tabIndex = selected ? 0 : -1;
            panels[i].hidden = !selected;
        });
        if (focus) tabs[index].focus();
    }

    function init(root) {
        (root || document).querySelectorAll('[data-md-tabs]').forEach(function (group) {
            if (group.dataset.tabsReady) return;
            group.dataset.tabsReady = 'true';

            var list = group.querySelector('.md-tabs-list');
            var tabs = Array.from(list.querySelectorAll('[role="tab"]'));
            var panels = Array.from(group.querySelectorAll('.md-tabs-panel'));

            panels.forEach(function (panel, i) {
                panel.setAttribute('role', 'tabpanel');
                panel.setAttribute('aria-labelledby', tabs[i].id);
                panel.tabIndex = 0;
            });

            tabs.forEach(function (tab, i) {
                tab.addEventListener('click', function () {
                    activate(group, i, false);
                });
                tab.addEventListener('keydown', function (e) {
                    var next;
                    if (e.key === 'ArrowDown' || e.key === 'ArrowRight') next = (i + 1) % tabs.length;
                    else if (e.key === 'ArrowUp' || e.key === 'ArrowLeft') next = (i - 1 + tabs.length) % tabs.length;
                    else if (e.key === 'Home') next = 0;
                    else if (e.key === 'End') next = tabs.length - 1;
                    else return;
                    e.preventDefault();
                    activate(group, next, true);
                });
            });

            list.hidden = false;
            group.classList.add('md-tabs-ready');
            activate(group, 0, false);
        });
    }

    // Links do índice para títulos dentro de uma aba abrem essa aba.
    function reveal(target) {
        if (!target) return;
        var panel = target.closest('.md-tabs-panel');
        if (!panel) return;
        var group = panel.closest('[data-md-tabs]');
        var panels = Array.from(group.querySelectorAll('.md-tabs-panel'));
        activate(group, panels.indexOf(panel), false);
    }

    function revealHash() {
        if (!location.hash) return;
        try {
            var target = document.getElementById(decodeURIComponent(location.hash.slice(1)));
            if (target && target.closest('.md-tabs-panel')) {
                reveal(target);
                target.scrollIntoView({ block: 'start' });
            }
        } catch (e) {}
    }

    document.addEventListener('click', function (e) {
        var link = e.target.closest('a[href^="#"]');
        if (!link) return;
        try {
            reveal(document.getElementById(decodeURIComponent(link.getAttribute('href').slice(1))));
        } catch (err) {}
    }, true);
    window.addEventListener('hashchange', revealHash);

    window.initBlogTabs = init;
    init(document);
    revealHash();
})();
