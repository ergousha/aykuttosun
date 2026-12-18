// Senaryoların ortak Cypress komutları. Öğeler YALNIZCA data-test özniteliğiyle seçilir (TG-TST-04):
// cy.dt('giris-eposta') → [data-test="giris-eposta"]. ESLint kuralı (tests/senaryolar/araclar/eslint-data-test.js)
// başka seçiciyi reddeder.

/** data-test seçicisi; `ad` birden çok parça içerebilir: cy.dt('site-menu', 'menu-ogesi'). */
export function dataTest(...adlar) {
    return adlar.map((ad) => `[data-test="${ad}"]`).join(' ');
}

Cypress.Commands.add('dt', (...adlar) => cy.get(dataTest(...adlar)));

// Hazırlık/üretim duman testleri parola korumalı ortama karşı koşarken (TG-ENV-09) temel kimlik doğrulama.
if (Cypress.expose('DUMAN')) {
    let temelKimlik = null;

    before(() => {
        cy.env(['TEMEL_KIMLIK'], { log: false }).then(({ TEMEL_KIMLIK }) => {
            if (typeof TEMEL_KIMLIK === 'string' && TEMEL_KIMLIK.includes(':')) {
                const [username, ...parola] = TEMEL_KIMLIK.split(':');
                temelKimlik = { username, password: parola.join(':') };
            }
        });
    });

    Cypress.Commands.overwrite('visit', (visit, url, secenekler) => {
        if (!temelKimlik) {
            return secenekler === undefined ? visit(url) : visit(url, secenekler);
        }

        if (typeof url === 'object') {
            return visit({ auth: temelKimlik, ...url });
        }

        return visit(url, { auth: temelKimlik, ...secenekler });
    });
    Cypress.Commands.overwrite('request', (request, ...args) => {
        if (!temelKimlik) {
            return request(...args);
        }

        const secenekler = typeof args[0] === 'object' ? args[0] : { url: args[0] };

        return request({ auth: temelKimlik, ...secenekler });
    });
}

/**
 * Veritabanını sıfırlar ve senaryo tohumunu çalıştırır (TG-TST-05): POST /_test/seed/{senaryo}.
 * Dönen `veri` nesnesi (ör. e-posta, parola) zincirde verilir.
 */
Cypress.Commands.add('tohumla', (senaryo, parametreler = {}) =>
    cy.request({ method: 'POST', url: `/_test/seed/${senaryo}`, body: parametreler, log: true }).its('body.veri'),
);

/**
 * Uygulamanın saatini değiştirir (POST /_test/saat): { an: ISO 8601 } | { ileri: saniye } | { sifirla: true }.
 */
Cypress.Commands.add('saat', (govde) => cy.request({ method: 'POST', url: '/_test/saat', body: govde }).its('body'));

/** axe ihlallerini (kural, etki, öğeler) terminale yazar; hata nedeni koşum çıktısında görünür. */
function ihlalleriYaz(ihlaller) {
    const satirlar = ihlaller.map(
        (ihlal) =>
            `[a11y] ${ihlal.id} (${ihlal.impact}): ${ihlal.help}\n` +
            ihlal.nodes.map((dugum) => `    ${dugum.target.join(' ')}`).join('\n'),
    );

    cy.task('log', satirlar.join('\n'), { log: false });
}

/** Ciddi ve kritik erişilebilirlik ihlali olmadığını denetler (axe-core). */
Cypress.Commands.add('erisilebilirlikDenetle', () => {
    // Sayfa girişindeki opaklık animasyonu (.fade, 0→1) sürerken ölçülen renk karşıtlığı yanlış ihlal verir;
    // sonlu animasyonlar bitene kadar beklenir (sonsuz döngüler, ör. nabız efekti, beklenmez).
    cy.document().then((doc) =>
        Promise.all(
            doc
                .getAnimations()
                .filter((animasyon) => animasyon.effect?.getComputedTiming().endTime !== Infinity)
                .map((animasyon) => animasyon.finished.catch(() => null)),
        ),
    );
    cy.injectAxe();
    cy.checkA11y(undefined, { includedImpacts: ['serious', 'critical'] }, ihlalleriYaz);
});
