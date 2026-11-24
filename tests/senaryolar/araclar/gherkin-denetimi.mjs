// Türkçe Gherkin denetimi (lint-meta, TG-TST-03). Kullanım: npm run lint:gherkin
//
// - Dosya yolu tests/senaryolar/<modül>/<ad>.feature, adlar küçük harf ve tire.
// - İlk satır `# language: tr`; dosya hatasız ayrıştırılır.
// - Özellik ve senaryo adları boş değil; bir özellikte senaryo adları benzersiz.
// - Her senaryoda en az bir "O zaman" adımı var.
// - Adımlar arayüz ayrıntısı içermez (data-test, CSS sınıfı/kimliği, seçici, XPath).
// - Etiketler: @TG-XXX-NN biçiminde gereksinim kimlikleri veya küçük harfli etiketler (@wip, @duman …).
import { KOK, ayristir, ozellikDosyalari } from './ozellikler.mjs';

const AD = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;
const TG_ETIKETI = /^@TG-[A-Z]{2,4}-\d{2}$/;
const ETIKET = /^@[a-z0-9]+(?:-[a-z0-9]+)*$/;

// Tırnak içi metin (mesaj, e-posta, adres) dışında aranır; data-test her yerde yasaktır.
const ARAYUZ_AYRINTISI = [
    [/data-test/i, 'data-test özniteliği'],
    [/\[[a-z-]+\s*[~|^$*]?=/i, 'öznitelik seçicisi'],
    [/(^|\s)#[a-z][\w-]*/i, 'CSS kimlik seçicisi'],
    [/(^|\s)\.[a-z][\w-]*/i, 'CSS sınıf seçicisi'],
    [/\b(css|xpath|selector)\b/i, 'seçici'],
    [/\bseçici/i, 'seçici'],
    [/\b(buton|düğme)\s+kimliği/i, 'buton kimliği'],
];

const hatalar = [];
const hata = (dosya, satir, mesaj) => hatalar.push(`${dosya}:${satir}: ${mesaj}`);

function adimDenetle(dosya, adim) {
    const tirnaksiz = adim.text.replace(/"[^"]*"/g, '""').replace(/<[^>]*>/g, '<>');

    for (const [desen, ad] of ARAYUZ_AYRINTISI) {
        const metin = ad === 'data-test özniteliği' ? adim.text : tirnaksiz;

        if (desen.test(metin)) {
            hata(dosya, adim.location.line, `adım arayüz ayrıntısı içeriyor (${ad}): "${adim.text}" (TG-TST-03)`);
        }
    }
}

function etiketDenetle(dosya, etiketler) {
    for (const etiket of etiketler) {
        if (etiket.name.startsWith('@TG')) {
            if (!TG_ETIKETI.test(etiket.name)) {
                hata(dosya, etiket.location.line, `gereksinim etiketi @TG-XXX-NN biçiminde olmalı: ${etiket.name}`);
            }
        } else if (!ETIKET.test(etiket.name)) {
            hata(dosya, etiket.location.line, `etiket küçük harf, rakam ve tire içermeli: ${etiket.name}`);
        }
    }
}

function senaryoDenetle(dosya, senaryo) {
    if (senaryo.name.trim() === '') {
        hata(dosya, senaryo.location.line, 'senaryo adı boş');
    }

    etiketDenetle(dosya, senaryo.tags);

    if (senaryo.steps.length === 0) {
        hata(dosya, senaryo.location.line, `"${senaryo.name}" senaryosunda adım yok`);
    }

    if (!senaryo.steps.some((adim) => adim.keywordType === 'Outcome')) {
        hata(dosya, senaryo.location.line, `"${senaryo.name}" senaryosunda "O zaman" adımı yok`);
    }

    senaryo.steps.forEach((adim) => adimDenetle(dosya, adim));

    for (const ornekler of senaryo.examples) {
        etiketDenetle(dosya, ornekler.tags);

        if (!ornekler.tableHeader || ornekler.tableBody.length === 0) {
            hata(dosya, ornekler.location.line, `"${senaryo.name}" örnek tablosu boş`);
        }
    }
}

const dosyalar = ozellikDosyalari();

for (const dosya of dosyalar) {
    const parcalar = dosya.slice(KOK.length + 1).split('/');

    if (parcalar.length !== 2 || !AD.test(parcalar[0]) || !AD.test(parcalar[1].replace(/\.feature$/, ''))) {
        hata(dosya, 1, `yol ${KOK}/<modül>/<ad>.feature olmalı; adlar küçük harf ve tire (TG-TST-03)`);
    }

    const { metin, belge, hata: ayristirmaHatasi } = ayristir(dosya);

    if (metin.split('\n')[0].trim() !== '# language: tr') {
        hata(dosya, 1, 'ilk satır "# language: tr" olmalı (TG-TST-03)');
    }

    if (ayristirmaHatasi) {
        hata(dosya, 1, `ayrıştırılamadı: ${ayristirmaHatasi.message}`);
        continue;
    }

    const ozellik = belge.feature;

    if (!ozellik || ozellik.name.trim() === '') {
        hata(dosya, 1, 'özellik adı yok');
        continue;
    }

    etiketDenetle(dosya, ozellik.tags);

    const senaryolar = [];
    const topla = (cocuklar) => {
        for (const cocuk of cocuklar) {
            if (cocuk.scenario) {
                senaryolar.push(cocuk.scenario);
            } else if (cocuk.background) {
                cocuk.background.steps.forEach((adim) => adimDenetle(dosya, adim));
            } else if (cocuk.rule) {
                topla(cocuk.rule.children);
            }
        }
    };

    topla(ozellik.children);

    if (senaryolar.length === 0) {
        hata(dosya, ozellik.location.line, 'özellikte senaryo yok');
    }

    const adlar = new Map();

    for (const senaryo of senaryolar) {
        senaryoDenetle(dosya, senaryo);

        if (adlar.has(senaryo.name)) {
            hata(
                dosya,
                senaryo.location.line,
                `senaryo adı tekrarlanıyor: "${senaryo.name}" (satır ${adlar.get(senaryo.name)})`,
            );
        }

        adlar.set(senaryo.name, senaryo.location.line);
    }
}

if (hatalar.length > 0) {
    console.error(hatalar.join('\n'));
    console.error(`\nGherkin denetimi: ${hatalar.length} sorun.`);
    process.exit(1);
}

console.log(`Gherkin denetimi: ${dosyalar.length} dosya temiz.`);
