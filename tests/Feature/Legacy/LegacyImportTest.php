<?php

declare(strict_types=1);

use App\Domain\Legacy\ContentHash;
use App\Domain\Legacy\LegacyType;
use App\Domain\Publishing\ContentStatus;
use App\Models\Article;
use App\Models\AuditLog;
use App\Models\Book;
use App\Models\BookSeries;
use App\Models\ConsentText;
use App\Models\ContactChannel;
use App\Models\DailyWisdomEntry;
use App\Models\Essay;
use App\Models\Event;
use App\Models\Hadith;
use App\Models\LegacyImport;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\MessageTemplate;
use App\Models\Page;
use App\Models\Poem;
use App\Models\Revision;
use App\Models\Saying;
use App\Models\TalkSeries;
use App\Models\User;
use App\Models\Verse;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy\LegacyFixture;
use Tests\Support\Legacy\LegacyImports;

/*
| İlk veri aktarımı (TG-DB-12, İG §8 "eksiksiz aktarım", TG §11 adım 4): gerçek eski veri (telefon test numarasına
| çevrilmiş, TG-TST-06) aktarılır; kaynak ve hedef sayıları tür bazında eşittir, ikinci çalıştırma hiçbir şeyi
| değiştirmez, panelde düzenlenen kayda --force olmadan dokunulmaz (docs/kararlar.md K-D4-…).
*/

const LEGACY_SOURCE_COUNTS = [
    'medya' => 0, 'ayar' => 3, 'iletisim-kanali' => 10, 'sayfa' => 3, 'ayet' => 1, 'hadis' => 1, 'soz' => 55,
    'gunluk-takvim' => 1, 'sohbet-serisi' => 4, 'kulliyat-serisi' => 2, 'eser' => 4, 'makale' => 6, 'deneme' => 10,
    'siir' => 12, 'etkinlik' => 9, 'vitrin' => 3,
];

test('gerçek eski veri tür bazında eksiksiz aktarılır; kaynak ve hedef sayıları eşit, biçim denetimleri geçer', function (): void {
    $report = LegacyImports::run();

    expect($report->ok())->toBeTrue(implode("\n", $report->messages()['failures']))
        ->and($report->messages()['warnings'])->toBe(['Medya: medya denetlenmedi (--medyasiz).'])
        ->and(array_map(static fn (array $row): int => $row[0], LegacyImports::summary($report)))->toBe(LEGACY_SOURCE_COUNTS)
        ->and(array_map(static fn (array $row): int => $row[1], LegacyImports::summary($report)))->toBe(LEGACY_SOURCE_COUNTS);

    foreach ($report->results() as $result) {
        expect($result->created)->toBe($result->source, $result->type->value)
            ->and($result->formatChecked)->toBe($result->source, $result->type->value);
    }

    expect(Article::query()->visible()->count())->toBe(6)
        ->and(Essay::query()->visible()->count())->toBe(10)
        ->and(Poem::query()->visible()->count())->toBe(12)
        ->and(Book::query()->visible()->count())->toBe(4)
        ->and(BookSeries::query()->visible()->count())->toBe(2)
        ->and(TalkSeries::query()->visible()->count())->toBe(4)
        ->and(Event::query()->visible()->count())->toBe(9)
        ->and(Saying::query()->visible()->count())->toBe(55)
        ->and(Verse::query()->visible()->count())->toBe(1)
        ->and(Hadith::query()->visible()->count())->toBe(1)
        ->and(Page::query()->visible()->count())->toBe(3)
        ->and(ContactChannel::query()->active()->count())->toBe(10)
        ->and(DailyWisdomEntry::query()->count())->toBe(1)
        ->and(settings('site.motto'))->toBe(LegacyFixture::dataset()->site()['motto'])
        ->and(LegacyImport::query()->count())->toBe(array_sum(LEGACY_SOURCE_COUNTS));

    $article = Article::query()->where('slug', 'allahin-rahmetinden-umit-kesilir-mi')->sole();
    $ihsan = Book::query()->where('slug', 'ihsan')->sole();
    $event = Event::query()->orderBy('starts_at')->first();
    $today = DailyWisdomEntry::query()->sole();

    expect($article->signed_at?->toDateString())->toBe('2026-11-15')
        ->and($article->published_at?->toIso8601String())->toBe('2026-11-15T06:00:00+00:00')
        ->and($ihsan->series_number)->toBe(3)
        ->and($ihsan->series?->slug)->toBe('irfan-risaleleri')
        ->and(count($ihsan->body))->toBeGreaterThan(500)
        ->and($event?->talkSeries?->slug)->toBe('irfan')
        ->and($event?->starts_at?->toIso8601String())->toBe('2026-11-25T19:00:00+00:00')
        ->and($today->verse_id)->toBe(Verse::query()->value('id'))
        ->and($today->hadith_id)->toBe(Hadith::query()->value('id'))
        ->and($today->saying?->text)->toBe(LegacyFixture::dataset()->dailySaying())
        ->and(Saying::query()->orderByDesc('sort_order')->value('text'))->toBe(LegacyFixture::dataset()->dailySaying())
        ->and(ContactChannel::query()->where('type', 'phone')->value('handle'))->toBe(LegacyFixture::TEST_PHONE)
        ->and(Page::query()->where('template', 'biyografi')->sole()->biography()?->lead)->toStartWith('Aykut Tosun, sanatın inceliğini');
})->group('TG-DB-12', 'TG-TST-06');

