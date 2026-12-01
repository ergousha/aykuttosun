<?php

declare(strict_types=1);

namespace App\Filament\Resources\SitePages\Schemas;

use App\Domain\Blocks\ContentBlocks;
use App\Domain\Media\MediaRole;
use App\Domain\Pages\AppGuideFields;
use App\Domain\Pages\AppGuidePlatform;
use App\Domain\Pages\PageTemplate;
use App\Filament\Content\PublicationFields;
use App\Filament\Forms\Components\MediaPicker;
use App\Filament\Forms\Components\ParagraphRichEditor;
use App\Models\Page;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * Sayfa formu (Site › Sayfalar). Ortak alanlar (başlık, kısa ad, alt başlık, adres, yayın, arama motoru) ve
 * şablona özgü bölüm: biyografi alanları, iletişim sütun başlıkları, uygulama rehberi adımları veya genel sayfanın
 * içerik blokları. Şablon yalnızca kayıtta belirlenir: panelden yalnızca genel sayfa oluşturulur; sistem
 * sayfalarının şablonu ve adresi değişmez (K-C7-03).
 */
final class PageForm
{
    /** Adım metinlerinin biçim yardımı (App\Domain\Pages\StepMarkup). */
    public const string STEP_HELP = 'Kalın için **metin**, tuş/menü öğesi için [[Metin]], simgeli tuş için [[{ios-share}Paylaş]] yazın. Simgeler: ios-share, plus-square, dots, download, share.';

    public static function configure(Schema $schema): Schema
    {
        $record = $schema->getRecord();
        $isCreate = ! $record instanceof Page;
        $template = $record instanceof Page ? $record->template : PageTemplate::General;

        return $schema->components([
            self::pageSection($template, $isCreate),
            PublicationFields::section()->columnSpanFull(),
            ...self::templateSections($template),
            ...($template->supportsAudio() ? [
                Section::make('Ses')
                    ->description('Ses dosyası yüklenirse sayfada "Sesli Dinle" oynatıcısı görünür; yüklenmezse hiç görünmez.')
                    ->columnSpanFull()
                    ->schema([MediaPicker::make('audio')->label('Ses dosyası')->role(MediaRole::Audio)]),
            ] : []),
            Section::make('Arama motorları ve paylaşım')
                ->columnSpanFull()
                ->collapsible()
                ->collapsed()
                ->columns(1)
                ->schema([
                    TextInput::make('meta_title')
                        ->label('Sekme ve paylaşım başlığı')
                        ->helperText('Boşsa sayfa başlığı kullanılır; sonuna " | Aykut Tosun" eklenir.')
                        ->maxLength(255),
                    Textarea::make('meta_description')
                        ->label('Arama motoru açıklaması')
                        ->helperText('Boşsa sayfanın giriş metninden üretilir.')
                        ->rows(2)
                        ->maxLength(500),
                ]),
        ])->columns(2);
    }

