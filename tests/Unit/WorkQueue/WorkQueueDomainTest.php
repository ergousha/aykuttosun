<?php

declare(strict_types=1);

use App\Domain\WorkQueue\WorkQueueDuration;
use App\Domain\WorkQueue\WorkQueueIssue;
use App\Domain\WorkQueue\WorkQueueIssueState;
use App\Domain\WorkQueue\WorkQueueLabel;
use App\Domain\WorkQueue\WorkQueueLabelCatalog;
use App\Domain\WorkQueue\WorkQueueSnapshot;
use App\Domain\WorkQueue\WorkQueueStats;
use Carbon\CarbonImmutable;

test('durum enum etiketleri ve filtre çözümlemesi doğru çalışır', function (): void {
    expect(WorkQueueIssueState::Open->label())->toBe('Açık')
        ->and(WorkQueueIssueState::Closed->label())->toBe('Kapalı')
        ->and(WorkQueueIssueState::All->label())->toBe('Tümü')
        ->and(WorkQueueIssueState::fromFilter('closed'))->toBe(WorkQueueIssueState::Closed)
        ->and(WorkQueueIssueState::fromFilter('all'))->toBe(WorkQueueIssueState::All)
        ->and(WorkQueueIssueState::fromFilter('bilinmeyen'))->toBe(WorkQueueIssueState::Open)
        ->and(WorkQueueIssueState::fromFilter(null))->toBe(WorkQueueIssueState::Open);
})->group('TG-APP-05');

test('kapanma süresi insan okunur Türkçe biçimde üretilir', function (): void {
    expect(WorkQueueDuration::format(null))->toBeNull()
        ->and(WorkQueueDuration::format(-10))->toBe('0 sn')
        ->and(WorkQueueDuration::format(45))->toBe('45 sn')
        ->and(WorkQueueDuration::format(12 * 60))->toBe('12 dk')
        ->and(WorkQueueDuration::format(3 * 3600))->toBe('3 saat')
        ->and(WorkQueueDuration::format((3 * 3600) + (20 * 60)))->toBe('3 saat 20 dk')
        ->and(WorkQueueDuration::format(2 * 86400))->toBe('2 gün')
        ->and(WorkQueueDuration::format((2 * 86400) + (4 * 3600)))->toBe('2 gün 4 saat');
})->group('TG-APP-05');

test('GitHub etiketleri Türkçeye çevrilir, bilinmeyenler korunur ve kontrastlı renk hesaplanır', function (): void {
    expect(WorkQueueLabelCatalog::translate('bug'))->toBe('Hata')
        ->and(WorkQueueLabelCatalog::translate('ENHANCEMENT'))->toBe('Geliştirme')
        ->and(WorkQueueLabelCatalog::translate('good first issue'))->toBe('İyi İlk Görev')
        ->and(WorkQueueLabelCatalog::translate('ozel-etiket'))->toBe('ozel-etiket')
        ->and(WorkQueueLabelCatalog::translate('   '))->toBe('');

    expect(WorkQueueLabelCatalog::normalizeColor('#D73A4A'))->toBe('d73a4a')
        ->and(WorkQueueLabelCatalog::normalizeColor('gecersiz'))->toBe(WorkQueueLabelCatalog::DEFAULT_COLOR)
        ->and(WorkQueueLabelCatalog::normalizeColor(null))->toBe(WorkQueueLabelCatalog::DEFAULT_COLOR);

    expect(WorkQueueLabelCatalog::contrastTextHex('d73a4a'))->toBe(WorkQueueLabelCatalog::LIGHT_TEXT)
        ->and(WorkQueueLabelCatalog::contrastTextHex('0075ca'))->toBe(WorkQueueLabelCatalog::LIGHT_TEXT)
        ->and(WorkQueueLabelCatalog::contrastTextHex('a2eeef'))->toBe(WorkQueueLabelCatalog::DARK_TEXT)
        ->and(WorkQueueLabelCatalog::contrastTextHex('ffffff'))->toBe(WorkQueueLabelCatalog::DARK_TEXT)
        ->and(WorkQueueLabelCatalog::borderColorCss('ffffff'))->toBe('rgba(17, 24, 39, 0.24)')
        ->and(WorkQueueLabelCatalog::borderColorCss('0075ca'))->toBe('rgba(0, 0, 0, 0.14)');

    $label = new WorkQueueLabel('bug', '#D73A4A');

    expect($label->translatedName())->toBe('Hata')
        ->and($label->backgroundHex())->toBe('#d73a4a')
        ->and($label->textHex())->toBe('#ffffff')
        ->and($label->borderColorCss())->toBe('rgba(0, 0, 0, 0.14)')
        ->and(WorkQueueLabel::fromArray($label->toArray()))->toEqual($label)
        ->and(WorkQueueLabel::fromArray(['name' => '  ']))->toBeNull();
})->group('TG-APP-05');

