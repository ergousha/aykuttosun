// "Sesli Dinle" oynatıcısı (TG-APP-21, K-C0-02): <x-site.sesli-dinle> işaretlemesine olay delegasyonuyla bağlanır.
// Oynat/duraklat, 15 sn geri/ileri, konum çubuğu ve süre. Sayfadaki bir oynatıcı başlayınca diğerleri durur.
// Her kaydın ilk oynatmasında, sayfa yüklemesi başına BİR kez, sayaç isteği gönderilir (GET data-dinle-url;
// çerezsiz, keepalive). İlerleme yalnızca CSSOM ile (--sesli-dinle-ilerleme) çizilir; katı CSP.
const ROOT = '[data-sesli-dinle]';
const MEDIA_EVENTS = ['play', 'playing', 'pause', 'ended', 'waiting', 'timeupdate', 'loadedmetadata', 'durationchange'];
const counted = new Set();

export function formatTime(value) {
    const total = Math.max(0, Math.floor(Number.isFinite(value) ? value : 0));
    const hours = Math.floor(total / 3600);
    const minutes = Math.floor((total % 3600) / 60);
    const seconds = String(total % 60).padStart(2, '0');
    return hours > 0 ? `${hours}:${String(minutes).padStart(2, '0')}:${seconds}` : `${minutes}:${seconds}`;
}

function parts(root) {
    return {
        audio: root.querySelector('[data-sesli-dinle-ses]'),
        toggle: root.querySelector('[data-sesli-dinle-oynat]'),
        bar: root.querySelector('[data-sesli-dinle-cubuk]'),
        elapsed: root.querySelector('[data-sesli-dinle-gecen]'),
        total: root.querySelector('[data-sesli-dinle-toplam]'),
    };
}

function durationOf(audio, bar) {
    if (Number.isFinite(audio.duration) && audio.duration > 0) return audio.duration;
    return Number(bar.max) || 0;
}

function render(root) {
    const { audio, bar, elapsed, total } = parts(root);
    if (!audio || !bar) return;
    const duration = durationOf(audio, bar);
    const current = audio.currentTime || 0;
    if (duration > 0 && Number(bar.max) !== Math.ceil(duration)) bar.max = String(Math.ceil(duration));
    bar.value = String(Math.floor(current));
    bar.setAttribute('aria-valuetext', `${formatTime(current)} / ${duration > 0 ? formatTime(duration) : '--:--'}`);
    bar.style.setProperty('--sesli-dinle-ilerleme', `${duration > 0 ? Math.min(100, (current / duration) * 100) : 0}%`);
    if (elapsed) elapsed.textContent = formatTime(current);
    if (total && duration > 0) total.textContent = formatTime(duration);
}

function setPlaying(root, playing) {
    const { toggle } = parts(root);
    root.classList.toggle('is-playing', playing);
    if (!playing) root.classList.remove('is-loading');
    if (toggle) toggle.setAttribute('aria-label', playing ? toggle.dataset.labelDuraklat : toggle.dataset.labelOynat);
}

function count(root) {
    const url = root.dataset.dinleUrl;
    if (!url || counted.has(url)) return;
    counted.add(url);
    fetch(url, { credentials: 'omit', keepalive: true, cache: 'no-store' }).catch(() => {});
}

function seek(root, seconds) {
    const { audio, bar } = parts(root);
    const duration = durationOf(audio, bar);
    const target = Math.max(0, duration > 0 ? Math.min(seconds, duration) : seconds);
    audio.currentTime = target;
    render(root);
}

function toggle(root) {
    const { audio } = parts(root);
    if (!audio.paused) {
        audio.pause();
        return;
    }
    document.querySelectorAll(`${ROOT} audio`).forEach((other) => {
        if (other !== audio && !other.paused) other.pause();
    });
    root.classList.add('is-loading');
    const started = audio.play();
    if (started) started.catch(() => root.classList.remove('is-loading'));
}

function onMediaEvent(event) {
    const audio = event.target;
    if (!(audio instanceof HTMLMediaElement) || !audio.matches('[data-sesli-dinle-ses]')) return;
    const root = audio.closest(ROOT);
    if (!root) return;
    switch (event.type) {
        case 'play':
            setPlaying(root, true);
            count(root);
            break;
        case 'playing':
            root.classList.remove('is-loading');
            break;
        case 'waiting':
            root.classList.add('is-loading');
            break;
        case 'pause':
        case 'ended':
            setPlaying(root, false);
            break;
        default:
            break;
    }
    render(root);
}

export function initSesliDinle() {
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-sesli-dinle-oynat], [data-sesli-dinle-atla]');
        const root = button ? button.closest(ROOT) : null;
        if (!root) return;
        if (button.hasAttribute('data-sesli-dinle-oynat')) {
            toggle(root);
            return;
        }
        seek(root, parts(root).audio.currentTime + (Number(button.dataset.sesliDinleAtla) || 0));
    });

    document.addEventListener('input', (event) => {
        const bar = event.target.closest ? event.target.closest('[data-sesli-dinle-cubuk]') : null;
        const root = bar ? bar.closest(ROOT) : null;
        if (root) seek(root, Number(bar.value) || 0);
    });

    // Medya olayları kabarcıklanmaz; belge düzeyinde yakalama evresinde dinlenir.
    MEDIA_EVENTS.forEach((type) => document.addEventListener(type, onMediaEvent, true));

    document.querySelectorAll(ROOT).forEach(render);
}
