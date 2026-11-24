// Mobil çekmece menü: [data-menu-open] açar, [data-menu-close] ve Escape kapatır.
let lastFocus = null;

function setOpen(open) {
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
    } else if (lastFocus && typeof lastFocus.focus === 'function') {
        lastFocus.focus();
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
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && document.body.classList.contains('menu-open')) {
            setOpen(false);
            if (drawer) drawer.setAttribute('inert', '');
        }
    });
}
