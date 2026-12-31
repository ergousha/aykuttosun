<?php

declare(strict_types=1);

/*
| GitHub Actions iş akışlarının kuralları (TG §10.5). Ek olarak make lint-meta, actionlint ve zizmor ile
| iş akışlarını denetler (bin/workflow-lint); bu testler gereksinimlerin kendisini sabitler.
*/

function repoPath(string $path = ''): string
{
    return dirname(__DIR__, 3).($path === '' ? '' : '/'.$path);
}

function repoFile(string $path): string
{
    $contents = file_get_contents(repoPath($path));

    expect($contents)->toBeString();

    return (string) $contents;
}

/**
 * @return array<string, string> dosya adı => içerik
 */
function workflowFiles(): array
{
    $files = [];

    foreach ([...glob(repoPath('.github/workflows/*.yml')) ?: [], ...glob(repoPath('.github/actions/*/action.yml')) ?: []] as $file) {
        $files[substr($file, strlen(repoPath()) + 1)] = (string) file_get_contents($file);
    }

    return $files;
}

/**
 * Bir işin (jobs.<ad>) gövdesi: sonraki iş tanımına kadar.
 */
function workflowJob(string $workflow, string $job): string
{
    $contents = repoFile('.github/workflows/'.$workflow);
    $matched = preg_match('/^  '.preg_quote($job, '/').':\n(.*?)(?=^  [a-z][\w-]*:\n|\z)/ms', $contents, $match);

    expect($matched)->toBe(1, "$workflow içinde $job işi yok");

    return $match[1];
}

test('dört iş akışı vardır: ci, security, deploy, nightly', function (): void {
    foreach (['ci.yml', 'security.yml', 'deploy.yml', 'nightly.yml'] as $workflow) {
        expect(is_file(repoPath('.github/workflows/'.$workflow)))->toBeTrue($workflow);
    }
})->group('TG-CI-08');

test('üçüncü taraf Action\'lar tam commit SHA\'sına ve sürüm yorumuyla sabitlenir', function (): void {
    foreach (workflowFiles() as $file => $contents) {
        preg_match_all('/^\s*-?\s*uses:\s*(\S+)(.*)$/m', $contents, $matches, PREG_SET_ORDER);

        foreach ($matches as [$line, $action, $comment]) {
            if (str_starts_with($action, './')) {
                continue; // depodaki yerel eylem
            }

            expect($action)->toMatch('/^[\w.-]+\/[\w.\/-]+@[0-9a-f]{40}$/', "$file: $line")
                ->and($comment)->toMatch('/#\s*v?\d+\.\d+/', "$file: sürüm yorumu yok: $line");
        }
    }
})->group('TG-CI-01');

test('her iş akışı salt okunur varsayılan yetkiyle başlar; yazma yalnızca gereken işte verilir', function (): void {
    foreach (workflowFiles() as $file => $contents) {
        if (str_contains($file, '/actions/')) {
            continue;
        }

        expect($contents)->toMatch('/^permissions:\n  contents: read\n/m', "$file: üst düzey permissions contents: read değil");
        expect($contents)->not->toMatch('/write-all|^permissions:\s*write/m', $file);

        preg_match_all('/^\s+contents: write$/m', $contents, $writes);
        $expected = match (basename($file)) {
            'deploy.yml' => 1,                 // yalnızca production işi: etiket ve sürüm notu
            default => 0,
        };

        expect(count($writes[0]))->toBe($expected, "$file: contents: write sayısı");
    }

    expect(workflowJob('deploy.yml', 'production'))->toContain('contents: write')
        ->and(workflowJob('deploy.yml', 'paket'))->not->toContain('contents: write');
})->group('TG-CI-02');

test('deploy production ortamını kullanır; gizli anahtar yalnızca ortam işinde okunur', function (): void {
    $deploy = repoFile('.github/workflows/deploy.yml');

    expect(workflowJob('deploy.yml', 'production'))->toMatch('/environment:\n\s+name: production/')
        ->and(workflowJob('deploy.yml', 'production'))->toMatch('/needs: \[dogrula, paket\]/')
        ->and(workflowJob('deploy.yml', 'paket'))->not->toContain('secrets.')
        ->and(workflowJob('deploy.yml', 'dogrula'))->not->toContain('secrets.')
        ->and(substr_count($deploy, 'secrets.DEPLOY_KEY'))->toBe(1);
})->group('TG-CI-03', 'TG-GIT-08');

