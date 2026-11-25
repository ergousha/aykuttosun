<?php

declare(strict_types=1);

use App\Domain\Audit\AuditAction;
use App\Domain\Content\ContentType;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Domain\Operations\OperationSettings;
use App\Exceptions\TrashActionFailed;
use App\Filament\Pages\Trash;
use App\Models\Article;
use App\Models\AuditLog;
use App\Models\Book;
use App\Models\BookSeries;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Revision;
use App\Models\User;
use App\Support\Trash\TrashBin;
use App\Support\Trash\TrashItem;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Content\ContentFixtures;
use Tests\Support\Events\EventFixtures;
use Tests\Support\Kulliyat\KulliyatFixtures;
use Tests\Support\Media\CreatesMedia;

/*
| Çöp Kutusu (İG §3, TG-DB-10, plan §6; docs/kararlar.md K-D3-03): bütün içerik türleri ve medya tek ekranda; geri
| yükleme Editör + Admin, kalıcı silme yalnızca Admin; saklama süresi dolan kayıtlar zamanlayıcıyla kalıcı silinir.
*/

beforeEach(function (): void {
    Storage::fake('media');
    Filament::setCurrentPanel('panel');
});

function trashedArticle(string $title = 'Silinen Yazı'): Article
{
    /** @var Article $article */
    $article = ContentFixtures::make(ContentType::Makale, $title);
    $article->delete();

    return $article;
}

test('bütün içerik türleri ve medya tek listede, en son silinen önce; tür süzgeci ve Türkçe arama', function (): void {
    foreach (ContentType::cases() as $type) {
        ContentFixtures::make($type, 'Silinen '.$type->label())->delete();
        $this->travel(1)->minutes();
    }

    CreatesMedia::make(MediaType::Image, attributes: ['title' => 'Silinen görsel'])->delete();
    ContentFixtures::make(ContentType::Makale, 'Silinmeyen yazı');

    $bin = app(TrashBin::class);
    $items = $bin->items();
    $keys = $items->map(fn (TrashItem $item): string => $item->type->key)->all();

    expect($items)->toHaveCount(count(ContentType::cases()) + 1)
        ->and($keys[0])->toBe('medya')
        ->and(collect($keys)->sort()->values()->all())->toBe(collect([...array_map(fn (ContentType $type): string => $type->value, ContentType::cases()), 'medya'])->sort()->values()->all())
        ->and($bin->count())->toBe(count(ContentType::cases()) + 1)
        ->and($bin->items('makale')->sole()->title)->toBe('Silinen Makale')
        ->and($bin->items(null, 'SİLİNEN ŞİİR')->sole()->type->key)->toBe('siir')
        ->and($bin->items(null, 'silinen siir')->sole()->type->key)->toBe('siir');

    $article = $bin->items('makale')->sole();

    expect($article->purgeAt->equalTo($article->deletedAt->addDays(30)))->toBeTrue();
})->group('TG-DB-10');

test('Editör geri yükler ama kalıcı silemez; Admin kalıcı siler', function (): void {
    $editor = User::factory()->editor()->create();
    $admin = User::factory()->admin()->create();
    $bin = app(TrashBin::class);
    $article = trashedArticle();
    $record = $bin->find('makale:'.$article->id);

    expect($bin->canRestore($editor, $record))->toBeTrue()
        ->and($bin->canForceDelete($editor, $record))->toBeFalse()
        ->and(fn () => $bin->forceDelete($editor, $record))->toThrow(TrashActionFailed::class, 'yalnızca Yönetici');

    $bin->restore($editor, $record);
    expect(Article::query()->find($article->id))->not->toBeNull();

    $article->delete();
    $bin->forceDelete($admin, $bin->find('makale:'.$article->id));

    expect(Article::withTrashed()->find($article->id))->toBeNull()
        ->and($bin->find('makale:'.$article->id))->toBeNull()
        ->and($bin->find('bilinmeyen:1'))->toBeNull()
        ->and($bin->find('makale:abc'))->toBeNull();
})->group('TG-DB-10', 'TG-APP-01');

test('Çöp Kutusu ekranı: Editör geri yükler, kalıcı silme düğmesini görmez', function (): void {
    $article = trashedArticle('Geri Gelecek Yazı');
    $this->actingAs(User::factory()->editor()->create());

    $this->get(Trash::getUrl())->assertOk()->assertSee('data-test="cop-kutusu-sayfasi"', false);

    Livewire::test(Trash::class)
        ->assertSee('Geri Gelecek Yazı')
        ->assertTableActionHidden('forceDelete', 'makale:'.$article->id)
        ->assertActionHidden('retention')
        ->callTableAction('restore', 'makale:'.$article->id)
        ->assertNotified('1 kayıt geri yüklendi')
        ->assertDontSee('Geri Gelecek Yazı');

    expect(Article::query()->find($article->id))->not->toBeNull()
        ->and(AuditLog::query()->where('action', AuditAction::Restore)->where('auditable_id', $article->id)->exists())->toBeTrue();
})->group('TG-DB-10', 'TG-APP-01');

test('Admin kalıcı siler: medya bağı kalkar, sürüm geçmişi kalır, denetim kaydı yazılır', function (): void {
    $article = ContentFixtures::make(ContentType::Makale, 'Kalıcı Silinecek');
    $media = CreatesMedia::make(MediaType::Pdf);
    $article->syncMedia(MediaRole::Pdf, $media);
    $article->delete();
    $revisions = Revision::query()->where('revisionable_id', $article->id)->count();

    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(Trash::class)
        ->callTableAction('forceDelete', 'makale:'.$article->id)
        ->assertNotified('1 kayıt kalıcı olarak silindi');

    expect(Article::withTrashed()->find($article->id))->toBeNull()
        ->and($media->usages()->count())->toBe(0)
        ->and(Revision::query()->where('revisionable_id', $article->id)->count())->toBe($revisions)
        ->and(AuditLog::query()->where('action', AuditAction::ForceDelete)->where('auditable_id', $article->id)->exists())->toBeTrue();
})->group('TG-DB-10', 'TG-DB-09', 'TG-SEC-06');

