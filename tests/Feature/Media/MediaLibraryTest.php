<?php

declare(strict_types=1);

use App\Domain\Audit\AuditAction;
use App\Domain\Media\MediaFormat;
use App\Domain\Media\MediaInUse;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaStatus;
use App\Domain\Media\MediaType;
use App\Domain\Media\RejectedUpload;
use App\Filament\Resources\Media\Schemas\MediaForm;
use App\Models\AuditLog;
use App\Models\Media;
use App\Models\Mediable;
use App\Models\User;
use App\Support\Media\MediaUploader;
use App\Support\PageCache\PageCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Media\CreatesMedia;
use Tests\Support\Media\MediaFixtures;
use Tests\Support\Models\TestArticle;

beforeEach(function (): void {
    Storage::fake('media', ['url' => '/media']);
    Storage::fake('local');
});

test('roldeki medya sırasıyla bağlanır; tek dosyalık rol yalnızca ilkini alır', function (): void {
    $article = TestArticle::query()->create(['title' => 'Makale']);
    [$a, $b, $c] = [CreatesMedia::make(), CreatesMedia::make(), CreatesMedia::make()];
    $audio = CreatesMedia::make(MediaType::Audio);

    $article->syncMedia(MediaRole::Image, [$c->id, (string) $a->id, $b, $a->id]);
    $article->syncMedia(MediaRole::Cover, [$b->id, $c->id]);
    $article->syncMedia(MediaRole::Audio, $audio);

    expect($article->mediaIdsFor(MediaRole::Image))->toBe([$c->id, $a->id, $b->id])
        ->and($article->mediaIdsFor(MediaRole::Cover))->toBe([$b->id])
        ->and($article->firstMedia(MediaRole::Audio)?->id)->toBe($audio->id)
        ->and($article->hasMediaFor(MediaRole::Pdf))->toBeFalse()
        ->and($article->getMedia(MediaRole::Image)->pluck('id')->all())->toBe([$c->id, $a->id, $b->id]);

    $article->attachMedia(MediaRole::Image, $a);
    $article->attachMedia(MediaRole::Image, CreatesMedia::make());
    $article->detachMedia(MediaRole::Image, $c);
    $article->detachMedia(MediaRole::Cover);

    expect($article->mediaIdsFor(MediaRole::Image))->toHaveCount(3)
        ->and($article->mediaIdsFor(MediaRole::Image)[0])->toBe($a->id)
        ->and($article->mediaIdsFor(MediaRole::Cover))->toBe([]);

    $article->attachMedia(MediaRole::Cover, $c);
    $article->attachMedia(MediaRole::Cover, $a);
    expect($article->mediaIdsFor(MediaRole::Cover))->toBe([$a->id]);
})->group('TG-APP-19');

test('rol ile dosya türü uyuşmazsa veya medya yoksa bağlanmaz', function (): void {
    $article = TestArticle::query()->create(['title' => 'Makale']);
    $image = CreatesMedia::make();
    $deleted = CreatesMedia::make();
    $deleted->delete();

    expect(fn () => $article->syncMedia(MediaRole::Audio, $image))->toThrow(RejectedUpload::class, 'yalnızca Ses dosyası')
        ->and(fn () => $article->syncMedia(MediaRole::Cover, $deleted->id))->toThrow(RejectedUpload::class, 'bulunamadı')
        ->and(Mediable::query()->count())->toBe(0);
});

test('yüklü ilişki kullanılır; yalnızca yayımlanmış medya ziyaretçiye döner', function (): void {
    $article = TestArticle::query()->create(['title' => 'Makale']);
    $pending = CreatesMedia::make(MediaType::Audio, MediaStatus::Pending);
    $article->syncMedia(MediaRole::Audio, $pending);

    $loaded = TestArticle::query()->with('media.variants')->findOrFail($article->id);

    expect($loaded->relationLoaded('media'))->toBeTrue()
        ->and($loaded->getMedia(MediaRole::Audio)->pluck('id')->all())->toBe([$pending->id])
        ->and($loaded->getMedia(MediaRole::Audio, readyOnly: true))->toHaveCount(0)
        ->and($loaded->hasMediaFor(MediaRole::Audio))->toBeFalse()
        ->and($loaded->firstMedia(MediaRole::Audio))->toBeNull();

    $pending->forceFill(['status' => MediaStatus::Ready])->save();

    expect(TestArticle::query()->with('media')->findOrFail($article->id)->hasMediaFor(MediaRole::Audio))->toBeTrue();
})->group('TG-APP-21');

test('çöp kutusundaki medya içerikte görünmez', function (): void {
    $article = TestArticle::query()->create(['title' => 'Makale']);
    $media = CreatesMedia::make();
    $article->syncMedia(MediaRole::Cover, $media);
    $article->detachMedia(MediaRole::Cover);
    $media->delete();

    expect($article->firstMedia(MediaRole::Cover))->toBeNull()
        ->and(Media::withTrashed()->find($media->id)?->trashed())->toBeTrue();
});

