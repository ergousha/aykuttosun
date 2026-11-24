<?php

declare(strict_types=1);

/*
| TG-ENV-03 / TG-ARC-01: Testler üretimdeki disable_functions listesiyle koşar (docker/php/app.ini).
| Bu testler, kapalı bir fonksiyona bağımlılığın yerelde ve CI'da hata verdiğini kanıtlar.
| Araç ayarlarıyla (disable_functions olmadan) koşulursa bilerek başarısız olur.
*/

dataset('kapalı fonksiyonlar', ['exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'symlink', 'link']);

test('fonksiyon kapalıdır', function (string $function): void {
    $disabled = array_map(trim(...), explode(',', (string) ini_get('disable_functions')));

    expect($disabled)->toContain($function)
        ->and(function_exists($function))->toBeFalse();
})->with('kapalı fonksiyonlar')->group('TG-ENV-03', 'TG-ARC-01');

test('kapalı fonksiyon çağrısı hata fırlatır', function (): void {
    $call = static fn (): string|false => call_user_func(exec(...), 'true');

    expect($call)->toThrow(Error::class);
})->group('TG-ENV-03', 'TG-ARC-01');

test('PHP ayarları üretim hedefleriyle aynıdır', function (string $directive, string|bool $expected): void {
    // memory_limit: phpunit.xml test sürecinde yükseltir (K-C14-01); burada app.ini'deki değer denetlenir.
    $value = $directive === 'memory_limit' ? (string) get_cfg_var($directive) : (string) ini_get($directive);

    if (is_bool($expected)) {
        expect(filter_var($value, FILTER_VALIDATE_BOOLEAN))->toBe($expected);

        return;
    }

    expect($value)->toBe($expected);
})->with([
    ['memory_limit', '256M'],
    ['upload_max_filesize', '64M'],
    ['post_max_size', '72M'],
    // max_execution_time ve max_input_time CLI'da PHP tarafından sınırsız yapılır; web için app.ini'de.
    ['allow_url_fopen', false],
    ['expose_php', false],
    ['date.timezone', 'UTC'],
    ['display_errors', false],
    ['log_errors', true],
    ['session.cookie_secure', true],
    ['session.cookie_httponly', true],
    ['session.cookie_samesite', 'Lax'],
    ['session.use_strict_mode', true],
    ['opcache.validate_timestamps', true],
    ['opcache.max_accelerated_files', '20000'],
])->group('TG-ENV-03');