test('ikinci çalıştırma kopya üretmez ve hiçbir kaydı değiştirmez (idempotent)', function (): void {
    LegacyImports::run();
    $revisions = Revision::query()->count();
    $updatedAt = Book::query()->pluck('updated_at', 'slug')->map(static fn ($at): string => (string) $at)->all();

    $second = LegacyImports::run();

    expect($second->ok())->toBeTrue();

    foreach (LegacyImports::summary($second) as $type => [$source, $target, $created, $updated, $unchanged, $skipped]) {
        expect([$created, $updated, $skipped, $unchanged])->toBe([0, 0, 0, $source], $type);
    }

    expect(Revision::query()->count())->toBe($revisions)
        ->and(Book::query()->pluck('updated_at', 'slug')->map(static fn ($at): string => (string) $at)->all())->toBe($updatedAt)
        ->and(Article::query()->count())->toBe(6)
        ->and(Saying::query()->count())->toBe(55)
        ->and(LegacyImport::query()->count())->toBe(array_sum(LEGACY_SOURCE_COUNTS));
})->group('TG-DB-12');

test('panelde düzenlenen içeriğe dokunulmaz; yayından kaldırma ve sıralama düzenleme sayılmaz; --force üzerine yazar', function (): void {
    LegacyImports::run();
    $article = Article::query()->where('slug', 'kalplerin-anahtari-sukur')->sole();
    $article->update(['title' => 'Editörün başlığı']);
    $poem = Poem::query()->where('slug', 'mirac')->sole();
    $poem->update(['status' => ContentStatus::Draft, 'published_at' => null, 'sort_order' => 99]);
    settings()->set('site.motto', 'Editörün sözü');

    $report = LegacyImports::run();

    expect($report->ok())->toBeTrue()
        ->and(LegacyImports::summary($report)['makale'])->toBe([6, 6, 0, 0, 5, 1])
        ->and(LegacyImports::summary($report)['siir'])->toBe([12, 12, 0, 0, 12, 0])
        ->and(LegacyImports::summary($report)['ayar'])->toBe([3, 3, 0, 0, 2, 1])
        ->and($report->messages()['warnings'])->toContain(
            'Makaleler: Kalplerin Anahtarı: Şükür (/makale/kalplerin-anahtari-sukur): panelde düzenlenmiş; dokunulmadı (üzerine yazmak için --force).',
            'Site ayarları: site.motto: panelde değiştirilmiş; dokunulmadı (üzerine yazmak için --force).',
        )
        ->and($article->refresh()->title)->toBe('Editörün başlığı')
        ->and($poem->refresh()->status)->toBe(ContentStatus::Draft)
        ->and($poem->sort_order)->toBe(99);

    $forced = LegacyImports::run(force: true);

    expect($forced->ok())->toBeTrue()
        ->and($forced->messages()['warnings'])->toBe(['Medya: medya denetlenmedi (--medyasiz).'])
        ->and($article->refresh()->title)->toBe('Kalplerin Anahtarı: Şükür')
        ->and(settings('site.motto'))->toBe(LegacyFixture::dataset()->site()['motto'])
        ->and($poem->refresh()->status)->toBe(ContentStatus::Draft);
})->group('TG-DB-12');

