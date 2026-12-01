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

When('üst çubuktaki arama düğmesine basarsa', () => {
    cy.dt('header-search-form').should('not.be.visible');
    cy.dt('header-search-open').should('have.attr', 'aria-expanded', 'false').click();
});

Then('üst çubuk arama kutusu açılır ve odaklanır', () => {
    cy.dt('header-search-form').should('be.visible').and('not.have.attr', 'inert');
    cy.dt('header-search-open').should('have.attr', 'aria-expanded', 'true');
    cy.dt('header-search-input').should('be.focused');
});

When('Escape ile arama kutusunu kapatıp tekrar açarak {string} ararsa', (sorgu) => {
    cy.document().trigger('keydown', { key: 'Escape' });
    cy.dt('header-search-form').should('not.be.visible').and('have.attr', 'inert');
    cy.dt('header-search-open').should('have.attr', 'aria-expanded', 'false').click();
    cy.dt('header-search-input').clear().type(`${sorgu}{enter}`);
});

Given('ziyaretçi ana sayfayı mobil genişlikte açar', () => {
    cy.viewport(375, 812);
    cy.visit('/');
});

When('çekmece menüdeki arama kutusundan {string} ararsa', (sorgu) => {
    cy.dt('menu-open').click();
    cy.dt('drawer-search-input').should('be.visible').clear().type(sorgu);
    cy.dt('drawer-search-submit').click();
});

Then('arama sayfasında {string} sorgusuyla sonuç sayfası açılır', (sorgu) => {
    cy.location('pathname').should('eq', '/arama');
    cy.location('search').should('include', `q=${encodeURIComponent(sorgu)}`);
});
