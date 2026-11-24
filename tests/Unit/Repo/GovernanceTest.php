<?php

declare(strict_types=1);

/*
| Depo yönetişimi (TG §8): ruleset JSON'ları, PR şablonu, pre-commit kancaları. Ruleset'ler GitHub'a
| docs/github-kurulum.md'deki komutlarla uygulanır; bu testler depodaki tanımları sabitler.
*/

/**
 * @return array<string, mixed>
 */
function ruleset(string $name): array
{
    $decoded = json_decode(repoFile('.github/rulesets/'.$name.'.json'), true, flags: JSON_THROW_ON_ERROR);

    expect($decoded)->toBeArray();

    return $decoded;
}

/**
 * @param  array<string, mixed>  $ruleset
 * @return array<string, array<string, mixed>> kural türü => parametreler
 */
function rules(array $ruleset): array
{
    $rules = [];

    foreach ($ruleset['rules'] as $rule) {
        $rules[$rule['type']] = $rule['parameters'] ?? [];
    }

    return $rules;
}

test('main yalnızca PR ile değişir ve kimse kuralı atlayamaz', function (): void {
    $main = ruleset('main');

    expect($main['enforcement'])->toBe('active')
        ->and($main['conditions']['ref_name']['include'])->toBe(['refs/heads/main'])
        ->and($main['bypass_actors'])->toBe([])
        ->and(rules($main))->toHaveKey('pull_request');
})->group('TG-GIT-01', 'TG-GIT-07');

test('main: zorunlu denetimler yeşil ve dal güncel olmadan merge edilemez', function (): void {
    $checks = rules(ruleset('main'))['required_status_checks'];
    $contexts = array_map(static fn (array $check): string => $check['context'], $checks['required_status_checks']);

    expect($checks['strict_required_status_checks_policy'])->toBeTrue()
        ->and($contexts)->toEqualCanonicalizing([
            'lint-php', 'lint-ui', 'lint-meta', 'test-unit', 'test-component', 'kapsam',
            'test-senaryo (masaustu)', 'test-senaryo (mobil)', 'build',
            'secrets', 'deps', 'sast', 'codeql', 'config',
        ]);

    // Her zorunlu denetim gerçekten bir iş akışında iş adı olarak vardır.
    $workflows = repoFile('.github/workflows/ci.yml').repoFile('.github/workflows/security.yml');

    foreach ($contexts as $context) {
        $name = preg_replace('/ \((masaustu|mobil)\)$/', ' (${{ matrix.gorunum }})', $context);
        expect($workflows)->toContain('    name: '.$name."\n");
    }

    foreach ($checks['required_status_checks'] as $check) {
        expect($check['integration_id'])->toBe(15368); // GitHub Actions
    }
})->group('TG-GIT-02');

test('main: 0 onay (tek geliştirici), açık konuşma varken merge yok', function (): void {
    $pullRequest = rules(ruleset('main'))['pull_request'];

    expect($pullRequest['required_approving_review_count'])->toBe(0)
        ->and($pullRequest['require_code_owner_review'])->toBeFalse()
        ->and($pullRequest['required_review_thread_resolution'])->toBeTrue()
        ->and(is_file(repoPath('.github/CODEOWNERS')))->toBeTrue();
})->group('TG-GIT-03');

test('main: yalnızca squash, doğrusal geçmiş, force push ve silme yok', function (): void {
    $rules = rules(ruleset('main'));

    expect($rules['pull_request']['allowed_merge_methods'])->toBe(['squash'])
        ->and($rules)->toHaveKeys(['required_linear_history', 'non_fast_forward', 'deletion']);
})->group('TG-GIT-04');

test('staging ve production: yalnızca deploy anahtarı yazar; force push ve silme herkese yasak', function (): void {
    $write = ruleset('deploy-dallari-yazma');
    $protect = ruleset('deploy-dallari-koruma');
    $branches = ['refs/heads/staging', 'refs/heads/production'];

    expect($write['conditions']['ref_name']['include'])->toBe($branches)
        ->and($write['bypass_actors'])->toBe([['actor_id' => null, 'actor_type' => 'DeployKey', 'bypass_mode' => 'always']])
        ->and(array_keys(rules($write)))->toEqualCanonicalizing(['creation', 'update'])
        ->and($protect['conditions']['ref_name']['include'])->toBe($branches)
        ->and($protect['bypass_actors'])->toBe([])
        ->and(array_keys(rules($protect)))->toEqualCanonicalizing(['deletion', 'non_fast_forward', 'required_linear_history']);
})->group('TG-GIT-08');

