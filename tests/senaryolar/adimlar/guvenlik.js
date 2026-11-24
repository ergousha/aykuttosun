// Güvenlik duman adımları (tests/senaryolar/guvenlik/*.feature). Yalnızca okuma yapar.
import { Then, When } from '@badeball/cypress-cucumber-preprocessor';

When('ziyaretçi {string} adresini isterse', (adres) => {
    cy.request({ url: adres, failOnStatusCode: false, followRedirect: false }).as('yanit');
});

Then('erişim reddedilir veya adres bulunamaz', () => {
    cy.get('@yanit').its('status').should('be.oneOf', [403, 404]);
});
