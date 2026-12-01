// Yönetim senaryoları (tests/senaryolar/operasyon/*.feature): yedek, çöp kutusu ve istatistik (Dalga D3).
import { Before, Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';

// "Diyelim ki" adımları veriyi biriktirir; ilk ziyaret veya giriş adımı tek bir tohumla kurar (her tohum veritabanını
// sıfırlar). Yönetici hesabı her zaman kurulur; giriş adımı onu kullanır.
let kurulum = {};
let kuruldu = false;

Before(() => {
    kurulum = { yazilar: [], sozler: [], kullanici: true, role: 'admin', email: 'yonetici@ornek.test' };
    kuruldu = false;
});

function yazi(baslik) {
    let mevcut = kurulum.yazilar.find((tanim) => tanim.baslik === baslik);

    if (!mevcut) {
        mevcut = { baslik };
        kurulum.yazilar.push(mevcut);
    }

    return mevcut;
}

function kur() {
    if (kuruldu) {
        return cy.get('@operasyon');
    }

    kuruldu = true;

    return cy.tohumla('operasyon', kurulum).then((veri) => {
        cy.wrap(veri).as('operasyon');
    });
}

function paneleGir() {
    kur();
    cy.get('@operasyon').then((veri) => {
        cy.visit('/panel/login');
        cy.dt('giris-eposta').clear().type(veri.email);
        cy.dt('giris-parola').clear().type(veri.password, { log: false });
        cy.dt('giris-gonder').click();
        cy.location('pathname', { timeout: 20000 }).should('eq', '/panel');
    });
}

Given('{string} adlı yayında bir yazı var', (baslik) => {
    yazi(baslik);
});

Given('{string} adlı yazı çöp kutusunda', (baslik) => {
    yazi(baslik).silinmis = true;
});

Given('{string} adlı yazı bu hafta {int} kez okunmuş', (baslik, okunma) => {
    yazi(baslik).okunma = okunma;
});

Given('{string} sözü bu hafta {int} kez beğenilmiş', (metin, begeni) => {
    kurulum.sozler.push({ metin, begeni });
});

Given('yönetici panele giriş yapmış', () => {
    paneleGir();
});

When('yönetici panele giriş yaparsa', () => {
    paneleGir();
});

// Yedek ------------------------------------------------------------------------------------------------------------

When('yönetici yedekler ekranında yeni bir yedek alırsa', () => {
    cy.visit('/panel/yedekler');
    cy.dt('yedekler').should('be.visible');
    cy.dt('yedek-al').filter(':visible').first().click();
    // Yedek bu istekte alınır (en çok 20 sn); satır gelene kadar beklenir.
    cy.get('[data-test="yedek-satiri"]', { timeout: 60000 }).should('exist');
    cy.contains('Yedek alındı').should('be.visible');
});

Then('yedek listede indirilmemiş olarak görünür', () => {
    cy.dt('yedek-satiri').filter(':visible').should('have.length', 1);
    cy.dt('yedek-son-indirme').first().should('contain.text', 'İndirilmedi');
});

Then('yedeğin hiç indirilmediği uyarısını görür', () => {
    cy.dt('yedek-indirme-uyarisi').should('be.visible').and('contain.text', 'Yedekler henüz hiç indirilmedi');
});

When('yönetici yedeği indirirse', () => {
    cy.dt('yedek-indir')
        .first()
        .invoke('attr', 'href')
        .then((adres) => {
            cy.request({ url: adres, encoding: 'binary' }).as('indirme');
        });
});

Then('indirilen dosya bir yedek arşividir', () => {
    cy.get('@indirme').then((yanit) => {
        expect(yanit.status).to.eq(200);
        expect(yanit.headers['content-type']).to.contain('application/x-tar');
        expect(yanit.headers['content-disposition']).to.match(/attachment; filename=.?aykuttosun-yedek-/);
        // Arşivin ilk kaydı veritabanı dökümüdür (ustar başlığı).
        expect(yanit.body.slice(0, 17)).to.eq('veritabani.sql.gz');
        expect(yanit.body.slice(257, 262)).to.eq('ustar');
    });
});

Then('indirme uyarısı kalkar', () => {
    cy.reload();
    cy.dt('yedekler').should('be.visible');
    cy.dt('yedek-indirme-uyarisi').should('not.exist');
    cy.dt('yedek-son-indirme').first().should('not.contain.text', 'İndirilmedi');
});

// Çöp kutusu -------------------------------------------------------------------------------------------------------

When('yönetici çöp kutusunda {string} yazısını geri yüklerse', (baslik) => {
    cy.visit('/panel/cop-kutusu');
    cy.dt('cop-kutusu-kaydi').should('contain.text', baslik);
    cy.dt('cop-kutusu-geri-yukle').filter(':visible').first().click();
    cy.contains('1 kayıt geri yüklendi').should('be.visible');
});

Then('çöp kutusu boş görünür', () => {
    cy.contains('Çöp kutusu boş').should('be.visible');
    cy.dt('cop-kutusu-kaydi').should('not.exist');
});

Then('ziyaretçi {string} yazısını sitede okuyabilir', (baslik) => {
    cy.get('@operasyon').then((veri) => {
        cy.clearCookies();
        cy.visit(veri.yazilar[baslik].yol);
        cy.dt('yazi-okuma').should('contain.text', baslik);
    });
});

// İstatistik -------------------------------------------------------------------------------------------------------

When('ziyaretçi {string} yazısını iki kez açarsa', (baslik) => {
    kur();
    cy.get('@operasyon').then((veri) => {
        cy.clearCookies();
        cy.visit(veri.yazilar[baslik].yol);
        cy.dt('yazi-okuma').should('contain.text', baslik);
        cy.reload();
        cy.dt('yazi-okuma').should('contain.text', baslik);
    });
});

Then('ziyaretçinin tarayıcısına çerez yazılmaz', () => {
    cy.getCookies().should('have.length', 0);
});

When('yönetici istatistikler ekranını açarsa', () => {
    cy.visit('/panel/istatistikler');
    cy.dt('istatistikler').should('be.visible');
});

Then('en çok okunan yazılar {string}, {string} sırasıyla görünür', (birinci, ikinci) => {
    cy.dt('istatistik-yazilar')
        .should('contain.text', birinci)
        .invoke('text')
        .then((metin) => {
            expect(metin.indexOf(birinci), 'sıra').to.be.lessThan(metin.indexOf(ikinci));
            expect(metin.indexOf(ikinci), 'ikinci yazı').to.be.greaterThan(-1);
        });
});

Then('en çok okunan yazılarda {string} {int} okunmayla görünür', (baslik, okunma) => {
    cy.dt('istatistik-yazilar').should('contain.text', baslik).and('contain.text', String(okunma));
});

Then('en çok beğenilen sözler {string}, {string} sırasıyla görünür', (birinci, ikinci) => {
    cy.dt('istatistik-begenilen-sozler')
        .should('contain.text', birinci)
        .invoke('text')
        .then((metin) => {
            expect(metin.indexOf(birinci), 'sıra').to.be.lessThan(metin.indexOf(ikinci));
            expect(metin.indexOf(ikinci), 'ikinci söz').to.be.greaterThan(-1);
        });
});
