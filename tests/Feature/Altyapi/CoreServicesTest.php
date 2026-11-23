<?php

declare(strict_types=1);

use App\Domain\Security\HtmlSanitizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('çekirdek tablolar InnoDB ve utf8mb4_unicode_ci', function (): void {
    $tables = ['roles', 'settings', 'revisions', 'audit_logs'];

    foreach ($tables as $table) {
        expect(Schema::hasTable($table))->toBeTrue();

        $status = DB::selectOne('SHOW TABLE STATUS WHERE Name = ?', [$table]);

        expect($status->Engine)->toBe('InnoDB')
            ->and($status->Collation)->toBe('utf8mb4_unicode_ci');
    }

    expect(Schema::hasColumns('users', ['role_id', 'is_active']))->toBeTrue();
})->group('TG-DB-01');

test('HTML temizleyici kapsayıcıdan önbellek dizini ile gelir', function (): void {
    $sanitizer = app(HtmlSanitizer::class);

    expect($sanitizer)->toBe(app(HtmlSanitizer::class))
        ->and($sanitizer->sanitize('<p onclick="x()">a</p>'))->toBe('<p>a</p>')
        ->and(is_dir(storage_path('framework/cache/htmlpurifier')))->toBeTrue();
})->group('TG-SEC-08');
