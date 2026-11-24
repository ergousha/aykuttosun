// Ana sayfadaki günlük hikmet ve vitrin (tests/senaryolar/gunluk-hikmet/*.feature).
import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';
import { ertesiGun, hikmetDurumu } from './hikmet-verisi.js';

When('ziyaretçi ana sayfaya girerse', () => {
    cy.visit('/');
});

Given('ziyaretçi ana sayfada {string} âyetini görmüş', (metin) => {
    cy.visit('/');
    cy.dt('gunun-ayeti').should('contain', metin);
});

When('gece yarısı geçerse', () => {
    cy.saat({ an: `${ertesiGun(hikmetDurumu().bugun)}T00:00:30+03:00` });
});

Then('günün âyeti olarak {string} metnini {string} kaynağıyla görür', (metin, kaynak) => {
    cy.dt('gunun-ayeti').should('be.visible').and('contain', metin);
    cy.dt('gunun-ayeti-kaynak').should('have.text', kaynak);
});

Then('günün hadisi olarak {string} metnini {string} kaynağıyla görür', (metin, kaynak) => {
    cy.dt('gunun-hadisi').should('be.visible').and('contain', metin);
    cy.dt('gunun-hadisi-kaynak').should('have.text', kaynak);
});

Then('günün sözü olarak {string} sözünü görür', (metin) => {
    cy.dt('gunun-sozu-metin').should('have.text', metin);
});

Then('günün sözü olarak havuzdaki sözlerden birini görür', () => {
    const havuz = hikmetDurumu().sozler.map((soz) => soz.metin);

    cy.dt('gunun-sozu-metin')
        .invoke('text')
        .then((metin) => {
            expect(havuz).to.include(metin);
            cy.wrap(metin).as('ilkSoz');
        });
});

Then('sayfayı yeniden açtığında aynı sözü görür', () => {
    cy.reload();
    cy.get('@ilkSoz').then((ilk) => {
        cy.dt('gunun-sozu-metin').should('have.text', ilk);
    });
});

Then('ertesi gün ana sayfada başka bir söz görür', () => {
    cy.saat({ ileri: 86400 });
    cy.visit('/');
    cy.get('@ilkSoz').then((ilk) => {
        cy.dt('gunun-sozu-metin').invoke('text').should('not.eq', ilk);
    });
});

When('ziyaretçi ana sayfaya girip günün sözünü paylaşırsa', () => {
    cy.visit('/', {
        onBeforeLoad(win) {
            Object.defineProperty(win.navigator, 'share', {
                configurable: true,
                value: cy.stub().as('paylas').resolves(),
            });
        },
    });
    cy.dt('gunun-sozu-paylas').click();
});

Then('paylaşılan metin {string} olur', (metin) => {
    cy.get('@paylas').should('have.been.calledWithMatch', { text: metin });
});

When('editör vitrinde özdeyişi {string} ve kardeş site başlığını {string} yapıp kaydederse', (ozdeyis, baslik) => {
    cy.visit('/panel/ana-sayfa-vitrini');
    cy.dt('vitrin-ozdeyis-alani').clear().type(ozdeyis);
    cy.dt('vitrin-kardes-baslik').clear().type(baslik);
    cy.dt('vitrin-kaydet').click();
    cy.contains('Ana sayfa vitrini kaydedildi').should('be.visible');
});

Then('ziyaretçi ana sayfada {string} özdeyişini görür', (ozdeyis) => {
    cy.visit('/');
    cy.dt('vitrin-ozdeyis').should('contain', ozdeyis);
});

Then('ziyaretçi ana sayfada {string} başlıklı kardeş site kutusunu görür', (baslik) => {
    cy.visit('/');
    cy.dt('kardes-site').should('contain', baslik);
});