test('aynı anda tek deploy koşar; çalışan deploy iptal edilmez', function (): void {
    $deploy = repoFile('.github/workflows/deploy.yml');

    expect($deploy)->toMatch('/^concurrency:\n  group: deploy\n  cancel-in-progress: false$/m')
        // GitHub sınırı (tek bekleyen çalıştırma) yorumda ve kararda belgelidir (K-BD-09).
        ->toContain('en çok BİR')
        ->toContain('K-BD-09');
})->group('TG-CI-04', 'TG-TST-10');

test('main push\'unda ci ve security çalıştırmaları birbirini iptal etmez (deploy her commit\'in sonucunu bekler)', function (): void {
    foreach (['ci' => 'ci.yml', 'security' => 'security.yml'] as $name => $file) {
        $workflow = repoFile('.github/workflows/'.$file);

        // github.ref ile gruplanırsa ardışık merge'de önceki commit'in bekleyen çalıştırması iptal olur ve
        // is-akislarini-bekle.sh "cancelled" görüp deploy'u kırmızıya düşürür.
        expect($workflow)->toContain("group: {$name}-\${{ github.event.pull_request.number || github.sha }}")
            ->toContain("cancel-in-progress: \${{ github.event_name == 'pull_request' }}")
            ->not->toContain("group: {$name}-\${{ github.event.pull_request.number || github.ref }}");
    }
})->group('TG-CI-04', 'TG-TST-10');

test('pull_request_target kullanılmaz; fork PR\'ları gizli bilgiye erişemez', function (): void {
    foreach (workflowFiles() as $file => $contents) {
        expect($contents)->not->toContain('pull_request_target', $file)
            ->and($contents)->not->toContain('workflow_run', $file);
    }

    // Gizli bilgi yalnızca main'den tetiklenen deploy.yml'de okunur.
    foreach (['ci.yml', 'security.yml', 'nightly.yml'] as $workflow) {
        expect(repoFile('.github/workflows/'.$workflow))->not->toContain('secrets.', $workflow);
    }
})->group('TG-CI-05');

test('Dependabot haftalık olarak Composer, npm, GitHub Actions ve Docker için PR açar', function (): void {
    $dependabot = repoFile('.github/dependabot.yml');

    foreach (['composer', 'npm', 'github-actions', 'docker', 'docker-compose'] as $ecosystem) {
        expect($dependabot)->toContain('package-ecosystem: '.$ecosystem);
    }

    // Altyapı ekosistemleri (github-actions, docker, docker-compose) tek çoklu ekosistem grubunda
    // (altyapi) birleştirilir; composer ve npm kendi haftalık minor/patch gruplarını korur.
    expect($dependabot)->toMatch('/^multi-ecosystem-groups:\n  altyapi:\n    schedule:\n      interval: weekly/m')
        ->and(substr_count($dependabot, 'multi-ecosystem-group: altyapi'))->toBe(3)
        ->and(substr_count($dependabot, "patterns: ['*']"))->toBe(3)
        ->and(substr_count($dependabot, 'interval: weekly'))->toBe(3)
        ->and(substr_count($dependabot, 'default-days: 7'))->toBe(5)
        ->and($dependabot)->toContain('composer-kucuk:')
        ->and($dependabot)->toContain('npm-kucuk:')
        ->and($dependabot)->toContain('/docker/araclar');
})->group('TG-CI-06');

test('CI Composer, npm ve Cypress önbelleklerini kullanır ve işler paralel koşar', function (): void {
    $action = repoFile('.github/actions/hazirlik/action.yml');
    $cypressAction = repoFile('.github/actions/cypress-imaji/action.yml');
    $ci = repoFile('.github/workflows/ci.yml');

    expect($action)->toContain('composer-${{ runner.os }}-${{ hashFiles(\'composer.lock\') }}')
        ->and($action)->toContain('npm-${{ runner.os }}-${{ hashFiles(\'package-lock.json\') }}')
        ->and($action)->toContain('cache-from: type=gha')
        ->and($cypressAction)->toContain('cypress-image-${{ hashFiles(\'docker/araclar/Dockerfile\') }}')
        ->and($ci)->toContain('./.github/actions/cypress-imaji')
        // Yalnızca kapsam işi diğerlerini bekler.
        ->and(substr_count($ci, 'needs:'))->toBe(1)
        ->and(repoFile('bin/_lib.sh'))->toContain('$RUNNER_TEMP/composer-cache');
})->group('TG-CI-07');

