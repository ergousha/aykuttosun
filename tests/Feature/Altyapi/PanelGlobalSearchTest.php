<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\Media\MediaType;
use App\Domain\Site\ContactChannelType;
use App\Domain\Site\ContactGroup;
use App\Domain\Site\MenuLocation;
use App\Filament\Resources\AuditLogs\AuditLogResource;
use App\Filament\Resources\BlockedEmails\BlockedEmailResource;
use App\Filament\Resources\BlockedNumbers\BlockedNumberResource;
use App\Filament\Resources\ConsentTexts\ConsentTextResource;
use App\Filament\Resources\DailyWisdomEntries\DailyWisdomEntryResource;
use App\Filament\Resources\EventRegistrations\EventRegistrationResource;
use App\Filament\Resources\Members\MemberResource;
use App\Filament\Resources\Participants\ParticipantResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Article;
use App\Models\ContactChannel;
use App\Models\Menu;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\Livewire\GlobalSearch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Support\CommitsForFullText;
use Tests\Support\Content\ContentFixtures;
use Tests\Support\Media\CreatesMedia;

/*
| Panelin genel araması (docs/kararlar.md K-CD2-01): her kaynağın aranan alanları gerçek kolondur; içerik Türkçe
| normalleştirilmiş search_text'te aranır ("İRFÂN" = "irfan"); yetki policy'den gelir (editör yalnızca Admin'e açık
| kaynakların kayıtlarını görmez); çöp kutusundakiler sonuçta yoktur; gruplar panel menüsünün sırasıyla gelir.
*/

/** Genel aramaya bilerek kapalı kaynaklar (K-CD2-01). */
/** Etkinlik paketinin (D1) kişisel veri tutan kaynakları da kapalıdır (TG-SEC-13, K-D1-06). */
const GLOBAL_SEARCH_DISABLED_RESOURCES = [AuditLogResource::class, BlockedEmailResource::class, BlockedNumberResource::class, ConsentTextResource::class, DailyWisdomEntryResource::class, EventRegistrationResource::class, MemberResource::class, ParticipantResource::class, UserResource::class];

/** Testin yazdığı tablolar (FULLTEXT için işlem kapatılır; sonunda boşaltılır). */
const GLOBAL_SEARCH_TABLES = ['verses', 'hadiths', 'sayings', 'articles', 'essays', 'poems', 'press_publications', 'books', 'book_series', 'talk_series', 'pages', 'events', 'media', 'mediables', 'menus', 'contact_channels'];

/** İçerik grupları, panel menüsündeki sırayla (Günlük Hikmet, Yazılar, Külliyat, Sohbetler, Etkinlikler, Medya, Site). */
const GLOBAL_SEARCH_CONTENT_GROUPS = ['Âyetler', 'Hadisler', 'Makaleler', 'Denemeler', 'Şiirler', 'Sözler', 'Basında Yayımlananlar', 'Seriler', 'Eserler', 'Sohbet serileri', 'Etkinlikler', 'medya dosyaları', 'Sayfalar'];

/**
 * @return list<class-string<\Filament\Resources\Resource>>
 */
function panelResources(): array
{
    /** @var list<class-string<\Filament\Resources\Resource>> */
    return array_values(Filament::getPanel('panel')->getResources());
}

/**
 * @param  class-string<\Filament\Resources\Resource>  $resource
 */
function isGloballySearchable(string $resource): bool
{
    return (bool) new ReflectionProperty($resource, 'isGloballySearchable')->getValue();
}

/**
 * @return array<string, list<GlobalSearchResult>>|null grup → sonuçlar
 */
function globalSearch(User $user, string $query): ?array
{
    test()->actingAs($user);
    $results = Filament::getGlobalSearchProvider()->getResults($query);

    return $results?->getCategories()->map(static fn (iterable $group): array => array_values([...$group]))->all();
}

/**
 * @return array<string, list<string>> grup → sonuç başlıkları
 */
