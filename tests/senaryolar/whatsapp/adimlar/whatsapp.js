// WhatsApp gönderimi (tests/senaryolar/whatsapp/*.feature, D2): panel ekranı + bin/senaryo'nun çalıştırdığı
// WhatsApp taklidi (docker/whatsapp-mock). Taklidin adresi CYPRESS_WHATSAPP_TAKLIT ile gelir; taklit, mesaj
// başına imzalı durum bildirimlerini (gönderildi → iletildi → okundu) uygulamaya geri yollar.
import { Before, Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';

const BEKLEME = { timeout: 30000 };

function taklit(yol) {
    return `${Cypress.env('WHATSAPP_TAKLIT')}${yol}`;
}

/** Taklide ulaşan mesajlar (en yenisi sonda). */
function gidenMesajlar() {
    return cy.request(taklit('/_mock/messages')).its('body.data');
}

/** Mesajın şablon parametreleri ({{1}} … sırasıyla). */
function parametreler(mesaj) {
    return (mesaj.payload.template.components?.[0]?.parameters ?? []).map((parametre) => parametre.text);
}

Before({ tags: '@whatsapp' }, () => {
    cy.request('DELETE', taklit('/_mock/messages'));
});

function tohumla(katilimcilar) {
    return cy.tohumla('whatsapp', { katilimcilar }).then((veri) => {
        cy.wrap(veri).as('whatsapp');
    });
}

Given('etkinliğin {string} ve {string} adlı iki onaylı katılımcısı var', (birinci, ikinci) => {
    tohumla([
        { ad: birinci, telefon: 1 },
        { ad: ikinci, telefon: 2 },
    ]);
});

Given('etkinliğin {int} onaylı katılımcısına Zoom bağlantısı gönderilmiş', (sayi) => {
    const katilimcilar = Array.from({ length: sayi }, (_, i) => ({
        ad: `Önceki Katılımcı ${i + 1}`,
        telefon: i + 1,
        gonderildi: true,
    }));

    cy.wrap(katilimcilar).as('katilimcilar');
});

Given('editör {int} yeni başvuruyu onaylamış', (sayi) => {
    cy.get('@katilimcilar').then((onceki) => {
        const yeniler = Array.from({ length: sayi }, (_, i) => ({ ad: `Yeni Katılımcı ${i + 1}`, telefon: 5 + i }));

        tohumla([...onceki, ...yeniler]);
    });
});

Given('{string} adlı onaylı katılımcının numarası WhatsApp kullanmıyor', (ad) => {
    // Taklitte son rakamı 9 olan numara "WhatsApp kullanmıyor" (131026) bildirimi alır.
    tohumla([
        { ad: 'Ayşe Yılmaz', telefon: 1 },
        { ad, telefon: 9 },
    ]);
});

Given('onaylı ama açık rızası olmayan {string} adlı bir katılımcı var', (ad) => {
    tohumla([
        { ad: 'Ayşe Yılmaz', telefon: 1 },
        { ad, telefon: 3, riza: false },
    ]);
});

Given('editör bu etkinliğin WhatsApp gönderim ekranını açmıştır', () => {
    cy.get('@whatsapp').then((veri) => {
        cy.visit('/panel/login');
        cy.dt('giris-eposta').clear().type(veri.email);
        cy.dt('giris-parola').clear().type(veri.password, { log: false });
        cy.dt('giris-gonder').click();
        cy.location('pathname', { timeout: 20000 }).should('eq', '/panel');
        cy.visit(veri.adres);
        cy.dt('whatsapp-ozet').should('be.visible');
    });
});

When('editör Zoom bağlantısını tüm onaylılara gönderirse', () => {
    cy.dt('whatsapp-tum-onaylilara').filter(':visible').first().click();
    cy.dt('whatsapp-onizleme').should('be.visible').and('contain.text', 'Zoom');
    cy.dt('whatsapp-gonder-onay').filter(':visible').first().click();
});

When('editör {string} işlemini başlatırsa', (islem) => {
    expect(islem).to.equal('Gönderilmeyenlere Gönder');
    cy.dt('whatsapp-gonderilmeyenlere').filter(':visible').first().click();
    cy.dt('whatsapp-gonderilmeyenlere-onay').filter(':visible').first().click();
});

When('editör katılımcı listesini {string} durumuna göre süzerse', (durum) => {
    // Bildirimlerin gelmesi beklenir; ekran sonucu beklenen mesaj varken kendini yeniler.
    cy.contains('[data-test="whatsapp-alici"]', 'İletilemedi', BEKLEME);
    cy.dt('whatsapp-durum-suzgeci').select(durum);
});

Then("Ayşe Yılmaz'a giden mesajda kendi adı, etkinlik adı, tarih, saat ve Zoom bağlantısı yer alır", () => {
    cy.get('@whatsapp').then((veri) => {
        cy.contains('Gönderim başlatıldı').should('be.visible');
        gidenMesajlar().then((mesajlar) => {
            const ayse = mesajlar.find((mesaj) => mesaj.payload.to === '905550000001');

            expect(ayse, "Ayşe Yılmaz'a giden mesaj").to.exist;
            expect(ayse.payload.template.name).to.equal('zoom_baglantisi');
            expect(parametreler(ayse)).to.include.members([
                'Ayşe Yılmaz',
                veri.etkinlik,
                veri.tarih,
                veri.saat,
                veri.zoom,
            ]);
            expect(mesajlar).to.have.length(2);
            mesajlar.forEach((mesaj) => {
                expect(parametreler(mesaj), 'herkes kendi adını alır').not.to.include(
                    mesaj.payload.to === '905550000001' ? 'Mehmet Demir' : 'Ayşe Yılmaz',
                );
            });
        });
    });
});

Then('listede iki katılımcının mesajı da {string} olarak görünür', (durum) => {
    ['Ayşe Yılmaz', 'Mehmet Demir'].forEach((ad) => {
        cy.contains('[data-test="whatsapp-alici"]', ad, BEKLEME).should('contain.text', `WhatsApp: ${durum}`);
    });
});

Then('etkinlik özetinde {int} iletilen mesaj görünür', (sayi) => {
    cy.dt('ozet-iletilen').should('contain.text', String(sayi));
});

Then('etkinlik özetinde {int} iletilemeyen kayıt görünür', (sayi) => {
    cy.dt('ozet-iletilemeyen').should('contain.text', String(sayi));
});

Then('yalnızca yeni katılımcıya {int} mesaj gönderilir', (sayi) => {
    cy.contains('Gönderim başlatıldı').should('be.visible');
    gidenMesajlar().then((mesajlar) => {
        expect(mesajlar).to.have.length(sayi);
        expect(parametreler(mesajlar[0])).to.include('Yeni Katılımcı 1');
    });
    cy.contains('[data-test="whatsapp-alici"]', 'Yeni Katılımcı 1', BEKLEME).should('contain.text', 'WhatsApp: Okundu');
});

Then('önceki {int} katılımcıya ikinci kez mesaj gitmez', (sayi) => {
    gidenMesajlar().then((mesajlar) => {
        const oncekiler = mesajlar.filter((mesaj) =>
            parametreler(mesaj).some((metin) => metin.startsWith('Önceki Katılımcı')),
        );

        expect(oncekiler).to.have.length(0);
    });
    cy.contains(`${sayi} kişi daha önce gönderilmiş`).should('be.visible');
});

Then("Mehmet Demir'i {string} nedeniyle görür", (neden) => {
    cy.contains('[data-test="whatsapp-alici"]', 'Mehmet Demir').should('be.visible').and('contain.text', 'İletilemedi');
    cy.contains('[data-test="whatsapp-alici"]', 'Mehmet Demir').should('contain.text', neden);
    cy.contains('[data-test="whatsapp-alici"]', 'Ayşe Yılmaz').should('not.exist');
});

Then('gönderim bildiriminde {string} bilgisini görür', (metin) => {
    cy.contains(metin).should('be.visible');
});

Then("Fatma Kaya'ya hiç mesaj gönderilmez", () => {
    gidenMesajlar().then((mesajlar) => {
        expect(mesajlar.map((mesaj) => mesaj.payload.to)).to.deep.equal(['905550000001']);
    });
    cy.contains('[data-test="whatsapp-alici"]', 'Fatma Kaya').should('contain.text', 'Henüz Gönderilmedi');
});
