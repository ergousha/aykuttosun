// Makale ve deneme adımları (tests/senaryolar/icerik/makale.feature). Veri `makale` senaryo tohumuyla kurulur
// (tests/Senaryo/Seeders/MakaleSeeder.php); her tohum veritabanını sıfırladığı için yazılar ve panel hesabı tek
// çağrıda kurulur. Öğeler yalnızca data-test ile seçilir (TG-TST-04).
import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';

const BUGUN = '2026-11-25T10:00:00+03:00';
const YARIN_0900 = '2026-11-26T09:00:00+03:00';
const ZAMANLANMIS = 'Zamanlanmış Makale';
const PDF_BASLIGI = 'Tevekkül ve Sabır Üzerine';
const EDITOR = { email: 'editor@ornek.test', role: 'editor' };
const ARAPCA = 'إِنَّ اللَّهَ مَعَ الصَّابِرِينَ';

function makaleTohumla(parametreler) {
    return cy.tohumla('makale', parametreler).then((veri) => {
        cy.wrap(veri).as('veri');
    });
}

function tekMakale(ozellikler = {}) {
    return makaleTohumla({ yazilar: [{ baslik: 'Şükür Üzerine', tarih: '2026-11-20', ...ozellikler }] });
}

function panelGirisi() {
    cy.get('@veri').then((veri) => {
        cy.visit('/panel/login');
        cy.dt('giris-eposta').clear().type(veri.email);
        cy.dt('giris-parola').clear().type(veri.password, { log: false });
        cy.dt('giris-gonder').click();
        cy.dt('panel-ozet').should('exist');
    });
}

function makaleyiAc() {
    cy.get('@veri').then((veri) => {
        const [adres] = Object.values(veri.yazilar);
        cy.visit(adres);
        cy.dt('yazi-okuma').should('be.visible');
    });
}

Given('editör bir makaleyi yarın 09:00 için zamanlamış', () => {
    makaleTohumla({
        simdi: BUGUN,
        yazilar: [
            { baslik: 'Dünkü Makale', tarih: '2026-11-24' },
            { baslik: ZAMANLANMIS, tarih: '2026-11-26', durum: 'zamanlanmis', yayin: YARIN_0900 },
        ],
    });
    cy.saat({ an: BUGUN });
});

Given('ziyaretçi bugün makaleler listesinde bu makaleyi görmüyor', () => {
    cy.visit('/makaleler');
    cy.dt('yazi-listesi').should('contain', 'Dünkü Makale').and('not.contain', ZAMANLANMIS);
    cy.request({ url: '/makale/zamanlanmis-makale', failOnStatusCode: false }).its('status').should('eq', 404);
});

When('saat yarın 09:00 olursa', () => {
    cy.saat({ an: YARIN_0900 });
});

Then('ziyaretçi makaleyi listede ve kendi sayfasında görür', () => {
    cy.visit('/makaleler');
    cy.dt('yazi-listesi').should('contain', ZAMANLANMIS);
    cy.visit('/makale/zamanlanmis-makale');
    cy.dt('yazi-okuma').should('be.visible');
    cy.contains(ZAMANLANMIS).should('be.visible');
});

Given('ses dosyası yüklenmemiş yayında bir makale var', () => {
    tekMakale();
});

Given('ses dosyası yüklenmiş yayında bir makale var', () => {
    tekMakale({ ses: true });
});

Given('Arapça bir âyet bloğu içeren yayında bir makale var', () => {
    tekMakale({ arapca: ARAPCA });
});

Given('PDF dosyası yüklenmiş yayında bir makale var', () => {
    tekMakale({ pdf: true });
});

Given('{string}, {string} ve {string} bölümleri olan yayında bir makale var', (bir, iki, uc) => {
    tekMakale({ bolumler: [bir, iki, uc] });
});

When('ziyaretçi makaleyi açarsa', () => {
    makaleyiAc();
});

When('ziyaretçi makaleyi açıp içindekilerden {string} bölümünü seçerse', (bolum) => {
    makaleyiAc();
    cy.dt('icindekiler').contains(bolum).click();
});

Then('{string} bölümünün başlığı ekranda görünür', (bolum) => {
    cy.dt('yazi-metin')
        .contains(bolum)
        .should(($baslik) => {
            const ust = $baslik[0].getBoundingClientRect().top;
            expect(ust, 'başlığın ekrandaki yeri').to.be.at.least(-2);
            expect(ust, 'başlığın ekrandaki yeri').to.be.below(Cypress.config('viewportHeight') / 2);
        });
});

