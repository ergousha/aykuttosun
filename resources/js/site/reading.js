import { store } from './storage.js';

// Okuma araçları: yazı boyutu ([data-fs]), okuma ilerleme çubuğu (.reader sayfalarında), bölüme kaydırma
// ([data-goto]), yıl ([data-year]) ve "yeniden dene" ([data-reload]).
const SIZE_KEY = 'td-rs';
const DEFAULT_SIZE = 1.08;

function changeSize(step) {
    const current = parseFloat(store.get(SIZE_KEY)) || DEFAULT_SIZE;
    const next = Math.min(1.5, Math.max(0.85, current + 0.08 * step));
    const value = String(Math.round(next * 100) / 100);
    store.set(SIZE_KEY, value);
    document.documentElement.style.setProperty('--rs', value);
}

function initProgress() {
    const bar = document.createElement('div');
    bar.className = 'progress';
    bar.setAttribute('aria-hidden', 'true');
    bar.dataset.test = 'reading-progress';
    document.body.appendChild(bar);

    let scheduled = false;
    const update = () => {
        scheduled = false;
        if (!document.querySelector('.reader')) {
            bar.style.width = '0';
            return;
        }
        const doc = document.documentElement;
        const max = doc.scrollHeight - doc.clientHeight;
        bar.style.width = (max > 0 ? (doc.scrollTop / max) * 100 : 0) + '%';
    };
    window.addEventListener(
        'scroll',
        () => {
            if (!scheduled) {
                scheduled = true;
                window.requestAnimationFrame(update);
            }
        },
        { passive: true },
    );
    update();
}

export function initReading() {
    document.addEventListener('click', (event) => {
        const size = event.target.closest('[data-fs]');
        if (size) {
            changeSize(Number(size.dataset.fs) || 0);
            return;
        }
        const goto = event.target.closest('[data-goto]');
        if (goto) {
            const target = document.getElementById(goto.dataset.goto);
            if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
            return;
        }
        if (event.target.closest('[data-reload]')) window.location.reload();
    });

    const year = String(new Date().getFullYear());
    document.querySelectorAll('[data-year]').forEach((el) => {
        el.textContent = year;
    });

    initProgress();
}
