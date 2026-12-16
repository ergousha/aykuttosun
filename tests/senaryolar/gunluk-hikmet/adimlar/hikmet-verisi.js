// Günlük hikmet ve söz senaryolarının verisi (gunluk-hikmet/*.feature, sozler/*.feature).
// "Diyelim ki" adımları veriyi biriktirir; ilk ziyaret veya işlem adımı `veriyiKur()` ile `gunluk-hikmet` tohumunu
// (tests/Senaryo/Seeders/GunlukHikmetSeeder) tek seferde kurar, varsa saati dondurur ve panele bir kez girer.
// Böylece panel açıkken veritabanının yeniden sıfırlanması (Livewire 403/419 yarış durumu) ve çift giriş önlenir.
import { Before, Given } from '@badeball/cypress-cucumber-preprocessor';

const AYLAR = {
    Ocak: 1,
    Şubat: 2,
    Mart: 3,
    Nisan: 4,
    Mayıs: 5,
    Haziran: 6,
    Temmuz: 7,
    Ağustos: 8,
    Eylül: 9,
    Ekim: 10,
    Kasım: 11,
    Aralık: 12,
};

let durum;
let kuruldu = false;

Before(() => {
    durum = { ayetler: [], hadisler: [], sozler: [], vitrin: false, hesap: null, an: null, bugun: null };
    kuruldu = false;
});

export function hikmetDurumu() {
    return durum;
}

/** "2026-11-25" → "2026-11-26" */
export function ertesiGun(gun) {
    const tarih = new Date(`${gun}T12:00:00Z`);
    tarih.setUTCDate(tarih.getUTCDate() + 1);
    return tarih.toISOString().slice(0, 10);
}

export function paneleGir(eposta, parola) {
    cy.visit('/panel/login');
    cy.dt('giris-eposta').clear().type(eposta);
    cy.dt('giris-parola').clear().type(parola, { log: false });
    cy.dt('giris-gonder').click();
    cy.location('pathname').should('eq', '/panel');
}

/** Biriken veriyi tek seferde kurar; tarih verildiyse saati dondurur, hesap varsa panele girer. */
export function veriyiKur() {
    if (kuruldu) {
        return cy.get('@hikmetVerisi');
    }

    kuruldu = true;

    const govde = {
        ayetler: durum.ayetler,
        hadisler: durum.hadisler,
        sozler: durum.sozler,
        vitrin: durum.vitrin,
        hesap: durum.hesap,
    };

    return cy.tohumla('gunluk-hikmet', govde).then((veri) => {
        cy.wrap(veri, { log: false }).as('hikmetVerisi');

        if (durum.an) {
            cy.saat({ an: durum.an });
        }

        if (durum.hesap) {
            paneleGir(veri.email, veri.password);
        }

        return cy.wrap(veri, { log: false });
    });
}

Given('bugün {int} {word} {int}', (gun, ay, yil) => {
    expect(AYLAR, 'ay').to.have.property(ay);

    const iki = (sayi) => String(sayi).padStart(2, '0');
    durum.bugun = `${yil}-${iki(AYLAR[ay])}-${iki(gun)}`;
    durum.an = `${durum.bugun}T10:00:00+03:00`;
});

Given('bugün için takvime {string} kaynaklı {string} âyeti atanmış', (kaynak, metin) => {
    durum.ayetler.push({ metin, kaynak, gun: durum.bugun });
});

Given(
    'bugün için takvime {string} Arapça metinli {string} kaynaklı {string} âyeti atanmış',
    (arapca, kaynak, metin) => {
        durum.ayetler.push({ arapca, metin, kaynak, gun: durum.bugun });
    },
);

Given('yarın için takvime {string} kaynaklı {string} âyeti planlanmış', (kaynak, metin) => {
    durum.ayetler.push({ metin, kaynak, gun: ertesiGun(durum.bugun) });
});

Given('bugün için takvime {string} kaynaklı {string} hadisi atanmış', (kaynak, metin) => {
    durum.hadisler.push({ metin, kaynak, giris: 'Resûlullah (sav) şöyle buyurmuştur:', gun: durum.bugun });
});

Given('bugün için takvime {string} sözü atanmış', (metin) => {
    durum.sozler.push({ metin, gun: durum.bugun });
});

Given('sözler havuzunda {string} sözü de var', (metin) => {
    durum.sozler.push({ metin });
});

Given('{string} e-postalı editör panele giriş yapmış', (email) => {
    durum.hesap = { email, role: 'editor' };
});

Given('ana sayfada farklı uzunlukta sohbet serileri ve yazılar bulunuyor', () => {
    durum.vitrin = true;
});