Then('"Sesli Dinle" simgesi görünmez', () => {
    cy.dt('yazi-metin').should('be.visible');
    cy.dt('sesli-dinle').should('not.exist');
    cy.dt('sesli-dinle-oynat').should('not.exist');
    cy.contains('Sesli Dinle').should('not.exist');
    cy.visit('/makaleler');
    cy.dt('yazi-listesi').should('be.visible');
    cy.dt('sesli-dinle-simge').should('not.exist');
});

Then('sayfada "Sesli Dinle" oynatıcısını görür', () => {
    cy.dt('sesli-dinle').should('be.visible').and('contain', 'Sesli Dinle');
    cy.dt('sesli-dinle-oynat').should('be.visible');
});

Then('makaleler listesinde bu makalenin kartında "Sesli Dinle" simgesi vardır', () => {
    cy.visit('/makaleler');
    cy.dt('yazi-satiri').should('have.length', 1).first().find('[data-test="sesli-dinle-simge"]').should('be.visible');
});

Then('Arapça metin sağdan sola yazılmış olarak görünür', () => {
    cy.dt('yazi-metin')
        .contains(ARAPCA)
        .should('be.visible')
        .and('have.attr', 'dir', 'rtl')
        .and('have.css', 'direction', 'rtl');
});

Then('yazının sonunda {string} düğmesini görür', (metin) => {
    cy.dt('pdf-indir')
        .scrollIntoView()
        .should('be.visible')
        .and('contain', metin)
        .and('have.attr', 'href')
        .and('match', /^\/media\/.+\.pdf$/);
});

Given('makale yazacak bir editör hesabı var', () => {
    makaleTohumla({ kullanici: EDITOR });
});

When(
    'editör panelde {string} başlıklı bir makaleyi tek editörde zengin içerikle yayında olarak kaydederse',
    (baslik) => {
        panelGirisi();
        cy.visit('/panel/makaleler/create');
        cy.dt('yazi-baslik').type(baslik);
        cy.dt('yazi-govde')
            .find('[data-test="editor-alani"]')
            .should('be.visible')
            .click()
            .type('İlk paragraf metni.{enter}İkinci paragraf.');
        cy.dt('editor-arac-dipnot').click();
        cy.dt('yazi-govde').find('[data-test="editor-alani"]').type('Birinci dipnot açıklaması.{enter}');
        cy.dt('editor-arac-arapca').click();
        cy.dt('yazi-govde').find('[data-test="editor-alani"]').type(`${ARAPCA}{enter}`);
        cy.dt('editor-arac-alinti').click();
        cy.dt('yazi-govde')
            .find('[data-test="editor-alani"]')
            .type('Sabır imanın yarısıdır.{enter}Hadîs-i Şerîf{enter}');
        cy.dt('editor-arac-beyit').click();
        cy.dt('yazi-govde')
            .find('[data-test="editor-alani"]')
            .type('İlk mısra burada{enter}İkinci mısra altta{enter}{enter}');
        cy.dt('editor-arac-imza').click();
        cy.dt('yazi-govde').find('[data-test="editor-alani"]').type('İstanbul, 2026');
        cy.dt('yayin-durumu').select('published');
        cy.dt('yazi-kaydet').filter(':visible').first().click();
        cy.location('pathname').should('match', /^\/panel\/makaleler\/\d+\/edit$/);
    },
);

Then('ziyaretçi makaleyi {string} adresinde tüm biçimleriyle okur', (adres) => {
    cy.visit(adres);
    cy.dt('yazi-okuma').should('be.visible');
    cy.contains('Sabır Üzerine').should('be.visible');
    cy.dt('yazi-metin')
        .should('contain', 'İlk paragraf metni.')
        .and('contain', 'İkinci paragraf.')
        .and('contain', 'Birinci dipnot açıklaması.')
        .and('contain', 'Sabır imanın yarısıdır.')
        .and('contain', 'Hadîs-i Şerîf')
        .and('contain', 'İlk mısra burada')
        .and('contain', 'İkinci mısra altta')
        .and('contain', 'Aykut Tosun')
        .and('contain', 'İstanbul, 2026');
    cy.dt('yazi-metin')
        .contains(ARAPCA)
        .should('be.visible')
        .and('have.attr', 'dir', 'rtl')
        .and('have.css', 'direction', 'rtl');
});

Given('medya kütüphanesinde bir görseli olan bir editör hesabı var', () => {
    makaleTohumla({ kullanici: EDITOR, gorsel_kutuphanede: true });
});

