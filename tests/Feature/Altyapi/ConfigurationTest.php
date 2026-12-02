<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageManagerInterface;

test('uygulama Türkçe ve UTC, gösterim Europe/Istanbul', function (): void {
    expect(config('app.locale'))->toBe('tr')
        ->and(config('app.faker_locale'))->toBe('tr_TR')
        ->and(config('app.timezone'))->toBe('UTC')
        ->and(config('app.display_timezone'))->toBe('Europe/Istanbul')
        ->and(date_default_timezone_get())->toBe('UTC');
});

test('veritabanı bağlantısı utf8mb4_unicode_ci, InnoDB ve UTC kullanır', function (): void {
    $row = DB::selectOne('select @@character_set_connection as charset, @@collation_connection as collation, @@session.time_zone as tz, @@default_storage_engine as engine');

    expect($row->charset)->toBe('utf8mb4')
        ->and($row->collation)->toBe('utf8mb4_unicode_ci')
        ->and($row->tz)->toBe('+00:00')
        ->and($row->engine)->toBe('InnoDB');
})->group('TG-DB-01');

test('tablolar InnoDB ve utf8mb4_unicode_ci ile oluşturulur', function (): void {
    $tables = DB::select('select table_name as name, engine, table_collation as collation from information_schema.tables where table_schema = database()');

    expect($tables)->not->toBeEmpty();

    foreach ($tables as $table) {
        expect($table->engine)->toBe('InnoDB', $table->name)
            ->and($table->collation)->toBe('utf8mb4_unicode_ci', $table->name);
    }
})->group('TG-DB-01');

test('parolalar Argon2id ile özetlenir', function (): void {
    expect(config('hashing.driver'))->toBe('argon2id')
        ->and(Hash::make('çok-gizli-bir-parola'))->toStartWith('$argon2id$');
})->group('TG-SEC-01');

test('oturum çerezi 12 saat (720 dk), Secure, HttpOnly ve SameSite=Lax', function (): void {
    expect(config('session.lifetime'))->toBe(720)
        ->and(config('session.secure'))->toBeTrue()
        ->and(config('session.http_only'))->toBeTrue()
        ->and(config('session.same_site'))->toBe('lax');
})->group('TG-SEC-04');

test('medya diski public/media altındadır ve /media adresinden sunulur', function (): void {
    expect(config('filesystems.disks.media.root'))->toBe(public_path('media'))
        ->and(Storage::disk('media')->url('ses/ornek.mp3'))->toBe('/media/ses/ornek.mp3')
        ->and(config('filesystems.links'))->toBe([]);
})->group('TG-ENV-08');

test('görsel işleme Imagick sürücüsüyle ve EXIF temizlenerek yapılır', function (): void {
    /** @var ImageManager $manager */
    $manager = app(ImageManagerInterface::class);

    expect($manager)->toBeInstanceOf(ImageManager::class)
        ->and($manager->driver)->toBeInstanceOf(ImagickDriver::class)
        ->and($manager->driver->config()->strip)->toBeTrue();
})->group('TG-APP-19');
