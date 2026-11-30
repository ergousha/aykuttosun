<?php

declare(strict_types=1);

use App\Domain\Blocks\BlockTipTapConverter;
use App\Domain\Blocks\ContentBlocks;
use App\Domain\Media\MediaInUse;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaStatus;
use App\Domain\Media\MediaType;
use App\Domain\Pages\PageTemplate;
use App\Domain\Publishing\ContentStatus;
use App\Filament\Forms\Components\ContentRichEditor;
use App\Filament\Forms\RichEditor\ContentBlocksPlugin;
use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Filament\Resources\Articles\Pages\EditArticle;
use App\Filament\Resources\SitePages\Pages\EditPage;
use App\Models\Article;
use App\Models\Page;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Media\CreatesMedia;

test('tek akışkan zengin metin editörü sitenin tüm araçlarını Türkçe etiketlerle sunar; bağlantı kapalıdır', function (): void {
    $editor = ContentBlocks::make();
    $buttons = ContentBlocks::toolbarButtons();
    $flat = array_merge(...$buttons);
    $tools = [];

    foreach (ContentBlocksPlugin::make()->getEditorTools() as $tool) {
        $tools[$tool->getName()] = $tool;
    }

    expect($editor)->toBeInstanceOf(ContentRichEditor::class)
        ->and($editor->getName())->toBe('body')
        ->and($editor->getLabel())->toBe('İçerik')
        ->and($editor->isJson())->toBeTrue()
        ->and($editor->hasStickyToolbar())->toBeTrue()
        ->and($editor->hasFileAttachments())->toBeFalse()
        ->and($flat)->toContain(
            'bold',
            'italic',
            'h2',
            'h3',
            'bulletList',
            'orderedList',
            BlockTipTapConverter::NODE_ARABIC,
            BlockTipTapConverter::NODE_QUOTE,
            BlockTipTapConverter::NODE_COUPLET,
            BlockTipTapConverter::NODE_FOOTNOTE,
            BlockTipTapConverter::NODE_SIGNATURE,
            BlockTipTapConverter::NODE_IMAGE,
            'undo',
            'redo',
        )
        ->not->toContain('link', 'attachFiles', 'table', 'codeBlock', 'textColor')
        ->and(array_map(
            static fn (string $name): string => (string) ($tools[$name] ?? null)?->getLabel(),
            [
                BlockTipTapConverter::NODE_ARABIC,
                BlockTipTapConverter::NODE_QUOTE,
                BlockTipTapConverter::NODE_COUPLET,
                BlockTipTapConverter::NODE_FOOTNOTE,
                BlockTipTapConverter::NODE_SIGNATURE,
                BlockTipTapConverter::NODE_IMAGE,
            ],
        ))->toBe(['Arapça', 'Alıntı', 'Beyit', 'Dipnot', 'İmza', 'Görsel'])
        ->and($tools[BlockTipTapConverter::NODE_ARABIC])->toBeInstanceOf(RichEditorTool::class)
        ->and($tools[BlockTipTapConverter::NODE_IMAGE])->toBeInstanceOf(RichEditorTool::class)
        ->and(ContentBlocksPlugin::make()->getTipTapPhpExtensions())->toBe([])
        ->and(array_map(static fn (Action $action): string => $action->getName(), ContentBlocksPlugin::make()->getEditorActions()))
        ->toBe([BlockTipTapConverter::NODE_IMAGE])
        ->and(ContentBlocks::make('govde')->getName())->toBe('govde');
})->group('TG-APP-06', 'TG-APP-07');