When('editör panelde {string} başlıklı makaleye kütüphaneden görsel ekleyip yayınlarsa', (baslik) => {
    panelGirisi();
    cy.visit('/panel/makaleler/create');
    cy.dt('yazi-baslik').type(baslik);
    cy.dt('yazi-govde')
        .find('[data-test="editor-alani"]')
        .should('be.visible')
        .click()
        .type('Görselli giriş paragrafı.');
    cy.dt('editor-arac-gorsel').click();
    cy.dt('editor-gorsel-secici').filter(':visible').first().click();
    cy.get('@veri').then((veri) => {
        cy.contains(veri.gorsel_basligi).click();
    });
    cy.dt('editor-gorsel-altyazi').filter(':visible').first().clear().type('Meclisten bir hatıra');
    cy.dt('editor-gorsel-onayla').filter(':visible').first().click();
    cy.dt('editor-gorsel').should('be.visible');
    cy.dt('editor-gorsel-onizleme')
        .should('be.visible')
        .and('have.attr', 'src')
        .and('match', /^\/media\//);
    cy.dt('editor-gorsel').click();
    cy.dt('editor-gorsel-degistir')
        .should('be.visible')
        .then(($degistir) => {
            cy.dt('editor-gorsel-kaldir')
                .should('be.visible')
                .then(($kaldir) => {
                    const degistirRect = $degistir[0].getBoundingClientRect();
                    const kaldirRect = $kaldir[0].getBoundingClientRect();

                    expect(Math.abs(degistirRect.top - kaldirRect.top), 'Değiştir ve Kaldır üst hizası').to.be.at.most(
                        1,
                    );
                    expect(
                        Math.abs(degistirRect.bottom - kaldirRect.bottom),
                        'Değiştir ve Kaldır alt hizası',
                    ).to.be.at.most(1);
                });
        });
    cy.dt('yayin-durumu').select('published');
    cy.dt('yazi-kaydet').filter(':visible').first().click();
    cy.location('pathname').should('match', /^\/panel\/makaleler\/\d+\/edit$/);
});

Then('ziyaretçi {string} adresinde görseli ve altyazısını görür', (adres) => {
    cy.visit(adres);
    cy.dt('yazi-okuma').should('be.visible');
    cy.dt('icerik-gorsel').should('be.visible').and('contain', 'Meclisten bir hatıra');
    cy.dt('icerik-gorsel-img')
        .should('be.visible')
        .and('have.attr', 'src')
        .and('match', /^\/media\//);
    cy.dt('icerik-gorsel-img').should(($img) => {
        expect($img[0].naturalWidth, 'görsel yüklendi').to.be.greaterThan(0);

        const style = window.getComputedStyle($img[0]);
        expect(style.borderTopWidth, 'görselde çerçeve yok').to.eq('0px');
        expect(style.borderRightWidth, 'görselde sağ çerçeve yok').to.eq('0px');
        expect(style.borderBottomWidth, 'görselde alt çerçeve yok').to.eq('0px');
        expect(style.borderLeftWidth, 'görselde sol çerçeve yok').to.eq('0px');
    });
});

Given("medya kütüphanesinde bir makale PDF'i olan bir editör hesabı var", () => {
    makaleTohumla({ kullanici: EDITOR, pdf_kutuphanede: true });
});

When("editör makaleler ekranında bu PDF'ten taslak oluşturursa", () => {
    panelGirisi();
    cy.visit('/panel/makaleler');
    cy.dt('pdf-taslak').filter(':visible').first().click();
    cy.dt('pdf-taslak-dosya').filter(':visible').first().click();
    cy.get('@veri').then((veri) => {
        cy.contains(veri.pdf_basligi).click();
    });
    cy.contains('Taslak oluştur').click();
    cy.contains('Taslak hazırlanıyor').should('be.visible');
});

Then("PDF'in başlığıyla taslak durumunda bir makale oluşur", () => {
    cy.visit('/panel/makaleler');
    cy.contains(PDF_BASLIGI).click();
    cy.location('pathname').should('match', /^\/panel\/makaleler\/\d+\/edit$/);
    cy.dt('yazi-baslik').should('have.value', PDF_BASLIGI);
    cy.dt('yayin-durumu').should('have.value', 'draft');
});

Then('ziyaretçi bu taslağı sitede göremez', () => {
    cy.request({ url: '/makale/tevekkul-ve-sabir-uzerine', failOnStatusCode: false }).its('status').should('eq', 404);
    cy.visit('/makaleler');
    cy.contains(PDF_BASLIGI).should('not.exist');
});

Given('tarihe göre sıralanan üç makale ve bir editör hesabı var', () => {
    makaleTohumla({
        kullanici: EDITOR,
        yazilar: [
            { baslik: 'Birinci Makale', tarih: '2026-11-01', sira: 2 },
            { baslik: 'İkinci Makale', tarih: '2026-10-01', sira: 3 },
            { baslik: 'Üçüncü Makale', tarih: '2026-09-01', sira: 1 },
        ],
    });
    cy.visit('/makaleler');
    cy.dt('yazi-satiri-baslik').then(($basliklar) => {
        expect([...$basliklar].map((b) => b.textContent.trim())).to.deep.equal([
            'Birinci Makale',
            'İkinci Makale',
            'Üçüncü Makale',
        ]);
    });
});

When('editör makaleler ekranında sıralamayı {string} olarak değiştirirse', (secenek) => {
    panelGirisi();
    cy.visit('/panel/makaleler');
    cy.dt('yazi-siralama').filter(':visible').first().click();
    cy.contains(secenek).click();
    cy.dt('yazi-siralama-kaydet').filter(':visible').first().click();
    cy.contains('Sıralama kaydedildi').should('be.visible');
});

Then('ziyaretçi makaleleri editörün belirlediği sırayla görür', () => {
    cy.visit('/makaleler');
    cy.dt('yazi-satiri-baslik').should(($basliklar) => {
        expect([...$basliklar].map((b) => b.textContent.trim())).to.deep.equal([
            'Üçüncü Makale',
            'Birinci Makale',
            'İkinci Makale',
        ]);
    });
});

// Site geneli arama (TG §9.2, TG-APP-22; /arama, docs/kararlar.md K-CE-05).
Given('başlığında {string} geçen yayında bir makale var', (kelime) => {
    makaleTohumla({
        yazilar: [
            { baslik: `${kelime} Yolunda Edep`, tarih: '2026-11-20' },
            { baslik: 'Şükür Üzerine', tarih: '2026-11-19' },
        ],
    });
});

When('ziyaretçi {string} kelimesini ararsa', (sorgu) => {
    cy.visit('/arama');
    cy.dt('arama-kutusu').clear().type(sorgu);
    cy.dt('arama-gonder').click();
    cy.location('search').should('contain', 'q=');
});

Then('sonuçlarda bu makaleyi görür', () => {
    cy.get('@veri').then((veri) => {
        const [baslik] = Object.keys(veri.yazilar);
        // Tohumda yalnızca iki makale var; "Şükür Üzerine" sonuçlarda olmamalı.
        cy.dt('arama-grubu').should('have.length', 1);
        cy.dt('arama-sonucu')
            .should('have.length', 1)
            .and('contain', baslik)
            .and('have.attr', 'href', veri.yazilar[baslik]);
    });
});

When('ziyaretçi yazılar sayfasını açarsa', () => {
    cy.visit('/yazilar');
});

Then('kategori kartlarında {string} düğmeleri kartların altına hizalı görünür', (etiket) => {
    cy.dt('yazilar-kart-oku')
        .should('have.length', 3)
        .each(($btn) => {
            cy.wrap($btn).should('be.visible').and('have.class', 'btn-gold').and('contain.text', etiket);
        })
        .then(($btns) => {
            const kartlar = [...$btns].map((btn) => btn.parentElement.parentElement);
            const ustler = kartlar.map((kart) => Math.round(kart.getBoundingClientRect().top));

            if (ustler[0] === ustler[1]) {
                const altlar = [...$btns].map((btn) => btn.getBoundingClientRect().bottom);
                expect(Math.abs(altlar[0] - altlar[1])).to.be.lessThan(2);
                if (ustler[1] === ustler[2]) {
                    expect(Math.abs(altlar[1] - altlar[2])).to.be.lessThan(2);
                }
            }
        });
});

When('ziyaretçi makaleler listesinde sıralamayı {string} olarak değiştirirse', (secenek) => {
    cy.dt('yazi-siralama').select(secenek);
});

Then('makaleler satır numaraları korunarak eskiden yeniye sıralanır', () => {
    cy.dt('yazi-satiri').then(($satirlar) => {
        const basliklar = [...$satirlar].map((s) =>
            s.querySelector('[data-test="yazi-satiri-baslik"]').textContent.trim(),
        );
        const numaralar = [...$satirlar].map((s) => s.querySelector('.num').textContent.trim());
        expect(basliklar).to.deep.equal(['Üçüncü Makale', 'İkinci Makale', 'Birinci Makale']);
        expect(numaralar).to.deep.equal(['1', '2', '3']);
    });
});
