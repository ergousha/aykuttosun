// Mobil çekmece menü: [data-menu-open] açar, [data-menu-close], Escape ve çekmece içi bağlantı seçimi kapatır.
let lastFocus = null;

function setOpen(open, { restoreFocus = true } = {}) {
    document.body.classList.toggle('menu-open', open);
    document.querySelectorAll('[data-menu-open]').forEach((button) => {
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    const drawer = document.getElementById('drawer');
    if (!drawer) return;
    if (open) {
        lastFocus = document.activeElement;
        const close = drawer.querySelector('[data-menu-close]');
        if (close) close.focus();
    } else {
        if (restoreFocus && lastFocus && typeof lastFocus.focus === 'function') {
            lastFocus.focus();
        }
        lastFocus = null;
    }
}

export function initMenu() {
    const drawer = document.getElementById('drawer');
    if (drawer && !document.body.classList.contains('menu-open')) drawer.setAttribute('inert', '');

    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-menu-open]')) {
            if (drawer) drawer.removeAttribute('inert');
            setOpen(true);
        } else if (event.target.closest('[data-menu-close]')) {
            setOpen(false);
            if (drawer) drawer.setAttribute('inert', '');
        } else if (document.body.classList.contains('menu-open') && event.target.closest('#drawer a[href]')) {
            setOpen(false, { restoreFocus: false });
            if (drawer) {
                window.setTimeout(() => {
                    if (!document.body.classList.contains('menu-open')) drawer.setAttribute('inert', '');
                }, 0);
            }
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && document.body.classList.contains('menu-open')) {
            setOpen(false);
            if (drawer) drawer.setAttribute('inert', '');
        }
    });
}