function globalSearchTitles(User $user, string $query): array
{
    return array_map(
        static fn (array $group): array => array_map(static fn (GlobalSearchResult $result): string => (string) $result->title, $group),
        globalSearch($user, $query) ?? [],
    );
}

test('her kaynağın genel aramada aranan alanları tablosunun gerçek kolonlarıdır (erişimci değil)', function (): void {
    $searchable = [];

    foreach (panelResources() as $resource) {
        if (! isGloballySearchable($resource)) {
            continue;
        }

        $searchable[] = $resource;
        $attributes = $resource::getGloballySearchableAttributes();
        /** @var Model $model */
        $model = new ($resource::getModel());

        expect($attributes)->not->toBeEmpty("{$resource} genel aramada; aranacak kolon vermeli");

        foreach ($attributes as $attribute) {
            $table = $model->getTable();
            $column = $attribute;

            if (str_contains($attribute, '.')) {
                $relation = (string) str($attribute)->beforeLast('.');
                $table = $model->{$relation}()->getRelated()->getTable();
                $column = (string) str($attribute)->afterLast('.');
            }

            expect(Schema::hasColumn($table, $column))->toBeTrue("{$resource}: '{$attribute}' {$table} tablosunda kolon değil");
        }
    }

    $disabled = array_values(array_diff(panelResources(), $searchable));
    sort($disabled);

    expect($disabled)->toBe(GLOBAL_SEARCH_DISABLED_RESOURCES)
        ->and($searchable)->not->toBeEmpty();
})->group('TG-APP-01');

