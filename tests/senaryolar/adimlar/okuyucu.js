// Okuyucu deneyimi adımları (tests/senaryolar/kabuk/okuyucu-deneyimi.feature). Öğeler yalnızca data-test
// ile seçilir (TG-TST-04).
import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';

const UZUN_GOVDE = Array.from(
    { length: 16 },
    (_, i) => `Paragraf ${i + 1}: Sabır ve tevekkül kalbin sükûnetidir.`,
).join('\n\n');

Given('uzun metinli yayında iki makale var', () => {
    cy.tohumla('makale', {
        yazilar: [
            { baslik: 'Birinci Okuma Yazısı', tarih: '2026-11-21', govde: UZUN_GOVDE },
            { baslik: 'İkinci Okuma Yazısı', tarih: '2026-11-20', govde: UZUN_GOVDE },
        ],
    }).then((veri) => {
        cy.wrap(veri).as('okuyucuVeri');
    });
});

Given('ses dosyası olan yayında bir makale var', () => {
    cy.tohumla('makale', {
        yazilar: [{ baslik: 'Sesli Okuma Yazısı', tarih: '2026-11-21', ses: true }],
    }).then((veri) => {
        cy.wrap(veri).as('okuyucuVeri');
    });
});

When('ziyaretçi ilk makaleyi açıp yazı boyutunu büyütürse', () => {
    cy.get('@okuyucuVeri').then((veri) => {
        cy.visit(veri.yazilar['Birinci Okuma Yazısı']);
    });
    cy.dt('yazi-okuma').should('be.visible');
    cy.window().then((win) => {
        const onceki = parseFloat(win.getComputedStyle(win.document.documentElement).getPropertyValue('--rs')) || 1.08;
        cy.wrap(onceki).as('ilkYaziBoyutu');
    });
    cy.dt('font-larger').click();
});

Then('yazı boyutu artar ve sayfayı yenileyince de korunur', () => {
    cy.get('@ilkYaziBoyutu').then((onceki) => {
        cy.window().should((win) => {
            const yeni = parseFloat(win.document.documentElement.style.getPropertyValue('--rs'));
            expect(yeni).to.be.greaterThan(onceki);
        });
        cy.reload();
        cy.window().should((win) => {
            const yenilenen = parseFloat(win.localStorage.getItem('td-rs'));
            expect(yenilenen).to.be.greaterThan(onceki);
        });
    });
});

When('ziyaretçi yazı boyutunu küçültürse', () => {
    cy.window().then((win) => {
        const mevcut = parseFloat(win.localStorage.getItem('td-rs')) || 1.16;
        cy.wrap(mevcut).as('buyumusYaziBoyutu');
    });
    cy.dt('font-smaller').click();
});

Then('yazı boyutu azalır', () => {
    cy.get('@buyumusYaziBoyutu').then((mevcut) => {
        cy.window().should((win) => {
            const kuculen = parseFloat(win.document.documentElement.style.getPropertyValue('--rs'));
            expect(kuculen).to.be.lessThan(mevcut);
        });
    });
});

When('ziyaretçi ilk makaleyi açıp sayfanın altına kaydırırsa', () => {
    cy.get('@okuyucuVeri').then((veri) => {
        cy.visit(veri.yazilar['Birinci Okuma Yazısı']);
    });
    cy.dt('yazi-okuma').should('be.visible');
    cy.scrollTo('bottom');
});

Then('okuma ilerleme çubuğu ilerler', () => {
    cy.dt('reading-progress').should(($bar) => {
        expect(parseFloat($bar[0].style.width)).to.be.greaterThan(0);
    });
});

When('ziyaretçi ilk makaleyi açıp paylaşım menüsünü açarsa', () => {
    cy.get('@okuyucuVeri').then((veri) => {
        cy.visit(veri.yazilar['Birinci Okuma Yazısı'], {
            onBeforeLoad(win) {
                Object.defineProperty(win.navigator, 'share', { configurable: true, value: undefined });
            },
        });
    });
    cy.dt('share').click();
});

Then('WhatsApp, Telegram, X, Facebook, E-posta ve Kopyala seçeneklerini görür', () => {
    cy.dt('share-sheet').should('be.visible');
    ['share-whatsapp', 'share-telegram', 'share-x', 'share-facebook', 'share-email', 'share-copy'].forEach((ad) => {
        cy.dt(ad).should('be.visible');
    });
    cy.dt('share-whatsapp').should('have.attr', 'href').and('include', 'https://api.whatsapp.com/send?text=');
});

When('ziyaretçi sesli makaleyi açıp oynatıcıyı başlatır, duraklatır ve sararsa', () => {
    cy.get('@okuyucuVeri').then((veri) => {
        cy.visit(veri.yazilar['Sesli Okuma Yazısı']);
    });
    cy.dt('sesli-dinle').should('be.visible');
    cy.dt('sesli-dinle-cubuk')
        .invoke('attr', 'max')
        .then((maxVal) => {
            expect(Number(maxVal)).to.be.greaterThan(0);
        });
    cy.dt('sesli-dinle-oynat').click();
    cy.dt('sesli-dinle').should('have.class', 'is-playing');
    cy.dt('sesli-dinle-oynat').click();
    cy.dt('sesli-dinle').should('not.have.class', 'is-playing');
    cy.dt('sesli-dinle-ileri').click();
    cy.dt('sesli-dinle-cubuk').should('have.value', '1');
    cy.dt('sesli-dinle-geri').click();
    cy.dt('sesli-dinle-cubuk').should('have.value', '0');
});

Then('oynatıcı duraklatılıp ileri ve geri sarılabilir', () => {
    cy.dt('sesli-dinle-oynat').should('be.visible');
    cy.dt('sesli-dinle-cubuk').invoke('val', '1').trigger('input').should('have.value', '1');
});

When('ziyaretçi ilk makaleden sonraki makaleye geçerse', () => {
    cy.get('@okuyucuVeri').then((veri) => {
        cy.visit(veri.yazilar['Birinci Okuma Yazısı']);
    });
    cy.dt('yazi-sonraki').click();
});

Then('ikinci makalenin başlığını görür', () => {
    cy.get('@okuyucuVeri').then((veri) => {
        cy.location('pathname').should('eq', veri.yazilar['İkinci Okuma Yazısı']);
    });
    cy.contains('İkinci Okuma Yazısı').should('be.visible');
});

Then('önceki makale bağlantısıyla ilk makaleye döner', () => {
    cy.dt('yazi-onceki').click();
    cy.get('@okuyucuVeri').then((veri) => {
        cy.location('pathname').should('eq', veri.yazilar['Birinci Okuma Yazısı']);
    });
    cy.contains('Birinci Okuma Yazısı').should('be.visible');
});
