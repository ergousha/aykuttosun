<?php

declare(strict_types=1);

namespace App\Filament\Resources\Participants;

use App\Domain\Events\PhoneNumber;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Participants\Pages\ListParticipants;
use App\Filament\Resources\Participants\Pages\ViewParticipant;
use App\Models\Participant;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Etkinlikler › Katılımcılar (İG §4.7.3 müdavim tanıma, TG-SEC-15; docs/kararlar.md K-D1-08): telefonla tanınan kişi,
 * başvuru ve onay sayısı, son etkinliği. Editör ve Admin görür; verisini dışa aktarma ve silme yalnızca Admin.
 * Kayıtlar başvurularla açılır (elle ekleme/düzenleme yok). Genel aramaya kapalı (kişisel veri).
 */
class ParticipantResource extends Resource
{
    #[\Override]
    protected static ?string $model = Participant::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Events;

    #[\Override]
    protected static ?string $navigationLabel = 'Katılımcılar';

    #[\Override]
    protected static ?int $navigationSort = 30;

    #[\Override]
    protected static ?string $modelLabel = 'Katılımcı';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Katılımcılar';

    #[\Override]
    protected static ?string $slug = 'katilimcilar';

    #[\Override]
    protected static ?string $recordTitleAttribute = 'full_name';

    #[\Override]
    protected static bool $isGloballySearchable = false;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->scopes(['withApprovedCount'])->withCount('registrations'))
            ->columns([
                TextColumn::make('full_name')
                    ->label('Ad soyad')
                    ->placeholder('Anonimleştirildi')
                    ->searchable(query: static function (Builder $query, string $search): Builder {
                        $phone = PhoneNumber::tryParse($search);

                        return $query->where(static fn (Builder $inner): Builder => $inner->where('full_name', 'like', '%'.trim($search).'%')
                            ->when($phone instanceof PhoneNumber, static fn (Builder $byPhone): Builder => $byPhone->orWhere('phone_e164', $phone?->e164())));
                    }),
                TextColumn::make('phone_e164')
                    ->label('Telefon')
                    ->formatStateUsing(static fn (?string $state): string => PhoneNumber::tryParse($state)?->international() ?? '—')
                    ->placeholder('—'),
                TextColumn::make('email')->label('E-posta')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('approved_registrations_count')->label('Onaylandığı')->sortable(),
                TextColumn::make('registrations_count')->label('Başvuru')->sortable(),
                TextColumn::make('anonymized_at')->label('Anonimleştirildi')->dateTime('d.m.Y')->placeholder('—')->sortable(),
                TextColumn::make('updated_at')->label('Son başvuru')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->filters([
                TernaryFilter::make('anonymized_at')->label('Anonimleştirilmiş')->nullable(),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make([ParticipantActions::export(), ParticipantActions::erase()]),
            ])
            ->defaultSort('updated_at', 'desc')
            // Telefon "0555 000 00 01" gibi boşluklu yazılır; kelimelere bölünmeden tek ifade aranır.
            ->splitSearchTerms(false);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Kişi')->columns(3)->columnSpanFull()->schema([
                TextEntry::make('full_name')->label('Ad soyad')->placeholder('Anonimleştirildi'),
                TextEntry::make('phone_e164')->label('Telefon')->formatStateUsing(static fn (?string $state): string => PhoneNumber::tryParse($state)?->international() ?? '—')->placeholder('—'),
                TextEntry::make('email')->label('E-posta')->placeholder('—'),
                TextEntry::make('anonymized_at')->label('Anonimleştirildi')->dateTime('d.m.Y H:i')->placeholder('Hayır'),
                TextEntry::make('last_event')->label('Son etkinlik')->state(static fn (Participant $record): ?string => $record->lastEventStartsAt()?->setTimezone('Europe/Istanbul')->format('d.m.Y H:i'))->placeholder('—'),
            ]),
            Section::make('Başvurular')->columnSpanFull()->schema([
                RepeatableEntry::make('registrations')
                    ->hiddenLabel()
                    ->columns(4)
                    ->schema([
                        TextEntry::make('event.title')->label('Etkinlik'),
                        TextEntry::make('event.starts_at')->label('Tarih')->dateTime('d.m.Y H:i'),
                        TextEntry::make('status')->label('Durum')->badge(),
                        TextEntry::make('consent_version')->label('Rıza')->placeholder('Yok'),
                    ]),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListParticipants::route('/'),
            'view' => ViewParticipant::route('/{record}'),
        ];
    }
}
