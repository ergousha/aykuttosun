// Ziyaretçi sitesinin kabuğu: başlık, menü, alt bilgi, tema (tests/senaryolar/kabuk/*.feature).
import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';

// Eski siteyle aynı: tema <html data-theme="light|dark"> ile uygulanır ve localStorage "td-theme"de saklanır.
const TEMALAR = { açık: 'light', koyu: 'dark' };

Given('ziyaretçi ana sayfayı açar', () => {
    cy.visit('/');
});

Given('ziyaretçi ana sayfayı {word} temayla açar', (tema) => {
    expect(TEMALAR, 'tema').to.have.property(tema);

    cy.visit('/', {
        onBeforeLoad(win) {
            win.localStorage.setItem('td-theme', TEMALAR[tema]);
        },
    });
});

When('tema düğmesine basarsa', () => {
    cy.dt('tema-dugmesi').filter(':visible').first().click();
});

Then('site başlığını, menüyü ve alt bilgiyi görür', () => {
    cy.dt('site-baslik').should('be.visible');
    cy.dt('site-menu').should('exist');
    cy.dt('site-alt-bilgi').scrollIntoView().should('be.visible');
});

Then('sayfa {word} temada görünür', (tema) => {
    expect(TEMALAR, 'tema').to.have.property(tema);

    cy.document().its('documentElement.dataset.theme').should('eq', TEMALAR[tema]);
});

Then('tema tercihi hatırlanır', () => {
    cy.document().then((doc) => {
        cy.window().its('localStorage').invoke('getItem', 'td-theme').should('eq', doc.documentElement.dataset.theme);
    });
});
