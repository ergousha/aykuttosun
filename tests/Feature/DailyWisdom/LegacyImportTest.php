<?php

declare(strict_types=1);

use App\Domain\Media\MediaRole;
use App\Domain\Sayings\SimilarityThreshold;
use App\Models\DailyWisdomEntry;
use App\Models\Hadith;
use App\Models\Saying;
use App\Models\Verse;
use App\Support\DailyWisdom\DailyWisdom;
use App\Support\DailyWisdom\LegacyWisdomImport;
use Database\Seeders\Modules\GunlukHikmetSeeder;
use Database\Seeders\Modules\SozlerSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->legacy = app(LegacyWisdomImport::class)->read(database_path('legacy/data.js'));
});

test('eski sitenin sözleri ve günün sözü kayıpsız aktarılır, sırası korunur, ikinci aktarım kopya üretmez', function (): void {
    $import = app(LegacyWisdomImport::class);

    expect($this->legacy['sozler'])->toHaveCount(54)->and($this->legacy['gununSozu'])->toBeString();

    $sayings = $import->sayings($this->legacy['sozler']);
    $daily = $import->saying($this->legacy['gununSozu']);

    expect(array_map(fn (Saying $saying): string => $saying->text, $sayings))->toBe($this->legacy['sozler'])
        ->and(Saying::query()->orderBy('sort_order')->pluck('text')->all())->toBe([...$this->legacy['sozler'], $this->legacy['gununSozu']])
        ->and($daily->text)->toBe($this->legacy['gununSozu'])
        ->and(Saying::query()->visible()->count())->toBe(55);

    $import->sayings($this->legacy['sozler']);
    $import->saying($this->legacy['gununSozu']);

    expect(Saying::query()->count())->toBe(55);
})->group('TG-APP-11');

test('eski günün âyeti ve hadisi alanlara kayıpsız aktarılır', function (): void {
    $import = app(LegacyWisdomImport::class);
    $verse = $import->verse($this->legacy['ayet']);
    $hadith = $import->hadith($this->legacy['hadis']);

    expect($verse->text)->toBe($this->legacy['ayet']['metin'])
        ->and($verse->source_label)->toBe($this->legacy['ayet']['kaynak'])
        ->and($verse->legacy_source)->toBe($this->legacy['ayet']['kaynak'])
        // Değerler data.js'in eşitlendiği güne göre değişir (D4 yeniden eşitler, K-D4-01): beklenti veriden.
        ->and($verse->surah_name)->toBe(Verse::sourceAttributes($this->legacy['ayet']['kaynak'])['surah_name'])
        ->and($verse->ayah)->toBe(Verse::sourceAttributes($this->legacy['ayet']['kaynak'])['ayah'])
        ->and($verse->ayah)->not->toBeNull()
        ->and($hadith->intro)->toBe($this->legacy['hadis']['giris'] === '' ? null : $this->legacy['hadis']['giris'])
        ->and($hadith->text)->toBe($this->legacy['hadis']['metin'])
        ->and($hadith->source)->toBe($this->legacy['hadis']['kaynak'])
        ->and($import->verse($this->legacy['ayet'])->id)->toBe($verse->id)
        ->and($import->hadith($this->legacy['hadis'])->id)->toBe($hadith->id);
})->group('TG-APP-06');

test('eksik veya bozuk eski veri dosyası boş sonuç verir', function (): void {
    $import = app(LegacyWisdomImport::class);
    $broken = tempnam(sys_get_temp_dir(), 'td');
    file_put_contents($broken, 'window.TD = {bozuk');

    expect($import->read('/olmayan/data.js'))->toBe(['ayet' => null, 'hadis' => null, 'sozler' => [], 'gununSozu' => null])
        ->and($import->read($broken)['sozler'])->toBe([]);

    unlink($broken);
});

test('tohumlar idempotenttir: ikinci çalıştırma kopya üretmez, editörün değiştirdiği söz geri gelmez', function (): void {
    Storage::fake('media', ['url' => '/media']);
    $this->travelTo(Carbon::parse('2026-11-24 10:00', 'Europe/Istanbul'));

    $this->seed([GunlukHikmetSeeder::class, SozlerSeeder::class]);

    $counts = fn (): array => [Verse::query()->withTrashed()->count(), Hadith::query()->withTrashed()->count(), Saying::query()->withTrashed()->count(), DailyWisdomEntry::query()->count()];
    $first = $counts();
    $today = DailyWisdomEntry::query()->whereDate('date', '2026-11-24')->sole();

    expect($first[0])->toBeGreaterThan(5)
        ->and($first[1])->toBeGreaterThan(2)
        ->and($first[2])->toBe(55)
        ->and($first[3])->toBe(8)
        ->and($today->verse?->text)->toBe($this->legacy['ayet']['metin'])
        ->and($today->hadith?->text)->toBe($this->legacy['hadis']['metin'])
        ->and($today->saying?->text)->toBe($this->legacy['gununSozu'])
        ->and(Saying::query()->orderBy('sort_order')->first()?->mediaIdsFor(MediaRole::Audio))->toHaveCount(1)
        ->and(settings(SimilarityThreshold::KEY))->toBe(SimilarityThreshold::DEFAULT)
        ->and(app(DailyWisdom::class)->forDate('2026-11-24')->saying?->text)->toBe($this->legacy['gununSozu']);

    Saying::query()->orderBy('sort_order')->first()?->update(['text' => 'Editörün düzelttiği söz.']);
    $this->seed([GunlukHikmetSeeder::class, SozlerSeeder::class]);

    expect($counts())->toBe($first)
        ->and(Saying::query()->where('text', $this->legacy['sozler'][0])->exists())->toBeFalse();
});

test('üretimde örnek veri tohumlanmaz; yalnızca eşik varsayılanı yazılır', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    // db:seed üretimde onay sorar; tohumlar doğrudan çalıştırılır.
    foreach ([GunlukHikmetSeeder::class, SozlerSeeder::class] as $seeder) {
        app($seeder)->setContainer(app())->__invoke();
    }

    expect(Verse::query()->count())->toBe(0)
        ->and(Saying::query()->count())->toBe(0)
        ->and(settings(SimilarityThreshold::KEY))->toBe(SimilarityThreshold::DEFAULT);
});
