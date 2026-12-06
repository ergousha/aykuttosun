<?php

declare(strict_types=1);

use App\Domain\Content\ContentOrder;
use App\Domain\Content\ContentType;
use App\Domain\Media\MediaRole;
use App\Domain\Poetry\PoemCategory;
use App\Domain\Publishing\ContentStatus;
use App\Models\Media;
use App\Models\Poem;
use App\Models\Revision;
use App\Models\User;
use App\Policies\PoemPolicy;
use App\Support\DailyWisdom\ShowcaseCard;
use Database\Seeders\Modules\PoemSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CommitsForFullText;

uses(CommitsForFullText::class);

test('metin kayıtta normalleşir: CRLF, satır sonu boşlukları, art arda boş satırlar; mısralar korunur', function (): void {
    $poem = Poem::query()->create([
        'title' => 'Hâl Gelince Dil Susar',
        'body' => "\r\n  Hâl gelince dil susar,   \r\nSöz kesilir nâ-tüvân.\r\n\r\n\r\n\r\nBir nazar kâfi gelir,\rBin kelâma bî-güman.\n\n",
        'signature' => "  Aykut Tosun \r\n02.09.2026\r\n",
    ]);

    expect($poem->body)->toBe("Hâl gelince dil susar,\nSöz kesilir nâ-tüvân.\n\nBir nazar kâfi gelir,\nBin kelâma bî-güman.")
        ->and($poem->signature)->toBe("Aykut Tosun\n02.09.2026")
        ->and($poem->poem()->summary())->toBe('2 kıta, 4 mısra')
        ->and($poem->fullText()->stanzaCount())->toBe(3)
        ->and($poem->refresh()->body)->toBe("Hâl gelince dil susar,\nSöz kesilir nâ-tüvân.\n\nBir nazar kâfi gelir,\nBin kelâma bî-güman.");

    $poem->update(['signature' => " \n "]);

    expect($poem->refresh()->signature)->toBeNull()
        ->and($poem->signatureText())->toBeNull()
        ->and($poem->renderedPoem())->toBe("<p>Hâl gelince dil susar,\nSöz kesilir nâ-tüvân.</p><p>Bir nazar kâfi gelir,\nBin kelâma bî-güman.</p>");
})->group('TG-APP-10');

test('slug başlıktan Türkçe dönüşümle üretilir, benzersizdir ve başlık değişince korunur', function (): void {
    $first = Poem::query()->create(['title' => 'Hak Aşıkları Gece Uyur Mu?', 'body' => 'a']);
    $second = Poem::query()->create(['title' => 'Hak Aşıkları Gece Uyur Mu?', 'body' => 'b']);
    $first->update(['title' => 'Başka']);

    expect($first->refresh()->slug)->toBe('hak-asiklari-gece-uyur-mu')
        ->and($second->slug)->toBe('hak-asiklari-gece-uyur-mu-2')
        ->and($first->path())->toBe('/siir/hak-asiklari-gece-uyur-mu');
})->group('TG-APP-08');

test('sırası verilmeyen yeni şiir listenin sonuna eklenir', function (): void {
    $a = Poem::query()->create(['title' => 'A', 'body' => 'a']);
    $b = Poem::query()->create(['title' => 'B', 'body' => 'b', 'sort_order' => 7]);
    $b->delete();
    $c = Poem::query()->create(['title' => 'C', 'body' => 'c']);

    expect($a->sort_order)->toBe(1)
        ->and($b->sort_order)->toBe(7)
        ->and($c->sort_order)->toBe(8);
});

test('arama: başlık ve şiirin tüm metni; Türkçe büyük/küçük harf ve şapka farkı gözetilmez', function (string $query): void {
    $this->commitForFullTextSearch('poems');

    $poem = Poem::query()->create([
        'title' => 'Sır Söz İle Ölür',
        'body' => "Sır dediğin her lisâna açılmaz bir derûn imiş,\nSînesinde saklayanla Hakk arasında bir nûr.\n\nSon kıtada İRFÂN ile ışıyan gönül,\nMÜNKESİR bir kalbe yâr olur.",
        'signature' => 'Aykut TOSUN / 13.09.2026',
        'status' => ContentStatus::Published,
        'published_at' => Carbon::now()->subDay(),
    ]);
    Poem::query()->create(['title' => 'Başka Şiir', 'body' => 'Hiç ilgisi olmayan bir mısra']);

    expect(Poem::query()->search($query)->pluck('id')->all())->toBe([$poem->id]);
})->with(['irfan', 'İRFÂN', 'irfân', 'münkesir kalbe', 'derun', 'SIR SÖZ', 'tosun', 'lisana'])->group('TG-DB-06');

