<?php

declare(strict_types=1);

/*
| Senaryo test altyapısı (TG §9.1). Gherkin kuralları ayrıca lint-meta'da (npm run lint:gherkin), data-test
| kuralı lint-ui'da (ESLint, tests/senaryolar/araclar/eslint-data-test.js) zorlanır.
*/

/**
 * @return list<string> depo köküne göre .feature yolları
 */
function featureFiles(): array
{
    $root = repoPath();
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/tests/senaryolar', FilesystemIterator::SKIP_DOTS));
    $files = [];

    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getExtension() === 'feature' && ! str_contains($file->getPathname(), '/sonuclar/')) {
            $files[] = substr($file->getPathname(), strlen($root) + 1);
        }
    }

    sort($files);

    return $files;
}

/**
 * @return list<string>
 */
function stepDefinitionFiles(): array
{
    return [
        ...glob(repoPath('tests/senaryolar/adimlar/*.js')) ?: [],
        ...glob(repoPath('tests/senaryolar/destek/*.js')) ?: [],
        ...glob(repoPath('tests/senaryolar/*/adimlar/*.js')) ?: [],
    ];
}

test('senaryolar tests/senaryolar/<modül>/*.feature altında, Türkçe Gherkin ile yazılır', function (): void {
    $files = featureFiles();

    expect($files)->toContain('tests/senaryolar/kimlik/giris.feature', 'tests/senaryolar/kabuk/ana-sayfa.feature');

    foreach ($files as $file) {
        $contents = repoFile($file);

        expect($file)->toMatch('#^tests/senaryolar/[a-z0-9-]+/[a-z0-9-]+\.feature$#')
            ->and(strtok($contents, "\n"))->toBe('# language: tr', $file)
            ->and($contents)->toMatch('/^\s*Özellik:/m')
            ->and($contents)->toMatch('/^\s*(Senaryo|Senaryo taslağı):/m')
            ->and($contents)->not->toMatch('/data-test|\[data-|#[a-z][\w-]*\b(?!-)|xpath/i');
    }

    expect(repoFile('package.json'))->toContain('"lint:gherkin"')
        ->and(repoFile('Makefile'))->toContain('bin/npm run --silent lint:gherkin');
})->group('TG-TST-03');

test('Cypress öğeleri yalnızca data-test özniteliğiyle seçer', function (): void {
    foreach (stepDefinitionFiles() as $file) {
        $contents = (string) file_get_contents($file);

        // cy.get / .find / .closest … yalnızca '[data-test…' veya '@takma-ad' alır.
        preg_match_all('/\.(get|find|closest|children|parents|siblings|not)\(\s*([\'"`])(.*?)\2/', $contents, $matches, PREG_SET_ORDER);

        foreach ($matches as [$call, , , $selector]) {
            expect($selector)->toMatch('/^(\[data-test|@)/', basename($file).': '.$call);
        }

        expect($contents)->not->toContain('xpath');
    }

    expect(repoFile('eslint.config.js'))->toContain("'senaryo/data-test-secici': 'error'")
        ->and(repoFile('tests/senaryolar/destek/komutlar.js'))->toContain('`[data-test="${ad}"]`');
})->group('TG-TST-04');

test('her senaryo kendi verisini kurar: senaryo öncesi sıfırlama ve tohumlama uç noktası', function (): void {
    expect(repoFile('tests/senaryolar/adimlar/ortak.js'))->toMatch("/Before\(\(\) => \{\n\s+if \(!Cypress.expose\('DUMAN'\)\) \{\n\s+cy.tohumla\('empty'\);/")
        ->and(repoFile('tests/senaryolar/destek/komutlar.js'))->toContain('/_test/seed/${senaryo}')
        ->and(repoFile('tests/senaryolar/destek/komutlar.js'))->toContain("'/_test/saat'")
        ->and(is_file(repoPath('tests/Senaryo/Seeders/EmptySeeder.php')))->toBeTrue();
})->group('TG-TST-05');

test('senaryolar gerçek WhatsApp, SMTP, Zoom veya bot doğrulaması çağırmaz; gerçek telefon numarası yoktur', function (): void {
    $senaryo = repoFile('bin/senaryo');

    expect($senaryo)->toContain('-e MAIL_MAILER=array')
        ->and($senaryo)->toContain('-e QUEUE_CONNECTION=sync')
        ->and($senaryo)->toContain('--network "$AT_NETWORK"');

    $sources = [...featureFiles(), ...array_map(fn (string $file): string => substr($file, strlen(repoPath()) + 1), [
        ...stepDefinitionFiles(),
        ...glob(repoPath('tests/Senaryo/Seeders/*.php')) ?: [],
    ])];

    foreach ($sources as $file) {
        preg_match_all('/(?:\+90|0)\s?5\d{2}\s?\d{3}\s?\d{2}\s?\d{2}/', repoFile($file), $phones);

        foreach ($phones[0] as $phone) {
            // Yalnızca +90 555 000 00 0X test aralığı.
            expect(preg_replace('/\D/', '', $phone))->toMatch('/^(?:90|0)?555000000\d$/', "$file: gerçek olabilecek numara $phone");
        }

        expect(repoFile($file))->not->toMatch('/graph\.facebook\.com|api\.zoom\.us|challenges\.cloudflare\.com|smtp\.(gmail|office365)/i', $file);
    }
})->group('TG-TST-06');

test('ziyaretçi senaryoları mobil (390×844) ve masaüstü (1280×800) görünümde koşar; tema iki kipte denenir', function (): void {
    $config = repoFile('cypress.config.js');
    $senaryo = repoFile('bin/senaryo');

    expect($config)->toContain('masaustu: { viewportWidth: 1280, viewportHeight: 800 }')
        ->and($config)->toContain('mobil: { viewportWidth: 390, viewportHeight: 844 }')
        ->and($senaryo)->toContain('run_view masaustu')
        ->and($senaryo)->toContain('run_view mobil "$(tag_expression @ziyaretci)"')
        ->and(repoFile('.github/workflows/ci.yml'))->toContain('gorunum: [masaustu, mobil]');

    $home = repoFile('tests/senaryolar/kabuk/ana-sayfa.feature');

    expect($home)->toContain('@ziyaretci')
        ->and($home)->toMatch('/\|\s*açık\s*\|\s*koyu\s*\|/')
        ->and($home)->toMatch('/\|\s*koyu\s*\|\s*açık\s*\|/');
})->group('TG-TST-07');

test('kararsız test yeniden denemeyle gizlenmez; hata düzeltmesi test ister (CONTRIBUTING.md)', function (): void {
    $contributing = repoFile('CONTRIBUTING.md');

    expect(repoFile('cypress.config.js'))->toContain('retries: 0')
        ->and($contributing)->toContain('TG-TST-09')
        ->and($contributing)->toContain('TG-TST-10')
        ->and(repoFile('.github/pull_request_template.md'))->toContain('TG-TST-10');
})->group('TG-TST-09', 'TG-TST-10');

test('senaryo testleri kullanımdan kaldırılan Electron yerine Chrome ile koşar (#107)', function (): void {
    $senaryo = repoFile('bin/senaryo');
    $config = repoFile('cypress.config.js');

    expect($senaryo)->not->toContain('--browser electron')
        ->and($config)->toContain("defaultBrowser: 'chrome'")
        ->and($config)->toContain('--disable-dev-shm-usage')
        ->and($config)->toContain('!config.expose?.DUMAN')
        ->and($config)->toContain('config.userAgent');
})->group('TG-CI-08', 'TG-TST-10');