test('CI yereldeki make komutlarını çalıştırır', function (): void {
    $ci = repoFile('.github/workflows/ci.yml');
    $makefile = repoFile('Makefile');

    foreach (['make lint-php', 'make lint-ui', 'make lint-meta', 'make test-unit', 'make test-component', 'make kapsam', 'make senaryo', 'make package'] as $command) {
        expect($ci)->toContain($command);
    }

    foreach (['lint:', 'test:', 'senaryo:'] as $target) {
        expect($makefile)->toMatch('/^'.preg_quote($target, '/').'/m');
    }

    expect(repoFile('.github/workflows/security.yml'))->toContain('make secrets')
        ->and(repoFile('.github/workflows/security.yml'))->toContain('make audit');
})->group('TG-CI-08');

test('lint-meta, public/media altında izlenen dosya varsa başarısız olur', function (): void {
    expect(repoFile('Makefile'))->toMatch('/^lint-meta:.*\n(?:\t.*\n)*\t@if \[ -n "\$\$\(git ls-files public\/media\)" \]; then/m')
        ->and(workflowJob('ci.yml', 'lint-meta'))->toContain('make lint-meta')
        ->and(repoFile('bin/build-package'))->toContain('public/media pakette');
})->group('TG-CI-09');

test('PR başlığı Conventional Commits denetimi şablon enjeksiyonu olmadan yapılır', function (): void {
    $job = workflowJob('ci.yml', 'lint-meta');

    expect($job)->toContain('PR_TITLE: ${{ github.event.pull_request.title }}')
        ->and($job)->toContain('[[ ! "$PR_TITLE" =~ $pattern ]]')
        ->and($job)->not->toMatch('/run: .*\$\{\{ github\.event\.pull_request\.title/');

    $pattern = '/^(feat|fix|chore|docs|test|refactor|perf|ci|build|style|revert)(\([a-z0-9._\/-]+\))?!?: [^ ].{0,98}$/';

    expect('feat(etkinlik): başvuru formu')->toMatch($pattern)
        ->and('fix: giriş hatası')->toMatch($pattern)
        ->and('Başvuru formu eklendi')->not->toMatch($pattern)
        ->and('feat:eksik boşluk')->not->toMatch($pattern);
})->group('TG-GIT-05');

test('security.yml gizli bilgi, bağımlılık, SAST, CodeQL, yapılandırma ve haftalık DAST işlerini içerir', function (): void {
    $security = repoFile('.github/workflows/security.yml');

    foreach (['secrets', 'deps', 'sast', 'codeql', 'config', 'dast'] as $job) {
        expect($security)->toMatch('/^  '.$job.':\n    name: '.$job.'$/m');
    }

    expect($security)->toMatch('/schedule:\n\s+- cron:/')
        ->and(workflowJob('security.yml', 'secrets'))->toContain('fetch-depth: 0')
        ->and(workflowJob('security.yml', 'deps'))->toContain('fail-on-severity: high');
})->group('TG-SEC-17', 'TG-CFG-06');

test('bağımlılık denetimi yalnızca yüksek ve kritik açıkta başarısız olur', function (): void {
    expect(repoFile('Makefile'))
        ->toContain('composer audit --locked --abandoned=report --ignore-severity=low --ignore-severity=medium')
        ->toContain('npm audit --audit-level=high');
})->group('TG-SEC-17');

