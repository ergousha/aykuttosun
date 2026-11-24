// Tüm modüllerin kullandığı ortak adımlar.
import { Before, Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';

// TG-TST-05: her senaryo temiz bir veritabanı ve gerçek saatle başlar; verisini kendi "Diyelim ki"
// adımlarında kurar. Duman testleri (DUMAN=1) canlı ortama karşı koştuğu için tohumlamaz.
Before(() => {
    if (!Cypress.expose('DUMAN')) {
        cy.tohumla('empty');
    }
});

Given('saat {string} olsun', (an) => {
    cy.saat({ an });
});

When('{int} dakika geçerse', (dakika) => {
    cy.saat({ ileri: dakika * 60 });
});

When('{int} saat geçerse', (saat) => {
    cy.saat({ ileri: saat * 3600 });
});

When('{int} gün geçerse', (gun) => {
    cy.saat({ ileri: gun * 86400 });
});

Then('{string} uyarısını görür', (metin) => {
    cy.contains(metin).should('be.visible');
});

Then('{string} mesajını görür', (metin) => {
    cy.contains(metin).should('be.visible');
});

Then('sayfada ciddi bir erişilebilirlik sorunu bulunmaz', () => {
    cy.erisilebilirlikDenetle();
});
