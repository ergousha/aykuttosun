// Ana sayfadaki günlük hikmet ve vitrin (tests/senaryolar/gunluk-hikmet/*.feature).
import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';
import { ertesiGun, hikmetDurumu, veriyiKur } from './hikmet-verisi.js';

When('ziyaretçi ana sayfaya girerse', () => {
    veriyiKur();
    cy.visit('/');
});

Given('ziyaretçi ana sayfada {string} âyetini görmüş', (metin) => {
    veriyiKur();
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

function anaSayfayiPaylasimlaAc() {
    veriyiKur();
    cy.visit('/', {
        onBeforeLoad(win) {
            Object.defineProperty(win.navigator, 'share', {
                configurable: true,
                value: cy.stub().as('paylas').resolves(),
            });
        },
    });
}

When('ziyaretçi ana sayfaya girip günün sözünü paylaşırsa', () => {
    anaSayfayiPaylasimlaAc();
    cy.dt('gunun-sozu-paylas').click();
});

When('ziyaretçi ana sayfaya girip günün âyetini paylaşırsa', () => {
    anaSayfayiPaylasimlaAc();
    cy.dt('gunun-ayeti-paylas').click();
});

When('ziyaretçi ana sayfaya girip günün hadisini paylaşırsa', () => {
    anaSayfayiPaylasimlaAc();
    cy.dt('gunun-hadisi-paylas').click();
});

Then('paylaşılan metin {string} olur', (metin) => {
    cy.get('@paylas').should('have.been.calledWithMatch', { text: metin });
});

Then('paylaşım başlığı {string} olur ve metin {string} ile {string} bilgisini içerir', (baslik, parca1, parca2) => {
    cy.get('@paylas').should((stub) => {
        expect(stub).to.have.been.calledOnce;
        const [{ title, text }] = stub.firstCall.args;
        expect(title).to.eq(baslik);
        expect(text).to.include(parca1);
        expect(text).to.include(parca2);
    });
});

Then('paylaşılan metin {string} parçasını da içerir', (parca) => {
    cy.get('@paylas').should((stub) => {
        const [{ text }] = stub.firstCall.args;
        expect(text).to.include(parca);
    });
});

When('editör vitrinde özdeyişi {string} yapıp kaydederse', (ozdeyis) => {
    veriyiKur();
    cy.visit('/panel/ana-sayfa-vitrini');
    cy.dt('vitrin-ozdeyis-alani').clear().type(ozdeyis);
    cy.dt('vitrin-kaydet').click();
    cy.contains('Ana sayfa vitrini kaydedildi').should('exist');
});

Then('ziyaretçi ana sayfada {string} özdeyişini görür', (ozdeyis) => {
    cy.visit('/');
    cy.dt('vitrin-ozdeyis').should('contain', ozdeyis);
});

Then('günün sözü günün hadisinden sonra ve sohbetler bölümünden önce görünür', () => {
    cy.dt('gunun-hadisi').then(($hadis) => {
        cy.dt('gunun-sozu').then(($soz) => {
            cy.dt('sohbet-kartlari').then(($sohbet) => {
                expect($hadis[0].compareDocumentPosition($soz[0]) & Node.DOCUMENT_POSITION_FOLLOWING).to.not.eq(0);
                expect($soz[0].compareDocumentPosition($sohbet[0]) & Node.DOCUMENT_POSITION_FOLLOWING).to.not.eq(0);
            });
        });
    });
});

Then(
    'sohbet kartlarında {string}, yazı kartlarında {string} düğmeleri kartların altına hizalı görünür',
    (sohbetEtiketi, yaziEtiketi) => {
        const kontrol = (dugmeAdi, etiket) => {
            cy.dt(dugmeAdi)
                .should('have.length.at.least', 2)
                .each(($btn) => {
                    cy.wrap($btn).should('be.visible').and('contain.text', etiket);
                })
                .then(($btns) => {
                    const kartlar = [...$btns].map((btn) => btn.parentElement.parentElement);
                    const ustler = kartlar.map((kart) => Math.round(kart.getBoundingClientRect().top));

                    if (ustler[0] === ustler[1]) {
                        const altlar = [...$btns].map((btn) => btn.getBoundingClientRect().bottom);
                        expect(Math.abs(altlar[0] - altlar[1])).to.be.lessThan(2);
                    }
                });
        };

        kontrol('sohbet-dinle-dugmesi', sohbetEtiketi);
        kontrol('okuma-kosesi-oku', yaziEtiketi);
    },
);