    private static function pageSection(PageTemplate $template, bool $isCreate): Section
    {
        $creatableOptions = [];

        foreach (PageTemplate::creatableCases() as $case) {
            $creatableOptions[$case->value] = $case->getLabel();
        }

        $effectiveTemplate = static fn (Get $get): PageTemplate => $isCreate
            ? (PageTemplate::tryFrom((string) $get('template')) ?? PageTemplate::General)
            : $template;

        return Section::make('Sayfa')
            ->columnSpanFull()
            ->columns(2)
            ->schema([
                ...($isCreate ? [
                    Select::make('template')
                        ->label('Şablon')
                        ->options($creatableOptions)
                        ->default(static fn (): string => request()->query('sablon') === PageTemplate::TefekkurilikAlt->value
                            ? PageTemplate::TefekkurilikAlt->value
                            : PageTemplate::General->value)
                        ->required()
                        ->in(array_keys($creatableOptions))
                        ->selectablePlaceholder(false)
                        ->live()
                        ->columnSpanFull()
                        ->extraInputAttributes(['data-test' => 'sayfa-sablon']),
                ] : []),
                ...($template->isSystem() ? [
                    Callout::make('Sistem sayfası: '.$template->getLabel())
                        ->description('Bu sayfa sitede '.$template->path('').' adresindedir. Şablonu ve adresi değiştirilemez, silinemez.')
                        ->info()
                        ->columnSpanFull(),
                ] : []),
                TextInput::make('title')
                    ->label('Başlık')
                    ->required()
                    ->maxLength(255)
                    ->extraInputAttributes(['data-test' => 'sayfa-basligi']),
                TextInput::make('nav_label')
                    ->label('Kısa ad')
                    ->helperText(static fn (Get $get): string => $effectiveTemplate($get) === PageTemplate::TefekkurilikAlt
                        ? 'Tefekkürîlik sekme çubuğunda ve yol izinde görünür; boşsa başlık.'
                        : 'Yol izinde (Ana Sayfa / …) görünür; boşsa başlık.')
                    ->maxLength(120),
                TextInput::make('sort_order')
                    ->label('Sekme sırası')
                    ->helperText('Küçük sayı önce gelir (ör. 10, 20, 30); kök Tefekkürîlik sekmesi daima ilk sıradadır.')
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->default(10)
                    ->visible(static fn (Get $get): bool => $effectiveTemplate($get) === PageTemplate::TefekkurilikAlt)
                    ->extraInputAttributes(['data-test' => 'sayfa-sira']),
                Textarea::make('subtitle')
                    ->label($template === PageTemplate::Biography ? 'Unvan satırı' : 'Giriş metni')
                    ->helperText($template === PageTemplate::Biography ? 'Başlığın altında görünür, ör. Eğitimci · Neyzen · Müzisyen.' : 'Başlığın altında görünen kısa açıklama.')
                    ->rows(2)
                    ->maxLength(500)
                    ->columnSpanFull()
                    ->extraInputAttributes(['data-test' => 'sayfa-alt-basligi']),
                TextInput::make('slug')
                    ->label('Kısa adres')
                    ->prefix(static fn (Get $get): string => $effectiveTemplate($get)->urlPrefix())
                    ->helperText($template->isSystem() ? 'Sistem sayfasının sabit adresi; değişmez.' : 'Boş bırakılırsa başlıktan üretilir. Yayınlanmış bir sayfanın adresini değiştirmek eski bağlantıları bozar.')
                    ->disabled($template->isSystem())
                    ->dehydrated(! $template->isSystem())
                    ->maxLength(180)
                    ->columnSpanFull(),
            ]);
    }

    /**
     * @return list<Component>
     */
    private static function templateSections(PageTemplate $template): array
    {
        return match ($template) {
            PageTemplate::Biography => self::biography(),
            PageTemplate::Contact => self::contact(),
            PageTemplate::AppGuide => self::appGuide(),
            PageTemplate::Tefekkurilik, PageTemplate::TefekkurilikAlt, PageTemplate::General => [
                Section::make('İçerik')->columnSpanFull()->schema([
                    ContentBlocks::make('body')->extraAttributes(['data-test' => 'sayfa-govdesi']),
                ]),
            ],
        };
    }

    /**
     * @return list<Component>
     */
    private static function biography(): array
    {
        return [
            Section::make('Portre')
                ->columnSpanFull()
                ->schema([MediaPicker::make('portrait')->label('Portre fotoğrafı')->role(MediaRole::Portrait)]),
            Section::make('Biyografi')
                ->columnSpanFull()
                ->statePath('fields')
                ->schema([
                    TagsInput::make('tags')
                        ->label('Uzmanlık etiketleri')
                        ->placeholder('Etiket ekleyin')
                        ->helperText('Portrenin yanında görünür, ör. Ney, Müzik Terapi, Tasavvuf.')
                        ->nestedRecursiveRules(['string', 'max:60']),
                    Textarea::make('lead')
                        ->label('Öne çıkan giriş paragrafı')
                        ->required()
                        ->rows(4)
                        ->autosize()
                        ->extraInputAttributes(['data-test' => 'biyografi-giris-alani']),
                    ParagraphRichEditor::make('paragraphs')
                        ->label('Biyografi metni')
                        ->helperText('Biyografi paragraflarını tek metin alanında yazın; Enter ile yeni paragrafa geçin.')
                        ->json()
                        ->stickyToolbar()
                        ->toolbarButtons([['undo', 'redo']])
                        ->floatingToolbars([])
                        ->extraAttributes(['data-test' => 'biyografi-metni-alani']),
                    Section::make('Âyet / alıntı kutusu')
                        ->description('Biyografinin sonunda vurgulu kutu ve altında kapanış değerlendirmesi.')
                        ->schema([
                            Textarea::make('quote_text')->label('Metin')->rows(2)->autosize(),
                            TextInput::make('quote_source')->label('Kaynak')->maxLength(255),
                            Textarea::make('quote_closing')->label('Kapanış değerlendirmesi')->rows(3)->autosize(),
                        ]),
                    TagsInput::make('knows_about')
                        ->label('Uzmanlık alanları (arama motorları için)')
                        ->helperText('Yapılandırılmış veride (schema.org Person "knowsAbout") kullanılır; sayfada görünmez.')
                        ->nestedRecursiveRules(['string', 'max:80']),
                ]),
        ];
    }

