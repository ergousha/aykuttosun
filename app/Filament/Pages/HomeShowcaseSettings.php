<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\Content\ContentType;
use App\Domain\DailyWisdom\ShowcaseReference;
use App\Domain\Settings\Settings;
use App\Domain\Site\SiteIcon;
use App\Filament\NavigationGroup;
use App\Models\HomeFeaturedItem;
use App\Models\User;
use App\Rules\SafeLinkUrl;
use App\Support\DailyWisdom\HomeShowcase;
use App\Support\DailyWisdom\ShowcaseItems;
use App\Support\PageCache\PageCache;
use App\Support\Site\SiteShell;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Günlük Hikmet › Ana Sayfa Vitrini (C1, İG §4.1): karşılama özdeyişi ve imzası (site ayarlarıyla ortak),
 * yönlendirme düğmeleri (adresler LinkUrl izin listesinden, SafeLinkUrl), "Okuma Köşesi"nde öne çıkarılan
 * içerikler (ContentType + kimlik, sıralı) ve kardeş site tanıtım kutusu. Editör ve Admin (HomeFeaturedItemPolicy).
 * Kayıt tam sayfa önbelleğini yeniler (TG-APP-24) ve tek bir denetim kaydı yazar.
 *
 * @property-read Schema $form
 */
class HomeShowcaseSettings extends Page
{
    /** @var array<string, mixed>|null */
    public ?array $data = [];

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::DailyWisdom;

    #[\Override]
    protected static ?int $navigationSort = 40;

    #[\Override]
    protected static ?string $navigationLabel = 'Ana Sayfa Vitrini';

    #[\Override]
    protected static ?string $title = 'Ana Sayfa Vitrini';

