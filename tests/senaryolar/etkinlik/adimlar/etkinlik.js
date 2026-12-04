// İki sekmeli Etkinlikler (Açık Etkinlikler / Tevhidhâne) ve başvuru yönetimi senaryoları (#65).
// Veri `etkinlik` tohumuyla kurulur (tests/Senaryo/Seeders/EtkinlikSeeder.php); dış ağ çağrısı yoktur (TG-TST-06).
import { Before, Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';

let kurulum = {};

Before(() => {
    kurulum = { etkinlikler: [], kullanicilar: ['editor', 'admin'] };
});

function tohumla() {
    return cy.tohumla('etkinlik', kurulum).then((veri) => {
        cy.wrap(veri).as('etkinlikVerisi');
    });
}

function etkinlikEkle(etkinlik, anahtar = 'ders') {
    kurulum.etkinlikler.push({ anahtar, ...etkinlik });
    return tohumla();
}

function etkinlik(anahtar = 'ders') {
    return cy.get('@etkinlikVerisi').its(`etkinlikler.${anahtar}`);
}

function uyeGirisiYap() {
    cy.get('@etkinlikVerisi').then(({ uye }) => {
        cy.visit('/giris');
        cy.dt('uyelik-giris-eposta').clear().type(uye.eposta, { delay: 0 });
        cy.dt('uyelik-giris-parola').clear().type(uye.parola, { delay: 0, log: false });
        cy.dt('uyelik-giris-gonder').click();
        cy.location('pathname').should('eq', '/etkinlikler/tevhidhane');
    });
}

function paneleGir(rol) {
    cy.get('@etkinlikVerisi').then((veri) => {
        cy.visit('/panel/login');
        cy.dt('giris-eposta').clear().type(`${rol}@ornek.test`);
        cy.dt('giris-parola').clear().type(veri.parola, { log: false });
        cy.dt('giris-gonder').click();
        cy.location('pathname').should('eq', '/panel');
    });
}

function basvurulariAc() {
    etkinlik().then(({ id }) => cy.visit(`/panel/etkinlikler/${id}/edit`));
    cy.get('[data-test="basvuru-durumu"]', { timeout: 30000 }).should('exist');
}

Given(
    '{string} adlı açık bir YouTube etkinliği ve {string} adlı bir Tevhidhâne etkinliği var',
    (acikBaslik, tevhidhaneBaslik) => {
        kurulum.etkinlikler.push({ anahtar: 'acik', baslik: acikBaslik, mecra: 'youtube' });
        kurulum.etkinlikler.push({ anahtar: 'ders', baslik: tevhidhaneBaslik, mecra: 'zoom' });
        tohumla();
    },
);

Given('{string} adlı başvuruya açık bir Tevhidhâne etkinliği ve doğrulanmış bir üye var', (baslik) => {
    kurulum.uye = { ad: 'Ayşe Yılmaz', eposta: 'ayse.tevhidhane@ornek.test', dogrulanmis: true };
    etkinlikEkle({ baslik, mecra: 'zoom' });
});

Given('son başvuru saati geçmiş bir Tevhidhâne etkinliği ve doğrulanmış bir üye var', () => {
    kurulum.uye = { ad: 'Ayşe Yılmaz', eposta: 'ayse.kapali@ornek.test', dogrulanmis: true };
    etkinlikEkle({ son_basvuru_gecti: true, mecra: 'zoom' });
});

Given('{int} onaylı katılımcısı bulunan bir Zoom etkinliği var', (onayli) => {
    etkinlikEkle({ onayli });
});

Given('{int} bekleyen başvurusu bulunan bir Zoom etkinliği var', (bekleyen) => {
    etkinlikEkle({ bekleyen });
});

Given(/^(editör|admin) etkinlik yönetimine giriş yapmış$/, (rol) => {
    paneleGir(rol === 'editör' ? 'editor' : 'admin');
});

When('ziyaretçi etkinlikler sayfasını açarsa', () => {
    cy.visit('/etkinlikler');
});

When('ziyaretçi Tevhidhâne sekmesini açarsa', () => {
    cy.visit('/etkinlikler/tevhidhane');
});

When('doğrulanmış üye giriş yapıp Tevhidhâne sekmesini açarsa', () => {
    uyeGirisiYap();
});

When('doğrulanmış üye giriş yapıp Tevhidhâne etkinlik sayfasını açarsa', () => {
    uyeGirisiYap();
    etkinlik().then(({ yol }) => cy.visit(yol));
    cy.dt('tevhidhane-etkinlik-bilgileri').should('be.visible');
});

When('üye etkinliğe başvurursa', () => {
    cy.dt('tevhidhane-basvur').first().click();
});

When('editör etkinliğin başvurularında ilk başvuruyu onaylarsa', () => {
    basvurulariAc();
    cy.dt('basvuru-onayla').first().scrollIntoView().click();
    cy.contains('Başvuru onaylandı').should('exist');
});

When('editör etkinliğin bekleyen bütün başvurularını toplu onaylarsa', () => {
    basvurulariAc();
    cy.dt('bekleyenleri-onayla').filter(':visible').first().click();
    cy.dt('bekleyenleri-onayla-onay').filter(':visible').click();
});

When('admin etkinliğin başvurularını CSV olarak dışa aktarırsa', () => {
    basvurulariAc();
    cy.dt('basvurular-disari-aktar').filter(':visible').first().click();
    cy.dt('disari-aktar-bicim').filter(':visible').select('csv');
    cy.dt('disari-aktar-indir').filter(':visible').click();
});

Then('Tevhidhâne misafir giriş kapısı görünür', () => {
    cy.dt('tevhidhane-misafir-kapi').should('be.visible');
    cy.dt('tevhidhane-giris-yap').should('be.visible');
    cy.dt('tevhidhane-kayit-ol').should('be.visible');
});

Then('sayfada {string} etkinliği görünmez', (baslik) => {
    cy.contains(baslik).should('not.exist');
});

Then('Tevhidhâne listesinde {string} etkinliği görünür', (baslik) => {
    cy.dt('tevhidhane-listesi').should('be.visible').and('contain', baslik);
});

Then('Tevhidhâne kartında {string} rozeti görünür', (metin) => {
    cy.dt('tevhidhane-basvuru-durumu').first().should('be.visible').and('contain', metin);
});

Then('hesabım sayfasındaki başvurularımda {string} yer alır', (baslik) => {
    cy.visit('/hesabim');
    cy.dt('uyelik-basvuru-listesi').should('be.visible').and('contain', baslik);
});

Then('sayfanın hiçbir yerinde Zoom bağlantısı veya toplantı şifresi yer almaz', () => {
    cy.get('@etkinlikVerisi').then((veri) => {
        cy.document().then((belge) => {
            const html = belge.documentElement.outerHTML;

            veri.zoom.forEach((gizli) => expect(html).not.to.contain(gizli));
        });
    });
});

Then('panelde bu etkinlik için {string} durumunda {int} başvuru listelenir', (durum, sayi) => {
    paneleGir('editor');
    basvurulariAc();
    cy.dt('basvuru-durumu').should('have.length', sayi).and('contain', durum);
});

Then('başvuru formu yerine {string} bilgisini görür', (metin) => {
    cy.dt('basvuru-kapali').should('be.visible').and('contain', metin);
    cy.dt('tevhidhane-basvuru-formu').should('not.exist');
});

Then('başvurunun durumu {string} olur', (durum) => {
    cy.dt('basvuru-durumu').first().should('contain', durum);
});

Then('{string} bildirimini görür', (metin) => {
    cy.contains(metin).should('exist');
});

Then('başvuruların tamamı {string} durumundadır', (durum) => {
    cy.dt('basvuru-durumu').should(($hucreler) => {
        const metinler = [...$hucreler].map((hucre) => hucre.textContent.trim());

        expect(metinler.length).to.be.greaterThan(0);
        metinler.forEach((metin) => expect(metin).to.contain(durum));
    });
});

Then('indirilen dosyada başvuranların adı ve telefonu yer alır', () => {
    etkinlik().then(({ slug }) => {
        const gun = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Europe/Istanbul' }).format(new Date());
        const dosya = `${Cypress.config('downloadsFolder')}/basvurular-${slug}-${gun}.csv`;

        cy.readFile(dosya, { timeout: 15000 }).should((icerik) => {
            expect(icerik).to.contain('Ad Soyad');
            expect(icerik).to.contain('Ayşe Yılmaz');
            expect(icerik).to.contain('+90 555 000 00 01');
            expect(icerik).to.contain('Mehmet Demir');
        });
    });
});

Then('özet ekranında {int} onay bekleyen katılım talebi görünür', (sayi) => {
    cy.dt('ozet-bekleyen-basvuru').should('be.visible').and('contain', String(sayi));
});

Then('özet ekranının yaklaşan etkinliklerinde {string} yer alır', (baslik) => {
    cy.dt('ozet-yaklasan-etkinlikler').should('contain', baslik);
});

When('admin ilk katılımcının verisini silerse', () => {
    etkinlik().then(({ katilimcilar }) => cy.visit(`/panel/katilimcilar/${katilimcilar[0]}`));
    cy.dt('katilimci-verisini-sil').filter(':visible').first().click();
    cy.dt('katilimci-verisini-sil-onay').filter(':visible').click();
});

Then('katılımcının adı yerine {string} görünür', (metin) => {
    cy.contains(metin).should('be.visible');
    cy.contains('Ayşe Yılmaz').should('not.exist');
});

Then('ana sayfadaki yaklaşan etkinliklerde {string} etkinliğini görür', (baslik) => {
    cy.dt('yaklasan-etkinlikler').scrollIntoView().should('be.visible').and('contain', baslik);
});

When('ziyaretçi menüden etkinlikler sayfasına giderse', () => {
    cy.dt('footer-link').contains('Etkinlikler').should('exist');

    cy.window().then((win) => {
        if (win.innerWidth >= 1080) {
            cy.dt('nav-header-link').contains('Etkinlikler').should('be.visible').click();
        } else {
            cy.dt('menu-open').click();
            cy.dt('drawer-link').contains('Açık Etkinlikler').should('be.visible').click();
        }
    });
});

Then('etkinlikler listesinde {string} etkinliği görünür', (baslik) => {
    cy.location('pathname').should('eq', '/etkinlikler');
    cy.dt('etkinlik-listesi').should('be.visible').and('contain', baslik);
});

Given(
    '{int} dakika sonra başlayacak {string} ve {int} dakika sonra başlayacak {string} için onaylı bir üye var',
    (erkenDk, erkenBaslik, yakinDk, yakinBaslik) => {
        kurulum.zoom_etkin = true;
        kurulum.uye = { ad: 'Zeynep Şahin', eposta: 'zeynep.oda@ornek.test', dogrulanmis: true };
        kurulum.etkinlikler.push({
            anahtar: 'erken',
            baslik: erkenBaslik,
            mecra: 'zoom',
            dakika: erkenDk,
            zoom_modu: 'api_embedded',
            uye_onayli: true,
        });
        kurulum.etkinlikler.push({
            anahtar: 'yakin',
            baslik: yakinBaslik,
            mecra: 'zoom',
            dakika: yakinDk,
            zoom_modu: 'api_embedded',
            uye_onayli: true,
        });
        tohumla();
    },
);

Then('Tevhidhâne kartında erken etkinlik için 15 dk bekleme bilgisi görünür', () => {
    cy.dt('tevhidhane-katil-bekleme').should('be.visible').and('contain', '15 dakika önce açılacaktır');
});

Then('Tevhidhâne kartında yaklaşan etkinlik için aktif Katıl butonu görünür', () => {
    cy.dt('tevhidhane-katil').should('be.visible').and('contain', 'Katıl');
});

When('üye aktif Katıl butonuna tıklarsa', () => {
    cy.dt('tevhidhane-katil').first().click();
});

Then('site içi toplantı odası karşılama ekranı görünür', () => {
    cy.dt('zoom-oda-karsilama').should('be.visible');
    cy.dt('zoom-uye-adi').should('contain', 'Zeynep Şahin');
    cy.dt('zoom-oturum-baslat').should('be.visible');
});

Given('odada bulunan onaylı bir üyesi olan {string} Zoom etkinliği var', (baslik) => {
    kurulum.zoom_etkin = true;
    kurulum.uye = { ad: 'Fatma Kaya', eposta: 'fatma.oda@ornek.test', dogrulanmis: true };
    kurulum.etkinlikler.push({
        anahtar: 'ders',
        baslik,
        mecra: 'zoom',
        dakika: 10,
        zoom_modu: 'api_embedded',
        uye_onayli: true,
        oda_durumu: 'odada',
    });
    tohumla();
});

When('editör etkinliğin başvurularını açarsa', () => {
    basvurulariAc();
});

Then('başvuru listesinde {string} canlı katılım rozeti görünür', (rozet) => {
    cy.dt('basvuru-oda-durumu').first().should('contain', rozet);
});