test('kalıcı silinemeyen kayıt Türkçe hata bildirimiyle atlanır, diğerleri silinir', function (): void {
    $series = KulliyatFixtures::series(['title' => 'Eserli Seri']);
    $book = KulliyatFixtures::book($series, ['title' => 'Çöpteki Eser']);
    $book->delete();
    $series->delete();
    $article = trashedArticle('Silinebilen yazı');

    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(Trash::class)
        ->callTableBulkAction('forceDeleteSelected', ['kulliyat-serisi:'.$series->id, 'makale:'.$article->id])
        ->assertNotified('Bazı kayıtlar işlenemedi');

    expect(BookSeries::withTrashed()->find($series->id))->not->toBeNull()
        ->and(Article::withTrashed()->find($article->id))->toBeNull();
})->group('TG-DB-10');

test('Admin saklama süresini değiştirir; süre 1–365 gün', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(Trash::class)
        ->callAction('retention', ['days' => 45])
        ->assertNotified('Saklama süresi 45 gün olarak kaydedildi');

    expect(settings(OperationSettings::TRASH_RETENTION_DAYS))->toBe(45)
        ->and(app(TrashBin::class)->retentionDays())->toBe(45);

    Livewire::test(Trash::class)
        ->callAction('retention', ['days' => 0])
        ->assertHasFormErrors(['days']);
})->group('TG-DB-10');

test('süresi dolan kayıtlar kalıcı silinir: önce eser sonra seri, dosyalar diskten kalkar; yenileri kalır', function (): void {
    settings()->set(OperationSettings::TRASH_RETENTION_DAYS, 30);
    $series = KulliyatFixtures::series(['title' => 'Eski Seri']);
    $book = KulliyatFixtures::book($series, ['title' => 'Eski Eser']);
    $media = CreatesMedia::make(MediaType::Pdf);
    Storage::disk('media')->put($media->path, 'pdf');
    $old = trashedArticle('Eski yazı');
    $book->delete();
    $series->delete();
    $media->delete();

    $this->travel(31)->days();
    $recent = trashedArticle('Yeni yazı');

    $result = app(TrashBin::class)->purgeExpired();

    expect($result->deleted)->toBe(4)
        ->and($result->skipped)->toBe(0)
        ->and($result->completed)->toBeTrue()
        ->and($result->byType)->toBe(['makale' => 1, 'eser' => 1, 'kulliyat-serisi' => 1, 'medya' => 1])
        ->and(Article::withTrashed()->find($old->id))->toBeNull()
        ->and(Article::withTrashed()->find($recent->id))->not->toBeNull()
        ->and(Book::withTrashed()->find($book->id))->toBeNull()
        ->and(BookSeries::withTrashed()->find($series->id))->toBeNull()
        ->and(Storage::disk('media')->exists($media->path))->toBeFalse()
        ->and(AuditLog::query()->where('action', AuditAction::ForceDelete)->whereNull('user_id')->count())->toBe(4)
        ->and($result->summary())->toBe('4 kayıt kalıcı silindi, 0 kayıt silinemedi.');
})->group('TG-DB-10', 'TG-SEC-06');

test('temizlik süre sınırına takılırsa durur, kalanı sonraki çalışmada', function (): void {
    trashedArticle('Bir');
    trashedArticle('İki');
    $this->travel(40)->days();

    $result = app(TrashBin::class)->purgeExpired(deadline: microtime(true) - 1);

    expect($result->completed)->toBeFalse()
        ->and($result->deleted)->toBe(0)
        ->and(app(TrashBin::class)->purgeExpired()->deleted)->toBe(2);
})->group('TG-DB-10');

test('çöp kutusu temizliği saatte bir, süreç başlatmadan zamanlanır', function (): void {
    $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => $event->description === 'trash-purge');

    expect($event)->toBeInstanceOf(CallbackEvent::class)
        ->and($event->getExpression())->toBe('30 * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();

    trashedArticle();
    $this->travel(31)->days();
    $event->run(app());

    expect(app(TrashBin::class)->count())->toBe(0);
})->group('TG-DB-10', 'TG-ARC-01');

test('çöp kutusundaki etkinlik başvurularıyla geri gelir; kalıcı silinince başvuruları da silinir (K-DE-04)', function (): void {
    EventFixtures::consent();
    $admin = User::factory()->admin()->create();
    $event = Event::factory()->published()->create(['title' => 'Silinen Ders']);
    EventRegistration::factory()->for($event)->phone(1)->consented()->create();
    EventRegistration::factory()->for($event)->phone(2)->consented()->approved()->create();
    $event->delete();

    $bin = app(TrashBin::class);
    $item = $bin->items('etkinlik')->sole();
    expect($item->title)->toBe('Silinen Ders');

    $bin->restore($admin, $bin->find($item->key()));
    expect(Event::query()->findOrFail($event->id)->approvedCount())->toBe(1)
        ->and(EventRegistration::query()->where('event_id', $event->id)->count())->toBe(2);

    $event->refresh()->delete();
    $bin->forceDelete($admin, $bin->find('etkinlik:'.$event->id));

    expect(Event::withTrashed()->find($event->id))->toBeNull()
        ->and(EventRegistration::query()->where('event_id', $event->id)->count())->toBe(0);
})->group('TG-DB-10', 'TG-SEC-15');