test('RichEditor TipTap belgesi kaydedilince kanonik JSON bloklarına döner ve düzenlemede yeniden açılır', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('panel'));
    $this->actingAs(User::factory()->editor()->create());

    $tipTapDoc = [
        'type' => 'doc',
        'content' => [
            ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'Giriş']]],
            [
                'type' => 'paragraph',
                'content' => [
                    ['type' => 'text', 'text' => 'Gönül', 'marks' => [['type' => 'bold']]],
                    ['type' => 'text', 'text' => ' sükûn bulur[1].'],
                ],
            ],
            ['type' => BlockTipTapConverter::NODE_ARABIC, 'content' => [['type' => 'text', 'text' => 'أَلَا بِذِكْرِ اللّٰهِ تَطْمَئِنُّ الْقُلُوبُ']]],
            [
                'type' => BlockTipTapConverter::NODE_QUOTE,
                'content' => [
                    ['type' => BlockTipTapConverter::NODE_QUOTE_BODY, 'content' => [['type' => 'text', 'text' => 'Kalpler ancak Allah\'ı anmakla mutmain olur.']]],
                    ['type' => BlockTipTapConverter::NODE_QUOTE_SOURCE, 'content' => [['type' => 'text', 'text' => 'Ra\'d, 13/28']]],
                ],
            ],
            [
                'type' => BlockTipTapConverter::NODE_COUPLET,
                'content' => [
                    ['type' => 'text', 'text' => 'İlk mısra'],
                    ['type' => 'hardBreak'],
                    ['type' => 'text', 'text' => 'İkinci mısra'],
                ],
            ],
            ['type' => BlockTipTapConverter::NODE_FOOTNOTE, 'attrs' => ['number' => 1], 'content' => [['type' => 'text', 'text' => 'Bkz. Ra\'d Sûresi.']]],
            [
                'type' => BlockTipTapConverter::NODE_SIGNATURE,
                'content' => [
                    ['type' => BlockTipTapConverter::NODE_SIGNATURE_AUTHOR, 'content' => [['type' => 'text', 'text' => 'Aykut Tosun']]],
                    ['type' => BlockTipTapConverter::NODE_SIGNATURE_DATE, 'content' => [['type' => 'text', 'text' => 'İstanbul, 2026']]],
                ],
            ],
        ],
    ];

    Livewire::test(CreateArticle::class)
        ->fillForm([
            'title' => 'Zikir ve Sükûn',
            'status' => ContentStatus::Published->value,
            'body' => $tipTapDoc,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $article = Article::query()->where('title', 'Zikir ve Sükûn')->sole();

    expect($article->body)->toBe([
        ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Giriş']],
        ['type' => 'paragraph', 'data' => ['text' => '**Gönül** sükûn bulur[1].']],
        ['type' => 'arabic', 'data' => ['text' => 'أَلَا بِذِكْرِ اللّٰهِ تَطْمَئِنُّ الْقُلُوبُ']],
        ['type' => 'quote', 'data' => ['text' => 'Kalpler ancak Allah\'ı anmakla mutmain olur.', 'source' => 'Ra\'d, 13/28']],
        ['type' => 'couplet', 'data' => ['text' => "İlk mısra\nİkinci mısra"]],
        ['type' => 'footnote', 'data' => ['number' => 1, 'text' => 'Bkz. Ra\'d Sûresi.']],
        ['type' => 'signature', 'data' => ['author' => 'Aykut Tosun', 'date' => 'İstanbul, 2026']],
    ]);

    Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
        ->assertSet('data.body', $tipTapDoc)
        ->fillForm([
            'body' => [
                'type' => 'doc',
                'content' => [
                    ['type' => BlockTipTapConverter::NODE_FOOTNOTE, 'attrs' => ['number' => 1], 'content' => [['type' => 'text', 'text' => 'Bir']]],
                    ['type' => BlockTipTapConverter::NODE_FOOTNOTE, 'attrs' => ['number' => 1], 'content' => [['type' => 'text', 'text' => 'Yine bir']]],
                ],
            ],
        ])
        ->call('save')
        ->assertHasFormErrors(['body']);
})->group('TG-APP-07');

test('biyografi paragrafları tek akışkan RichEditor üzerinden düzenlenip düz liste olarak saklanır', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('panel'));
    $this->actingAs(User::factory()->editor()->create());
    $page = Page::factory()->system(PageTemplate::Biography)->published()->create();

    Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
        ->set('data.fields.paragraphs', [
            'type' => 'doc',
            'content' => [
                ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'İlk biyografi paragrafı.']]],
                ['type' => 'paragraph'],
                ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'İkinci biyografi paragrafı.']]],
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($page->refresh()->biography()->paragraphs)->toBe([
        'İlk biyografi paragrafı.',
        'İkinci biyografi paragrafı.',
    ]);
})->group('TG-APP-07');

