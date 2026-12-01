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

When('ziyaretçi Tefekkürîlik sayfasını açarsa', () => {
    cy.visit('/tefekkurilik');
});

When('ziyaretçi menüden {string} sayfasını açarsa', (etiket) => {
    cy.visit('/');
    cy.window().then((win) => {
        if (win.innerWidth >= 1080) {
            cy.dt('nav-header-link').contains(etiket).should('be.visible').click();
        } else {
            cy.dt('menu-open').click();
            cy.dt('drawer-link').contains(etiket).should('be.visible').click();
        }
    });
    cy.location('pathname').should('eq', '/tefekkurilik');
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

When('editör Tefekkürîlik sayfasının giriş metnini {string} olarak değiştirip kaydederse', (metin) => {
    sayfayiDuzenle('tefekkurilik');
    cy.dt('sayfa-alt-basligi').clear().type(metin);
    kaydet();
});

When('ziyaretçi Tefekkürîlik sekme çubuğundan {string} sekmesini açarsa', (kisaAd) => {
    cy.dt(`tefekkurilik-sekme-${kisaAd}`).should('be.visible').click();
    cy.location('pathname').should('eq', kisaAd === 'tefekkurilik' ? '/tefekkurilik' : `/tefekkurilik/${kisaAd}`);
    cy.dt(`tefekkurilik-sekme-${kisaAd}`).should('have.attr', 'aria-current', 'page');
});

When(
    'editör {string} başlıklı ve {string} sıralı yeni bir Tefekkürîlik alt sekmesini {string} giriş metniyle yayınlarsa',
    (baslik, sira, giris) => {
        cy.visit('/panel/sayfalar');
        cy.dt('tefekkurilik-sekme-ekle').should('be.visible').click();
        cy.location('pathname').should('eq', '/panel/sayfalar/create');
        cy.dt('sayfa-sablon').should('have.value', 'tefekkurilik-alt');
        cy.dt('sayfa-basligi').type(baslik);
        cy.dt('sayfa-alt-basligi').type(giris);
        cy.dt('sayfa-sira').clear().type(sira);
        cy.dt('yayin-durumu').select('published');
        cy.dt('sayfa-olustur').click();
        cy.location('pathname').should('match', /^\/panel\/sayfalar\/\d+\/edit$/);
    },
);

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

Then('{string} başlığını görür', (baslik) => {
    cy.dt('sayfa-baslik').should('be.visible').and('contain', baslik);
});

Then(
    'Tefekkürîlik sekme çubuğunda {string}, {string} ve {string} sekmelerini taşma olmadan görür',
    (ilk, ikinci, ucuncu) => {
        cy.dt('tefekkurilik-sekmeler')
            .should('be.visible')
            .and('contain', ilk)
            .and('contain', ikinci)
            .and('contain', ucuncu);
        cy.dt('tefekkurilik-sekme-tefekkurilik').should('have.attr', 'aria-current', 'page');
        cy.document().then((doc) => {
            const overflow = doc.documentElement.scrollWidth - doc.documentElement.clientWidth;
            expect(overflow, 'sekme çubuğu sayfa yatay taşması').to.be.at.most(0);
        });
    },
);

Then('Tefekkürîlik sekmesinin metnini görür', () => {
    cy.dt('tefekkurilik-metni')
        .should('be.visible')
        .and('contain', 'Tefekkürîlik, Aykut Tosun’un rehberliğinde')
        .and('contain', 'ihlâsla yerine getirmeyi');
});

Then('Tefekkürîlik sayfasında boş gövde hatasız gösterilir', () => {
    cy.dt('tefekkurilik-sekmeler').should('be.visible');
    cy.dt('tefekkurilik-metni').should('not.exist');
});

Then('Tefekkür Denizi İrfân Okulu metnini görür', () => {
    cy.dt('tefekkurilik-metni')
        .should('be.visible')
        .and('contain', 'Tefekkür Denizi İrfan Okulu, Aykut Tosun’un sohbetleri ve rehberliği')
        .and('contain', 'Kur’ân-ı Kerîm');
});

Then(
    'ziyaretçi Tefekkürîlik sekme çubuğunda {string} sekmesini açtığında {string} başlığını ve {string} metnini görür',
    (kisaAd, baslik, metin) => {
        cy.visit('/tefekkurilik');
        cy.dt(`tefekkurilik-sekme-${kisaAd}`).should('be.visible').click();
        cy.location('pathname').should('eq', `/tefekkurilik/${kisaAd}`);
        cy.dt(`tefekkurilik-sekme-${kisaAd}`).should('have.attr', 'aria-current', 'page');
        cy.contains(baslik).should('be.visible');
        cy.contains(metin).should('be.visible');
    },
);

Then('menüde {string} öğesi {string} öğesinin hemen ardından gelir', (sonraki, onceki) => {
    cy.window().then((win) => {
        if (win.innerWidth >= 1080) {
            cy.dt('nav-header-link').then(($links) => {
                const labels = [...$links].map((el) => el.textContent.trim());
                expect(labels.indexOf(sonraki)).to.eq(labels.indexOf(onceki) + 1);
            });
        } else {
            cy.dt('menu-open').click();
            cy.dt('drawer-link').then(($links) => {
                const labels = [...$links].map((el) => el.textContent.trim());
                expect(labels.indexOf(sonraki)).to.eq(labels.indexOf(onceki) + 1);
            });
            cy.dt('menu-close').click();
        }
    });
});

Then('Tefekkürîlik sayfasında {string} oynatıcısı görünmez', (oynatici) => {
    cy.dt('tefekkurilik-metni').should('be.visible');
    cy.dt('sesli-dinle').should('not.exist');
    cy.contains(oynatici).should('not.exist');
});

Then('ziyaretçi Tefekkürîlik sayfasında {string} metnini görür', (metin) => {
    cy.visit('/tefekkurilik');
    cy.contains(metin).should('be.visible');
});

Then('masaüstü üst menüsü 1080 ile 1440 piksel genişliklerinde taşmadan tek satıra sığar', () => {
    const genislikler = [1080, 1140, 1200, 1240, 1241, 1280, 1366, 1440];

    cy.wrap(genislikler).each((genislik) => {
        cy.viewport(genislik, 800);
        cy.document().then((doc) => doc.fonts?.ready);
        cy.dt('site-baslik-ici').then(($ic) => {
            cy.dt('brand-link').then(($marka) => {
                cy.dt('site-menu').then(($menu) => {
                    cy.dt('nav-header-link').then(($baglantilar) => {
                        cy.dt('site-ust-eylemler').then(($eylemler) => {
                            const ic = $ic[0];
                            const marka = $marka[0];
                            const menu = $menu[0];
                            const eylemler = $eylemler[0];
                            const icRect = ic.getBoundingClientRect();
                            const markaRect = marka.getBoundingClientRect();
                            const menuRect = menu.getBoundingClientRect();
                            const eylemRect = eylemler.getBoundingClientRect();
                            const linkRects = [...$baglantilar].map((el) => ({
                                text: el.textContent.trim(),
                                rect: el.getBoundingClientRect(),
                                rects: el.getClientRects().length,
                            }));
                            const ilkY = linkRects[0]?.rect.top ?? 0;
                            const satirSayan = linkRects.filter((l) => Math.abs(l.rect.top - ilkY) > 2 || l.rects > 1);
                            const docOverflow =
                                ic.ownerDocument.documentElement.scrollWidth -
                                ic.ownerDocument.documentElement.clientWidth;
                            const icOverflow = ic.scrollWidth - ic.clientWidth;
                            const boslukSol = menuRect.left - markaRect.right;
                            const boslukSag = eylemRect.left - menuRect.right;
                            const sagTasma = eylemRect.right - icRect.right;

                            cy.task(
                                'log',
                                `[menu-olcum ${genislik}px] ic=${Math.round(icRect.width)}px ` +
                                    `brand=${Math.round(markaRect.width)}px nav=${Math.round(menuRect.width)}px (${linkRects.length} oge) ` +
                                    `actions=${Math.round(eylemRect.width)}px gapL=${Math.round(boslukSol)}px gapR=${Math.round(boslukSag)}px ` +
                                    `icOverflow=${icOverflow}px docOverflow=${docOverflow}px sagTasma=${Math.round(sagTasma)}px wrap=${satirSayan.length}`,
                                { log: false },
                            ).then(() => {
                                expect(docOverflow, `${genislik}px sayfa yatay taşma`).to.be.at.most(0);
                                expect(icOverflow, `${genislik}px üst çubuk içi taşma`).to.be.at.most(0);
                                expect(boslukSol, `${genislik}px logo-menü çakışması`).to.be.at.least(0);
                                expect(boslukSag, `${genislik}px menü-eylemler çakışması`).to.be.at.least(0);
                                expect(sagTasma, `${genislik}px sağ kenar taşması`).to.be.at.most(1);
                                expect(satirSayan, `${genislik}px satır kıran menü öğesi`).to.have.length(0);
                            });
                        });
                    });
                });
            });
        });
    });
});