test('arama metni başlık, şiir ve imzayı normalleştirilmiş olarak içerir', function (): void {
    $poem = Poem::query()->create(['title' => 'Edeb Yâ Hû', 'body' => "Ey tâlibim,\nİkrârın", 'signature' => 'Aykut TOSUN']);

    expect($poem->search_text)->toBe('edeb ya hu ey talibim ikrarın aykut tosun');
})->group('TG-DB-06');

test('her kayıt sürüm yazar; eski sürüme dönmek metni geri getirir, yayın durumu ve adres korunur', function (): void {
    $poem = Poem::query()->create([
        'title' => 'Miraç',
        'body' => "İlk mısra\nİkinci mısra",
        'status' => ContentStatus::Published,
        'published_at' => Carbon::now()->subDay(),
    ]);
    $first = $poem->latestRevision();

    $poem->update(['body' => "Değişmiş mısra\n\nYeni kıta", 'signature' => 'Aykut TOSUN']);

    expect($poem->revisionChanges($first))->toBe(['body', 'signature']);

    $poem->restoreRevision($first);
    $poem->refresh();

    expect($poem->body)->toBe("İlk mısra\nİkinci mısra")
        ->and($poem->signature)->toBeNull()
        ->and($poem->status)->toBe(ContentStatus::Published)
        ->and($poem->slug)->toBe('mirac')
        ->and($poem->revisions()->count())->toBe(3)
        ->and($poem->latestRevision()?->event)->toBe(Revision::EVENT_RESTORED);
})->group('TG-APP-04');

test('içerik türü siir: morph takma adı ve medya sahibi adı', function (): void {
    $poem = Poem::query()->create(['title' => 'Miraç', 'body' => 'a']);

    expect($poem->getMorphClass())->toBe('siir')
        ->and($poem->mediaOwnerLabel())->toBe('Miraç');
});

test('policy: etkin Editör ve Admin yönetir, kalıcı silme yalnızca Admin; pasif kullanıcı hiçbir şey', function (): void {
    $poem = Poem::query()->create(['title' => 'A', 'body' => 'a']);
    $editor = User::factory()->editor()->create();
    $admin = User::factory()->admin()->create();
    $inactive = User::factory()->editor()->inactive()->create();

    foreach (['viewAny', 'create', 'reorder', 'deleteAny', 'restoreAny'] as $ability) {
        expect($editor->can($ability, Poem::class))->toBeTrue()
            ->and($admin->can($ability, Poem::class))->toBeTrue()
            ->and($inactive->can($ability, Poem::class))->toBeFalse();
    }

    foreach (['view', 'update', 'delete', 'restore'] as $ability) {
        expect($editor->can($ability, $poem))->toBeTrue()
            ->and($inactive->can($ability, $poem))->toBeFalse();
    }

    expect($editor->can('forceDelete', $poem))->toBeFalse()
        ->and($editor->can('forceDeleteAny', Poem::class))->toBeFalse()
        ->and($admin->can('forceDelete', $poem))->toBeTrue()
        ->and($admin->can('forceDeleteAny', Poem::class))->toBeTrue()
        ->and(Gate::getPolicyFor(Poem::class))->toBeInstanceOf(PoemPolicy::class);
})->group('TG-APP-01');

test('tohum: eski şiirler sırasıyla yayında, biri sesli, bir taslak; ikinci çalıştırma kopya üretmez ve düzenlemeyi korur', function (): void {
    Storage::fake('media', ['url' => '/media']);

    $this->seed(PoemSeeder::class);

    $audio = Poem::query()->where('slug', PoemSeeder::AUDIO_SLUG)->sole();
    $draft = Poem::query()->where('slug', PoemSeeder::DRAFT_SLUG)->sole();

    expect(Poem::query()->count())->toBe(13)
        ->and(Poem::visible()->count())->toBe(12)
        ->and(Poem::forListing()->pluck('slug')->first())->toBe('edeb-ya-hu')
        ->and(Poem::query()->visible()->ordered()->pluck('slug')->first())->toBe('sadakat-andi')
        ->and($audio->hasMediaFor(MediaRole::Audio))->toBeTrue()
        ->and($audio->signature)->toBe("Aykut TOSUN\n16.11.2026")
        ->and($audio->published_at?->setTimezone('Europe/Istanbul')->format('Y-m-d H:i'))->toBe('2026-11-16 12:00')
        ->and($draft->status)->toBe(ContentStatus::Draft);

    Poem::setListOrder(ContentOrder::Manual);
    expect(Poem::forListing()->pluck('slug')->first())->toBe('sadakat-andi');
    Poem::setListOrder(ContentOrder::Date);

    $audio->update(['title' => 'Editörün başlığı']);
    $audio->syncMedia(MediaRole::Audio, null);
    Poem::query()->where('slug', 'mirac')->sole()->delete();

    $this->seed(PoemSeeder::class);

    expect(Poem::withTrashed()->count())->toBe(13)
        ->and(Media::query()->count())->toBe(1)
        ->and($audio->refresh()->title)->toBe('Editörün başlığı')
        ->and($audio->hasMediaFor(MediaRole::Audio))->toBeFalse()
        ->and(Poem::query()->where('slug', 'mirac')->exists())->toBeFalse();
})->group('TG-DB-03');

