// Senaryoların ortak Cypress komutları. Öğeler YALNIZCA data-test özniteliğiyle seçilir (TG-TST-04):
// cy.dt('giris-eposta') → [data-test="giris-eposta"]. ESLint kuralı (tests/senaryolar/araclar/eslint-data-test.js)
// başka seçiciyi reddeder.

/** data-test seçicisi; `ad` birden çok parça içerebilir: cy.dt('site-menu', 'menu-ogesi'). */
export function dataTest(...adlar) {
    return adlar.map((ad) => `[data-test="${ad}"]`).join(' ');
}

Cypress.Commands.add('dt', (...adlar) => cy.get(dataTest(...adlar)));

// Hazırlık/üretim duman testleri parola korumalı ortama karşı koşarken (TG-ENV-09) temel kimlik doğrulama.
const temelKimlik = Cypress.env('TEMEL_KIMLIK');

if (typeof temelKimlik === 'string' && temelKimlik.includes(':')) {
    const [username, ...parola] = temelKimlik.split(':');
    const auth = { username, password: parola.join(':') };

    Cypress.Commands.overwrite('visit', (visit, url, secenekler = {}) => visit(url, { auth, ...secenekler }));
    Cypress.Commands.overwrite('request', (request, ...args) => {
        const secenekler = typeof args[0] === 'object' ? args[0] : { url: args[0] };

        return request({ auth, ...secenekler });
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

/** Ciddi ve kritik erişilebilirlik ihlali olmadığını denetler (axe-core). */
Cypress.Commands.add('erisilebilirlikDenetle', () => {
    cy.injectAxe();
    cy.checkA11y(undefined, { includedImpacts: ['serious', 'critical'] });
});