test('çöp kutusundaki kayıt atlanır ve rapor başarısız olur; --force geri yükler', function (): void {
    LegacyImports::run();
    Essay::query()->where('slug', 'tamamlanmak')->sole()->delete();

    $report = LegacyImports::run();

    expect($report->ok())->toBeFalse()
        ->and(LegacyImports::summary($report)['deneme'])->toBe([10, 9, 0, 0, 9, 1])
        ->and($report->messages()['failures'])->toBe(['Denemeler: kaynakta 10, hedefte 9 kayıt var.', 'Denemeler: Tamamlanmak (/deneme/tamamlanmak): çöp kutusunda.'])
        ->and($report->messages()['warnings'])->toContain('Denemeler: Tamamlanmak (/deneme/tamamlanmak): çöp kutusunda; dokunulmadı (geri yüklemek için --force).');

    $forced = LegacyImports::run(force: true, types: [LegacyType::Essay]);

    expect($forced->ok())->toBeTrue()
        ->and(LegacyImports::summary($forced)['deneme'])->toBe([10, 10, 0, 1, 9, 0])
        ->and(Essay::query()->where('slug', 'tamamlanmak')->sole()->trashed())->toBeFalse();
})->group('TG-DB-12');

test('tohumla kurulmuş kayıtlar sahiplenilir; kopya oluşmaz, yalnızca boş alanlar doldurulur', function (): void {
    $this->seed(DatabaseSeeder::class);
    $articles = Article::query()->count();
    $poems = Poem::query()->count();
    $books = Book::query()->count();

    $report = LegacyImports::run();

    expect($report->ok())->toBeTrue(implode("\n", $report->messages()['failures']))
        ->and(Article::query()->count())->toBe($articles)
        ->and(Poem::query()->count())->toBe($poems)
        ->and(Book::query()->count())->toBe($books)
        ->and(Page::query()->where('template', 'biyografi')->count())->toBe(1)
        ->and(TalkSeries::query()->whereIn('slug', ['irfan', 'mesnevi', 'kelam-i-kadim', 'nutuklar'])->count())->toBe(4)
        ->and(LegacyImports::summary($report)['makale'][2])->toBe(0)
        ->and(LegacyImports::summary($report)['siir'][2])->toBe(0)
        ->and(LegacyImports::summary($report)['eser'][2])->toBe(0)
        ->and(LegacyImport::query()->count())->toBe(array_sum(LEGACY_SOURCE_COUNTS));
})->group('TG-DB-12');

test('üretim yolu (docs/gecis.md §8a/§9): db:seed --force menüleri, rıza metnini ve taslak aydınlatma sayfasını kurar, örnek içerik kurmaz; aktarım sonra TAMAM (K-DD-07)', function (): void {
    app()->detectEnvironment(static fn (): string => 'production');

    $this->artisan('db:seed', ['--force' => true])->assertSuccessful();

    expect(Menu::query()->count())->toBeGreaterThan(0)
        ->and(MenuItem::query()->count())->toBeGreaterThan(0)
        ->and(ConsentText::query()->count())->toBeGreaterThan(0)
        ->and(Page::query()->where('slug', 'aydinlatma-metni')->value('status'))->toBe(ContentStatus::Draft)
        // WhatsApp şablonları üretimde tohumlanmaz; Admin Meta'da onaylı adla girer (K-D2-10).
        ->and(MessageTemplate::query()->count())->toBe(0)
        ->and(Article::query()->count())->toBe(0)
        ->and(Essay::query()->count())->toBe(0)
        ->and(Poem::query()->count())->toBe(0)
        ->and(User::query()->count())->toBe(0)
        ->and(ContactChannel::query()->count())->toBeGreaterThan(0);

    // Üretimde tohum, kanalları sitenin gerçek numarasıyla kurar ve aktarım (aynı numarayla) sahiplenir. Test yalnızca
    // test numarasıyla çalışır (TG-TST-06, LegacyFixture::safeDataset): kanallar aktarımdan gelsin.
    ContactChannel::query()->delete();
    $report = LegacyImports::run();

    expect($report->ok())->toBeTrue(implode("\n", $report->messages()['failures']))
        ->and(Article::query()->count())->toBe(6)
        ->and(Poem::query()->count())->toBe(12);

    $html = (string) $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('href="/sohbetler"')->toContain('href="/makaleler"');

    // Tohum ikinci kez çalışsa da aktarılan içerik değişmez.
    $this->artisan('db:seed', ['--force' => true])->assertSuccessful();
    $again = LegacyImports::run();

    foreach (LegacyImports::summary($again) as $type => [$source, $target, $created, $updated, $unchanged, $skipped]) {
        expect([$created, $updated, $skipped])->toBe([0, 0, 0], $type);
    }
})->group('TG-DB-12', 'TG-TST-10');