test('deploy sırası: doğrula → paket → onaylı production; etiket ve sağlık denetimi', function (): void {
    $deploy = repoFile('.github/workflows/deploy.yml');

    expect($deploy)->toMatch('/on:\n  push:\n    branches: \[main\]/')
        ->and(workflowJob('deploy.yml', 'dogrula'))->toContain('is-akislarini-bekle.sh')
        ->and(workflowJob('deploy.yml', 'paket'))->toContain('bin/build-package')
        ->and(workflowJob('deploy.yml', 'production'))->toContain('paketi-yayimla.sh "$RUNNER_TEMP/paket" production')
        ->and(workflowJob('deploy.yml', 'production'))->toContain('saglik-bekle.sh "$SITE_URL" "$SHA" 300')
        ->and(workflowJob('deploy.yml', 'production'))->toContain('bin/senaryo --hedef')
        ->and(workflowJob('deploy.yml', 'production'))->toContain('etiketle.sh')
        ->and(workflowJob('deploy.yml', 'production'))->not->toContain('build-package')
        ->and(repoFile('.github/scripts/is-akislarini-bekle.sh'))->toContain('for workflow in ci.yml security.yml');
})->group('TG-ARC-03', 'TG-GIT-09');

test('sürüm etiketi vYYYY.AA.GG-N biçimindedir ve otomatik sürüm notu üretilir', function (): void {
    $script = repoFile('.github/scripts/etiketle.sh');

    expect($script)->toContain('TZ=Europe/Istanbul date +%Y.%m.%d')
        ->and($script)->toContain('tag="v$day-$((last + 1))"')
        ->and($script)->toContain('--generate-notes');
})->group('TG-GIT-09');

test('paket production dalına force push olmadan, deploy anahtarıyla yazılır', function (): void {
    $script = repoFile('.github/scripts/paketi-yayimla.sh');

    expect($script)->toContain('production) ;;')
        ->and($script)->toContain('commit-tree "$tree" ${parent:+-p "$parent"}')
        ->and($script)->not->toContain('--force')
        ->and($script)->not->toMatch('/push[^\n]*\s\+/')
        ->and($script)->toContain('StrictHostKeyChecking=yes')
        ->and($script)->toContain('Authorization: Bearer $GH_TOKEN')
        ->and(workflowJob('deploy.yml', 'production'))->toMatch('/name: production dalına yaz\n(?:\s+id: yayimla\n)?\s+env:\n(?:\s+\w+:.*\n)*?\s+GH_TOKEN: \$\{\{ github\.token \}\}/');
})->group('TG-GIT-08');

test('paket taze paket listesini (packages.php) taşır; diğer önbellek dosyaları çıkarılır', function (): void {
    $build = repoFile('bin/build-package');

    // Üretimde packages.php sürümle birlikte bootstrap/cache'ten okunur (App\Foundation\Application, K-BD-10).
    expect($build)->toContain("find \"\$out/bootstrap/cache\" -maxdepth 1 -name '*.php' ! -name 'packages.php' -delete")
        ->toContain('bootstrap/cache/packages.php (paket listesi) yok')
        ->toContain('paket listesinde geliştirme paketi var')
        ->toContain('composer.json composer.lock package.json package-lock.json')
        ->toContain('[ ! -f "$out/composer.json" ]');
})->group('TG-CFG-04', 'TG-TST-10');

test('bin/test test seçmeyen argümanlarla (--compact, --coverage) da beş süreç (Unit, Arch, FeatureA, FeatureB, FeatureC; K-D0-09, K-DE-02, K-ED-28) koşar; plan lint-meta\'da denetlenir', function (): void {
    $script = repoFile('bin/test');
    $check = repoFile('bin/test-plan-check');

    expect($script)->toContain('--filter* | --testsuite* | --group* | --dirty')
        ->toContain('runs=(Unit Arch FeatureA FeatureB FeatureC)')
        ->toContain('bin/test --compact')
        ->not->toContain('if [ "$#" -gt 0 ]; then')
        // Mimari testler bütün kaynağı ayrıştırır; yalnızca onlar statik çözümleme sınırıyla koşar (K-DE-01).
        ->toContain('ARCH_MEMORY_LIMIT=1G')
        ->toContain('if [ "$suite" = "Arch" ]; then')
        ->and($check)->toContain("expect_plan \"\$(default_runs '--compact')\" --compact")
        ->toContain("expect_plan \"\$(default_runs '--coverage')\" --coverage")
        ->and(repoFile('Makefile'))->toContain("\tbin/test --testsuite=Unit --coverage-clover=coverage/unit.xml\n\tbin/test --testsuite=Arch\n")
        ->and(repoFile('Makefile'))->toContain("\tbin/test-component\n")
        ->and(repoFile('bin/test-component'))->toContain('--testsuite=FeatureA --coverage-clover=coverage/feature-a.xml')
        ->and(repoFile('bin/test-component'))->toContain('--testsuite=FeatureB --coverage-clover=coverage/feature-b.xml')
        ->and(repoFile('bin/test-component'))->toContain('--testsuite=FeatureC --coverage-clover=coverage/feature-c.xml')
        ->and(repoFile('bin/test-component'))->toContain('bin/migrate-roundtrip')
        ->and(repoFile('Makefile'))->toContain('tests/kapsam.php coverage/unit.xml coverage/feature-a.xml coverage/feature-b.xml coverage/feature-c.xml')
        ->and(repoFile('.github/workflows/ci.yml'))->toContain("coverage/feature-a.xml\n            coverage/feature-b.xml\n            coverage/feature-c.xml")
        ->and(repoFile('Makefile'))->toMatch('/^lint-meta:.*(?:\n\t.*)*\n\tbin\/test-plan-check$/m')
        ->and(repoFile('README.md'))->toContain('`bin/test-plan-check`');
})->group('TG-CI-08', 'TG-TST-10');

