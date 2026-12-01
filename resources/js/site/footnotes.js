// Dipnot baloncuğu (popover): makale, deneme ve külliyat (risale) sayfalarındaki dipnot göndermelerine
// (sup.fn-ref a[href^="#dipnot-"]) tıklandığında veya masaüstünde üzerine gelindiğinde sayfa kaymadan
// ilgili dipnot metnini sayfa içi baloncukta gösterir. Sayfa sonundaki <section class="footnotes">
// listesi aşamalı iyileştirme (JS kapalı / yazdırma / SEO) için korunur.

const POPOVER_ID = 'fnPopover';
const CLOSE_DELAY_MS = 220;
const EDGE_MARGIN = 12;
const GAP = 10;
const MOBILE_BREAKPOINT = 640;

const CLOSE_PATH = '<path d="M6 6l12 12M18 6 6 18"/>';

function closeIcon() {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('focusable', 'false');
    // Sabit SVG işaretlemesi (kullanıcı girdisi değil).
    svg.innerHTML = CLOSE_PATH;
    return svg;
}

function noteIdFromLink(link) {
    const href = link.getAttribute('href') || '';
    if (!href.startsWith('#dipnot-')) return null;
    return href.slice(1);
}

function supportsHover() {
    return Boolean(window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches);
}

function isNarrowViewport() {
    return window.innerWidth <= MOBILE_BREAKPOINT;
}

function extractNoteNodes(noteEl) {
    const clone = noteEl.cloneNode(true);
    clone.querySelectorAll('.fn-back').forEach((el) => el.remove());

    while (
        clone.lastChild &&
        clone.lastChild.nodeType === Node.TEXT_NODE &&
        clone.lastChild.textContent.trim() === ''
    ) {
        clone.removeChild(clone.lastChild);
    }

    if (clone.lastChild && clone.lastChild.nodeType === Node.TEXT_NODE) {
        clone.lastChild.textContent = clone.lastChild.textContent.replace(/\s+$/, '');
    }

    return Array.from(clone.childNodes);
}