test('kullanımdaki medya silinemez; kullanım listesi içerikleri gösterir', function (): void {
    $article = TestArticle::query()->create(['title' => 'Tefekkür Üzerine']);
    $media = CreatesMedia::make();
    $article->syncMedia(MediaRole::Cover, $media);

    expect($media->isInUse())->toBeTrue()
        ->and(fn () => $media->delete())->toThrow(MediaInUse::class, '1 içerikte kullanılıyor')
        ->and(fn () => $media->forceDelete())->toThrow(MediaInUse::class)
        ->and(Media::query()->find($media->id))->not->toBeNull();

    expect(MediaForm::usages($media))->toBe([[
        'type' => 'TestArticle',
        'title' => 'Tefekkür Üzerine',
        'role' => 'Kapak görseli',
        'url' => null,
        'trashed' => false,
    ]]);

    // Çöp kutusundaki içerik de geri yüklenebileceği için kullanım sayılır.
    $article->delete();
    expect($media->isInUse())->toBeTrue()
        ->and(MediaForm::usages($media)[0]['trashed'])->toBeTrue();

    // İçerik kalıcı silinince bağlar da silinir; medya artık silinebilir.
    $article->forceDelete();
    expect($media->isInUse())->toBeFalse()
        ->and($media->delete())->toBeTrue();
})->group('TG-APP-19');

test('sahibi artık olmayan bağ kullanım sayılmaz', function (): void {
    $media = CreatesMedia::make();
    Mediable::query()->create([
        'media_id' => $media->id,
        'mediable_type' => TestArticle::class,
        'mediable_id' => 999_999,
        'role' => MediaRole::Cover->value,
    ]);
    Mediable::query()->create([
        'media_id' => $media->id,
        'mediable_type' => 'App\\Models\\OlmayanModel',
        'mediable_id' => 1,
        'role' => MediaRole::Cover->value,
    ]);

    expect($media->usages()->count())->toBe(2)
        ->and($media->isInUse())->toBeFalse()
        ->and(MediaForm::usages($media))->toBe([]);
});

test('kalıcı silme dosyaları ve varyantları kaldırır; soft delete dosyalara dokunmaz', function (): void {
    $fixtures = new MediaFixtures;
    $media = app(MediaUploader::class)->upload($fixtures->jpeg(1000, 500), 'silinecek.jpg');
    $fixtures->cleanup();
    $files = $media->filePaths();

    expect($files)->toHaveCount(1 + $media->variants()->count());

    $media->delete();
    foreach ($files as $file) {
        expect(Storage::disk('media')->exists($file))->toBeTrue();
    }

    $media->restore();
    $media->forceDelete();

    expect(Storage::disk('media')->allFiles())->toBe([])
        ->and(Media::withTrashed()->count())->toBe(0)
        ->and(DB::table('media_variants')->count())->toBe(0);
})->group('TG-APP-19');

test('yayındaki içerikte kullanılan medya kaydedilince sayfa önbelleği geçersizleşir', function (): void {
    $cache = app(PageCache::class);
    $draft = TestArticle::query()->create(['title' => 'Taslak']);
    $published = TestArticle::query()->create(['title' => 'Yayında']);
    $published->publish();

    $draftMedia = CreatesMedia::make();
    $draftOnly = CreatesMedia::make();
    $unused = CreatesMedia::make();
    $draft->syncMedia(MediaRole::Cover, $draftOnly);
    $published->syncMedia(MediaRole::Cover, $draftMedia);

    $version = $cache->version();
    $unused->update(['alt' => 'Kullanılmıyor']);
    $draftOnly->update(['alt' => 'Taslakta']);
    expect($cache->version())->toBe($version);

    $draftMedia->update(['alt' => 'Yayında kullanılıyor']);
    expect($cache->version())->toBe($version + 1);

    // Bağ değişikliği de önbelleği geçersiz kılar.
    $published->syncMedia(MediaRole::Cover, $unused);
    expect($cache->version())->toBe($version + 2);

    // Aynı bağ tekrar kaydedilirse değişmez.
    $published->syncMedia(MediaRole::Cover, $unused);
    expect($cache->version())->toBe($version + 2);
})->group('TG-APP-24', 'TG-APP-19');

test('medya ekleme, düzenleme ve silme denetim kaydına yazılır; işleme alanları yazılmaz', function (): void {
    $this->actingAs(User::factory()->editor()->create());
    $media = CreatesMedia::make();
    $media->forceFill(['status' => MediaStatus::Failed, 'processing_error' => 'x'])->save();
    $media->update(['title' => 'Yeni başlık', 'alt' => 'Açıklama']);
    $media->delete();

    $logs = AuditLog::query()->where('auditable_type', Media::class)->orderBy('id')->get();

    expect($logs->pluck('action')->map(fn (AuditAction $action): string => $action->value)->all())
        ->toBe(['create', 'update', 'delete'])
        ->and($logs[1]->summary)->toBe(['fields' => ['alt', 'title']]);
})->group('TG-SEC-06');

test('medya yardımcıları', function (): void {
    $image = CreatesMedia::make(attributes: ['title' => null, 'original_name' => 'foto.jpg']);
    $audio = CreatesMedia::make(MediaType::Audio, attributes: ['duration' => 125]);
    $pdf = CreatesMedia::make(MediaType::Pdf, MediaStatus::Failed);

    expect($image->displayName())->toBe('foto.jpg')
        ->and($image->isImage())->toBeTrue()
        ->and($image->format())->toBe(MediaFormat::Jpeg)
        ->and($image->humanSize())->toBe('1,2 KB')
        ->and($image->thumbnailUrl())->toBe('/media/'.$image->path)
        ->and($audio->isAudio())->toBeTrue()
        ->and($audio->humanDuration())->toBe('2:05')
        ->and($audio->thumbnailUrl())->toBeNull()
        ->and($pdf->isPdf())->toBeTrue()
        ->and($pdf->url())->toBeNull()
        ->and(Media::query()->ofType(MediaType::Audio)->pluck('id')->all())->toBe([$audio->id])
        ->and(Media::query()->ready()->count())->toBe(2)
        ->and(Media::disk())->toBe('media');
});