    #[\Override]
    protected static ?string $slug = 'ana-sayfa-vitrini';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('viewAny', HomeFeaturedItem::class);
    }

    public function mount(): void
    {
        $showcase = app(HomeShowcase::class);

        $this->form->fill([
            'motto' => $showcase->motto(),
            'motto_signature' => $showcase->mottoSignature(),
            'ctas' => $showcase->storedCtas(),
            'featured' => array_map(
                static fn (HomeFeaturedItem $item): array => ['type' => $item->content_type->value, 'item' => $item->reference()->key()],
                HomeFeaturedItem::query()->orderBy('sort_order')->orderBy('id')->get()->all(),
            ),
            'partner' => $showcase->partner() + ['visible' => true],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $items = app(ShowcaseItems::class);
        $types = $items->availableTypes();

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Karşılama')
                    ->description('Ana sayfanın en üstündeki özdeyiş ve düğmeler. Özdeyiş sayfa altında da görünür.')
                    ->schema([
                        Textarea::make('motto')
                            ->label('Özdeyiş (motto)')
                            ->required()
                            ->rows(2)
                            ->maxLength(300)
                            ->extraInputAttributes(['data-test' => 'vitrin-ozdeyis-alani']),
                        TextInput::make('motto_signature')->label('Özdeyiş imzası')->maxLength(80),
                        Repeater::make('ctas')
                            ->label('Yönlendirme düğmeleri')
                            ->schema([
                                TextInput::make('label')->label('Yazı')->required()->maxLength(40),
                                TextInput::make('url')
                                    ->label('Adres')
                                    ->required()
                                    ->maxLength(500)
                                    ->rule(new SafeLinkUrl)
                                    ->helperText('Site içi yol (/sohbetler) veya https:// ile başlayan adres.'),
                                Select::make('icon')
                                    ->label('Simge')
                                    ->options([
                                        SiteIcon::PlayTriangle->value => SiteIcon::PlayTriangle->getLabel(),
                                        SiteIcon::Book->value => SiteIcon::Book->getLabel(),
                                        SiteIcon::Document->value => SiteIcon::Document->getLabel(),
                                        SiteIcon::Mic->value => SiteIcon::Mic->getLabel(),
                                        SiteIcon::Calendar->value => SiteIcon::Calendar->getLabel(),
                                        SiteIcon::Quote->value => SiteIcon::Quote->getLabel(),
                                        SiteIcon::External->value => SiteIcon::External->getLabel(),
                                    ])
                                    ->placeholder('Simgesiz'),
                                Select::make('style')
                                    ->label('Görünüm')
                                    ->options(HomeShowcase::STYLES)
                                    ->default('plain')
                                    ->selectablePlaceholder(false)
                                    ->required(),
                            ])
                            ->columns(4)
                            ->maxItems(HomeShowcase::MAX_CTAS)
                            ->reorderable()
                            ->addActionLabel('Düğme ekle')
                            ->defaultItems(0),
                    ]),
                Section::make('Okuma Köşesi')
                    ->description('Öne çıkarılan yazılar, sırasıyla. Boş bırakılırsa en yeni makale, deneme ve şiir gösterilir.')
                    ->schema([
                        Text::make('Öne çıkarılabilecek içerik modülü henüz yok (makale, deneme, şiir, eser …).')
                            ->visible($types === []),
                        Repeater::make('featured')
                            ->label('Öne çıkarılanlar')
                            ->schema([
                                Select::make('type')
                                    ->label('Tür')
                                    ->options($types)
                                    ->required()
                                    ->live(),
                                Select::make('item')
                                    ->label('İçerik')
                                    ->required()
                                    ->searchable()
                                    ->getSearchResultsUsing(static fn (string $search, Get $get): array => ($type = ContentType::tryFrom((string) $get('type'))) instanceof ContentType
                                        ? app(ShowcaseItems::class)->searchOptions($type, $search)
                                        : [])
                                    ->getOptionLabelUsing(static fn (mixed $value): ?string => ($reference = ShowcaseReference::fromKey((string) $value)) instanceof ShowcaseReference
                                        ? app(ShowcaseItems::class)->label($reference)
                                        : null)
                                    ->rule(static fn (Get $get): \Closure => static function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                                        $reference = ShowcaseReference::fromKey((string) $value);

                                        if (! $reference instanceof ShowcaseReference || $reference->type->value !== $get('type')) {
                                            $fail('Seçilen içerik bu türde değil.');
                                        }
                                    }),
                            ])
                            ->columns(2)
                            ->maxItems(ShowcaseItems::MAX_FEATURED)
                            ->reorderable()
                            ->addActionLabel('İçerik ekle')
                            ->defaultItems(0)
                            ->visible($types !== []),
                    ]),
                Section::make('Kardeş site')
                    ->description('Tefekkür Denizi İrfân Okulu tanıtım kutusu. Logo Site › Ayarlar\'dadır.')
                    ->statePath('partner')
                    ->columns(2)
                    ->schema([
                        Toggle::make('visible')->label('Ana sayfada göster')->columnSpanFull(),
                        TextInput::make('eyebrow')->label('Üst yazı')->maxLength(60),
                        TextInput::make('title')
                            ->label('Başlık')
                            ->required()
                            ->maxLength(120)
                            ->extraInputAttributes(['data-test' => 'vitrin-kardes-baslik']),
                        Textarea::make('text')->label('Tanıtım metni')->rows(3)->maxLength(500)->columnSpanFull(),
                        TextInput::make('url')->label('Adres')->required()->maxLength(500)->rule(new SafeLinkUrl),
                        TextInput::make('button')->label('Düğme yazısı')->maxLength(80),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')
                            ->label('Kaydet')
                            ->submit('save')
                            ->keyBindings(['mod+s'])
                            ->extraAttributes(['data-test' => 'vitrin-kaydet']),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->can('create', HomeFeaturedItem::class), 403);

        /** @var array<string, mixed> $state */
        $state = $this->form->getState();
        $settings = app(Settings::class);
        $changed = [];

        $values = [
            SiteShell::MOTTO => trim((string) ($state['motto'] ?? '')),
            SiteShell::MOTTO_SIGNATURE => trim((string) ($state['motto_signature'] ?? '')),
            HomeShowcase::CTAS => HomeShowcase::normalizeCtas(is_array($state['ctas'] ?? null) ? $state['ctas'] : []),
            HomeShowcase::PARTNER => $this->partnerState(is_array($state['partner'] ?? null) ? $state['partner'] : []),
        ];

        foreach ($values as $key => $value) {
            if (! $settings->has($key) || $settings->get($key) !== $value) {
                $settings->set($key, $value);
                $changed[] = $key;
            }
        }

        $featured = $this->syncFeatured(is_array($state['featured'] ?? null) ? $state['featured'] : []);

        if ($changed !== [] || $featured !== null) {
            PageCache::bump();
            app(AuditLogger::class)->log(AuditAction::Update, summary: array_filter([
                'settings' => $changed,
                'featured' => $featured,
            ], static fn (mixed $value): bool => $value !== null && $value !== []));
        }

        Notification::make()->success()->title('Ana sayfa vitrini kaydedildi')->send();
    }

    /**
     * @param  array<array-key, mixed>  $partner
     * @return array{visible: bool, eyebrow: string, title: string, text: string, url: string, button: string}
     */
    private function partnerState(array $partner): array
    {
        $string = static fn (string $key): string => is_string($partner[$key] ?? null) ? trim($partner[$key]) : '';

        return [
            'visible' => (bool) ($partner['visible'] ?? false),
            'eyebrow' => $string('eyebrow'),
            'title' => $string('title'),
            'text' => $string('text'),
            'url' => $string('url'),
            'button' => $string('button'),
        ];
    }

    /**
     * Öne çıkarmaları formdaki sırayla yazar. Değişiklik yoksa null, varsa yeni sıradaki "tür:kimlik" listesi.
     *
     * @param  array<array-key, mixed>  $rows
     * @return list<string>|null
     */
    private function syncFeatured(array $rows): ?array
    {
        $references = [];

        foreach ($rows as $row) {
            $reference = is_array($row) ? ShowcaseReference::fromKey((string) ($row['item'] ?? '')) : null;

            if ($reference instanceof ShowcaseReference && ! isset($references[$reference->key()])) {
                $references[$reference->key()] = $reference;
            }
        }

        $keys = array_keys($references);
        $current = array_map(
            static fn (HomeFeaturedItem $item): string => $item->reference()->key(),
            HomeFeaturedItem::query()->orderBy('sort_order')->orderBy('id')->get()->all(),
        );

        if ($keys === $current) {
            return null;
        }

        AuditLogger::withoutLogging(static function () use ($references): void {
            DB::transaction(static function () use ($references): void {
                $existing = HomeFeaturedItem::query()->get()->keyBy(static fn (HomeFeaturedItem $item): string => $item->reference()->key());

                foreach ($existing as $key => $item) {
                    if (! isset($references[$key])) {
                        $item->delete();
                    }
                }

                $order = 1;

                foreach ($references as $key => $reference) {
                    $item = $existing->get($key) ?? new HomeFeaturedItem(['content_type' => $reference->type, 'content_id' => $reference->id]);
                    $item->sort_order = $order++;
                    $item->save();
                }
            });
        });

        return $keys;
    }
}
