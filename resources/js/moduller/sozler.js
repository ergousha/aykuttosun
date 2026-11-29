// Sözler (C4): sözler sayfasında anlık arama ve "Rastgele" (İG §7, TG-APP-22).
// Arama tamamen istemci tarafındadır: yazarken ağ isteği yoktur; sayfa service worker önbelleğinden (çevrimdışı)
// açıldığında da çalışır. Olay delegasyonu kullanılır; katı CSP: satır içi işleyici yok, stil yalnızca sınıfla.
// Bkz. docs/kararlar.md K-C0-05, K-C4-06.

const HIGHLIGHT_CLASS = 'is-highlighted';
const HIGHLIGHT_MS = 2000;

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

    root.addEventListener('click', (event) => {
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
    document.querySelectorAll('[data-sozler]').forEach(setup);
}
