<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Widgets;

use App\Domain\Members\MemberStatus;
use App\Filament\Resources\Members\MemberActions;
use App\Filament\Resources\Members\MemberResource;
use App\Models\Member;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Yönetim › Kullanıcılar sayfasında normal site kullanıcılarının (members) da listelenmesi.
 * Panel kullanıcılarından (users) veritabanı ve kimlik düzleminde tamamen ayrı kalır; yalnızca etkin Admin görür.
 */
class SiteMembersTableWidget extends TableWidget
{
    #[\Override]
    protected static bool $isDiscovered = false;

    #[\Override]
    protected static bool $isLazy = false;

    #[\Override]
    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $actor = Auth::user();

        return $actor instanceof User && $actor->isActiveAdmin();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Member::query()->scopes(['withApprovedCount']))
            ->heading('Site Üyeleri')
            ->description('Site üzerinden kayıt olan normal kullanıcılar. Yönetim paneline erişimleri yoktur.')
            ->columns([
                TextColumn::make('full_name')
                    ->label('Ad Soyad')
                    ->placeholder('Anonimleştirildi')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('E-posta')
                    ->placeholder('—')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('account_kind')
                    ->label('Rol')
                    ->state('Üye')
                    ->badge()
                    ->color('gray'),
                IconColumn::make('email_verified')
                    ->label('E-posta doğrulandı')
                    ->state(static fn (Member $record): bool => $record->hasVerifiedEmail())
                    ->boolean(),
                IconColumn::make('mfa_enabled')
                    ->label('İki adımlı doğrulama')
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
                TextColumn::make('last_login_at')
                    ->label('Son giriş')
                    ->dateTime('d.m.Y H:i')
                    ->placeholder('Hiç giriş yapmadı')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Kayıt tarihi')
                    ->dateTime('d.m.Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('email_verified_at')
                    ->label('E-posta doğrulandı')
                    ->nullable(),
                TernaryFilter::make('mfa_confirmed_at')
                    ->label('İki adımlı doğrulama')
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
                Action::make('viewMember')
                    ->label('Görüntüle')
                    ->icon(Heroicon::OutlinedEye)
                    ->url(static fn (Member $record): string => MemberResource::getUrl('view', ['record' => $record])),
                ActionGroup::make([
                    MemberActions::block(),
                    MemberActions::unblock(),
                    MemberActions::export(),
                    MemberActions::erase(),
                ]),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Henüz kayıtlı site üyesi yok.');
    }
}
