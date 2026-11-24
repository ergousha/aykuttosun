// Ziyaretçi sitesinin kabuğu: başlık, menü, alt bilgi, tema (tests/senaryolar/kabuk/*.feature).
import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';

// Tema <html data-theme="light|dark"> ile uygulanır; seçim localStorage "td-theme"de saklanır. Seçilen tema
// varsayılanla (site ayarı ya da cihaz ayarı) aynıysa kayıt silinir ve data-theme kalkabilir (docs/kararlar.md
// K-B3); bu yüzden görünen tema data-theme yoksa cihaz ayarından okunur ve "hatırlanır" yeniden yüklemeyle denetlenir.
const TEMALAR = { açık: 'light', koyu: 'dark' };

function gorunenTema(win) {
    const tema = win.document.documentElement.dataset.theme;
    if (tema === 'light' || tema === 'dark') return tema;
    return win.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
}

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

    cy.window().should((win) => {
        expect(gorunenTema(win)).to.eq(TEMALAR[tema]);
    });
});

Then('tema tercihi hatırlanır', () => {
    cy.window().then((win) => {
        const secilen = gorunenTema(win);

        cy.reload();
        cy.window().should((yeni) => {
            expect(gorunenTema(yeni)).to.eq(secilen);
        });
    });
});