test('tohum üretimde şiir eklemez', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    try {
        $this->seed(PoemSeeder::class);
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
    }

    expect(Poem::withTrashed()->count())->toBe(0);
});

test('varsayılan kategori Şiir dir; vitrin kartı etiketi kategoriye göre Şiir, Nutuk veya Hikmet döner', function (): void {
    $siir = Poem::query()->create(['title' => 'Şiir', 'body' => 'a', 'status' => ContentStatus::Published, 'published_at' => Carbon::now()->subDay()]);
    $nutuk = Poem::query()->create(['title' => 'Nutuk', 'category' => PoemCategory::Nutuk, 'body' => 'b', 'status' => ContentStatus::Published, 'published_at' => Carbon::now()->subDay()]);
    $hikmet = Poem::query()->create(['title' => 'Hikmet', 'category' => PoemCategory::Hikmet, 'body' => 'c', 'status' => ContentStatus::Published, 'published_at' => Carbon::now()->subDay()]);

    expect($siir->category)->toBe(PoemCategory::Siir)
        ->and(Poem::forListing(PoemCategory::Siir)->pluck('id')->all())->toBe([$siir->id])
        ->and(Poem::forDivanListing()->pluck('id')->all())->toBe([$hikmet->id, $nutuk->id])
        ->and(ShowcaseCard::fromModel(ContentType::Siir, $siir)?->label())->toBe('Şiir')
        ->and(ShowcaseCard::fromModel(ContentType::Siir, $nutuk)?->label())->toBe('Nutuk')
        ->and(ShowcaseCard::fromModel(ContentType::Siir, $hikmet)?->label())->toBe('Hikmet');

    Poem::setListOrder(ContentOrder::Manual);
    expect(Poem::forDivanListing()->pluck('id')->all())->toBe([$nutuk->id, $hikmet->id]);
})->group('TG-APP-10');

test('siteOrdered ve visibleNeighbours aktif sıralama düzenini ve kategoriyi izler', function (): void {
    $oldest = Poem::query()->create([
        'title' => 'En Eski',
        'body' => 'a',
        'written_at' => '2025-01-01',
        'sort_order' => 1,
        'status' => ContentStatus::Published,
        'published_at' => Carbon::parse('2026-01-01 10:00:00'),
    ]);
    $middle = Poem::query()->create([
        'title' => 'Orta',
        'body' => 'b',
        'written_at' => null,
        'sort_order' => 3,
        'status' => ContentStatus::Published,
        'published_at' => Carbon::parse('2026-03-01 10:00:00'),
    ]);
    $newest = Poem::query()->create([
        'title' => 'En Yeni',
        'body' => 'c',
        'written_at' => '2026-06-01',
        'sort_order' => 2,
        'status' => ContentStatus::Published,
        'published_at' => Carbon::parse('2026-02-01 10:00:00'),
    ]);
    Poem::query()->create([
        'title' => 'Farklı Kategori',
        'category' => PoemCategory::Nutuk,
        'body' => 'd',
        'written_at' => '2026-07-01',
        'status' => ContentStatus::Published,
        'published_at' => Carbon::parse('2026-07-01 10:00:00'),
    ]);

    expect(Poem::listOrder())->toBe(ContentOrder::Date)
        ->and(Poem::forListing(PoemCategory::Siir)->pluck('id')->all())->toBe([$newest->id, $middle->id, $oldest->id])
        ->and($middle->previousVisible()?->id)->toBe($newest->id)
        ->and($middle->nextVisible()?->id)->toBe($oldest->id);

    Poem::setListOrder(ContentOrder::Manual);

    expect(Poem::listOrder())->toBe(ContentOrder::Manual)
        ->and(Poem::forListing(PoemCategory::Siir)->pluck('id')->all())->toBe([$oldest->id, $newest->id, $middle->id])
        ->and($newest->previousVisible()?->id)->toBe($oldest->id)
        ->and($newest->nextVisible()?->id)->toBe($middle->id);
})->group('TG-APP-10');
