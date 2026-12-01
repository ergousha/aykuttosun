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

Given('ziyaretçi ana sayfayı paylaşım için açar', () => {
    cy.visit('/?kaynak=test', {
        onBeforeLoad(win) {
            Object.defineProperty(win.navigator, 'share', { configurable: true, value: undefined });
        },
    });
});

Then('mobil üst çubukta paylaşım düğmesi görünür ve masaüstünde gizlenir', () => {
    cy.viewport(1280, 800);
    cy.dt('header-share').should('not.be.visible');
    cy.viewport(375, 812);
    cy.dt('header-share').should('be.visible');
});

When('ziyaretçi mobil üst çubuktaki paylaşım düğmesine basarsa', () => {
    cy.dt('header-share').click();
});

Then('paylaşım menüsü kanonik bağlantı ile açılır', () => {
    cy.dt('share-sheet').should('be.visible');
    cy.dt('share-whatsapp')
        .should('have.attr', 'href')
        .and('not.include', 'kaynak%3Dtest')
        .and('not.include', 'kaynak=test');
});

Given('ziyaretçi ana sayfayı kurulu uygulama kipinde açar', () => {
    cy.viewport(375, 812);
    cy.visit('/', {
        onBeforeLoad(win) {
            Object.defineProperty(win.navigator, 'share', { configurable: true, value: undefined });
            Object.defineProperty(win.navigator, 'standalone', { configurable: true, value: true });
        },
    });
});

When('çekmece menüyü açıp Uygulamayı Paylaş düğmesine basarsa', () => {
    cy.dt('menu-open').click();
    cy.dt('drawer-app-link').should('not.be.visible');
    cy.dt('drawer-share-site').should('be.visible').click();
});

Then('uygulama kurulum bağlantısı gizlenir ve site paylaşım menüsü açılır', () => {
    cy.dt('share-sheet').should('be.visible');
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

Given('dipnotlu yayında bir makale var', () => {
    const govde = [
        'Kalbin huzuru sabır[1] ve şükür[2] ile korunur; sabrın tekrar hatırlanması[1] gerekir.',
        UZUN_GOVDE,
    ].join('\n\n');

    cy.tohumla('makale', {
        yazilar: [
            {
                baslik: 'Dipnotlu Okuma Yazısı',
                tarih: '2026-11-22',
                govde,
                dipnotlar: [
                    { no: 1, metin: '**Kuşeyrî**, *er-Risâle*, sabır bahsi.' },
                    { no: 2, metin: 'Şükür nimeti vereni bilmektir.' },
                ],
            },
        ],
    }).then((veri) => {
        cy.wrap(veri).as('okuyucuVeri');
    });
});

When('ziyaretçi dipnotlu makalede ilk dipnot numarasına basarsa', () => {
    cy.get('@okuyucuVeri').then((veri) => {
        cy.visit(veri.yazilar['Dipnotlu Okuma Yazısı']);
    });
    cy.dt('yazi-okuma').should('be.visible');
    cy.window().then((win) => {
        cy.wrap(win.scrollY).as('dipnotOncekiScroll');
    });
    cy.dt('dipnot-ref').first().click({ scrollBehavior: false });
});

Then('dipnot baloncuğu sayfa kaymadan biçimli metinle ve dönüş oku olmadan açılır', () => {
    cy.dt('dipnot-baloncuk').should('be.visible');
    cy.location('hash').should('eq', '');
    cy.dt('dipnot-baloncuk-baslik').should('contain', 'Dipnot 1');
    cy.dt('dipnot-baloncuk-icerik')
        .should('contain', 'Kuşeyrî')
        .and('contain', 'er-Risâle')
        .and('not.contain', '↩')
        .then(($icerik) => {
            expect($icerik[0].innerHTML).to.include('<strong>Kuşeyrî</strong>').and.include('<em>er-Risâle</em>');
        });
    cy.get('@dipnotOncekiScroll').then((onceki) => {
        cy.window().then((win) => {
            expect(Math.abs(win.scrollY - onceki)).to.be.lessThan(40);
        });
    });
    cy.dt('dipnot-baloncuk').then(($pop) => {
        const rect = $pop[0].getBoundingClientRect();
        cy.window().then((win) => {
            expect(rect.left).to.be.at.least(0);
            expect(rect.right).to.be.at.most(win.innerWidth + 1);
            expect(rect.top).to.be.at.least(0);
            expect(rect.bottom).to.be.at.most(win.innerHeight + 1);
        });
    });
});

Then('Escape veya kapat düğmesi ile dipnot baloncuğu kapanır', () => {
    cy.document().trigger('keydown', { key: 'Escape' });
    cy.dt('dipnot-baloncuk').should('not.be.visible');
});

Then('aynı dipnota yapılan ikinci gönderme de baloncuğu açar', () => {
    cy.dt('dipnot-ref').eq(2).click();
    cy.dt('dipnot-baloncuk').should('be.visible');
    cy.dt('dipnot-baloncuk-icerik').should('contain', 'Kuşeyrî');
    cy.dt('dipnot-baloncuk-kapat').click();
    cy.dt('dipnot-baloncuk').should('not.be.visible');
});
