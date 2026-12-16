// Sözler sayfası ve panelde sözler (tests/senaryolar/sozler/*.feature). Veri adımları:
// gunluk-hikmet/adimlar/hikmet-verisi.js ("sözler havuzunda … sözü de var", "… editör panele giriş yapmış").
import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';
import { veriyiKur } from '../../gunluk-hikmet/adimlar/hikmet-verisi.js';

function sozlerSayfasi(secenekler = {}) {
    veriyiKur();
    cy.visit('/sozler', secenekler);
    cy.dt('soz-arama').should('be.visible');
}

When('ziyaretçi sözler sayfasını açarsa', () => {
    sozlerSayfasi();
});

When('ziyaretçi sözler sayfasında {string} kelimesini ararsa', (sorgu) => {
    sozlerSayfasi();
    // İlk yüklemedeki gecikmeli yazı tipi (latin-ext .woff2) istekleri bittikten sonra ağ dinlenir (TG-TST-09, K-ED-02).
    cy.document().its('fonts.ready');
    // Sayfa yüklendikten sonraki her istek sayılır; yazarken hiç istek gitmemeli (TG-APP-22).
    cy.intercept('**', cy.spy().as('istek'));
    cy.dt('soz-arama').type(sorgu);
});

Then('yalnızca {string} sözünü görür', (metin) => {
    cy.dt('soz-karti').filter(':visible').should('have.length', 1).and('contain', metin);
});

Then('arama sırasında sunucuya istek gönderilmez', () => {
    cy.get('@istek').should('not.have.been.called');
});

When('ziyaretçi sözler sayfasında rastgele söz isterse', () => {
    sozlerSayfasi();
    cy.dt('rastgele-soz').click();
});

Then('sözlerden biri vurgulanır', () => {
    cy.dt('soz-karti').should(($kartlar) => {
        const vurgulu = [...$kartlar].filter((kart) => kart.classList.contains('is-highlighted'));
        expect(vurgulu).to.have.length(1);
    });
});

When('ziyaretçi sözler sayfasında {string} sözünü kopyalarsa', (metin) => {
    sozlerSayfasi({
        onBeforeLoad(win) {
            Object.defineProperty(win.navigator, 'clipboard', {
                configurable: true,
                value: { writeText: cy.stub().as('pano').resolves() },
            });
        },
    });
    cy.contains('[data-test="soz-karti"]', metin).find('[data-test="soz-kopyala"]').click();
});

Then('panoya {string} yazılır', (metin) => {
    cy.get('@pano').should('have.been.calledWith', metin);
});

When('ziyaretçi sözler sayfasında {string} sözünü beğenirse', (metin) => {
    cy.intercept('POST', '/i/begen/soz/*').as('begeniIstegi');
    sozlerSayfasi();
    cy.wrap(metin).as('begenilenSoz');
    cy.contains('[data-test="soz-karti"]', metin).find('[data-test="soz-begen"]').click();
    cy.wait('@begeniIstegi').its('response.statusCode').should('eq', 204);
});

Then('söz beğenilmiş görünür ve sayfa yenilenince de korunur', () => {
    cy.get('@begenilenSoz').then((metin) => {
        cy.contains('[data-test="soz-karti"]', metin)
            .find('[data-test="soz-begen"]')
            .should('have.class', 'is-liked')
            .and('have.attr', 'aria-pressed', 'true');
        cy.reload();
        cy.contains('[data-test="soz-karti"]', metin)
            .find('[data-test="soz-begen"]')
            .should('have.class', 'is-liked')
            .and('have.attr', 'aria-pressed', 'true');
    });
});

When('ziyaretçi aynı sözün beğenisini kaldırırsa', () => {
    cy.get('@begenilenSoz').then((metin) => {
        cy.contains('[data-test="soz-karti"]', metin).find('[data-test="soz-begen"]').click();
    });
});

Then('söz beğenilmemiş görünür ve sayfa yenilenince de korunur', () => {
    cy.get('@begenilenSoz').then((metin) => {
        cy.contains('[data-test="soz-karti"]', metin)
            .find('[data-test="soz-begen"]')
            .should('not.have.class', 'is-liked')
            .and('have.attr', 'aria-pressed', 'false');
        cy.reload();
        cy.contains('[data-test="soz-karti"]', metin)
            .find('[data-test="soz-begen"]')
            .should('not.have.class', 'is-liked')
            .and('have.attr', 'aria-pressed', 'false');
    });
});

function hizliEkle(metin) {
    veriyiKur();
    cy.visit('/panel/sozler');
    cy.dt('soz-hizli-ekle').filter(':visible').first().click();
    cy.dt('soz-metin').should('be.visible').type(metin, { delay: 0 });
}

When('editör hızlı eklemede {string} sözünü yazarsa', (metin) => {
    hizliEkle(metin);
});

When('editör hızlı eklemede {string} sözünü yazıp eklerse', (metin) => {
    hizliEkle(metin);
    cy.dt('soz-hizli-ekle-onay').click();
    cy.contains('Söz eklendi').should('exist');
});

Then('onay vermeden kaydetmek istediğinde {string} uyarısını görür', (uyari) => {
    cy.dt('soz-hizli-ekle-onay').click();
    cy.contains(uyari).should('be.visible');
});

Then('ziyaretçi sözler sayfasında {string} sözünü görür', (metin) => {
    sozlerSayfasi();
    cy.contains('[data-test="soz-metni"]', metin).should('be.visible');
});

