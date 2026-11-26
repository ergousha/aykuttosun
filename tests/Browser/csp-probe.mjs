// Gerçek Chrome'da CSP ihlali ve konsol hatası denetimi (TG-SEC-09, docs/kararlar.md K-B1-09).
//
// Panelde giriş yapar, sayfaları açar, birkaç modal pencereyi açıp kapatır ve şunları toplar:
// securitypolicyviolation olayları, console.error/warn iletileri, yakalanmamış JS hataları, 4xx/5xx yanıtlar.
// Bir sorun bulunursa çıkış kodu 1'dir. CI'daki statik karşılığı: tests/Feature/Security/SecurityHeadersTest.php.
//
// puppeteer-core proje bağımlılığı değildir (Cypress altyapısı Dalga B4'te). Depo DIŞINDA bir dizine kurun:
//   npm i --prefix /tmp/csp-probe puppeteer-core@23.11.1
//   PUPPETEER_DIR=/tmp/csp-probe BASE_URL=http://localhost:8080 node tests/Browser/csp-probe.mjs
//
// Ortam: BASE_URL, CHROME_PATH (varsayılan macOS Google Chrome), ADMIN_EMAIL/ADMIN_PASSWORD,
// EDITOR_EMAIL/EDITOR_PASSWORD (varsayılan: README'deki sahte yerel kullanıcılar), PROBE_TIMEOUT (sayfa ve bekleme
// zaman aşımı, ms; varsayılan 90000 — yük altında Docker'da panel sayfaları 30 sn'yi aşabiliyor), PROBE_SETTLE
// (her sayfadan sonra bekleme, ms; varsayılan 300).
//
// "edit:/panel/makaleler" biçimindeki yol, listedeki ilk kaydın düzenleme sayfasıdır; "ilk:/makaleler|/makale/"
// biçimi listedeki ilk "/makale/…" bağlantısını açar (kayıt kimlikleri veritabanına göre değişir).
import { writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const require = createRequire(process.env.PUPPETEER_DIR ? `${process.env.PUPPETEER_DIR}/` : import.meta.url);
const puppeteer = require('puppeteer-core');

const base = process.env.BASE_URL ?? 'http://localhost:8080';
const timeout = Number(process.env.PROBE_TIMEOUT ?? 90000);
const settle = Number(process.env.PROBE_SETTLE ?? 300);
const chrome = process.env.CHROME_PATH ?? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';

// Dalga C içerik ekranları (K-CE-07): liste, oluşturma, ilk kaydın düzenleme sayfası; eserde bölüm sayfası.
const contentResources = [
    '/panel/ayetler',
    '/panel/hadisler',
    '/panel/gunluk-takvim',
    '/panel/sozler',
    '/panel/makaleler',
    '/panel/denemeler',
    '/panel/siirler',
    '/panel/kulliyat-serileri',
    '/panel/eserler',
    '/panel/sohbet-serileri',
    '/panel/etkinlikler',
];
const contentPanelPages = [
    '/panel/ana-sayfa-vitrini',
    ...contentResources.flatMap((path) => [path, `${path}/create`, `edit:${path}`]),
    'section:/panel/eserler',
    // Etkinlikler grubu (D1): başvurular, katılımcılar, engellenenler, onay metinleri, ayarlar.
    '/panel/basvurular',
    '/panel/basvurular/create',
    'edit:/panel/basvurular',
    '/panel/katilimcilar',
    '/panel/engellenenler',
    '/panel/engellenenler/create',
    '/panel/onay-metinleri',
    '/panel/etkinlik-ayarlari',
    // WhatsApp (D2): şablonlar ve gönderim ekranı.
    '/panel/mesaj-sablonlari',
    '/panel/whatsapp-gonderimi',
];
const contentPanelModals = [
    ['edit:/panel/makaleler', 'Sürüm geçmişi'],
    ['edit:/panel/makaleler', 'Önizle'],
    ['edit:/panel/siirler', 'Önizle'],
    ['edit:/panel/eserler', 'Önizle'],
    ['/panel/makaleler', "PDF'ten taslak"],
    ['/panel/eserler', "PDF'ten bölümlü taslak"],
    ['/panel/sozler', 'Toplu içe aktar'],
    ['/panel/sozler', 'Hızlı ekle'],
    ['/panel/gunluk-takvim', 'Toplu planla'],
    ['edit:/panel/etkinlikler', 'Önizle'],
    ['edit:/panel/etkinlikler', 'Sonraki haftaya kopyala'],
    ['edit:/panel/etkinlikler', 'Elle kayıt ekle'],
    ['/panel/basvurular', 'Dışa aktar'],
];

const accounts = [
    {
        email: process.env.ADMIN_EMAIL ?? 'admin@aykuttosun.test',
        password: process.env.ADMIN_PASSWORD ?? 'yerel-admin-parola',
        pages: [
            '/panel',
            '/panel/users',
            '/panel/users/create',
            '/panel/audit-logs',
            '/panel/profile',
            '/panel/medya',
            '/panel/medya?gorunum=list',
            '/panel/menuler',
            '/panel/menuler/create',
            '/panel/iletisim-kanallari',
            '/panel/iletisim-kanallari/create',
            '/panel/ayarlar',
            '/panel/sayfalar',
            '/panel/sayfalar/create',
            'edit:/panel/sayfalar',
            '/panel/onay-metinleri/create',
            '/panel/mesaj-sablonlari/create',
            'edit:/panel/mesaj-sablonlari',
            '/panel/whatsapp-ayarlari',
            ...contentPanelPages,
            // D3: yönetim ekranları (grafik dahil).
            '/panel/yedekler',
            '/panel/cop-kutusu',
            '/panel/istatistikler',
        ],
        modals: [
            ...contentPanelModals,
            ['/panel/cop-kutusu', 'Saklama süresi'],
            ['/panel/ayarlar', 'Önbelleği temizle'],
            ['/panel/users', 'Devre dışı bırak'],
            // Pencere açıldıktan sonra bir görsel seçilir: FilePond önizlemesi blob: görsel çizer (img-src).
            ['/panel/medya', 'Dosya yükle', { upload: true }],
            ['/panel/audit-logs', 'Görüntüle'],
            ['/panel/profile', 'Kur'],
        ],
    },
    {
        email: process.env.EDITOR_EMAIL ?? 'editor@aykuttosun.test',
        password: process.env.EDITOR_PASSWORD ?? 'yerel-editor-parola',
        pages: [
            '/panel',
            '/panel/profile',
            '/panel/medya',
            '/panel/sayfalar',
            '/panel/sayfalar/create',
            ...contentPanelPages,
            '/panel/cop-kutusu',
            '/panel/istatistikler',
        ],
        modals: contentPanelModals,
    },
];

const publicPages = [
    '/',
    '/sozler',
    '/yazilar',
    '/makaleler',
    'ilk:/makaleler|/makale/',
    '/denemeler',
    'ilk:/denemeler|/deneme/',
    '/siirler',
    'ilk:/siirler|/siir/',
    '/kitaplar',
    'ilk:/kitaplar|/risale/',
    '/sohbetler',
    'ilk:/sohbetler|/sohbet/',
    '/podcastler',
    '/etkinlikler',
    'ilk:/etkinlikler|/etkinlik/',
    // Yerel tohumun (EtkinlikSeeder::SAMPLE_SLUGS) başvuruya açık örneği: katılım talebi formu (web grubu).
    '/etkinlik/ornek-zoom-dersi-basvuruya-acik/katilim',
    '/arama',
    '/arama?q=irfan',
    '/sitemap.xml',
    '/robots.txt',
    '/aykut-tosun',
    '/iletisim',
    '/uygulama',
    '/cevrimdisi',
    '/olmayan-sayfa',
    '/health',
    '/panel/login',
    '/panel/password-reset/request',
];
const problems = [];
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

const browser = await puppeteer.launch({
    executablePath: chrome,
    headless: true,
    args: ['--no-first-run'],
    protocolTimeout: timeout * 2,
});

async function newPage(label) {
    const context = await browser.createBrowserContext();
    const page = await context.newPage();
    page.setDefaultTimeout(timeout);
    page.setDefaultNavigationTimeout(timeout);
    await page.setViewport({ width: 1280, height: 800 });
    await page.evaluateOnNewDocument(() => {
        document.addEventListener('securitypolicyviolation', (event) => {
            console.error(
                `CSP ihlali: ${event.violatedDirective} ${event.blockedURI} (${event.sourceFile}:${event.lineNumber})`,
            );
        });
    });
    page.on('console', (message) => {
        // /olmayan-sayfa bilerek 404'tür; tarayıcının bunun için yazdığı ileti sorun sayılmaz.
        const expected404 = page.url().endsWith('/olmayan-sayfa') && message.text().includes('status of 404');

        if (['error', 'warn', 'warning'].includes(message.type()) && !expected404) {
            problems.push(`[${label}] ${page.url()} console.${message.type()}: ${message.text()}`);
        }
    });
    page.on('pageerror', (error) => problems.push(`[${label}] ${page.url()} JS hatası: ${error.message}`));
    page.on('response', (response) => {
        if (response.status() >= 400 && !response.url().endsWith('/olmayan-sayfa')) {
            problems.push(`[${label}] HTTP ${response.status()} ${response.url()}`);
        }
    });

    return page;
}

async function clickButton(page, text) {
    for (const handle of await page.$$('button, a')) {
        const match = await page.evaluate(
            (element, wanted) => element.offsetWidth > 0 && element.innerText.trim().includes(wanted),
            handle,
            text,
        );

        if (match) {
            await handle.click();
            return true;
        }
    }

    return false;
}

// Tarayıcıda çizilen küçük bir JPEG'i geçici dosyaya yazar ve penceredeki dosya alanına verir.
async function uploadSampleImage(page, label) {
    const base64 = await page.evaluate(() => {
        const canvas = document.createElement('canvas');
        canvas.width = 800;
        canvas.height = 500;
        const context = canvas.getContext('2d');
        context.fillStyle = '#3a6ea5';
        context.fillRect(0, 0, 800, 500);

        return canvas.toDataURL('image/jpeg', 0.8).split(',')[1];
    });
    const file = join(tmpdir(), 'csp-probe-gorsel.jpg');
    writeFileSync(file, Buffer.from(base64, 'base64'));

    const input = await page.$('.fi-modal-window input[type=file], [role=dialog] input[type=file]');

    if (input === null) {
        problems.push(`${label}: pencerede dosya alanı bulunamadı`);
        return;
    }

    await input.uploadFile(file);

    // FilePond önizlemesi çizilene kadar bekle; CSP engellerse ihlal console.error ile toplanır.
    const previewed = await page
        .waitForFunction(
            () => [...document.querySelectorAll('.filepond--image-preview canvas, .filepond--item')].length > 0,
            { timeout: Math.min(timeout, 15000) },
        )
        .then(() => true)
        .catch(() => false);

    if (!previewed) {
        problems.push(`${label}: yüklenen görsel FilePond'da görünmedi`);
    }

    await sleep(1500);
}

// Listedeki ilk eşleşen bağlantının yolu (ör. ilk makale, ilk kaydın düzenleme sayfası).
async function firstLink(page, listPath, pattern) {
    await page.goto(base + listPath, { waitUntil: 'networkidle0' });
    const href = await page.evaluate(
        (source) =>
            [...document.querySelectorAll('a[href]')]
                .map((a) => a.getAttribute('href'))
                .find((h) => new RegExp(source).test(h)),
        pattern.source,
    );

    if (!href) {
        problems.push(`${listPath}: ${pattern} bağlantısı bulunamadı`);
        return null;
    }

    return href.startsWith('http') ? new URL(href).pathname : href;
}

async function resolvePath(page, path) {
    if (path.startsWith('edit:')) {
        const list = path.slice(5);
        return firstLink(page, list, new RegExp(`^(${base})?${list}/\\d+/edit$`));
    }

    if (path.startsWith('section:')) {
        const edit = await resolvePath(page, `edit:${path.slice(8)}`);
        return edit === null ? null : firstLink(page, edit, /\/bolumler\/\d+$/);
    }

    if (path.startsWith('ilk:')) {
        const [list, prefix] = path.slice(4).split('|');
        return firstLink(page, list, new RegExp(`^(${base})?${prefix}[a-z0-9-]+$`));
    }

    return path;
}

async function visit(page, path) {
    const resolved = await resolvePath(page, path);

    if (resolved !== null) {
        await page.goto(base + resolved, { waitUntil: 'networkidle0' });
        await sleep(settle);
    }

    return resolved;
}

const guest = await newPage('ziyaretçi');
for (const path of publicPages) {
    await visit(guest, path);
}

for (const account of accounts) {
    const page = await newPage(account.email);
    await page.goto(`${base}/panel/login`, { waitUntil: 'networkidle0' });
    await page.type('input[type=email]', account.email);
    await page.type('input[type=password]', account.password);
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('button[type=submit]')]);

    for (const path of account.pages) {
        await visit(page, path);
    }

    for (const [path, button, options = {}] of account.modals) {
        if ((await visit(page, path)) === null) {
            continue;
        }

        if (!(await clickButton(page, button))) {
            problems.push(`[${account.email}] ${path}: "${button}" düğmesi bulunamadı`);
            continue;
        }

        await sleep(800);

        if (options.upload) {
            await uploadSampleImage(page, `[${account.email}] ${path}`);
        }

        await page.keyboard.press('Escape');
        await sleep(300);
    }
}

await browser.close();

if (problems.length > 0) {
    console.error(problems.join('\n'));
    process.exit(1);
}

console.log(`CSP denetimi temiz: ${publicPages.length} herkese açık sayfa, ${accounts.length} hesap.`);