test('Feature takımının üç parçası (FeatureA, FeatureB, FeatureC) çakışmadan bütün tests/Feature\'ı kapsar (K-DE-02, K-ED-28)', function (): void {
    $xml = simplexml_load_string(repoFile('phpunit.xml'));
    expect($xml)->not->toBeFalse();

    $suite = static function (string $name) use ($xml): SimpleXMLElement {
        $found = $xml->xpath('//testsuite[@name="'.$name.'"]');
        expect($found)->toHaveCount(1);

        return $found[0];
    };

    $featureA = array_map(strval(...), iterator_to_array($suite('FeatureA')->directory, false));
    $featureB = array_map(strval(...), iterator_to_array($suite('FeatureB')->directory, false));
    $featureC = $suite('FeatureC');
    $excluded = array_map(strval(...), iterator_to_array($featureC->exclude, false));
    $dirs = array_map(
        static fn (string $dir): string => 'tests/Feature/'.basename($dir),
        glob(dirname(__DIR__, 3).'/tests/Feature/*', GLOB_ONLYDIR) ?: [],
    );

    $explicit = [...$featureA, ...$featureB];
    sort($explicit);
    sort($excluded);

    expect(array_values(array_intersect($featureA, $featureB)))->toBe([])
        ->and($explicit)->toBe($excluded)
        ->and((string) $featureC->directory)->toBe('tests/Feature')
        ->and(array_diff($explicit, $dirs))->toBe([])
        ->and(glob(dirname(__DIR__, 3).'/tests/Feature/*.php') ?: [])->toBe([]);
})->group('TG-CI-08', 'TG-TST-10');

test('deploy.yml paket ve production işleri dinamik sha ref checkout etmez; paket güvenilir daldan git archive ile derlenir', function (): void {
    $paket = workflowJob('deploy.yml', 'paket');
    $production = workflowJob('deploy.yml', 'production');

    expect($paket)->toContain('fetch-depth: 0')
        ->and($paket)->not->toMatch('/^\s+ref:\s+/m')
        ->and($paket)->toContain('bin/build-package "$RUNNER_TEMP/paket" "$SHA"')
        ->and($production)->not->toMatch('/^\s+ref:\s+/m')
        ->and(workflowJob('deploy.yml', 'dogrula'))->toContain('git merge-base --is-ancestor "$sha" origin/main');
})->group('TG-CI-05', 'TG-TST-10');

test('package-lock.json içinde savunmasız glob ve minimatch sürümü bulunmaz (Dependabot #2, #3)', function (): void {
    /** @var array{packages?: array<string, array{version?: string}>} $lock */
    $lock = json_decode(repoFile('package-lock.json'), true, flags: JSON_THROW_ON_ERROR);
    $packages = $lock['packages'] ?? [];

    $globVersions = [];
    $minimatchVersions = [];

    foreach ($packages as $path => $meta) {
        $version = $meta['version'] ?? null;

        if (! is_string($version)) {
            continue;
        }

        if (preg_match('/(?:^|\/)node_modules\/glob$/', $path) === 1) {
            $globVersions[$path] = $version;
        }

        if (preg_match('/(?:^|\/)node_modules\/minimatch$/', $path) === 1) {
            $minimatchVersions[$path] = $version;
        }
    }

    expect($globVersions)->not->toBeEmpty()
        ->and($minimatchVersions)->not->toBeEmpty();

    foreach ($globVersions as $path => $version) {
        expect(version_compare($version, '15.0.14', '>='))
            ->toBeTrue("{$path} savunmasız glob sürümü taşıyor: {$version}");
    }

    foreach ($minimatchVersions as $path => $version) {
        expect(version_compare($version, '11.0.1', '>='))
            ->toBeTrue("{$path} savunmasız minimatch sürümü taşıyor: {$version}");
    }
})->group('TG-SEC-17', 'TG-TST-10');