    /**
     * @return list<Component>
     */
    private static function contact(): array
    {
        return [
            Section::make('Sütunlar')
                ->description('Kanallar (telefon, WhatsApp, e-posta, sosyal medya) Site › İletişim Kanalları ekranında yönetilir; o ekran yalnızca Yöneticiye açıktır.')
                ->columnSpanFull()
                ->columns(2)
                ->statePath('fields')
                ->schema([
                    TextInput::make('school_heading')
                        ->label('Sol sütun başlığı (Tefekkür Denizi İrfan Okulu)')
                        ->required()
                        ->maxLength(120),
                    TextInput::make('author_heading')
                        ->label('Sağ sütun başlığı (Aykut Tosun)')
                        ->required()
                        ->maxLength(120),
                ]),
        ];
    }

    /**
     * @return list<Component>
     */
    private static function appGuide(): array
    {
        $labels = ['ios' => 'iPhone / iPad', 'android' => 'Android', 'desktop' => 'Bilgisayar'];
        $platforms = [];

        foreach (AppGuideFields::PLATFORMS as $key) {
            $platforms[] = Section::make($labels[$key])
                ->statePath($key)
                ->columns(2)
                ->collapsible()
                ->schema([
                    TextInput::make('tab')->label('Sekme adı')->required()->maxLength(60),
                    TextInput::make('heading')->label('Kart başlığı')->required()->maxLength(120),
                    Repeater::make('steps')
                        ->label('Adımlar')
                        ->helperText(self::STEP_HELP)
                        ->simple(TextInput::make('text')->label('Adım')->required()->maxLength(500)->extraInputAttributes(['data-test' => 'uygulama-adim-'.AppGuidePlatform::testName($key)]))
                        ->reorderableWithDragAndDrop()
                        ->addActionLabel('Adım ekle')
                        ->defaultItems(0)
                        ->columnSpanFull(),
                ]);
        }

        return [
            Group::make()
                ->statePath('fields')
                ->columnSpanFull()
                ->schema([
                    Section::make('Tek dokunuşla yükleme kartı')
                        ->description('Yalnızca tarayıcı doğrudan kurulumu desteklediğinde görünür.')
                        ->columns(2)
                        ->schema([
                            TextInput::make('install_title')->label('Başlık')->required()->maxLength(120),
                            TextInput::make('install_button')->label('Düğme')->required()->maxLength(60),
                            TextInput::make('install_text')->label('Açıklama')->maxLength(255)->columnSpanFull(),
                            TextInput::make('standalone_note')
                                ->label('Uygulama olarak açıkken görünen not')
                                ->helperText('Başında "✓ Harika!" yazar.')
                                ->maxLength(255)
                                ->columnSpanFull(),
                        ]),
                    Group::make()->statePath('platforms')->schema($platforms),
                    Section::make('Alt bölüm')
                        ->columns(2)
                        ->schema([
                            TextInput::make('why_title')->label('Not başlığı')->maxLength(120),
                            TextInput::make('share_label')->label('Paylaş düğmesi')->required()->maxLength(60),
                            Textarea::make('why_text')->label('Not metni')->rows(3)->maxLength(500)->columnSpanFull(),
                        ]),
                ]),
        ];
    }
}
