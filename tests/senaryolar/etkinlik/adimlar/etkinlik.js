// Etkinlikler ve katılım talebi (tests/senaryolar/etkinlik/*.feature, D1). Veri `etkinlik` tohumuyla kurulur
// (tests/Senaryo/Seeders/EtkinlikSeeder.php); bot doğrulaması test ortamında sahte sürücüdedir: gerçek Turnstile,
// Zoom veya WhatsApp çağrılmaz (TG-TST-06). Telefonlar yalnızca +90 555 000 00 0X.
import { Before, Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';

const TEST_NUMARALARI = { A: '0555 000 00 05', B: '0555 000 00 06' };

let kurulum = {};

Before(() => {
    kurulum = { etkinlikler: [], kullanicilar: ['editor', 'admin'] };
});

function tohumla() {
    return cy.tohumla('etkinlik', kurulum).then((veri) => {
        cy.wrap(veri).as('etkinlikVerisi');
    });
}

function etkinlikEkle(etkinlik) {
    kurulum.etkinlikler.push({ anahtar: 'ders', ...etkinlik });
    tohumla();
}

function etkinlik() {
    return cy.get('@etkinlikVerisi').its('etkinlikler.ders');
}

function formuAc() {
    etkinlik().then(({ yol }) => cy.visit(`${yol}/katilim`));
    cy.dt('katilim-formu').should('be.visible');
}

function formuDoldur({ ad = 'Ayşe Yılmaz', telefon = TEST_NUMARALARI.A, sehir = 'Konya', onay = true } = {}) {
    cy.dt('katilim-ad').clear().type(ad, { delay: 0 });
    cy.dt('katilim-telefon').clear().type(telefon, { delay: 0 });
    cy.dt('katilim-sehir').clear().type(sehir, { delay: 0 });

    if (onay) {
        cy.dt('katilim-onay').check();
    }
}

function gonder() {
    cy.dt('katilim-gonder').click();
}

function basvur(secenekler) {
    formuAc();
    formuDoldur(secenekler);
    gonder();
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
    // Başvurular bölümü uzun formun altındadır; panel sayfası yük altında yavaş çizilebilir.
    cy.get('[data-test="basvuru-durumu"]', { timeout: 30000 }).should('exist');
}

Given('{string} adlı başvuruya açık bir Zoom etkinliği var', (baslik) => {
    etkinlikEkle({ baslik });
});

Given('kontenjanı {int} kişi olan ve {int} onaylı katılımcısı bulunan bir Zoom etkinliği var', (kontenjan, onayli) => {
    etkinlikEkle({ kontenjan, onayli });
});

Given(
    'kontenjanı {int} kişi olan ve {int} bekleyen başvurusu bulunan bir Zoom etkinliği var',
    (kontenjan, bekleyen) => {
        etkinlikEkle({ kontenjan, bekleyen });
    },
);

Given('son başvuru saati geçmiş bir Zoom etkinliği var', () => {
    etkinlikEkle({ son_basvuru_gecti: true });
});

Given(/^(editör|admin) etkinlik yönetimine giriş yapmış$/, (rol) => {
    paneleGir(rol === 'editör' ? 'editor' : 'admin');
});

Given('test numarası {string} ile bu etkinliğe başvurulmuş', (numara) => {
    basvur({ telefon: TEST_NUMARALARI[numara] });
    cy.contains('Katılım talebiniz alınmıştır').should('be.visible');
    cy.wrap(numara).as('numara');
});

When('ziyaretçi etkinlikler sayfasını açarsa', () => {
    cy.visit('/etkinlikler');
});

When('ziyaretçi etkinlik kartını açarsa', () => {
    cy.visit('/etkinlikler');
    cy.dt('etkinlik-baglanti').first().click();
    cy.dt('etkinlik-bilgileri').should('be.visible');
});

When('ziyaretçi katılım talebi formunu açarsa', () => {
    cy.visit('/etkinlikler');
    cy.dt('katilim-talebi-olustur').first().click();
    cy.dt('katilim-formu').should('be.visible');
});

When(
    'ziyaretçi adını ve geçerli bir cep telefonu numarasını girip onay kutusunu işaretleyerek formu gönderirse',
    () => {
        basvur();
    },
);

When('aynı numarayla tekrar başvurulursa', () => {
    cy.get('@numara').then((numara) => basvur({ ad: 'Başka Bir Ad', telefon: TEST_NUMARALARI[numara] }));
});

When('ziyaretçi onay kutusunu işaretlemeden formu gönderirse', () => {
    formuAc();
    formuDoldur({ onay: false });
    // Tarayıcının kendi "zorunlu alan" uyarısı yerine sunucu doğrulaması sınanır.
    cy.dt('katilim-formu').invoke('attr', 'novalidate', 'novalidate');
    gonder();
});

When('ziyaretçi bot doğrulamasını geçemeden formu gönderirse', () => {
    formuAc();
    formuDoldur();
    cy.dt('bot-dogrulama').invoke('val', 'senaryo-dogrulama-kalir');
    gonder();
});

When('ziyaretçi telefon alanına {string} yazıp formu gönderirse', (numara) => {
    formuAc();
    formuDoldur({ telefon: numara });
    cy.dt('katilim-formu').invoke('attr', 'novalidate', 'novalidate');
    gonder();
});

When('editör etkinliğin başvurularında ilk başvuruyu onaylarsa', () => {
    basvurulariAc();
    // Mobilde tablo yatay kayar: satır işlemi görünür alana getirilir.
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

Then('etkinlik kartında {string} butonunu görür', (metin) => {
    cy.dt('etkinlik-karti')
        .first()
        .find('[data-test="katilim-talebi-olustur"]')
        .should('be.visible')
        .and('contain', metin);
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

Then('{string} mesajı gösterilir', (metin) => {
    cy.dt('katilim-uyari').should('be.visible').and('contain', metin);
});

Then('panelde bu numaraya ait yalnızca {int} başvuru bulunur', (sayi) => {
    paneleGir('editor');
    basvurulariAc();
    cy.dt('basvuru-ad').should('have.length', sayi).and('contain', 'Ayşe Yılmaz');
});

Then('başvuru formu yerine {string} bilgisini görür', (metin) => {
    cy.dt('basvuru-kapali').should('be.visible').and('contain', metin);
    cy.dt('katilim-talebi-olustur').should('not.exist');
});

Then('başvurunun durumu {string} olur', (durum) => {
    cy.dt('basvuru-durumu').first().should('contain', durum);
});

Then('{string} bildirimini görür', (metin) => {
    cy.contains(metin).should('exist');
});

Then(/^başvurulardan (\d+)'si "([^"]+)", (\d+)'i "([^"]+)" durumundadır$/, (sayi1, durum1, sayi2, durum2) => {
    cy.dt('basvuru-durumu').should(($hucreler) => {
        const metinler = [...$hucreler].map((hucre) => hucre.textContent.trim());

        expect(metinler.filter((metin) => metin.includes(durum1))).to.have.length(Number(sayi1));
        expect(metinler.filter((metin) => metin.includes(durum2))).to.have.length(Number(sayi2));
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

// Özet ekranı ve katılımcı verisi (ozet-ve-kisisel-veri.feature; K-DE-06). Panel girişi özet ekranında biter.
Then('özet ekranında {int} onay bekleyen katılım talebi görünür', (sayi) => {
    cy.dt('ozet-bekleyen-basvuru').should('be.visible').and('contain', String(sayi));
});

Then('özet ekranının yaklaşan etkinliklerinde {string} yer alır', (baslik) => {
    cy.dt('ozet-yaklasan-etkinlikler').should('contain', baslik);
});

Then('özet ekranında etkinliğin WhatsApp durumu {string} olarak görünür', (metin) => {
    cy.dt('ozet-whatsapp').first().scrollIntoView().should('contain', metin);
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
    cy.dt('yaklasan-etkinlikler').find('[data-test="katilim-talebi-olustur"]').should('be.visible');
});

When('ziyaretçi ana sayfadaki etkinlikten katılım talebi formunu açarsa', () => {
    cy.dt('yaklasan-etkinlikler').find('[data-test="katilim-talebi-olustur"]').first().click();
});

Then('katılım talebi formu görünür', () => {
    cy.dt('katilim-formu').should('be.visible');
});

When('ziyaretçi menüden etkinlikler sayfasına giderse', () => {
    cy.dt('footer-link').contains('Etkinlikler').should('exist');

    cy.window().then((win) => {
        if (win.innerWidth >= 1080) {
            cy.dt('nav-header-link').contains('Etkinlikler').should('be.visible').click();
        } else {
            cy.dt('menu-open').click();
            cy.dt('drawer-link').contains('Etkinlikler').should('be.visible').click();
        }
    });
});

Then('etkinlikler listesinde {string} etkinliği görünür', (baslik) => {
    cy.location('pathname').should('eq', '/etkinlikler');
    cy.dt('etkinlik-listesi').should('be.visible').and('contain', baslik);
});
