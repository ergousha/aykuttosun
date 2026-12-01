// Üst çubukta yana açılan arama kutusu ([data-header-search]) ve mobil çekmece menü araması ([data-drawer-search]).
// Katı CSP: satır içi olay işleyicisi ve style özniteliği kullanılmaz; kapalıyken inert ile odak sırasından çıkarılır.

export function initSearch() {
    const form = document.querySelector('[data-header-search]');
    const openBtn = document.querySelector('[data-search-open]');
    const input = form ? form.querySelector('[data-header-search-input]') : null;

    const isOpen = () => Boolean(form && form.classList.contains('is-open'));

    const close = (restoreFocus) => {
        if (!form || !isOpen()) return;
        form.classList.remove('is-open');
        form.setAttribute('inert', '');
        if (openBtn) {
            openBtn.setAttribute('aria-expanded', 'false');
            if (restoreFocus && typeof openBtn.focus === 'function') {
                openBtn.focus();
            }
        }
    };

    const open = () => {
        if (!form) return;
        form.removeAttribute('inert');
        form.classList.add('is-open');
        if (openBtn) openBtn.setAttribute('aria-expanded', 'true');
        if (input && typeof input.focus === 'function') {
            void form.offsetWidth;
            input.focus();
            window.requestAnimationFrame(() => {
                if (isOpen()) input.focus();
            });
        }
    };

    if (form && !isOpen()) {
        form.setAttribute('inert', '');
    }

    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-search-open]')) {
            if (isOpen()) {
                close(true);
            } else {
                open();
            }
            return;
        }

        if (event.target.closest('[data-search-close]')) {
            close(true);
            return;
        }

        if (event.target.closest('[data-menu-open]')) {
            close(false);
            return;
        }

        if (isOpen() && form && !form.contains(event.target)) {
            close(false);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && isOpen()) {
            event.preventDefault();
            close(true);
        }
    });

    document.querySelectorAll('[data-header-search], [data-drawer-search]').forEach((searchForm) => {
        searchForm.addEventListener('submit', (event) => {
            const field = searchForm.querySelector('input[name="q"]');
            if (!field) return;
            const trimmed = field.value.trim();
            if (trimmed === '') {
                event.preventDefault();
                field.focus();
                return;
            }
            field.value = trimmed;
        });
    });
}
