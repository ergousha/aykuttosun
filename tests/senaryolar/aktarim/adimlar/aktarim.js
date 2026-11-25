// Veri aktarımı senaryoları (tests/senaryolar/aktarim): eski sitenin gerçek verisi aktarılmış veritabanında eski adresler.
import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';

Given('eski sitenin verisi aktarılmış', () => {
    cy.tohumla('aktarim').then((veri) => {
        cy.wrap(veri).as('aktarim');
    });
});

When('ziyaretçi eski sitedeki {string} adresini açarsa', (adres) => {
    cy.visit(adres);
});

Then('adres {string} olur', (adres) => {
    cy.location('pathname').should('eq', adres);
});

Then('{string} risalesinin metnini {int} bölümlük içindekiler listesiyle görür', (baslik, bolum) => {
    cy.dt('risale-okuyucu').should('contain', baslik);
    cy.dt('risale-metni').should('be.visible').and('contain', 'Giriş');
    cy.dt('icindekiler-bolum').should('have.length', bolum);
});

Then('sayfada {string} başlığını görür', (baslik) => {
    cy.contains(baslik).should('be.visible');
    cy.dt('yazi-metin').should('be.visible');
});

Then('şiirde {string} mısrasını görür', (misra) => {
    cy.dt('siir-metni').should('be.visible').and('contain', misra).and('contain', 'Aykut TOSUN');
});

Then('aktarılan sözlerin hepsini görür', () => {
    cy.get('@aktarim').then((veri) => {
        cy.dt('soz-karti').should('have.length', veri.sozler);
    });
});

When('eski sitedeki {string} logosu istenirse', (adres) => {
    cy.request({ url: adres, followRedirect: false }).as('logo');
});

Then('kalıcı olarak {string} adresine yönlenir', (adres) => {
    cy.get('@logo').then((yanit) => {
        expect(yanit.status).to.eq(301);
        expect(new URL(yanit.headers.location, 'http://ornek.test').pathname).to.eq(adres);
    });
    cy.request(adres).its('status').should('eq', 200);
});
