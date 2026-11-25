// Etkinlikler ve katılım talebi (D1): ziyaretçi davranışları.
// site.js bu işlevi bir kez çağırır. Olay delegasyonu; katı CSP: satır içi işleyici yok, stil yalnızca CSSOM ile.
// Bkz. docs/kararlar.md K-C0-05, K-D1-02.

/**
 * Katılım talebi formu: gönderilince düğme kilitlenir (çift tıklamayla iki istek gitmesin; ikinci istek zaten
 * mükerrer sayılırdı) ve sunucu hata döndürdüyse hata özeti odaklanır (ekran okuyucu duyurur).
 */
export function initEtkinlik() {
    document.addEventListener('submit', (olay) => {
        const form = olay.target;

        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-katilim-formu')) {
            return;
        }

        const dugme = form.querySelector('button[type="submit"]');

        if (dugme instanceof HTMLButtonElement) {
            window.setTimeout(() => {
                dugme.disabled = true;
                dugme.setAttribute('aria-busy', 'true');
            }, 0);
        }
    });

    const ozet = document.querySelector('[data-katilim-formu] [role="alert"]');

    if (ozet instanceof HTMLElement) {
        ozet.focus();
    }
}