test('sürüm etiketleri silinemez ve taşınamaz; yalnızca GitHub Actions oluşturur', function (): void {
    $tags = ruleset('surum-etiketleri');
    $create = ruleset('surum-etiketi-olusturma');

    expect($tags['target'])->toBe('tag')
        ->and($tags['bypass_actors'])->toBe([])
        ->and(array_keys(rules($tags)))->toEqualCanonicalizing(['deletion', 'update', 'non_fast_forward'])
        ->and($create['bypass_actors'][0]['actor_type'])->toBe('Integration')
        ->and(array_keys(rules($create)))->toBe(['creation']);
})->group('TG-GIT-09');

test('koruma kuralları .github/rulesets altında JSON olarak saklanır ve uygulama komutları belgelenir', function (): void {
    $files = glob(repoPath('.github/rulesets/*.json')) ?: [];
    $guide = repoFile('docs/github-kurulum.md');

    expect($files)->toHaveCount(5);

    foreach ($files as $file) {
        $ruleset = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        expect($ruleset)->toHaveKeys(['name', 'target', 'enforcement', 'conditions', 'bypass_actors', 'rules']);
    }

    expect($guide)->toContain('gh api -X POST "repos/$REPO/rulesets" --input "$f"')
        ->and($guide)->toContain('environments/production')
        ->and($guide)->toContain('gh repo deploy-key add');
})->group('TG-GIT-10');

test('secret scanning, push protection, Dependabot uyarıları ve güvenlik güncellemelerinin açılışı belgelenir', function (): void {
    $guide = repoFile('docs/github-kurulum.md');

    expect($guide)->toContain('secret_scanning_push_protection')
        ->and($guide)->toContain('repos/$REPO/vulnerability-alerts')
        ->and($guide)->toContain('repos/$REPO/automated-security-fixes');
})->group('TG-GIT-11');

test('PR şablonu ne/neden, TG kimlikleri, testler, migration ve geri alma alanlarını içerir', function (): void {
    $template = repoFile('.github/pull_request_template.md');

    foreach (['## Ne ve neden', '## Karşılanan TG kimlikleri', '## Eklenen testler', '## Migration var mı?', '## Geri alma notu'] as $heading) {
        expect($template)->toContain($heading);
    }
})->group('TG-GIT-06');

test('pre-commit kancası Pint, ESLint ve gitleaks çalıştırır; make hooks kurar', function (): void {
    $hook = repoFile('.githooks/pre-commit');

    expect(is_executable(repoPath('.githooks/pre-commit')))->toBeTrue()
        ->and($hook)->toContain('bin/tool pint --test')
        ->and($hook)->toContain('eslint')
        ->and($hook)->toContain('bin/gitleaks git --staged')
        ->and(repoFile('Makefile'))->toContain('git config core.hooksPath .githooks')
        ->and(repoFile('.gitleaks.toml'))->toContain('useDefault = true');
})->group('TG-GIT-12', 'TG-CFG-06');

test('araç imajları sürüm etiketi ve sha256 özetiyle sabitlenir', function (): void {
    preg_match_all('/^FROM (\S+) AS (\S+)$/m', repoFile('docker/araclar/Dockerfile'), $matches, PREG_SET_ORDER);

    expect(array_column($matches, 2))->toContain('cypress', 'gitleaks', 'actionlint', 'zizmor', 'semgrep', 'trivy', 'zap');

    foreach ($matches as [, $image]) {
        expect($image)->toMatch('/^[\w.\/-]+:[\w.-]+@sha256:[0-9a-f]{64}$/')
            ->and($image)->not->toContain(':latest');
    }

    // Cypress imajı ile npm paketi aynı sürümdedir.
    $package = json_decode(repoFile('package.json'), true, flags: JSON_THROW_ON_ERROR);
    expect(repoFile('docker/araclar/Dockerfile'))->toContain('cypress/included:'.$package['devDependencies']['cypress'].'@');
})->group('TG-CI-01');

test('gitleaks izin listesi testlerin sahte parolalarını kapsar, gerçek görünen değerleri kapsamaz', function (): void {
    preg_match_all("/^\\s*'''(.+)''',?$/m", repoFile('.gitleaks.toml'), $matches);
    $allowed = static fn (string $value): bool => array_filter($matches[1], static fn (string $regex): bool => preg_match('/'.$regex.'/', $value) === 1) !== [];

    // `make secrets` tüm Git geçmişini tarar; kimlik testlerindeki sahte parola geçmişte de vardır (K-BD-11).
    foreach (['dogru-parola-12345', 'yerel-admin-parola', 'Senaryo-Parola-2026!', 'gizli-anahtar-1', 'sahte-token'] as $fake) {
        expect($allowed($fake))->toBeTrue();
    }

    foreach (['dogru-parola-12345-gercek', 'b2f0c1d9e8a7f6e5d4c3b2a1', 'ghp_0123456789abcdefghijklmnopqrstuvwxyz'] as $real) {
        expect($allowed($real))->toBeFalse();
    }
})->group('TG-CFG-06', 'TG-TST-10');