test('.dockerignore derleme bağlamını yalnızca Dockerfile tarafından kopyalanan ayarlarla sınırlar', function (): void {
    $dockerignore = repoFile('.dockerignore');

    expect($dockerignore)
        ->toContain('*')
        ->toContain('!docker/Dockerfile')
        ->toContain('!docker/apache/app.conf')
        ->toContain('!docker/php/app.ini')
        ->toContain('!docker/php/tools.ini');
})->group('TG-CI-07', 'TG-TST-10');

test('hazirlik yalnızca cache-write=true iken önbelleğe yazar ve deploy bağımlılık önbelleğini kapatır', function (): void {
    $hazirlik = repoFile('.github/actions/hazirlik/action.yml');
    $deploy = repoFile('.github/workflows/deploy.yml');

    expect($hazirlik)
        ->toContain("default: 'false'")
        ->toContain("DOCKER_BUILD_SUMMARY: 'false'")
        ->toContain('provenance: false')
        ->toContain('uses: actions/cache/restore@')
        ->and($deploy)
        ->toContain("deps-cache: 'false'")
        ->toContain("cache-write: 'false'");
})->group('TG-CI-05', 'TG-CI-07', 'TG-TST-10');

test('cypress-imaji eylemi ci, nightly ve deploy iş akışlarında paylaşılır', function (): void {
    expect(repoFile('.github/workflows/ci.yml'))->toContain('./.github/actions/cypress-imaji')
        ->and(repoFile('.github/workflows/nightly.yml'))->toContain('./.github/actions/cypress-imaji')
        ->and(repoFile('.github/workflows/deploy.yml'))->toContain('./.github/actions/cypress-imaji');
})->group('TG-CI-07', 'TG-TST-10');

test('bin/test paralel işçiler için DB_DATABASE, TEST_TOKEN ve PHPUnit önbelleğini yalıtır', function (): void {
    $test = repoFile('bin/test');
    $component = repoFile('bin/test-component');

    expect($test)
        ->toContain('TEST_TOKEN=')
        ->toContain('--cache-directory=".phpunit.cache/$TEST_TOKEN"')
        ->and($component)
        ->toContain('TEST_TOKEN=a')
        ->toContain('TEST_TOKEN=b')
        ->toContain('TEST_TOKEN=c');
})->group('TG-CI-08', 'TG-TST-10');

test('is-akislarini-bekle tek döngüde hızlı başarısız olur ve etiketle yeniden çalıştırmada mükerrer etiket basmaz', function (): void {
    $wait = repoFile('.github/scripts/is-akislarini-bekle.sh');
    $tag = repoFile('.github/scripts/etiketle.sh');
    $publish = repoFile('.github/scripts/paketi-yayimla.sh');

    expect($wait)
        ->toContain('ci_done=0')
        ->toContain('security_done=0')
        ->toContain('^[0-9a-f]{40}$')
        ->and($tag)
        ->toContain('PUBLISHED:-true')
        ->toContain('matching-refs/tags/v')
        ->and($publish)
        ->toContain('published=false')
        ->toContain('published=true');
})->group('TG-CI-04', 'TG-GIT-09', 'TG-TST-10');

test('sync-tefekkurdenizi.yml kaldırılmıştır ve zizmor artipacked istisnası içermez', function (): void {
    $zizmor = repoFile('.github/zizmor.yml');

    expect(is_file(repoPath('.github/workflows/sync-tefekkurdenizi.yml')))->toBeFalse()
        ->and($zizmor)->not->toContain('artipacked');
})->group('TG-CI-02', 'TG-CI-05', 'TG-TST-10');