test('zengin metin editöründen medya kütüphanesi görseli eklenir, kullanım bağlanır ve sitede çizilir', function (): void {
    Storage::fake('media', ['url' => '/media']);
    Filament::setCurrentPanel(Filament::getPanel('panel'));
    $this->actingAs(User::factory()->editor()->create());

    $image = CreatesMedia::make(MediaType::Image, MediaStatus::Ready, [
        'title' => 'İrfan Meclisi',
        'alt' => 'Sohbet halkasından görünüm',
        'width' => 800,
        'height' => 500,
    ]);
    $pending = CreatesMedia::make(MediaType::Image, MediaStatus::Pending, [
        'title' => 'Bekleyen Görsel',
    ]);
    $pdf = CreatesMedia::make(MediaType::Pdf, MediaStatus::Ready, [
        'title' => 'Örnek PDF',
    ]);

    Livewire::test(CreateArticle::class)
        ->callAction(
            TestAction::make(BlockTipTapConverter::NODE_IMAGE)->schemaComponent('body'),
            data: [
                'media_id' => $pdf->id,
                'caption' => 'PDF olmamalı',
            ],
        )
        ->assertHasFormErrors(['media_id']);

    Livewire::test(CreateArticle::class)
        ->callAction(
            TestAction::make(BlockTipTapConverter::NODE_IMAGE)->schemaComponent('body'),
            data: [
                'media_id' => $image->id,
                'caption' => 'Meclisten bir kare',
                'alt' => 'Özel alt metin',
            ],
        )
        ->assertHasNoFormErrors()
        ->assertDispatched('run-rich-editor-commands');

    Livewire::test(CreateArticle::class)
        ->callAction(
            TestAction::make(BlockTipTapConverter::NODE_IMAGE)
                ->schemaComponent('body')
                ->arguments(['mode' => 'edit', 'pos' => 0, 'mediaId' => $image->id]),
            data: [
                'media_id' => $image->id,
                'caption' => 'Güncellenmiş altyazı',
                'alt' => '',
            ],
        )
        ->assertHasNoFormErrors()
        ->assertDispatched('run-rich-editor-commands');

    Livewire::test(CreateArticle::class)
        ->fillForm([
            'title' => 'Görselli Makale',
            'status' => ContentStatus::Published->value,
            'body' => [
                'type' => 'doc',
                'content' => [
                    ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Giriş metni.']]],
                    [
                        'type' => BlockTipTapConverter::NODE_IMAGE,
                        'attrs' => [
                            'mediaId' => $image->id,
                            'caption' => 'Meclisten bir kare',
                            'alt' => '',
                            'src' => 'https://sahte.test/yoksayilir.jpg',
                        ],
                    ],
                    [
                        'type' => BlockTipTapConverter::NODE_IMAGE,
                        'attrs' => [
                            'mediaId' => $pending->id,
                            'caption' => 'Henüz hazır değil',
                            'alt' => '',
                        ],
                    ],
                ],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $article = Article::query()->where('title', 'Görselli Makale')->sole();

    expect($article->body)->toBe([
        ['type' => 'paragraph', 'data' => ['text' => 'Giriş metni.']],
        ['type' => 'image', 'data' => ['media_id' => $image->id, 'caption' => 'Meclisten bir kare', 'alt' => '']],
        ['type' => 'image', 'data' => ['media_id' => $pending->id, 'caption' => 'Henüz hazır değil', 'alt' => '']],
    ])->and($article->mediaIdsFor(MediaRole::Image))->toBe([$image->id, $pending->id]);

    // Gömülü görsel kullanımda olduğu için silinemez.
    expect(fn (): ?bool => $image->delete())->toThrow(MediaInUse::class);

    // Düzenleme ekranında önizleme öznitelikleri medya kaydından doldurulur.
    Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
        ->assertSet('data.body.content.1', [
            'type' => BlockTipTapConverter::NODE_IMAGE,
            'attrs' => [
                'mediaId' => $image->id,
                'caption' => 'Meclisten bir kare',
                'alt' => '',
                'src' => $image->thumbnailUrl(720) ?? $image->url(),
                'label' => 'İrfan Meclisi',
                'mediaAlt' => 'Sohbet halkasından görünüm',
            ],
        ]);

    // Ziyaretçi sayfasında hazır görsel çizilir, bekleyen görsel gizlenir.
    $this->get($article->path())
        ->assertOk()
        ->assertSee('data-test="icerik-gorsel"', false)
        ->assertSee('Meclisten bir kare')
        ->assertSee('alt="Sohbet halkasından görünüm"', false)
        ->assertSee((string) $image->url(), false)
        ->assertDontSee('Henüz hazır değil');

    // Görseller gövdeden çıkarılınca kullanım bağı temizlenir ve görsel silinebilir.
    Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
        ->fillForm([
            'body' => [
                'type' => 'doc',
                'content' => [
                    ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Görselsiz metin.']]],
                ],
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($article->refresh()->mediaIdsFor(MediaRole::Image))->toBe([])
        ->and($image->refresh()->delete())->toBeTrue();
})->group('TG-APP-07', 'TG-APP-19', 'TG-SEC-08');
