// Şiirler (tests/senaryolar/siir/*.feature): ziyaretçi okuma sayfası ve panel şiir editörü.
import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';

// Panelde girilen şiir: ikinci ve üçüncü kıta arasında iki boş satır, bir mısranın sonunda boşluklar var.
// Ziyaretçi aynı üç kıtayı ve yedi mısrayı görmelidir (TG-APP-10).
const PANEL_SIIRI = {
    baslik: 'Hâl Dili',
    adres: '/siir/hal-dili',
    metin:
        'Hâl gelince dil susar, söz kesilir nâ-tüvân,\n' +
        'Bir nazar kâfi gelir, bin kelâma bî-güman.\n' +
        '\n' +
        'Aşk ile yanan gönül, sırrını söylemez,\n' +
        'Dertli olan her kişi, derdini dillendirmez.\n' +
        "Sabreden kul bir gün olur, Hakk'a yâr olur.   \n" +
        '\n' +
        '\n' +
        'Ey gönül, sus da dinle,\n' +
        'Hâl dili bin söze bedel.',
    kitalar: [
        ['Hâl gelince dil susar, söz kesilir nâ-tüvân,', 'Bir nazar kâfi gelir, bin kelâma bî-güman.'],
        [
            'Aşk ile yanan gönül, sırrını söylemez,',
            'Dertli olan her kişi, derdini dillendirmez.',
            "Sabreden kul bir gün olur, Hakk'a yâr olur.",
        ],
        ['Ey gönül, sus da dinle,', 'Hâl dili bin söze bedel.'],
    ],
};

const IMZA = ['Aykut TOSUN', '01.11.2026'];

/** Giriş adımı formu gönderir; panel adresine gitmeden önce oturumun açıldığı (özet ekranı) beklenir. */
function panelAc(yol) {
    cy.location('pathname', { timeout: 20000 }).should('eq', '/panel');
    cy.visit(yol);
}

/** Şiir sayfasındaki kıtalar (her biri mısra listesi), sırasıyla. */
function gorunenKitalar() {
    return cy.dt('siir-metni').then(($kap) => Array.from($kap[0].children, (kita) => kita.textContent.split('\n')));
}

function siirTohumla(parametreler) {
    return cy.tohumla('siir', parametreler).then((siir) => {
        cy.wrap(siir).as('siir');
    });
}

Given('üç kıtalık yayında bir şiir var', () => {
    siirTohumla({});
});

Given('ses kaydı yüklenmiş yayında bir şiir var', () => {
    siirTohumla({ audio: true });
});

Given('ses kaydı olmayan yayında bir şiir var', () => {
    siirTohumla({ audio: false });
});

Given('taslak olarak kaydedilmiş bir şiir var', () => {
    siirTohumla({ status: 'draft', title: 'Henüz Yayımlanmamış Şiir' });
});

Given('yayında bir şiir, bir nutuk ve bir hikmet var', () => {
    cy.tohumla('siir', { title: 'Aşk Yolu', other: false, divan: true });
});

When('ziyaretçi şiirler sayfasından Nutuklar ve Hikmetler Divânı sekmesine geçerse', () => {
    cy.visit('/siirler');
    cy.dt('siir-listesi').should('contain.text', 'Aşk Yolu').and('not.contain.text', 'İrfân Nutku');
    cy.dt('siir-sekme-divan').click();
    cy.location('pathname').should('eq', '/siirler/divan');
});

Then('hem Nutuklar hem Hikmetler alt başlıklarını görür', () => {
    cy.dt('divan-nutuklar').should('be.visible').and('contain.text', 'Nutuklar').and('contain.text', 'İrfân Nutku');
    cy.dt('divan-hikmetler').should('be.visible').and('contain.text', 'Hikmetler').and('contain.text', 'Gönül Hikmeti');
    cy.contains('Aşk Yolu').should('not.exist');
});

