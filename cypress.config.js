// Senaryo testleri (TG §9, TG-TST-03..07): Cypress + Türkçe Gherkin (@badeball/cypress-cucumber-preprocessor).
// Doğrudan değil, `make senaryo` / bin/senaryo ile çalıştırılır: uygulama ayrı bir test konteynerinde
// (APP_ENV=testing, kendi veritabanı) kalkar, Cypress `cypress/included` imajında ona konteyner adıyla bağlanır.
// Ayrıntı: tests/senaryolar/README.md.
import { rmSync } from 'node:fs';
import { defineConfig } from 'cypress';
import createBundler from '@bahmutov/cypress-esbuild-preprocessor';
import { addCucumberPreprocessorPlugin } from '@badeball/cypress-cucumber-preprocessor';
import { createEsbuildPlugin } from '@badeball/cypress-cucumber-preprocessor/esbuild';

// TG-TST-07: ziyaretçi senaryoları mobil ve masaüstü görünümde koşar. Görünüm koşum başına seçilir.
const GORUNUMLER = {
    masaustu: { viewportWidth: 1280, viewportHeight: 800 },
    mobil: { viewportWidth: 390, viewportHeight: 844 },
};

const gorunum = process.env.GORUNUM ?? 'masaustu';

if (!(gorunum in GORUNUMLER)) {
    throw new Error(`Bilinmeyen görünüm: ${gorunum} (masaustu veya mobil)`);
}

const sonuclar = `tests/senaryolar/sonuclar/${gorunum}`;

export default defineConfig({
    // Cypress 16'da Electron kullanımdan kaldırıldı (#107); cypress/included hem amd64 hem arm64'te Chrome içerir.
    defaultBrowser: 'chrome',
    e2e: {
        specPattern: 'tests/senaryolar/**/*.feature',
        supportFile: 'tests/senaryolar/destek/e2e.js',
        fixturesFolder: false,
        screenshotsFolder: `${sonuclar}/ekran-goruntuleri`,
        videosFolder: `${sonuclar}/videolar`,
        downloadsFolder: `${sonuclar}/indirilenler`,
        screenshotOnRunFailure: true,
        video: true,
        ...GORUNUMLER[gorunum],
        // TG-TST-09: kararsız test yeniden denemeyle gizlenmez.
        retries: 0,
        defaultCommandTimeout: 8000,
        expose: { gorunum },
        async setupNodeEvents(on, config) {
            await addCucumberPreprocessorPlugin(on, config);

            on('file:preprocessor', createBundler({ plugins: [createEsbuildPlugin(config)] }));

            // Docker varsayılan 64 MB /dev/shm sınırında Chrome işleyici çökmesini önler (#107).
            on('before:browser:launch', (browser, launchOptions) => {
                if (browser.family === 'chromium' && !launchOptions.args.includes('--disable-dev-shm-usage')) {
                    launchOptions.args.push('--disable-dev-shm-usage');
                }

                return launchOptions;
            });

            // Headless Chrome "HeadlessChrome" kullanıcı aracısı gönderir; BotDetector bunu otomasyon sayarak
            // okunma/dinleme/beğeni sayaçlarının dışında tutar. Canlı duman testinde (DUMAN=1) bu istenir;
            // yerel/CI senaryo testlerinde ise gerçek ziyaretçi davranışı sınanır (#107).
            if (!config.expose?.DUMAN && !config.userAgent) {
                config.userAgent =
                    'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36';
            }

            // Erişilebilirlik ihlallerinin ayrıntısı terminale yazılır (komutlar.js erisilebilirlikDenetle).
            on('task', {
                log(mesaj) {
                    console.log(mesaj);
                    return null;
                },
            });

            // Video yalnızca başarısız senaryolarda saklanır.
            on('after:spec', (spec, results) => {
                const basarisiz = results?.tests?.some((test) =>
                    test.attempts.some((attempt) => attempt.state === 'failed'),
                );

                if (results?.video && !basarisiz) {
                    rmSync(results.video, { force: true });
                }
            });

            return config;
        },
    },
});