describe('kayıtlarla', function (): void {
    uses(CommitsForFullText::class);

    beforeEach(function (): void {
        $this->commitForFullTextSearch();
        $this->editor = User::factory()->editor()->create();
        $this->admin = User::factory()->admin()->create();
        $userIds = [$this->editor->id, $this->admin->id];

        $this->beforeApplicationDestroyed(static function () use ($userIds): void {
            Schema::withoutForeignKeyConstraints(static function () use ($userIds): void {
                foreach (GLOBAL_SEARCH_TABLES as $table) {
                    DB::table($table)->truncate();
                }

                DB::table('users')->whereIn('id', $userIds)->delete();
            });
        });

        foreach (ContentType::cases() as $type) {
            ContentFixtures::make($type, 'İrfân '.$type->label(), 'Sabır ve tevekkül.');
            ContentFixtures::make($type, 'Başka '.$type->label(), 'Hakikatin izinde.');
        }

        CreatesMedia::make(MediaType::Image, attributes: ['title' => 'Sabır afişi']);
        CreatesMedia::make(MediaType::Pdf, attributes: ['title' => null, 'original_name' => 'sabir-risalesi.pdf', 'alt' => 'Sabır']);
        Menu::query()->create(['location' => MenuLocation::Header, 'name' => 'Sabır menüsü']);
        ContactChannel::query()->create(['group' => ContactGroup::Author, 'type' => ContactChannelType::Email, 'label' => 'Sabır hattı', 'handle' => 'sabir', 'url' => 'mailto:sabir@example.test']);

        $trashed = Article::query()->create(['title' => 'Silinmiş sabır yazısı', 'body' => []]);
        $trashed->delete();
    });

    test('editör yalnızca içerik ve medya gruplarını görür; gruplar menü sırasıyla, başlık/ayrıntı/adres Türkçe ve doğru', function (): void {
        $results = globalSearch($this->editor, 'sabır');

        expect(array_keys($results ?? []))->toBe(GLOBAL_SEARCH_CONTENT_GROUPS)
            ->and(globalSearchTitles($this->editor, 'sabır')['medya dosyaları'])->toEqualCanonicalizing(['Sabır afişi', 'sabir-risalesi.pdf']);

        foreach ($results ?? [] as $group => $groupResults) {
            foreach ($groupResults as $result) {
                expect($result->url)->toMatch('#/panel/[a-z-]+/\d+/edit$#')
                    ->and((string) $result->title)->not->toBe('');

                if ($group !== 'medya dosyaları') {
                    expect($result->details)->toMatchArray(['Durum' => 'Yayında']);
                }
            }
        }

        expect($results['Hadisler'][0]->details)->toHaveKey('Kaynak')
            ->and($results['Âyetler'][0]->details)->toHaveKey('Meal')
            ->and($results['medya dosyaları'][0]->details)->toHaveKeys(['Tür', 'Dosya'])
            ->and(array_merge(...array_values(globalSearchTitles($this->editor, 'sabır'))))->not->toContain('Silinmiş sabır yazısı');
    })->group('TG-APP-01', 'TG-DB-06');

    test('admin Admin\'e açık kaynakları (menüler, iletişim kanalları) da görür', function (): void {
        $titles = globalSearchTitles($this->admin, 'sabır');

        expect(array_keys($titles))->toBe([...GLOBAL_SEARCH_CONTENT_GROUPS, 'Menüler', 'İletişim Kanalları'])
            ->and($titles['Menüler'])->toBe(['Sabır menüsü'])
            ->and($titles['İletişim Kanalları'])->toBe(['Sabır hattı']);
    })->group('TG-APP-01');

    test('içerik araması Türkçe normalleştirmeyle: İRFÂN, irfan ve irfân aynı sonuçları verir; boş ve noktalama sonuç vermez', function (): void {
        $expected = globalSearchTitles($this->editor, 'irfan');

        expect(array_keys($expected))->toBe(array_values(array_diff(GLOBAL_SEARCH_CONTENT_GROUPS, ['medya dosyaları'])))
            ->and(globalSearchTitles($this->editor, 'İRFÂN'))->toBe($expected)
            ->and(globalSearchTitles($this->editor, 'irfân'))->toBe($expected)
            ->and(globalSearch($this->editor, '!!'))->toBe([]);

        foreach ($expected as $titles) {
            expect($titles)->toHaveCount(1)->each->not->toStartWith('Başka');
        }

        foreach (globalSearch($this->editor, 'a') ?? [] as $group) {
            expect(count($group))->toBeLessThanOrEqual(10);
        }
    })->group('TG-DB-06');

    test('GlobalSearch bileşeni editör ve admin için hatasız çalışır; editör Admin\'e açık grupları görmez', function (): void {
        foreach (['sabır', 'İRFÂN', 'a', '', '   ', '!!'] as $query) {
            Livewire::actingAs($this->editor)->test(GlobalSearch::class)
                ->set('search', $query)
                ->assertOk()
                ->assertDontSeeText('Menüler')
                ->assertDontSeeText('İletişim Kanalları')
                ->assertDontSeeText('Sabır menüsü');

            Livewire::actingAs($this->admin)->test(GlobalSearch::class)
                ->set('search', $query)
                ->assertOk();
        }

        Livewire::actingAs($this->editor)->test(GlobalSearch::class)
            ->set('search', 'sabır')
            ->assertSeeText(['Âyetler', 'Hadisler', 'Sözler', 'Makaleler', 'medya dosyaları', 'Durum:', 'Yayında'])
            ->assertDontSeeText('Silinmiş sabır yazısı');

        Livewire::actingAs($this->admin)->test(GlobalSearch::class)
            ->set('search', 'sabır')
            ->assertSeeText(['Menüler', 'Sabır menüsü', 'İletişim Kanalları', 'Sabır hattı']);

        Livewire::actingAs($this->editor)->test(GlobalSearch::class)
            ->set('search', '')
            ->assertDontSeeText('Sonuç bulunamadı');
    })->group('TG-APP-01', 'TG-DB-06');
});

test('üretimde (APP_DEBUG=false) panel Livewire hatasını Livewire\'ın HTML penceresi yerine bildirimle gösterir (CSP)', function (): void {
    config(['app.debug' => false]);

    $this->actingAs(User::factory()->editor()->create())
        ->get('/panel')
        ->assertOk()
        ->assertSee('window.filamentErrorNotifications', false);
})->group('TG-SEC-09');
