// Sabit sayfalar: biyografi, iletişim, uygulama rehberi ve yeni sayfa (tests/senaryolar/sayfalar/*.feature).
// Veri: `sabit-sayfalar` tohumu (tests/Senaryo/Seeders/SabitSayfalarSeeder.php).
import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';

const PLATFORMLAR = { iPhone: 'ios', Android: 'android', Bilgisayar: 'bilgisayar' };

function tohumla(parametreler = {}) {
    return cy.tohumla('sabit-sayfalar', parametreler).then((veri) => {
        cy.wrap(veri).as('sayfalar');
    });
}

function paneleGir(hesap) {
    cy.visit('/panel/login');
    cy.dt('giris-eposta').clear().type(hesap.email);
    cy.dt('giris-parola').clear().type(hesap.password, { log: false });
    cy.dt('giris-gonder').click();
    cy.location('pathname').should('eq', '/panel');
}

function sayfayiDuzenle(sablon) {
    cy.get('@sayfalar').then((veri) => {
        cy.visit(`/panel/sayfalar/${veri[`${sablon}_id`]}/edit`);
    });
}

function kaydet() {
    cy.dt('sayfa-kaydet').click();
    cy.contains('Kaydedildi').should('be.visible');
}

Given('sabit sayfalar yayında', () => {
    tohumla();
});

Given('sabit sayfalar yayında ve bir editör panele giriş yapmış', () => {
    tohumla({ kullanici: 'editor' });
    cy.get('@sayfalar').then((veri) => paneleGir(veri));
});

Given('sabit sayfalar yayında ve Aykut Tosun için {string} kanalı yeni eklenmiş', (kanal) => {
    tohumla({ yeni_kanal: kanal });
});

When('ziyaretçi biyografi sayfasını açarsa', () => {
    cy.visit('/aykut-tosun');
});

When('ziyaretçi iletişim sayfasını açarsa', () => {
    cy.visit('/iletisim');
});

When('ziyaretçi uygulama rehberinde {string} sekmesini seçerse', (sekme) => {
    cy.visit('/uygulama');
    cy.dt('uygulama-sekmesi').contains(sekme).click();
});

When('editör biyografinin giriş paragrafını {string} olarak değiştirip kaydederse', (metin) => {
    sayfayiDuzenle('biyografi');
    cy.dt('biyografi-giris-alani').clear().type(metin);
    kaydet();
});

When('editör Android kurulumunun ilk adımını {string} olarak değiştirip kaydederse', (metin) => {
    sayfayiDuzenle('uygulama');
    cy.dt('uygulama-adim-android').first().clear().type(metin);
    kaydet();
});

When('editör {string} başlıklı yeni bir sayfayı {string} giriş metniyle yayınlarsa', (baslik, giris) => {
    cy.visit('/panel/sayfalar/create');
    cy.dt('sayfa-basligi').type(baslik);
    cy.dt('sayfa-alt-basligi').type(giris);
    cy.dt('yayin-durumu').select('published');
    cy.dt('sayfa-olustur').click();
    cy.location('pathname').should('match', /^\/panel\/sayfalar\/\d+\/edit$/);
});

When('editör {string} başlıklı yeni bir sayfayı taslak olarak kaydederse', (baslik) => {
    cy.visit('/panel/sayfalar/create');
    cy.dt('sayfa-basligi').type(baslik);
    cy.dt('sayfa-olustur').click();
    cy.location('pathname').should('match', /^\/panel\/sayfalar\/\d+\/edit$/);
});

Then('{string} unvan satırını görür', (unvan) => {
    cy.contains(unvan).should('be.visible');
});

Then('{string} uzmanlık etiketini görür', (etiket) => {
    cy.dt('biyografi-etiketleri').should('be.visible').and('contain', etiket);
});

Then('{string} kaynaklı âyet kutusunu görür', (kaynak) => {
    cy.dt('biyografi-alinti').scrollIntoView().should('be.visible').and('contain', kaynak);
});

Then('{string} oynatıcısı görünmez', (oynatici) => {
    cy.dt('biyografi-giris').should('be.visible');
    cy.dt('sesli-dinle').should('not.exist');
    cy.contains(oynatici).should('not.exist');
});

Then('ziyaretçi biyografi sayfasında {string} paragrafını görür', (metin) => {
    cy.visit('/aykut-tosun');
    cy.dt('biyografi-giris').should('be.visible').and('have.text', metin);
});

Then('okul sütununda {string} kanalını görür', (kanal) => {
    cy.dt('iletisim-okul').scrollIntoView().should('be.visible').and('contain', kanal);
});

Then('Aykut Tosun sütununda {string} kanalını görür', (kanal) => {
    cy.dt('iletisim-aykut').scrollIntoView().should('be.visible').and('contain', kanal);
});

Then('okul sütununda {string} kanalı yer almaz', (kanal) => {
    cy.dt('iletisim-okul').should('not.contain', kanal);
});

Then(/^(iPhone|Android|Bilgisayar) kurulum adımlarını görür$/, (platform) => {
    cy.dt(`uygulama-adimlari-${PLATFORMLAR[platform]}`).should('be.visible');
});

Then(/^(iPhone|Android|Bilgisayar) kurulum adımlarını görmez$/, (platform) => {
    cy.dt(`uygulama-adimlari-${PLATFORMLAR[platform]}`).should('not.be.visible');
});

Then('ziyaretçi rehberin Android sekmesinde {string} adımını görür', (metin) => {
    cy.visit('/uygulama');
    cy.dt('uygulama-sekmesi').contains('Android').click();
    cy.dt('uygulama-adimlari-android').should('be.visible').and('contain', metin);
});

Then('ziyaretçi yeni sayfayı sitede açtığında {string} başlığını ve {string} metnini görür', (baslik, metin) => {
    cy.dt('sayfa-sitede-ac')
        .invoke('attr', 'href')
        .then((adres) => {
            cy.visit(adres);
        });
    cy.contains(baslik).should('be.visible');
    cy.contains(metin).should('be.visible');
});

Then('ziyaretçi {string} adresinde sayfayı bulamaz', (adres) => {
    cy.request({ url: adres, failOnStatusCode: false }).its('status').should('eq', 404);
});