Then('Nutuklar ile Hikmetler alt sekmeleri kendi eserlerini listeler', () => {
    cy.dt('siir-alt-sekme-nutuklar').click();
    cy.location('pathname').should('eq', '/siirler/nutuklar');
    cy.dt('siir-listesi').should('contain.text', 'İrfân Nutku').and('not.contain.text', 'Gönül Hikmeti');

    cy.dt('siir-alt-sekme-hikmetler').click();
    cy.location('pathname').should('eq', '/siirler/hikmetler');
    cy.dt('siir-listesi').should('contain.text', 'Gönül Hikmeti').and('not.contain.text', 'İrfân Nutku');
});

When('ziyaretçi şiirler listesinden bu şiiri açarsa', () => {
    cy.get('@siir').then((siir) => {
        cy.visit('/siirler');
        cy.dt('siir-listesi').contains(siir.title).click();
        cy.location('pathname').should('eq', siir.path);
    });
});

When('ziyaretçi bu şiirin sayfasını açarsa', () => {
    cy.get('@siir').then((siir) => {
        cy.visit(siir.path);
    });
});

When('ziyaretçi şiirler listesini açarsa', () => {
    cy.visit('/siirler');
});

Then('şiirin her kıtasını ve mısrasını yazıldığı gibi görür', () => {
    cy.get('@siir').then((siir) => {
        cy.dt('siir-metni').should('be.visible');
        gorunenKitalar().should('deep.equal', [...siir.stanzas, IMZA]);
    });
});

Then('şiirin altında yazar imzasını görür', () => {
    gorunenKitalar().then((kitalar) => {
        expect(kitalar[kitalar.length - 1]).to.deep.equal(IMZA);
    });
});

Then('şiir sayfasında Sesli Dinle oynatıcısını görür', () => {
    cy.dt('sesli-dinle').should('be.visible').and('contain.text', 'Sesli Dinle');
    cy.dt('sesli-dinle-oynat').should('be.visible');
    cy.dt('sesli-dinle-geri').should('be.visible');
    cy.dt('sesli-dinle-ileri').should('be.visible');
});

Then('şiirler listesinde bu şiirin satırında Sesli Dinle simgesi görünür', () => {
    cy.get('@siir').then((siir) => {
        cy.visit('/siirler');
        cy.dt('siir-listesi')
            .contains(siir.title)
            .closest('[data-test="siir-satiri"]')
            .find('[data-test="sesli-dinle-simge"]')
            .should('be.visible');
        cy.dt('siir-satiri').should('have.length', 2);
        cy.dt('siir-listesi', 'sesli-dinle-simge').should('have.length', 1);
    });
});

Then('şiir sayfasında Sesli Dinle oynatıcısı görünmez', () => {
    cy.dt('siir-metni').should('be.visible');
    cy.dt('sesli-dinle').should('not.exist');
    cy.contains('Sesli Dinle').should('not.exist');
});

Then('şiirler listesinde hiçbir satırda Sesli Dinle simgesi görünmez', () => {
    cy.visit('/siirler');
    cy.dt('siir-satiri').should('have.length', 2);
    cy.dt('sesli-dinle-simge').should('not.exist');
});

Then('taslak şiiri listede görmez', () => {
    cy.get('@siir').then((siir) => {
        cy.dt('siir-listesi').should('contain.text', siir.other_title);
        cy.dt('siir-satiri').should('have.length', 1);
        cy.contains(siir.title).should('not.exist');
    });
});

Then('taslak şiirin adresi {string} sayfasını gösterir', (baslik) => {
    cy.get('@siir').then((siir) => {
        cy.request({ url: siir.path, failOnStatusCode: false }).its('status').should('eq', 404);
        cy.visit(siir.path, { failOnStatusCode: false });
        cy.contains(baslik).should('be.visible');
        cy.contains(siir.title).should('not.exist');
    });
});

