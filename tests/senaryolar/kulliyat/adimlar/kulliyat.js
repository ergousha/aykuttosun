// Külliyat senaryoları (tests/senaryolar/kulliyat/*.feature): /kitaplar, risale okuyucusu ve panelde bölümler.
import { Before, Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';

// "Diyelim ki" adımları kurulacak veriyi biriktirir; ilk ziyaret veya giriş adımı tek bir tohumla kurar
// (her tohum veritabanını sıfırladığı için).
let kurulum = {};

Before(() => {
    kurulum = { eserler: [] };
});

function kur() {
    return cy.tohumla('kulliyat', kurulum).then((veri) => {
        cy.wrap(veri).as('kulliyat');
    });
}

function eser(baslik) {
    return cy.get('@kulliyat').then((veri) => {
        expect(veri.eserler, 'eserler').to.have.property(baslik);

        return veri.eserler[baslik];
    });
}

/** Başlığı verilen eser kartı (kitaplar sayfası). */
function kart(baslik) {
    return cy.dt('eser-karti').contains(baslik).parents('[data-test="eser-karti"]');
}

function paneleGir() {
    cy.get('@kulliyat').then((veri) => {
        cy.visit('/panel/login');
        cy.dt('giris-eposta').clear().type(veri.email);
        cy.dt('giris-parola').clear().type(veri.password, { log: false });
        cy.dt('giris-gonder').click();
        cy.location('pathname').should('eq', '/panel');
    });
}

Given('{string} serisinde PDF dosyası olan {string} risalesi yayında', (seri, baslik) => {
    kurulum.seri = seri;
    kurulum.eserler.push({ baslik, pdf: true });
});

Given('{string} serisinde PDF dosyası olmayan {string} risalesi yayında', (seri, baslik) => {
    kurulum.seri = seri;
    kurulum.eserler.push({ baslik, pdf: false });
});

Given('henüz eseri olmayan {string} serisi var', (seri) => {
    kurulum.yakinda = seri;
});

Given("medya kütüphanesinde bölüm başlıkları olan bir risale PDF'i var", () => {
    kurulum.kutuphane_pdf = true;
});

Given('editör panele giriş yapmış', () => {
    kurulum.editor = true;
    kurulum.email = 'editor@ornek.test';
    kur();
    paneleGir();
});

When('ziyaretçi kitaplar sayfasını açarsa', () => {
    kur();
    cy.visit('/kitaplar');
});

When('ziyaretçi {string} sekmesini seçerse', (sekme) => {
    cy.dt('kulliyat-sekmeler').contains(sekme).should('be.visible').click();
});

When('ziyaretçi mobil genişlikte ana sayfadan yan menüde {string} bağlantısını seçerse', (etiket) => {
    kur();
    cy.viewport(375, 812);
    cy.visit('/');
    cy.dt('menu-open').click();
    cy.dt('drawer').should('be.visible').contains('Kitaplar').scrollIntoView().should('be.visible');
    cy.dt('drawer-link').contains(etiket).scrollIntoView().should('be.visible').click();
});

When('ziyaretçi aynı sayfada yan menüden {string} bağlantısını seçerse', (etiket) => {
    cy.dt('menu-open').click();
    cy.dt('drawer').should('be.visible');
    cy.dt('drawer-link').contains(etiket).scrollIntoView().should('be.visible').click();
});

When('ziyaretçi {string} risalesini açarsa', (baslik) => {
    kur();
    eser(baslik).then(({ slug }) => cy.visit(`/risale/${slug}`));
});

When('ziyaretçi {string} risalesini yeniden açarsa', (baslik) => {
    eser(baslik).then(({ slug }) => cy.visit(`/risale/${slug}`));
});

When('içindekilerden {string} bölümünü seçerse', (bolum) => {
    cy.dt('icindekiler').contains(bolum).click();
});

When('editör {string} risalesine {string} adlı yeni bir bölüm eklerse', (baslik, bolum) => {
    eser(baslik).then(({ id }) => cy.visit(`/panel/eserler/${id}/edit`));
    cy.dt('bolum-ekle').filter(':visible').first().click();
    cy.dt('bolum-basligi').filter(':visible').type(bolum);
    cy.dt('bolum-metni').filter(':visible').type('Kalp, insanın Rabbine en yakın olduğu yerdir.');
    cy.contains('Bölümü ekle').click();
    cy.location('pathname').should('match', /\/bolumler\/\d+$/);
});

When("editör bu PDF'ten {string} serisi için bölümlü taslak oluşturursa", (seri) => {
    cy.visit('/panel/eserler');
    cy.dt('pdf-taslak').filter(':visible').first().click();
    cy.dt('pdf-taslak-dosya').filter(':visible').click();
    cy.contains('Örnek risale PDF').click();
    cy.dt('pdf-taslak-seri')
        .filter(':visible')
        .should(($secim) => {
            expect($secim[0].selectedOptions[0].textContent).to.contain(seri);
        });
    // Senaryo ortamında kuyruk eşzamanlıdır: taslak, işlemin isteği bitince hazırdır (bildirim kısa sürer).
    cy.intercept('POST', /\/livewire[^/]*\/update$/).as('panelIstegi');
    cy.contains('Taslak oluştur').click();
    cy.wait('@panelIstegi', { timeout: 60000 }).its('response.statusCode').should('eq', 200);
});

Then('{string} serisinde {string} risalesinin kapağını ve okuma bağlantısını görür', (seri, baslik) => {
    cy.dt('kulliyat-seri').contains(seri).should('be.visible');
    cy.dt('eser-karti').contains(baslik).should('be.visible');
    kart(baslik).find('[data-test="eser-oku"]').should('be.visible');
});

Then('{string} serisi {string} etiketiyle gösterilir', (seri, etiket) => {
    cy.dt('kulliyat-seri').contains(seri).should('be.visible');
    cy.dt('kulliyat-yakinda').should('be.visible').and('contain', etiket);
});

Then('{string} kartında PDF indirme bağlantısı vardır', (baslik) => {
    kart(baslik).find('[data-test="pdf-indir"]').should('be.visible');
});

Then('{string} kartında PDF indirme bağlantısı yoktur', (baslik) => {
    kart(baslik).should('be.visible').find('[data-test="pdf-indir"]').should('not.exist');
});

Then('okuyucuda PDF olarak indirme bağlantısı vardır', () => {
    cy.dt('risale-okuyucu').find('[data-test="pdf-indir"]').should('have.length', 2).first().should('be.visible');
});

Then('okuyucuda PDF olarak indirme bağlantısı yoktur', () => {
    cy.dt('risale-okuyucu').should('be.visible');
    cy.dt('pdf-indir').should('not.exist');
});

Then('okuyucuda {string} simgesi görünmez', () => {
    cy.dt('risale-okuyucu').should('be.visible');
    cy.dt('sesli-dinle').should('not.exist');
});

Then('âyet alıntısını kaynağıyla birlikte ayrı bir kutuda görür', () => {
    cy.dt('risale-metni')
        .contains("O'nu görüyormuşçasına kulluk etmendir")
        .should('be.visible')
        .parent()
        .should('have.prop', 'tagName', 'BLOCKQUOTE')
        .within(() => {
            cy.contains('Buhârî, Îmân, 37; Müslim, Îmân, 1').should('be.visible').and('have.prop', 'tagName', 'CITE');
        });
});

Then('beyitin mısralarını ortalı ve alt alta görür', () => {
    cy.dt('risale-metni')
        .contains('Gel, gel, ne olursan ol yine gel,')
        .scrollIntoView()
        .should('be.visible')
        .and('have.css', 'text-align', 'center')
        .and('have.css', 'white-space', 'pre-line')
        .invoke('text')
        .should('contain', '\nİster kâfir');
});

Then('içindekiler listesinde {string} bölümünü görür', (bolum) => {
    cy.dt('icindekiler').should('be.visible').contains(bolum).should('be.visible');
});

Then('içindekiler listesi {int} bölümden oluşur', (sayi) => {
    cy.dt('icindekiler-bolum').should('have.length', sayi);
});

Then('{string} bölüm başlığı ekranda görünür', (bolum) => {
    cy.dt('risale-metni')
        .contains(bolum)
        .should(($baslik) => {
            const kutu = $baslik[0].getBoundingClientRect();

            expect(kutu.top, 'başlığın üst kenarı').to.be.at.least(0);
            expect(kutu.top, 'başlığın üst kenarı').to.be.at.most(Cypress.config('viewportHeight'));
        });
});

Then('panelde {string} taslağının bölümleri {string}, {string} ve {string} olur', (baslik, bir, iki, uc) => {
    cy.visit('/panel/eserler');
    cy.contains(baslik).should('be.visible').click();
    cy.location('pathname').should('match', /\/panel\/eserler\/\d+\/edit$/);
    cy.dt('yayin-durumu').should('contain', 'Taslak');
    cy.dt('eser-icindekiler').should('contain', bir).and('contain', iki).and('contain', uc);
});

Then('kitaplar sekme çubuğu görünmez', () => {
    cy.dt('kulliyat-sekmeler').should('not.exist');
});

Then('{string} sekmesi etkindir', (sekme) => {
    cy.dt('kulliyat-sekmeler')
        .should('be.visible')
        .contains(sekme)
        .should('have.class', 'on')
        .and('have.attr', 'aria-current', 'page');
});

Then('kitaplar sayfasında {string} sekmesi açılır', (kimlik) => {
    const beklenenYol = kimlik === 'irfan-risaleleri' ? '/kitaplar' : `/kitaplar/${kimlik}`;

    cy.location('pathname').should('eq', beklenenYol);
    cy.dt(`kulliyat-sekme-${kimlik}`).should('have.class', 'on').and('have.attr', 'aria-current', 'page');
    cy.dt('kulliyat-seri')
        .filter((_, oge) => oge.id === kimlik)
        .should('be.visible');
});

Then('yan menü kapanır ve {string} sekmesi açılır', (kimlik) => {
    const beklenenYol = kimlik === 'irfan-risaleleri' ? '/kitaplar' : `/kitaplar/${kimlik}`;

    cy.document().should((belge) => {
        expect(belge.body.classList.contains('menu-open')).to.eq(false);
    });
    cy.dt('drawer').should('have.attr', 'inert');
    cy.location('pathname').should('eq', beklenenYol);
    cy.dt(`kulliyat-sekme-${kimlik}`).should('have.class', 'on').and('have.attr', 'aria-current', 'page');
    cy.dt('kulliyat-seri')
        .filter((_, oge) => oge.id === kimlik)
        .should('be.visible');
});