export function initFootnotes() {
    const links = Array.from(document.querySelectorAll('sup.fn-ref a[href^="#dipnot-"]')).filter((link) => {
        const id = noteIdFromLink(link);
        return Boolean(id && document.getElementById(id));
    });

    if (links.length === 0) return;

    const popover = document.createElement('div');
    popover.id = POPOVER_ID;
    popover.className = 'fn-popover';
    popover.setAttribute('role', 'dialog');
    popover.setAttribute('aria-label', 'Dipnot');
    popover.hidden = true;
    popover.dataset.test = 'dipnot-baloncuk';

    const head = document.createElement('div');
    head.className = 'fn-popover-head';

    const title = document.createElement('span');
    title.className = 'fn-popover-title';
    title.dataset.test = 'dipnot-baloncuk-baslik';

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'icon-btn sm fn-popover-close';
    closeBtn.setAttribute('aria-label', 'Dipnotu kapat');
    closeBtn.dataset.test = 'dipnot-baloncuk-kapat';
    closeBtn.appendChild(closeIcon());

    head.append(title, closeBtn);

    const body = document.createElement('div');
    body.className = 'fn-popover-body';
    body.dataset.test = 'dipnot-baloncuk-icerik';

    popover.append(head, body);
    document.body.appendChild(popover);

    let activeLink = null;
    let pinned = false;
    let hideTimer = null;
    let repositionScheduled = false;

    const clearHideTimer = () => {
        if (hideTimer !== null) {
            clearTimeout(hideTimer);
            hideTimer = null;
        }
    };

    const positionPopover = () => {
        if (!activeLink || popover.hidden) return;

        if (isNarrowViewport()) {
            popover.classList.add('is-sheet');
            popover.style.left = '';
            popover.style.top = '';
            return;
        }

        popover.classList.remove('is-sheet');

        const refRect = activeLink.getBoundingClientRect();
        if (refRect.bottom < 0 || refRect.top > window.innerHeight) {
            close(false);
            return;
        }

        const popRect = popover.getBoundingClientRect();
        const topbar = document.getElementById('topbar');
        const minTop = (topbar ? topbar.getBoundingClientRect().bottom : 0) + 8;

        let left = refRect.left + refRect.width / 2 - popRect.width / 2;
        left = Math.max(EDGE_MARGIN, Math.min(left, window.innerWidth - popRect.width - EDGE_MARGIN));

        let top = refRect.bottom + GAP;
        if (top + popRect.height > window.innerHeight - EDGE_MARGIN) {
            const above = refRect.top - popRect.height - GAP;
            top = above >= minTop ? above : Math.max(minTop, window.innerHeight - popRect.height - EDGE_MARGIN);
        }

        popover.style.left = Math.round(left) + 'px';
        popover.style.top = Math.round(top) + 'px';
    };

    const scheduleReposition = () => {
        if (!activeLink || popover.hidden || repositionScheduled) return;
        repositionScheduled = true;
        window.requestAnimationFrame(() => {
            repositionScheduled = false;
            positionPopover();
        });
    };

    const close = (restoreFocus) => {
        clearHideTimer();
        const previous = activeLink;
        if (activeLink) {
            activeLink.setAttribute('aria-expanded', 'false');
            activeLink = null;
        }
        pinned = false;
        popover.hidden = true;
        if (restoreFocus && previous && typeof previous.focus === 'function') {
            previous.focus();
        }
    };

    const open = (link, shouldPin) => {
        const noteId = noteIdFromLink(link);
        const noteEl = noteId ? document.getElementById(noteId) : null;
        if (!noteEl) return;

        clearHideTimer();

        if (activeLink && activeLink !== link) {
            activeLink.setAttribute('aria-expanded', 'false');
        }

        const number = (link.textContent || '').trim();
        title.textContent = number ? 'Dipnot ' + number : 'Dipnot';
        popover.setAttribute('aria-label', title.textContent);
        body.replaceChildren(...extractNoteNodes(noteEl));

        activeLink = link;
        pinned = shouldPin;
        link.setAttribute('aria-expanded', 'true');
        popover.hidden = false;
        body.scrollTop = 0;

        positionPopover();
    };

    const scheduleHoverClose = () => {
        if (pinned) return;
        clearHideTimer();
        hideTimer = setTimeout(() => {
            if (!pinned) close(false);
        }, CLOSE_DELAY_MS);
    };

    links.forEach((link) => {
        const number = (link.textContent || '').trim();
        link.setAttribute('role', 'button');
        link.setAttribute('aria-expanded', 'false');
        link.setAttribute('aria-controls', POPOVER_ID);
        if (number && !link.hasAttribute('aria-label')) {
            link.setAttribute('aria-label', 'Dipnot ' + number);
        }
        link.dataset.test = 'dipnot-ref';

        link.addEventListener('click', (event) => {
            event.preventDefault();
            if (activeLink === link && pinned) {
                close(true);
            } else {
                open(link, true);
            }
        });

        link.addEventListener('keydown', (event) => {
            if (event.key === ' ' || event.key === 'Enter') {
                event.preventDefault();
                if (activeLink === link && pinned) {
                    close(true);
                } else {
                    open(link, true);
                }
            }
        });

        link.addEventListener('mouseenter', () => {
            if (!supportsHover()) return;
            clearHideTimer();
            if (!pinned || activeLink === link) {
                open(link, pinned && activeLink === link);
            }
        });

        link.addEventListener('mouseleave', () => {
            if (!supportsHover()) return;
            scheduleHoverClose();
        });
    });

    popover.addEventListener('mouseenter', () => {
        clearHideTimer();
    });

    popover.addEventListener('mouseleave', () => {
        if (!supportsHover()) return;
        scheduleHoverClose();
    });

    closeBtn.addEventListener('click', () => {
        close(true);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && activeLink) {
            event.preventDefault();
            close(true);
        }
    });

    document.addEventListener('click', (event) => {
        if (!activeLink || popover.hidden) return;
        if (popover.contains(event.target) || activeLink.contains(event.target)) return;
        if (event.target.closest && event.target.closest('sup.fn-ref a[href^="#dipnot-"]')) return;
        close(false);
    });

    window.addEventListener('scroll', scheduleReposition, { passive: true });
    window.addEventListener('resize', scheduleReposition, { passive: true });
}
