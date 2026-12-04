<?php

declare(strict_types=1);

namespace App\Filament\Resources\Members;

use App\Domain\Events\PhoneNumber;
use App\Domain\Members\MemberStatus;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Members\Pages\ListMembers;
use App\Filament\Resources\Members\Pages\ViewMember;
use App\Models\Member;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Etkinlikler › Üyeler (#64): siteye kayıtlı üyeler, e-posta doğrulama ve MFA durumu, engelleme/etkinleştirme
 * (audit_logs), KVKK JSON dışa aktarma ve Admin anonimleştirme (MemberAnonymizer). Genel aramaya kapalıdır.
 */
class MemberResource extends Resource
{
    #[\Override]
    protected static ?string $model = Member::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Events;

    #[\Override]
    protected static ?string $navigationLabel = 'Üyeler';

    #[\Override]
    protected static ?int $navigationSort = 25;

    #[\Override]
    protected static ?string $modelLabel = 'Üye';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Üyeler';

    #[\Override]
    protected static ?string $slug = 'uyeler';

    #[\Override]
    protected static ?string $recordTitleAttribute = 'full_name';

    #[\Override]
    protected static bool $isGloballySearchable = false;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->scopes(['withApprovedCount']))
            ->columns([
                TextColumn::make('full_name')
                    ->label('Ad soyad')
                    ->placeholder('Anonimleştirildi')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('E-posta')
                    ->placeholder('—')
                    ->searchable()
                    ->sortable(),
                IconColumn::make('email_verified')
                    ->label('E-posta doğrulandı')
                    ->state(static fn (Member $record): bool => $record->hasVerifiedEmail())
                    ->boolean(),
                IconColumn::make('mfa_enabled')
                    ->label('MFA')
                    ->state(static fn (Member $record): bool => $record->hasMfaEnabled())
                    ->boolean(),
                TextColumn::make('status_badge')
                    ->label('Durum')
                    ->state(static fn (Member $record): MemberStatus => $record->status())
                    ->badge(),
                TextColumn::make('approved_registrations_count')
                    ->label('Onaylı etkinlik')
                    ->badge()
                    ->color(static fn (mixed $state): string => (int) $state > 0 ? 'success' : 'gray')
                    ->sortable(),
                TextColumn::make('city')
                    ->label('Şehir')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('last_login_at')
                    ->label('Son giriş')
                    ->dateTime('d.m.Y H:i')
                    ->placeholder('Hiç giriş yapmadı')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Kayıt tarihi')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('email_verified_at')
                    ->label('E-posta doğrulandı')
                    ->nullable(),
                TernaryFilter::make('mfa_confirmed_at')
                    ->label('MFA etkin')
                    ->nullable(),
                SelectFilter::make('status')
                    ->label('Durum')
                    ->options(MemberStatus::class)
                    ->query(static function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        return match ($value) {
                            MemberStatus::Active->value => $query->whereNull('anonymized_at')->whereNull('blocked_at')->where('is_active', true),
                            MemberStatus::Blocked->value => $query->whereNull('anonymized_at')->whereNotNull('blocked_at'),
                            MemberStatus::Inactive->value => $query->whereNull('anonymized_at')->whereNull('blocked_at')->where('is_active', false),
                            MemberStatus::Anonymized->value => $query->whereNotNull('anonymized_at'),
                            default => $query,
                        };
                    }),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make([
                    MemberActions::block(),
                    MemberActions::unblock(),
                    MemberActions::export(),
                    MemberActions::erase(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Üye bilgileri')->columns(3)->columnSpanFull()->schema([
                TextEntry::make('full_name')->label('Ad soyad')->placeholder('Anonimleştirildi'),
                TextEntry::make('email')->label('E-posta')->placeholder('—'),
                TextEntry::make('status_badge')->label('Durum')->state(static fn (Member $record): MemberStatus => $record->status())->badge(),
                TextEntry::make('city')->label('Şehir')->placeholder('—'),
                TextEntry::make('phone_e164')
                    ->label('Telefon')
                    ->formatStateUsing(static fn (?string $state): string => PhoneNumber::tryParse($state)?->international() ?? '—')
                    ->placeholder('—'),
                TextEntry::make('last_login_at')->label('Son giriş')->dateTime('d.m.Y H:i')->placeholder('Hiç giriş yapmadı'),
                TextEntry::make('approved_registrations_count')
                    ->label('Onaylandığı etkinlik sayısı')
                    ->state(static fn (Member $record): int => $record->approved_registrations_count ?? $record->registrations()->approved()->count()),
                IconEntry::make('email_verified')
                    ->label('E-posta doğrulandı')
                    ->state(static fn (Member $record): bool => $record->hasVerifiedEmail())
                    ->boolean(),
                TextEntry::make('email_verified_at')->label('Doğrulama tarihi')->dateTime('d.m.Y H:i')->placeholder('Doğrulanmadı'),
                IconEntry::make('mfa_enabled')
                    ->label('İki adımlı doğrulama (MFA)')
                    ->state(static fn (Member $record): bool => $record->hasMfaEnabled())
                    ->boolean(),
            ]),
            Section::make('Rıza ve durum kayıtları')->columns(3)->columnSpanFull()->schema([
                TextEntry::make('consent_version')->label('Rıza sürümü')->placeholder('—'),
                TextEntry::make('consented_at')->label('Rıza tarihi')->dateTime('d.m.Y H:i')->placeholder('—'),
                TextEntry::make('created_at')->label('Kayıt tarihi')->dateTime('d.m.Y H:i'),
                TextEntry::make('blocked_at')->label('Engelleme tarihi')->dateTime('d.m.Y H:i')->placeholder('—'),
                TextEntry::make('block_reason')->label('Engelleme nedeni')->placeholder('—'),
                TextEntry::make('anonymized_at')->label('Anonimleştirildi')->dateTime('d.m.Y H:i')->placeholder('Hayır'),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMembers::route('/'),
            'view' => ViewMember::route('/{record}'),
        ];
    }
}
