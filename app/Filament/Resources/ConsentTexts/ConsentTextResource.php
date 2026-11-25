<?php

declare(strict_types=1);

namespace App\Filament\Resources\ConsentTexts;

use App\Domain\Pages\PageTemplate;
use App\Filament\NavigationGroup;
use App\Filament\Resources\ConsentTexts\Pages\CreateConsentText;
use App\Filament\Resources\ConsentTexts\Pages\ListConsentTexts;
use App\Models\ConsentText;
use App\Models\Page;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Etkinlikler › Onay Metinleri (TG-SEC-14/15; docs/kararlar.md K-D0-04, K-D1-08): başvuru formundaki açık rıza onay
 * kutusu metninin sürümleri. Yalnızca eklenir: yeni sürüm (v2, v3 …) açılınca form onu gösterir; eski sürümler ve
 * onlara verilmiş rızalar değişmez. Yeni sürümü yalnızca Admin açar (ConsentTextPolicy); Editör görür.
 */
class ConsentTextResource extends Resource
{
    #[\Override]
    protected static ?string $model = ConsentText::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Events;

    #[\Override]
    protected static ?string $navigationLabel = 'Onay Metinleri';

    #[\Override]
    protected static ?int $navigationSort = 60;

    #[\Override]
    protected static ?string $modelLabel = 'Onay metni';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Onay metinleri';

    #[\Override]
    protected static ?string $slug = 'onay-metinleri';

    #[\Override]
    protected static bool $isGloballySearchable = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Text::make('Yeni sürüm açılınca başvuru formu bunu gösterir. Daha önce verilen rızalar, o kişinin gördüğü eski sürümle kayıtlı kalır.')
                ->columnSpanFull(),
            Textarea::make('checkbox_text')
                ->label('Onay kutusu metni')
                ->required()
                ->rows(4)
                ->maxLength(1000)
                ->default(static fn (): ?string => ConsentText::current()?->checkbox_text)
                ->helperText('"Aydınlatma Metni" ifadesi formda aydınlatma sayfasına bağlantı olur.')
                ->columnSpanFull(),
            Select::make('privacy_page_id')
                ->label('Aydınlatma metni sayfası')
                ->options(static fn (): array => Page::query()->where('template', PageTemplate::General->value)->orderBy('title')->pluck('title', 'id')->all())
                ->default(static fn (): ?int => ConsentText::current()?->privacy_page_id)
                ->searchable()
                ->required()
                ->helperText('Sayfanın şu anki sürüm numarası da kaydedilir (sonradan değişse de gösterilen metin bulunur).'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('version')->label('Sürüm')->badge(),
                TextColumn::make('checkbox_text')->label('Metin')->wrap()->limit(200),
                TextColumn::make('privacyPage.title')->label('Aydınlatma metni')
                    ->description(static fn (ConsentText $record): ?string => $record->privacy_page_revision === null ? null : 'Sayfa sürümü '.$record->privacy_page_revision)
                    ->placeholder('—'),
                TextColumn::make('registrations_count')->label('Rıza veren başvuru')->counts('registrations'),
                TextColumn::make('created_at')->label('Yayın')->dateTime('d.m.Y H:i'),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListConsentTexts::route('/'),
            'create' => CreateConsentText::route('/create'),
        ];
    }
}
