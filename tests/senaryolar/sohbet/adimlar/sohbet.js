// Sohbet serileri ve podcastler (tests/senaryolar/sohbet/*.feature). Gerçek YouTube'a istek gitmez: YouTube alan
// adlarına giden her istek sahte bir sayfayla yanıtlanır ve sayılır (TG-TST-06).
import { Before, Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';

const LISTE = 'PLXLDvSYk5cfEhlRs2oj435HOGwEcL_6Ht';
const GOMME_ADRESI = `https://www.youtube-nocookie.com/embed/videoseries?list=${LISTE}&autoplay=1&rel=0`;
const YOUTUBE_ALANLARI = /(^|\.)(youtube\.com|youtube-nocookie\.com|youtu\.be|ytimg\.com|googlevideo\.com|ggpht\.com)$/;

const SERILER = {
    'oynatma listesi olan': { baslik: 'Mesnevî-i Şerîf Sohbetleri', slug: 'mesnevi', liste: LISTE },
    'oynatma listesi olmayan': {
        baslik: 'Hikmet Halkası',
        slug: 'hikmet-halkasi',
        kanal: 'https://www.youtube.com/@aykuttosunofficial',
    },
    'Spotify bağlantısı olan': {
        baslik: 'İrfan Sohbetleri',
        slug: 'irfan',
        spotify: 'https://open.spotify.com/show/47IPNKCewj6ttKTNT5WujF',
    },
    'podcast bağlantısı olmayan': { baslik: 'Nutukların İrfân Dili', slug: 'nutuklar', liste: 'PLdf2b279aOWQ' },
    'Spotify ve Apple Podcasts bağlantısı olan': {
        baslik: 'Kelâm-ı Kadîm Dersi',
        slug: 'kelam-i-kadim',
        spotify: 'https://open.spotify.com/show/7LnXyi86vTOfH1RBl2ao07',
        apple: 'https://podcasts.apple.com/us/podcast/kel%C3%A2m-%C4%B1-kad%C3%AEm-dersi-aykut-tosun/id6821729221',
    },
};
const TASLAK = { baslik: 'Taslak Sohbetler', slug: 'taslak-sohbetler', durum: 'taslak' };

// Her "Diyelim ki" adımı veritabanını sıfırlayıp o ana kadarki tüm serileri yeniden kurar (tohum tek çağrıdır).
let seriler = [];
let editorVar = false;

Before(() => {
    seriler = [];
    editorVar = false;
});

function tohumla() {
    return cy.tohumla('sohbet-serileri', { seriler, editor: editorVar }).then((veri) => {
        cy.wrap(veri).as('sohbetVerisi');
    });
}

function seriEkle(seri) {
    seriler.push(seri);
    cy.wrap(seri).as('seri');
    tohumla();
}

function youtubeuIzle() {
    const istekler = [];

    cy.intercept({ hostname: YOUTUBE_ALANLARI }, (istek) => {
        istekler.push(istek.url);
        istek.reply({
            statusCode: 200,
            headers: { 'content-type': 'text/html; charset=utf-8' },
            body: '<!doctype html><title>Sahte YouTube oynatıcısı</title><p>Senaryo testi</p>',
        });
    }).as('youtube');
    cy.wrap(istekler).as('youtubeIstekleri');
}

Given(
    /^(oynatma listesi olan|oynatma listesi olmayan|Spotify bağlantısı olan|podcast bağlantısı olmayan|Spotify ve Apple Podcasts bağlantısı olan) yayında bir sohbet serisi var$/,
    (tur) => {
        seriEkle(SERILER[tur]);
    },
);

Given('taslak durumunda bir sohbet serisi var', () => {
    seriler.push(TASLAK);
    tohumla();
});

Given('editör yönetim paneline giriş yapmıştır', () => {
    editorVar = true;
    tohumla();
    cy.get('@sohbetVerisi').then((veri) => {
        cy.visit('/panel/login');
        cy.dt('giris-eposta').clear().type(veri.email);
        cy.dt('giris-parola').clear().type(veri.password, { log: false });
        cy.dt('giris-gonder').click();
        cy.location('pathname').should('eq', '/panel');
    });
});

When('ziyaretçi serinin sayfasını açarsa', () => {
    youtubeuIzle();
    cy.get('@seri').then((seri) => cy.visit(`/sohbet/${seri.slug}`));
});

When('ziyaretçi sohbetler sayfasını açarsa', () => {
    cy.visit('/sohbetler');
});

When('ziyaretçi podcastler sayfasını açarsa', () => {
    cy.visit('/podcastler');
});

When('ziyaretçi oynatıcıya dokunursa', () => {
    cy.dt('sohbet-oynatici-baslat').click();
});

When('editör serinin podcast bağlantılarını silip kaydederse', () => {
    cy.get('@seri').then((seri) => {
        cy.get('@sohbetVerisi').then((veri) => {
            cy.visit(`/panel/sohbet-serileri/${veri.seriler[seri.slug]}/edit`);
        });
    });
    cy.dt('sohbet-alan-spotify').should('be.visible').clear();
    cy.dt('sohbet-alan-apple-podcasts').clear();
    cy.dt('sohbet-kaydet').click();
    cy.contains('Kaydedildi').should('be.visible');
});

Then('oynatma listesinin yer tutucusunu görür', () => {
    cy.get('@seri').then((seri) => {
        cy.dt('sohbet-oynatici').should('be.visible').and('have.attr', 'data-pl', seri.liste);
        cy.dt('sohbet-oynatici-baslat').should('be.visible').and('contain', seri.baslik);
    });
});

Then("sayfa YouTube'a henüz hiçbir istek göndermemiştir", () => {
    cy.get('@youtubeIstekleri').should('have.length', 0);
    cy.window().then((win) => {
        const kaynaklar = win.performance.getEntriesByType('resource').map((kayit) => kayit.name);

        expect(kaynaklar.filter((adres) => YOUTUBE_ALANLARI.test(new URL(adres).hostname))).to.deep.equal([]);
    });
});

Then('oynatma listesi gizlilik kipindeki YouTube oynatıcısında açılır', () => {
    cy.wait('@youtube').its('request.url').should('eq', GOMME_ADRESI);
    cy.dt('sohbet-oynatici').should(($kutu) => {
        const cerceve = $kutu[0].firstElementChild;

        expect(cerceve.tagName).to.eq('IFRAME');
        expect(cerceve.getAttribute('src')).to.eq(GOMME_ADRESI);
        expect(cerceve.getAttribute('title')).to.eq('YouTube oynatma listesi');
    });
    cy.get('@youtubeIstekleri').then((istekler) => {
        istekler.forEach((adres) => expect(new URL(adres).hostname).to.eq('www.youtube-nocookie.com'));
    });
});

Then('YouTube kanalına yönlendiren bilgi kartını görür', () => {
    cy.dt('sohbet-bilgi-karti').should('be.visible').and('contain', 'YouTube kanalında');
    cy.dt('sohbet-youtube-kanali')
        .should('be.visible')
        .and('have.attr', 'href', SERILER['oynatma listesi olmayan'].kanal)
        .and('have.attr', 'target', '_blank');
});

Then('sayfada gömülü oynatıcı yoktur', () => {
    cy.dt('sohbet-oynatici').should('not.exist');
    cy.get('@youtubeIstekleri').should('have.length', 0);
});

Then('yayındaki seriyi listede görür', () => {
    cy.dt('sohbet-listesi').should('be.visible').and('contain', SERILER['oynatma listesi olan'].baslik);
    cy.dt('sohbet-karti-dugme').should('be.visible').and('have.class', 'btn-gold');
});

Then('taslaktaki seriyi listede görmez', () => {
    cy.dt('sohbet-listesi').should('not.contain', TASLAK.baslik);
});

Then('taslaktaki serinin sayfası bulunamaz', () => {
    cy.visit(`/sohbet/${TASLAK.slug}`, { failOnStatusCode: false });
    cy.contains('Sayfa bulunamadı').should('be.visible');
    cy.contains(TASLAK.baslik).should('not.exist');
});

Then('Spotify bağlantılı seriyi dinleme bağlantısıyla görür', () => {
    const seri = SERILER['Spotify bağlantısı olan'];

    cy.dt('podcast-karti').should('have.length', 1).and('contain', seri.baslik);
    cy.dt('podcast-spotify').should('be.visible').and('have.attr', 'href', seri.spotify);
    cy.dt('podcast-apple-podcasts').should('not.exist');
});

Then('podcast bağlantısı olmayan seriyi görmez', () => {
    cy.dt('podcast-listesi').should('not.contain', SERILER['podcast bağlantısı olmayan'].baslik);
});

Then('ziyaretçi seriyi Podcastler sayfasında artık görmez', () => {
    cy.clearCookies();
    cy.visit('/podcastler');
    cy.dt('podcast-yok').should('be.visible');
    cy.get('@seri').then((seri) => cy.contains(seri.baslik).should('not.exist'));
});