test('aktarım denetim kaydı yazmaz; sürüm geçmişi oluşur; sohbet serisi yoksa etkinlik serisiz aktarılır', function (): void {
    $dataset = LegacyFixture::safeDataset()->with('sohbetler', []);
    $report = LegacyImports::run(types: [LegacyType::Event], dataset: $dataset);

    expect($report->ok())->toBeTrue()
        ->and(array_keys(LegacyImports::summary($report)))->toBe(['sohbet-serisi', 'etkinlik'])
        ->and($report->messages()['warnings'])->toContain('Etkinlikler: "irfan" sohbet serisi bulunamadı; etkinlik serisiz aktarıldı.')
        ->and(Event::query()->whereNull('talk_series_id')->count())->toBe(9)
        ->and(Article::query()->count())->toBe(0)
        ->and(AuditLog::query()->count())->toBe(0);

    LegacyImports::run(types: [LegacyType::Book]);

    expect(Revision::query()->where('revisionable_type', (new Book)->getMorphClass())->count())->toBe(4)
        ->and(AuditLog::query()->count())->toBe(0);
})->group('TG-DB-12');

test('kaydedilen içerik kaynaktan farklıysa (dönüştürme hatası) rapor içerik ve biçim farkını yazar', function (): void {
    LegacyImports::run();
    $book = Book::query()->where('slug', 'tevekkul')->sole();
    $body = $book->body;
    array_splice($body, 3, 2);
    DB::table('books')->where('id', $book->id)->update(['body' => json_encode($body, JSON_UNESCAPED_UNICODE)]);
    $entry = LegacyImport::query()->where('type', 'eser')->where('legacy_key', 'tevekkul')->sole();
    $entry->update(['target_hash' => ContentHash::of($book->refresh()->only(['series_id', 'series_number', 'title', 'subtitle', 'body']))]);
    $poem = Poem::query()->where('slug', 'edeb-ya-hu')->sole();
    DB::table('poems')->where('id', $poem->id)->update(['body' => 'Tek mısra']);
    LegacyImport::query()->where('type', 'siir')->where('legacy_key', 'edeb-ya-hu')->update(['target_hash' => null]);

    $report = LegacyImports::verify();
    $failures = implode("\n", $report->messages()['failures']);

    expect($report->ok())->toBeFalse()
        ->and($failures)->toContain('Eserler (risaleler): Tevekkül (/risale/tevekkul): içerik kaynakla aynı değil (body).')
        ->and($failures)->toContain('Şiirler: Edeb Yâ Hû (/siir/edeb-ya-hu): içerik kaynakla aynı değil (body).');
})->group('TG-DB-12');

test('hedefte olmayan kayıt raporda eksik görünür; aktarım kaydı olmayan kayıt uyarıyla denetlenir', function (): void {
    LegacyImports::run();
    Poem::query()->where('slug', 'mirac')->sole()->forceDelete();
    LegacyImport::query()->where('type', 'makale')->where('legacy_key', 'kalplerin-anahtari-sukur')->delete();

    $report = LegacyImports::verify();

    expect($report->ok())->toBeFalse()
        ->and($report->messages()['failures'])->toBe(['Şiirler: kaynakta 12, hedefte 11 kayıt var.', 'Şiirler: Miraç (/siir/mirac): hedefte yok.'])
        ->and($report->messages()['warnings'])->toContain('Makaleler: Kalplerin Anahtarı: Şükür (/makale/kalplerin-anahtari-sukur): aktarım kaydı yok; aynı anahtarlı var olan kayıt denetlendi.');
})->group('TG-DB-12');
