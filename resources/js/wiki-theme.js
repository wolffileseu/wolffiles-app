// Wolffiles Wiki — Theme Toggle (light/dark) mit localStorage
// Inline-Init im <head> verhindert Flash-of-Wrong-Theme.

(function () {
    const KEY = 'wolffiles-wiki-theme';

    function apply(theme) {
        const root = document.querySelector('.wiki-skin');
        if (!root) return;
        if (theme === 'light') {
            root.classList.add('wiki-light');
        } else {
            root.classList.remove('wiki-light');
        }
        const btn = document.querySelector('.wiki-theme-toggle');
        if (btn) {
            btn.textContent = theme === 'light' ? btn.dataset.dark : btn.dataset.light;
            btn.dataset.currentTheme = theme;
        }
    }

    function current() {
        return localStorage.getItem(KEY) || 'dark';
    }

    function toggle() {
        const next = current() === 'light' ? 'dark' : 'light';
        localStorage.setItem(KEY, next);
        apply(next);
    }

    // Mobile sidebar toggle (inkludiert hier weil eng verwandt)
    function mobileToggle() {
        const sb = document.querySelector('.wiki-sidebar');
        if (!sb) return;
        const open = sb.classList.toggle('is-open');
        document.querySelector('.wiki-mobile-toggle')?.setAttribute('aria-expanded', open);
    }

    // Breite Tabellen zeigen, dass es rechts weitergeht
    function tables() {
        const boxes = document.querySelectorAll('.wiki-tablewrap');
        const mark = (b) => {
            b.classList.toggle('is-wide', b.scrollWidth > b.clientWidth + 1);
            b.classList.toggle('is-end', b.scrollLeft + b.clientWidth >= b.scrollWidth - 4);
        };
        const seen = new ResizeObserver((list) => list.forEach((e) => mark(e.target)));
        boxes.forEach((b) => {
            seen.observe(b);
            b.addEventListener('scroll', () => mark(b), { passive: true });
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        tables();
        apply(current());
        const btn = document.querySelector('.wiki-theme-toggle');
        if (btn) btn.addEventListener('click', toggle);
        const mb = document.querySelector('.wiki-mobile-toggle');
        if (mb) mb.addEventListener('click', mobileToggle);
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && document.querySelector('.wiki-sidebar.is-open')) { mobileToggle(); mb?.focus(); }
        });
    });

    // Globally für inline-onclick-Fallbacks
    window.wikiThemeToggle = toggle;
})();
