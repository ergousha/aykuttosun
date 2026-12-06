// Sözler (C4): sözler sayfasında anlık arama, "Rastgele" (İG §7, TG-APP-22) ve kalıcı beğeni (kalp; K-ED-11).
// Arama ve yerel beğeni tamamen istemci tarafındadır: sayfa service worker önbelleğinden (çevrimdışı) açıldığında da
// çalışır. Olay delegasyonu kullanılır; katı CSP: satır içi işleyici yok, stil yalnızca sınıfla.
// Bkz. docs/kararlar.md K-C0-05, K-C4-06, K-ED-11.
import { initListSort } from '../site/list-sort.js';
import { store } from '../site/storage.js';

const HIGHLIGHT_CLASS = 'is-highlighted';
const HIGHLIGHT_MS = 2000;
const LIKED_KEY = 'td-soz-begeniler';
const SENT_KEY = 'td-soz-begeniler-gonderilen';
const LIKED_CLASS = 'is-liked';

function readIds(key) {
    const raw = store.get(key);
    if (!raw) return new Set();
    try {
        const parsed = JSON.parse(raw);
        if (!Array.isArray(parsed)) return new Set();
        return new Set(parsed.map((id) => String(id)).filter((id) => /^\d+$/.test(id)));
    } catch {
        return new Set();
    }
}

function writeIds(key, ids) {
    store.set(key, JSON.stringify(Array.from(ids)));
}

function applyLikeState(button, liked) {
    button.classList.toggle(LIKED_CLASS, liked);
    button.setAttribute('aria-pressed', liked ? 'true' : 'false');
    button.setAttribute('aria-label', liked ? 'Beğeniyi kaldır' : 'Sözü beğen');
}

function hydrateLikes(root) {
    const liked = readIds(LIKED_KEY);
    root.querySelectorAll('[data-soz-begen]').forEach((button) => {
        applyLikeState(button, liked.has(String(button.dataset.sozBegen || '')));
    });
}

function recordLike(id, url) {
    if (!url) return;
    const sent = readIds(SENT_KEY);
    if (sent.has(id)) return;

    fetch(url, {
        method: 'POST',
        credentials: 'omit',
        keepalive: true,
        cache: 'no-store',
    })
        .then((response) => {
            if (response.ok) {
                const latest = readIds(SENT_KEY);
                latest.add(id);
                writeIds(SENT_KEY, latest);
            }
        })
        .catch(() => {});
}

/**
 * Sunucudaki App\Domain\Text\TurkishNormalizer::searchable() ile aynı sonucu verir (TG-DB-06):
 * Türkçe küçük harf (İ→i, I→ı), şapkalı harfler sadeleşir (â→a, î→i, û→u), harf/rakam dışı her şey boşluk.
 * "İRFÂN", "irfân" ve "irfan" aynı biçime ("irfan") iner.
 */
export function normalizeTr(text) {
    return String(text)
        .normalize('NFC')
        .replace(/İ/g, 'i')
        .replace(/I/g, 'ı')
        .toLocaleLowerCase('tr')
        .replace(/\u0307/g, '')
        .replace(/â/g, 'a')
        .replace(/î/g, 'i')
        .replace(/û/g, 'u')
        .replace(/[^\p{L}\p{N}]+/gu, ' ')
        .trim();
}

/** Sorgunun bütün kelimeleri metinde geçiyorsa true (boş sorgu her şeyi gösterir). */
export function matchesQuery(normalizedText, query) {
    const tokens = normalizeTr(query).split(' ').filter(Boolean);
    return tokens.every((token) => normalizedText.includes(token));
}

function setup(root) {
    const input = root.querySelector('[data-soz-ara]');
    const empty = root.querySelector('[data-soz-bos]');
    const cards = Array.from(root.querySelectorAll('[data-soz]'));
    const texts = new WeakMap();
    let timer = null;

    cards.forEach((card) => {
        const quote = card.querySelector('blockquote');
        texts.set(card, normalizeTr(quote ? quote.textContent : card.textContent));
    });

    const filter = () => {
        const query = input ? input.value : '';
        let visible = 0;

        cards.forEach((card) => {
            const ok = matchesQuery(texts.get(card), query);
            card.hidden = !ok;
            if (ok) visible++;
        });

        if (empty) empty.hidden = visible > 0;
    };

    if (input) {
        input.addEventListener('input', filter);
        // Önbellekten/geri tuşuyla dönüldüğünde tarayıcının hatırladığı sorgu uygulanır.
        if (input.value) filter();
    }

    hydrateLikes(root);
    initListSort(root);

    root.addEventListener('click', (event) => {
        const likeBtn = event.target.closest('[data-soz-begen]');
        if (likeBtn) {
            const id = String(likeBtn.dataset.sozBegen || '');
            if (!/^\d+$/.test(id)) return;

            const liked = readIds(LIKED_KEY);
            const nowLiked = !liked.has(id);
            if (nowLiked) {
                liked.add(id);
            } else {
                liked.delete(id);
            }
            writeIds(LIKED_KEY, liked);
            applyLikeState(likeBtn, nowLiked);

            if (nowLiked) {
                recordLike(id, likeBtn.dataset.begenUrl || '');
            }
            return;
        }

        if (!event.target.closest('[data-soz-rastgele]') || cards.length === 0) return;

        if (input && input.value !== '') {
            input.value = '';
            filter();
        }

        const card = cards[Math.floor(Math.random() * cards.length)];
        const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        cards.forEach((other) => other.classList.remove(HIGHLIGHT_CLASS));
        card.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'center' });
        card.classList.add(HIGHLIGHT_CLASS);

        clearTimeout(timer);
        timer = setTimeout(() => card.classList.remove(HIGHLIGHT_CLASS), HIGHLIGHT_MS);
    });
}

export function initSozler() {
    const roots = Array.from(document.querySelectorAll('[data-sozler]'));
    roots.forEach(setup);

    if (roots.length > 0) {
        window.addEventListener('storage', (event) => {
            if (event.key === null || event.key === LIKED_KEY) {
                roots.forEach(hydrateLikes);
            }
        });
    }
}