test('mobil zengin metin araç çubuğu taşmaz ve bin/senaryo Linux çıktı izinlerini düzeltir', function (): void {
    expect(repoFile('resources/css/panel-editor.css'))
        ->toContain('.fi-fo-rich-editor .fi-fo-rich-editor-toolbar-group')
        ->toContain('flex-wrap: wrap')
        ->and(repoFile('bin/senaryo'))
        ->toContain('chmod -R a+rX /sonuclar');
})->group('TG-TST-07', 'TG-TST-10');

test('nightly.yml Lighthouse raporu artefaktı gizli .lighthouseci dizinini içerir', function (): void {
    expect(workflowJob('nightly.yml', 'lighthouse'))
        ->toContain('path: .lighthouseci/')
        ->toContain('include-hidden-files: true');
})->group('TG-CI-08', 'TG-TST-10');

test('nightly.yml Lighthouse işi güncel kararlı Chrome ve sandbox bayraklarıyla NO_NAVSTART yarışını önler (K-ED-24)', function (): void {
    $lighthouse = workflowJob('nightly.yml', 'lighthouse');

    /** @var array{ci?: array{collect?: array{settings?: array{chromeFlags?: string}}}} $config */
    $config = json_decode(repoFile('.lighthouserc.json'), true, flags: JSON_THROW_ON_ERROR);
    $chromeFlags = $config['ci']['collect']['settings']['chromeFlags'] ?? '';

    expect($lighthouse)
        ->toContain('uses: browser-actions/setup-chrome@')
        ->toContain('chrome-version: stable')
        ->toContain('CHROME_PATH: ${{ steps.chrome.outputs.chrome-path }}')
        ->toMatch('/treosh\/lighthouse-ci-action@[0-9a-f]{40}\s+#\s*13\./')
        ->and($chromeFlags)
        ->toContain('--no-sandbox')
        ->toContain('--disable-dev-shm-usage');
})->group('TG-CI-08', 'TG-TST-09', 'TG-TST-10');

test('CI ortamında MariaDB konteyneri sabit 33060 ana makine portuyla çakışmaz', function (): void {
    expect(repoFile('docker-compose.yml'))
        ->toContain('127.0.0.1:${DB_HOST_PORT:-33060}:3306')
        ->and(repoFile('bin/_lib.sh'))
        ->toContain('export DB_HOST_PORT="${DB_HOST_PORT:-0}"');
})->group('TG-CI-08', 'TG-TST-09', 'TG-TST-10');

test('nightly.yml kırık bağlantılar işi engellenen çalıştırıcı çıkış IP\'sinde taze yedek çalıştırıcıya aktarır ve yalnızca geçici girdi hatasında (kod 1) yeniden dener (K-ED-25)', function (): void {
    $primary = workflowJob('nightly.yml', 'baglantilar');
    $fallback1 = workflowJob('nightly.yml', 'baglantilar-yedek-1');
    $fallback2 = workflowJob('nightly.yml', 'baglantilar-yedek-2');
    $fallback3 = workflowJob('nightly.yml', 'baglantilar-yedek-3');
    $action = repoFile('.github/actions/kirik-baglantilar/action.yml');
    $edgeScript = repoFile('.github/scripts/canli-kenar.sh');

    expect($primary)
        ->toContain('uses: ./.github/actions/kirik-baglantilar')
        ->toContain('durum: ${{ steps.tarama.outputs.durum }}')
        ->and($fallback1)
        ->toContain('runs-on: ubuntu-24.04')
        ->toContain("needs.baglantilar.outputs.durum == 'erisim-yok'")
        ->and($fallback2)
        ->toContain('runs-on: ubuntu-24.04-arm')
        ->toContain("needs.baglantilar-yedek-1.outputs.durum == 'erisim-yok'")
        ->and($fallback3)
        ->toContain("needs.baglantilar-yedek-2.outputs.durum == 'erisim-yok'")
        ->toContain("son-deneme: 'true'")
        ->and($action)
        ->toContain('.github/scripts/canli-kenar.sh dogrula')
        ->toContain('.github/scripts/canli-kenar.sh sabitle')
        ->toContain('nightly-lychee-edge')
        ->toContain('--host-concurrency 2')
        ->toContain('--host-request-interval 250ms')
        ->toContain('--timeout 30')
        ->toContain('if [ "$EXIT_CODE" != "1" ]; then')
        ->toContain('if [ "$rc" != "1" ]; then')
        ->and($edgeScript)
        ->toContain('getent ahostsv4')
        ->toContain('+subnet=')
        ->toContain('sudo install -o root -g root -m 0644');
})->group('TG-CI-08', 'TG-TST-09', 'TG-TST-10');

