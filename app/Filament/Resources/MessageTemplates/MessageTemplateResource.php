<?php

declare(strict_types=1);

namespace App\Filament\Resources\MessageTemplates;

use App\Domain\WhatsApp\TemplateCategory;
use App\Domain\WhatsApp\TemplateMessage;
use App\Domain\WhatsApp\TemplateType;
use App\Domain\WhatsApp\TemplateVariable;
use App\Filament\NavigationGroup;
use App\Filament\Resources\MessageTemplates\Pages\CreateMessageTemplate;
use App\Filament\Resources\MessageTemplates\Pages\EditMessageTemplate;
use App\Filament\Resources\MessageTemplates\Pages\ListMessageTemplates;
use App\Filament\Support\GlobalSearchInMenuOrder;
use App\Models\MessageTemplate;
use App\Support\WhatsApp\WhatsAppConfig;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Throwable;
use UnitEnum;

/**
 * Etkinlikler › Mesaj Şablonları (İG §4.7.4; plan §6; docs/kararlar.md K-D2-01, K-D2-07). Şablon, Meta WhatsApp
 * Business Manager'da onaylanmış şablonun adı, dili ve {{1}} … değişkenlerinin hangi bilgiyle dolacağıdır. Yönetimi
 * yalnızca Admin'dir (MessageTemplatePolicy); Editör görür ve önizler.
 */
class MessageTemplateResource extends Resource
{
    use GlobalSearchInMenuOrder;

    #[\Override]
    protected static ?string $model = MessageTemplate::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleBottomCenterText;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Events;

    #[\Override]
    protected static ?int $navigationSort = 40;

    #[\Override]
    protected static ?string $modelLabel = 'Mesaj şablonu';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Mesaj Şablonları';

    #[\Override]
    protected static ?string $slug = 'mesaj-sablonlari';

    #[\Override]
    protected static ?string $recordTitleAttribute = 'label';

    /**
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['label', 'name'];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Meta şablonu')
                ->description('WhatsApp Business Manager\'da onaylanmış şablonun adı ve dili birebir yazılır. Onaysız veya farklı adlı şablonla mesaj gönderilemez.')
                ->columns(2)
                ->schema([
                    TextInput::make('label')
                        ->label('Panelde görünen ad')
                        ->required()
                        ->maxLength(120)
                        ->extraInputAttributes(['data-test' => 'sablon-adi']),
                    Select::make('type')
                        ->label('Amaç')
                        ->options(TemplateType::class)
                        ->required()
                        ->native(false)
                        ->live()
                        ->afterStateUpdated(static function (mixed $state, Get $get, Set $set): void {
                            $type = $state instanceof TemplateType ? $state : TemplateType::tryFrom(is_string($state) ? $state : '');

                            if ($type instanceof TemplateType && in_array($get('variables'), [[], null], true)) {
                                // Basit tekrarlayıcının iç biçimi: [uuid => ['variable' => değer]].
                                $items = [];

                                foreach ($type->suggestedVariables() as $variable) {
                                    $items[(string) Str::uuid()] = ['variable' => $variable->value];
                                }

                                $set('variables', $items);
                            }
                        })
                        ->helperText('Aynı amaçtaki mesaj bir kişiye yeniden gönderim istenmedikçe bir kez gider.')
                        ->extraAttributes(['data-test' => 'sablon-amaci']),
                    TextInput::make('name')
                        ->label('Meta şablon adı')
                        ->required()
                        ->maxLength(191)
                        ->regex('/^[A-Za-z0-9_]+$/')
                        ->validationMessages(['regex' => 'Yalnızca harf (Türkçe karakter olmadan), rakam ve alt çizgi; küçük harfe çevrilir.'])
                        ->helperText('Ör. zoom_baglantisi')
                        ->extraInputAttributes(['data-test' => 'sablon-meta-adi']),
                    TextInput::make('language')
                        ->label('Dil kodu')
                        ->required()
                        ->maxLength(15)
                        ->default(static fn (): string => app(WhatsAppConfig::class)->templateLanguage())
                        ->helperText('Meta şablon dil kodu, ör. tr'),
                    Select::make('category')
                        ->label('Meta kategorisi')
                        ->options(TemplateCategory::class)
                        ->default(TemplateCategory::Utility->value)
                        ->required()
                        ->native(false),
                    Toggle::make('is_active')
                        ->label('Kullanımda')
                        ->default(true)
                        ->helperText('Kapalı şablon gönderimde seçilemez; zamanlanmış gönderimleri iptal olur.'),
                ]),
            Section::make('Metin ve değişkenler')
                ->columns(2)
                ->schema([
                    Textarea::make('body')
                        ->label('Onaylı metin (önizleme için)')
                        ->rows(8)
                        ->live(onBlur: true)
                        ->helperText('Meta\'da onaylanan metnin kopyası; {{1}}, {{2}} … yer tutucularıyla. Meta\'ya gönderilmez, yalnızca önizlemede kullanılır.')
                        ->rule(static fn (Get $get): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                            if (! is_string($value) || trim($value) === '') {
                                return;
                            }

                            $problem = TemplateMessage::mismatch($value, count((array) $get('variables')));

                            if ($problem !== null) {
                                $fail($problem);
                            }
                        })
                        ->extraInputAttributes(['data-test' => 'sablon-metni']),
                    Repeater::make('variables')
                        ->label('Değişkenler ({{1}}, {{2}} … sırasıyla)')
                        ->simple(
                            Select::make('variable')
                                ->options(TemplateVariable::options())
                                ->required()
                                ->native(false),
                        )
                        ->default([])
                        ->reorderable()
                        ->live()
                        ->addActionLabel('Değişken ekle'),
                    TextEntry::make('preview')
                        ->label('Önizleme (örnek değerlerle)')
                        ->columnSpanFull()
                        ->state(static fn (Get $get): string => self::preview($get))
                        ->extraAttributes(['class' => 'whitespace-pre-line', 'data-test' => 'sablon-onizleme']),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('label')
            ->columns([
                TextColumn::make('label')->label('Ad')->searchable()->sortable(),
                TextColumn::make('type')->label('Amaç')->badge(),
                TextColumn::make('name')->label('Meta adı')->searchable()->fontFamily('mono'),
                TextColumn::make('language')->label('Dil'),
                IconColumn::make('is_active')->label('Kullanımda')->boolean(),
                TextColumn::make('updated_at')->label('Güncellendi')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('type')->label('Amaç')->options(TemplateType::class),
                TernaryFilter::make('is_active')->label('Kullanımda'),
            ])
            ->recordActions([
                ViewAction::make()->hidden(static fn (MessageTemplate $record): bool => auth()->user()?->can('update', $record) ?? false),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMessageTemplates::route('/'),
            'create' => CreateMessageTemplate::route('/create'),
            'edit' => EditMessageTemplate::route('/{record}/edit'),
        ];
    }

    private static function preview(Get $get): string
    {
        $body = $get('body');
        $variables = [];

        foreach ((array) $get('variables') as $item) {
            $value = is_array($item) ? ($item['variable'] ?? null) : $item;
            $variable = $value instanceof TemplateVariable ? $value : TemplateVariable::tryFrom(is_string($value) ? $value : '');

            if ($variable instanceof TemplateVariable) {
                $variables[] = $variable;
            }
        }

        try {
            return new TemplateMessage('onizleme', 'tr', $variables, is_string($body) ? $body : null)->sample()->preview() ?: '—';
        } catch (Throwable) {
            return '—';
        }
    }
}