When('editör {string} sözünü günün sözü olarak atarsa', (metin) => {
    veriyiKur().then((veri) => {
        cy.visit(`/panel/sozler/${veri.sozler[metin]}/edit`);
    });
    cy.dt('gunun-sozu-ata').filter(':visible').first().click();
    cy.dt('takvim-ata-onay').click();
    // Bildirim giriş animasyonundayken görünmez sayılabilir; varlığı yeterli.
    cy.contains('günün sözü olarak atandı').should('exist');
});

Then('ziyaretçi ana sayfada günün sözü olarak {string} sözünü görür', (metin) => {
    cy.visit('/');
    cy.dt('gunun-sozu-metin').should('have.text', metin);
});

When('editör toplu içe aktarmaya {string} yapıştırıp seçilenleri eklerse', (metin) => {
    veriyiKur();
    // Penceredeki CSV alanı (FilePond) açılırken sunucudan yüklü dosyaları ister; yanıtı gelmeden "İleri"ye basılırsa
    // gelen yanıt sihirbazı ilk adıma döndürür. Bu istek beklenir.
    cy.intercept('POST', '**/livewire*/update', (istek) => {
        if (JSON.stringify(istek.body).includes('getUploadedFiles')) {
            istek.alias = 'dosyaAlani';
        }
    });
    cy.visit('/panel/sozler');
    cy.dt('soz-toplu-aktar').filter(':visible').first().click();
    cy.wait('@dosyaAlani');
    cy.dt('toplu-sozler').should('be.visible').type(metin.replaceAll('\\n', '{enter}'), { delay: 0 });
    cy.dt('toplu-aktar-ileri').filter(':visible').click();
    cy.get('[data-test="toplu-onizleme"]', { timeout: 20000 }).should('be.visible').and('contain', 'Aynısı var');
    cy.dt('toplu-aktar-onay').filter(':visible').click();
    cy.contains('1 söz eklendi').should('exist');
});

Then('sözler sayfasında {string} sözü yalnızca bir kez bulunur', (metin) => {
    sozlerSayfasi();
    cy.dt('soz-metni').should(($metinler) => {
        expect([...$metinler].filter((oge) => oge.textContent.trim() === metin)).to.have.length(1);
    });
});

Then('sözler yeniden eskiye sıralı görünür', () => {
    cy.dt('soz-metni').then(($metinler) => {
        const sirali = [...$metinler].map((oge) => oge.textContent.trim());
        expect(sirali).to.deep.equal([
            'Özlem vuslatın anahtarıdır.',
            'Sabır, Allah’ın nizamı içinde yaşamaktır.',
            'İrfân, gönlün Hakk’a açılan penceresidir.',
        ]);
    });
});

When('ziyaretçi söz sıralamasını {string} olarak değiştirirse', (secenek) => {
    cy.document().its('fonts.ready');
    cy.intercept('**', cy.spy().as('siraIstegi'));
    cy.dt('soz-siralama').select(secenek);
});

Then('sözler sunucuya istek gitmeden eskiden yeniye sıralanır', () => {
    cy.get('@siraIstegi').should('not.have.been.called');
    cy.dt('soz-metni').then(($metinler) => {
        const sirali = [...$metinler].map((oge) => oge.textContent.trim());
        expect(sirali).to.deep.equal([
            'İrfân, gönlün Hakk’a açılan penceresidir.',
            'Sabır, Allah’ın nizamı içinde yaşamaktır.',
            'Özlem vuslatın anahtarıdır.',
        ]);
    });
});

Then('sayfa yenilenince de sıralama tercihi korunur', () => {
    cy.reload();
    cy.dt('soz-siralama').should('have.value', 'eski');
    cy.dt('soz-metni').then(($metinler) => {
        const sirali = [...$metinler].map((oge) => oge.textContent.trim());
        expect(sirali).to.deep.equal([
            'İrfân, gönlün Hakk’a açılan penceresidir.',
            'Sabır, Allah’ın nizamı içinde yaşamaktır.',
            'Özlem vuslatın anahtarıdır.',
        ]);
    });
});

Given('tarayıcıda eski veya geçersiz bir söz sıralama tercihi kayıtlı', () => {
    veriyiKur();
    cy.visit('/sozler', {
        onBeforeLoad(win) {
            win.localStorage.setItem('td-sira-sozler:yeni', 'varsayilan');
        },
    });
});

When('arama kutusuna {string} yazıp ardından rastgele söz isterse', (sorgu) => {
    cy.dt('soz-arama').type(sorgu);
    cy.dt('soz-karti').filter(':visible').should('have.length', 1);
    cy.dt('rastgele-soz').click();
});

Then('tüm sözler eskiden yeniye sırada kalır ve bir söz vurgulanır', () => {
    cy.dt('soz-karti').filter(':visible').should('have.length', 3);
    cy.dt('soz-metni').then(($metinler) => {
        const sirali = [...$metinler].map((oge) => oge.textContent.trim());
        expect(sirali).to.deep.equal([
            'İrfân, gönlün Hakk’a açılan penceresidir.',
            'Sabır, Allah’ın nizamı içinde yaşamaktır.',
            'Özlem vuslatın anahtarıdır.',
        ]);
    });
    cy.dt('soz-karti').should(($kartlar) => {
        const vurgulu = [...$kartlar].filter((kart) => kart.classList.contains('is-highlighted'));
        expect(vurgulu).to.have.length(1);
    });
});