test('nightly.yml güvenlik başlıkları işi engellenen çalıştırıcı çıkış IP\'sinde taze yedek çalıştırıcıya aktarır ve başlık ihlallerini gizlemez (K-ED-26)', function (): void {
    $primary = workflowJob('nightly.yml', 'guvenlik-basliklari');
    $fallback1 = workflowJob('nightly.yml', 'guvenlik-basliklari-yedek-1');
    $fallback2 = workflowJob('nightly.yml', 'guvenlik-basliklari-yedek-2');
    $fallback3 = workflowJob('nightly.yml', 'guvenlik-basliklari-yedek-3');
    $action = repoFile('.github/actions/guvenlik-basliklari/action.yml');
    $script = repoFile('.github/scripts/guvenlik-basliklari.sh');

    expect($primary)
        ->toContain('uses: ./.github/actions/guvenlik-basliklari')
        ->toContain('durum: ${{ steps.denetim.outputs.durum }}')
        ->and($fallback1)
        ->toContain('runs-on: ubuntu-24.04')
        ->toContain("needs.guvenlik-basliklari.outputs.durum == 'erisim-yok'")
        ->and($fallback2)
        ->toContain('runs-on: ubuntu-24.04-arm')
        ->toContain("needs.guvenlik-basliklari-yedek-1.outputs.durum == 'erisim-yok'")
        ->and($fallback3)
        ->toContain("needs.guvenlik-basliklari-yedek-2.outputs.durum == 'erisim-yok'")
        ->toContain("son-deneme: 'true'")
        ->and($action)
        ->toContain('.github/scripts/canli-kenar.sh dogrula')
        ->toContain('.github/scripts/canli-kenar.sh sabitle')
        ->toContain('nightly-guvenlik-edge')
        ->toContain('.github/scripts/guvenlik-basliklari.sh "$PRODUCTION_URL"')
        ->toContain('7 | 28 | 52 | 56) ;;')
        ->toContain('*) exit "$rc" ;;')
        ->and($script)
        ->toContain('curl -4 -fsS')
        ->toContain('curl -4 -sS');
})->group('TG-SEC-09', 'TG-CI-08', 'TG-TST-09', 'TG-TST-10');

test('Dependabot haftalık takvimleri kademelidir ve security.yml deps işini her gün çalıştırır (K-ED-27)', function (): void {
    $dependabot = repoFile('.github/dependabot.yml');
    $security = repoFile('.github/workflows/security.yml');

    expect($dependabot)
        ->toMatch('/^  altyapi:\n    schedule:\n      interval: weekly\n      day: wednesday$/m')
        ->toMatch('/package-ecosystem: composer\n    directory: \/\n    schedule:\n      interval: weekly\n      day: monday$/m')
        ->toMatch('/package-ecosystem: npm\n    directory: \/\n    schedule:\n      interval: weekly\n      day: tuesday$/m');

    expect($security)
        ->toContain("cron: '17 3 * * 1'")
        ->toContain("cron: '17 3 * * 0,2-6'")
        ->and(workflowJob('security.yml', 'deps'))->not->toContain('github.event.schedule')
        ->and(workflowJob('security.yml', 'secrets'))->toContain("github.event_name != 'schedule' || github.event.schedule == '17 3 * * 1'")
        ->and(workflowJob('security.yml', 'sast'))->toContain("github.event_name != 'schedule' || github.event.schedule == '17 3 * * 1'")
        ->and(workflowJob('security.yml', 'codeql'))->toContain("github.event_name != 'schedule' || github.event.schedule == '17 3 * * 1'")
        ->and(workflowJob('security.yml', 'config'))->toContain("github.event_name != 'schedule' || github.event.schedule == '17 3 * * 1'")
        ->and(workflowJob('security.yml', 'dast'))->toContain("github.event_name == 'schedule' && github.event.schedule == '17 3 * * 1'");
})->group('TG-CI-06', 'TG-SEC-17', 'TG-TST-10');
