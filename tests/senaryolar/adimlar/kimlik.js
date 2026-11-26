// Yönetim paneline giriş adımları (tests/senaryolar/kimlik/*.feature).
import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';

const ROLLER = { editör: 'editor', yönetici: 'admin' };

function girisYap(eposta, parola) {
    cy.visit('/panel/login');
    cy.dt('giris-eposta').clear().type(eposta);
    cy.dt('giris-parola').clear().type(parola, { log: false });
    cy.dt('giris-gonder').click();
}

Given('{string} e-postalı bir {word} hesabı var', (eposta, rol) => {
    expect(ROLLER, 'rol').to.have.property(rol);

    cy.tohumla('panel-user', { email: eposta, role: ROLLER[rol] }).then((hesap) => {
        cy.wrap(hesap).as('hesap');
    });
});

When(/^(?:editör|yönetici) doğru parolasıyla giriş yaparsa$/, () => {
    cy.get('@hesap').then((hesap) => girisYap(hesap.email, hesap.password));
});

When(/^(?:editör|yönetici) yanlış parolayla giriş yaparsa$/, () => {
    cy.get('@hesap').then((hesap) => girisYap(hesap.email, `${hesap.password}-yanlis`));
});

function hataliGirisDene(hesap, adet) {
    cy.intercept('POST', '**/livewire*/update').as('girisIstegi');

    for (let i = 0; i < adet; i += 1) {
        girisYap(hesap.email, `${hesap.password}-yanlis`);
        cy.wait('@girisIstegi');
        cy.contains(
            i + 1 < 5
                ? 'Bu kimlik bilgileri kayıtlarımızla eşleşmiyor.'
                : 'Çok fazla hatalı deneme. 1 dakika sonra tekrar deneyin.',
        ).should('be.visible');
    }
}

When('editör {int} kez yanlış parola girerse', (adet) => {
    cy.get('@hesap').then((hesap) => hataliGirisDene(hesap, adet));
});

Given('editör {int} hatalı deneme nedeniyle beklemeye alınmış', (adet) => {
    cy.get('@hesap').then((hesap) => hataliGirisDene(hesap, adet));
});

Then('bekleme süresi dolmadan doğru parolayla da giriş yapamaz', () => {
    cy.get('@hesap').then((hesap) => girisYap(hesap.email, hesap.password));
    cy.contains('Çok fazla hatalı deneme. 1 dakika sonra tekrar deneyin.').should('be.visible');
    cy.location('pathname').should('eq', '/panel/login');
});

When('{string} e-postasıyla giriş denenirse', (eposta) => {
    girisYap(eposta, 'Herhangi-Bir-Parola-123');
});

Then('özet kontrol ekranını görür', () => {
    cy.location('pathname').should('eq', '/panel');
    cy.dt('panel-ozet').should('be.visible');
});

Then('giriş ekranında kalır', () => {
    cy.location('pathname').should('eq', '/panel/login');
});