test('GitHub yanıtı dönüştürülür: Pull Request ve bozuk kayıtlar elenir, zararlı URL reddedilir', function (): void {
    $pr = WorkQueueIssue::fromGitHub([
        'number' => 10,
        'title' => 'Bir PR',
        'state' => 'open',
        'created_at' => '2026-11-30T10:00:00Z',
        'pull_request' => ['url' => 'https://api.github.com/repos/ergousha/aykuttosun/pulls/10'],
    ]);

    expect($pr)->toBeNull()
        ->and(WorkQueueIssue::fromGitHub(['number' => 0, 'title' => 'Geçersiz', 'created_at' => '2026-11-30T10:00:00Z']))->toBeNull()
        ->and(WorkQueueIssue::fromGitHub(['number' => 11, 'title' => 'Tarih bozuk', 'created_at' => 'not-a-date']))->toBeNull()
        ->and(WorkQueueIssue::fromArray(['number' => 0, 'title' => 'Bozuk', 'created_at' => '2026-11-30T10:00:00Z']))->toBeNull()
        ->and(WorkQueueIssue::fromArray(['number' => 12, 'title' => 'Tarih bozuk', 'created_at' => 'invalid']))->toBeNull();

    $issue = WorkQueueIssue::fromGitHub([
        'number' => 32,
        'title' => 'Editör görsel kenarlığı',
        'state' => 'closed',
        'created_at' => '2026-11-28T10:00:00Z',
        'closed_at' => '2026-11-29T12:00:00Z',
        'body' => '  Açıklama metni  ',
        'html_url' => 'javascript:alert(1)',
        'user' => ['login' => 'ergousha'],
        'labels' => [
            ['name' => 'bug', 'color' => 'd73a4a'],
            'gecersiz-etiket',
        ],
    ]);

    expect($issue)->not->toBeNull()
        ->and($issue->isClosed())->toBeTrue()
        ->and($issue->isOpen())->toBeFalse()
        ->and($issue->durationSeconds())->toBe(26 * 3600)
        ->and($issue->formattedDuration())->toBe('1 gün 2 saat')
        ->and($issue->htmlUrl)->toBe('')
        ->and($issue->author)->toBe('ergousha')
        ->and($issue->hasLabel('bug'))->toBeTrue()
        ->and($issue->hasLabel('enhancement'))->toBeFalse()
        ->and($issue->hasLabel(''))->toBeFalse()
        ->and($issue->matchesSearch(''))->toBeTrue()
        ->and($issue->matchesSearch('#32'))->toBeTrue()
        ->and($issue->matchesSearch('kenarlığı'))->toBeTrue()
        ->and($issue->matchesSearch('Hata'))->toBeTrue()
        ->and($issue->matchesSearch('olmayan'))->toBeFalse();

    $restored = WorkQueueIssue::fromArray($issue->toArray());

    expect($restored)->toEqual($issue);
})->group('TG-APP-05', 'TG-SEC-08');

test('istatistikler ve anlık görüntü filtreleme, Türkçe etiket sıralaması ve bulma doğru çalışır', function (): void {
    $open = new WorkQueueIssue(
        number: 37,
        title: 'İş kuyruğu sayfası',
        state: WorkQueueIssueState::Open,
        createdAt: CarbonImmutable::parse('2026-11-30T10:00:00Z'),
        closedAt: null,
        body: 'Detay',
        htmlUrl: 'https://github.com/ergousha/aykuttosun/issues/37',
        author: 'ergousha',
        labels: [new WorkQueueLabel('enhancement', 'a2eeef')],
    );

    $closedOne = new WorkQueueIssue(
        number: 32,
        title: 'Görsel hatası',
        state: WorkQueueIssueState::Closed,
        createdAt: CarbonImmutable::parse('2026-11-28T10:00:00Z'),
        closedAt: CarbonImmutable::parse('2026-11-28T12:00:00Z'),
        body: '',
        htmlUrl: 'https://github.com/ergousha/aykuttosun/issues/32',
        author: 'ergousha',
        labels: [new WorkQueueLabel('bug', 'd73a4a')],
    );

    $closedTwo = new WorkQueueIssue(
        number: 33,
        title: 'Favicon ekle',
        state: WorkQueueIssueState::Closed,
        createdAt: CarbonImmutable::parse('2026-11-29T10:00:00Z'),
        closedAt: CarbonImmutable::parse('2026-11-29T14:00:00Z'),
        body: '',
        htmlUrl: 'https://github.com/ergousha/aykuttosun/issues/33',
        author: 'ergousha',
        labels: [new WorkQueueLabel('accessibility', 'f143ab')],
    );

    $snapshot = new WorkQueueSnapshot(
        issues: [$open, $closedOne, $closedTwo],
        fetchedAt: CarbonImmutable::parse('2026-11-30T12:00:00Z'),
    );

    $stats = $snapshot->stats();

    expect($stats->openCount)->toBe(1)
        ->and($stats->closedCount)->toBe(2)
        ->and($stats->totalCount())->toBe(3)
        ->and($stats->averageCloseSeconds)->toBe(3 * 3600)
        ->and($stats->formattedAverageCloseDuration())->toBe('3 saat')
        ->and($snapshot->filter(WorkQueueIssueState::Open))->toHaveCount(1)
        ->and($snapshot->filter(WorkQueueIssueState::Closed))->toHaveCount(2)
        ->and($snapshot->filter(WorkQueueIssueState::All))->toHaveCount(3)
        ->and($snapshot->filter(WorkQueueIssueState::All, label: 'bug'))->toHaveCount(1)
        ->and($snapshot->filter(WorkQueueIssueState::All, search: 'Favicon'))->toHaveCount(1)
        ->and($snapshot->findByNumber(37))->toBe($open)
        ->and($snapshot->findByNumber(999))->toBeNull()
        ->and($snapshot->labelOptions())->toBe([
            'accessibility' => 'Erişilebilirlik',
            'enhancement' => 'Geliştirme',
            'bug' => 'Hata',
        ]);

    $emptyStats = WorkQueueStats::fromIssues([$open]);
    expect($emptyStats->averageCloseSeconds)->toBeNull()
        ->and($emptyStats->formattedAverageCloseDuration())->toBe('—');

    expect(WorkQueueSnapshot::unavailable('Hata')->available)->toBeFalse()
        ->and(WorkQueueSnapshot::unavailable('Hata')->labelOptions())->toBe([])
        ->and(WorkQueueSnapshot::disabled()->warning)->toBeNull();
})->group('TG-APP-05');