When('editör kıtaları boş satırlarla ayrılmış bir şiiri yayında olarak kaydederse', () => {
    panelAc('/panel/siirler/create');
    cy.dt('siir-basligi').type(PANEL_SIIRI.baslik);
    cy.dt('siir-metni-alani').type(PANEL_SIIRI.metin, { delay: 0 });
    cy.dt('yayin-durumu').select('published');
    cy.dt('siir-kaydet').filter(':visible').first().click();
    cy.location('pathname').should('match', /^\/panel\/siirler\/\d+\/edit$/);
});

Then('panel şiirin {int} kıta ve {int} mısradan oluştuğunu gösterir', (kita, misra) => {
    cy.contains(`${kita} kıta, ${misra} mısra`).should('be.visible');
    cy.dt('siir-metni-alani')
        .invoke('val')
        .should('eq', PANEL_SIIRI.kitalar.map((satirlar) => satirlar.join('\n')).join('\n\n'));
});

Then('ziyaretçi şiiri panelde girilen mısra ve kıta düzeniyle görür', () => {
    cy.visit(PANEL_SIIRI.adres);
    cy.dt('siir-metni').should('be.visible');
    gorunenKitalar().should('deep.equal', PANEL_SIIRI.kitalar);
});

When('editör şiir metnini boş bırakıp kaydetmeye çalışırsa', () => {
    panelAc('/panel/siirler/create');
    cy.dt('siir-basligi').type('Metinsiz Şiir');
    // Yalnızca boşluk ve boş satırlar: tarayıcının "zorunlu alan" denetimini geçer, sunucu reddeder.
    cy.dt('siir-metni-alani').type('   \n\n   ', { delay: 0 });
    cy.dt('siir-kaydet').filter(':visible').first().click();
});

When('ziyaretçi şiirler listesinde sıralamayı {string} olarak değiştirirse', (secenek) => {
    cy.visit('/siirler');
    cy.dt('siir-satiri').should('have.length', 2);
    cy.dt('siir-siralama').select(secenek);
});

Then('şiirler satır numaraları korunarak eskiden yeniye sıralanır', () => {
    cy.get('@siir').then((siir) => {
        cy.dt('siir-satiri').then(($satirlar) => {
            const basliklar = [...$satirlar].map((s) => s.querySelector('b').textContent.trim());
            const numaralar = [...$satirlar].map((s) => s.querySelector('.num').textContent.trim());
            expect(basliklar).to.deep.equal([siir.other_title, siir.title]);
            expect(numaralar).to.deep.equal(['1', '2']);
        });
    });
});

Given('yayında birden çok nutuk ve hikmet var', () => {
    cy.tohumla('siir', { other: false, divan: true, divan_coklu: true });
});

When('ziyaretçi Divân sayfasında sıralamayı {string} olarak değiştirirse', (secenek) => {
    cy.visit('/siirler/divan');
    cy.dt('divan-nutuklar-listesi', 'siir-satiri').should('have.length', 2);
    cy.dt('divan-hikmetler-listesi', 'siir-satiri').should('have.length', 2);
    cy.dt('siir-siralama').select(secenek);
});

Then('hem Nutuklar hem Hikmetler satır numaraları korunarak eskiden yeniye sıralanır', () => {
    cy.dt('divan-nutuklar-listesi', 'siir-satiri').then(($satirlar) => {
        const basliklar = [...$satirlar].map((s) => s.querySelector('b').textContent.trim());
        const numaralar = [...$satirlar].map((s) => s.querySelector('.num').textContent.trim());
        expect(basliklar).to.deep.equal(['Edeb Nutku', 'İrfân Nutku']);
        expect(numaralar).to.deep.equal(['1', '2']);
    });

    cy.dt('divan-hikmetler-listesi', 'siir-satiri').then(($satirlar) => {
        const basliklar = [...$satirlar].map((s) => s.querySelector('b').textContent.trim());
        const numaralar = [...$satirlar].map((s) => s.querySelector('.num').textContent.trim());
        expect(basliklar).to.deep.equal(['Sır Hikmeti', 'Gönül Hikmeti']);
        expect(numaralar).to.deep.equal(['1', '2']);
    });
});
