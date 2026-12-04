// Site üyeliği, hesap yönetimi ve panel üye listesi senaryoları (tests/senaryolar/uyelik/*.feature, #64).
import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';

Given('üyelik kayıt altyapısı hazırdır', () => {
    cy.tohumla('uyelik', {});
});

Given('doğrulanmış bir site üyesi var', () => {
    cy.tohumla('uyelik', {
        uye: {
            ad: 'Ayşe Yılmaz',
            eposta: 'ayse@ornek.test',
            dogrulanmis: true,
            mfa: false,
        },
    }).then((veri) => {
        cy.wrap(veri).as('uyelikVerisi');
    });
});

Given('iki adımlı doğrulaması etkin bir site üyesi var', () => {
    cy.tohumla('uyelik', {
        uye: {
            ad: 'Mehmet Demir',
            eposta: 'mehmet@ornek.test',
            dogrulanmis: true,
            mfa: true,
        },
    }).then((veri) => {
        cy.wrap(veri).as('uyelikVerisi');
    });
});

Given('panel yöneticisi ve {string} adlı bir site üyesi var', (ad) => {
    cy.tohumla('uyelik', {
        admin: true,
        uye: {
            ad,
            eposta: 'zeynep.sahin@ornek.test',
            dogrulanmis: true,
            mfa: false,
        },
    }).then((veri) => {
        cy.wrap(veri).as('uyelikVerisi');
    });
});

When('ziyaretçi yeni üyelik formunu doldurup gönderirse', () => {
    cy.visit('/kayit');
    cy.dt('uyelik-kayit-ad').clear().type('Ali Veli', { delay: 0 });
    cy.dt('uyelik-kayit-eposta').clear().type('ali.veli@ornek.test', { delay: 0 });
    cy.dt('uyelik-kayit-parola').clear().type('Guvenli-Kayit-Parola-2026!', { delay: 0, log: false });
    cy.dt('uyelik-kayit-parola-onay').clear().type('Guvenli-Kayit-Parola-2026!', { delay: 0, log: false });
    cy.dt('uyelik-kayit-sehir').clear().type('Konya', { delay: 0 });
    cy.dt('uyelik-kayit-onay').check();
    cy.dt('uyelik-kayit-gonder').click();
});

Then('üye yönetim paneline erişemez', () => {
    cy.visit('/panel');
    cy.location('pathname').should('eq', '/panel/login');
});

When('üye giriş formundan oturum açarsa', () => {
    cy.get('@uyelikVerisi').then(({ uye }) => {
        cy.visit('/giris');
        cy.dt('uyelik-giris-eposta').clear().type(uye.eposta, { delay: 0 });
        cy.dt('uyelik-giris-parola').clear().type(uye.parola, { delay: 0, log: false });
        cy.dt('uyelik-giris-gonder').click();
    });
});

When('üye giriş formundan parolasını gönderirse', () => {
    cy.get('@uyelikVerisi').then(({ uye }) => {
        cy.visit('/giris');
        cy.dt('uyelik-giris-eposta').clear().type(uye.eposta, { delay: 0 });
        cy.dt('uyelik-giris-parola').clear().type(uye.parola, { delay: 0, log: false });
        cy.dt('uyelik-giris-gonder').click();
    });
});

Then('iki adımlı doğrulama ekranına yönlenir', () => {
    cy.location('pathname').should('eq', '/giris/dogrulama');
    cy.dt('uyelik-mfa-formu').should('be.visible');
});

When('üye tek kullanımlık kurtarma kodunu girerse', () => {
    cy.get('@uyelikVerisi').then(({ uye }) => {
        cy.dt('uyelik-mfa-kod').clear().type(uye.kurtarma_kodu, { delay: 0 });
        cy.dt('uyelik-mfa-gonder').click();
    });
});

Then('hesabım sayfasında kendi adını görür', () => {
    cy.location('pathname').should('eq', '/etkinlikler/tevhidhane');
    cy.dt('tevhidhane-hesabim').click();
    cy.location('pathname').should('eq', '/hesabim');
    cy.get('@uyelikVerisi').then(({ uye }) => {
        cy.dt('uyelik-hesap-ozet').should('contain', uye.ad);
    });
});

When('üye profil bilgisini {string} olarak güncellerse', (yeniAd) => {
    cy.dt('uyelik-profil-ad').clear().type(yeniAd, { delay: 0 });
    cy.dt('uyelik-profil-kaydet').click();
});

When('üye hesabım sayfasından hesabını kalıcı olarak silerse', () => {
    cy.get('@uyelikVerisi').then(({ uye }) => {
        cy.dt('uyelik-sil-parola').clear().type(uye.parola, { delay: 0, log: false });
        cy.dt('uyelik-hesap-sil-gonder').click();
    });
});

When('ziyaretçi {string} temasında {string} üyelik sayfasını açarsa', (tema, sayfa) => {
    const mod = tema === 'koyu' ? 'dark' : 'light';
    const yol = sayfa === 'kayit' ? '/kayit' : '/giris';
    cy.visit(`${yol}?tema=${mod}`);
});

When('yönetici panele girip kullanıcılar listesini açarsa', () => {
    cy.get('@uyelikVerisi').then((veri) => {
        cy.visit('/panel/login');
        cy.dt('giris-eposta').clear().type(veri.admin_eposta, { delay: 0 });
        cy.dt('giris-parola').clear().type(veri.admin_parola, { delay: 0, log: false });
        cy.dt('giris-gonder').click();
        cy.location('pathname').should('eq', '/panel');
        cy.visit('/panel/users');
    });
});

Then('kullanıcılar listesinde {string} adlı site üyesini görür', (ad) => {
    cy.contains('Site Üyeleri').should('be.visible');
    cy.contains(ad).should('be.visible');
});

When('yönetici etkinlik üyeleri listesini açarsa', () => {
    cy.visit('/panel/uyeler');
});

Then('üyeler ekranında {string} kaydını görür', (ad) => {
    cy.contains(ad).should('be.visible');
});
