<?php

declare(strict_types=1);

namespace App\Filament\Resources\EventRegistrations;

use App\Domain\Events\PhoneNumber;
use App\Domain\Events\RegistrationSource;
use App\Domain\Events\RegistrationStatus;
use App\Domain\Zoom\JoinPassStatus;
use App\Filament\Resources\Events\EventPanelExtensions;
use App\Models\Event;
use App\Models\EventJoinPass;
use App\Models\EventRegistration;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Başvuru tablosu (İG §4.7.3; docs/kararlar.md K-D1-06): etkinliğin "Başvurular" ilişki yöneticisi ve genel
 * Başvurular listesi aynı tabloyu kullanır. Kolonlar: kişi (ad, telefon, e-posta — yalnızca panelde, TG-SEC-13),
 * durum, kaynak, devamlılık, müdavimlik ("Daha önce N etkinliğe onaylandı"), rıza. Arama ad veya telefonla
 * (numara hangi biçimde yazılırsa yazılsın), süzgeçler durum, kaynak, devamlılık ve rıza.
 * Ek kolon/işlem/süzgeçler EventPanelExtensions'tan eklenir.
 */
final class RegistrationTable
{
    public static function configure(Table $table, ?Event $event = null): Table
    {
        $extensions = app(EventPanelExtensions::class);

        $columns = [
            TextColumn::make('event.title')
                ->label('Etkinlik')
                ->description(static fn (EventRegistration $record): string => $record->event->timeLabel()->startsAt->format('d.m.Y H:i'))
                ->visible(! $event instanceof Event)
                ->sortable(),
            TextColumn::make('full_name')
                ->label('Ad soyad')
                ->placeholder('Anonimleştirildi')
                ->searchable(query: static fn (Builder $query, string $search): Builder => self::search($query, $search))
                ->description(static fn (EventRegistration $record): ?string => self::history($record))
                ->extraAttributes(['data-test' => 'basvuru-ad']),
            TextColumn::make('email')
                ->label('E-posta')
                ->placeholder('—')
                ->copyable(),
            TextColumn::make('phone_e164')
                ->label('Telefon')
                ->formatStateUsing(static fn (?string $state): string => PhoneNumber::tryParse($state)?->international() ?? '—')
                ->placeholder('—')
                ->copyable()
                ->toggleable(),
            TextColumn::make('city')
                ->label('Şehir / ülke')
                ->placeholder('—')
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('note')
                ->label('Not')
                ->limit(60)
                ->placeholder('—')
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('status')
                ->label('Durum')
                ->badge()
                ->sortable()
                ->extraAttributes(['data-test' => 'basvuru-durumu']),
            TextColumn::make('join_pass_status')
                ->label('Oda durumu')
                ->badge()
                ->state(static fn (EventRegistration $record): ?JoinPassStatus => self::joinPassStatus($record))
                ->description(static fn (EventRegistration $record): ?string => self::joinPassDescription($record))
                ->placeholder('—')
                ->visible(! $event instanceof Event || $event->isApiEmbeddedZoom())
                ->toggleable()
                ->extraAttributes(['data-test' => 'basvuru-oda-durumu']),
            IconColumn::make('wants_continuation')
                ->label('Devam')
                ->boolean()
                ->tooltip('Sonraki oturumlara da katılmak istiyor')
                ->toggleable(),
            TextColumn::make('source')
                ->label('Kaynak')
                ->formatStateUsing(static fn (RegistrationSource $state): string => $state->getLabel())
                ->toggleable(isToggledHiddenByDefault: true),
            IconColumn::make('consent')
                ->label('Rıza')
                ->state(static fn (EventRegistration $record): bool => $record->hasConsent() && $record->consent_withdrawn_at === null)
                ->boolean()
                ->tooltip(static fn (EventRegistration $record): string => $record->hasConsent()
                    ? 'Onay metni '.$record->consent_version.' · '.$record->consented_at?->setTimezone(self::timezone())->format('d.m.Y H:i').($record->consent_withdrawn_at !== null ? ' · geri alındı' : '')
                    : 'Rıza kaydı yok')
                ->toggleable(),
            TextColumn::make('created_at')
                ->label('Başvuru')
                ->dateTime('d.m.Y H:i')
                ->sortable(),
            ...$extensions->registrationColumnsFor(),
        ];

        $filters = [
            SelectFilter::make('status')
                ->label('Durum')
                ->options(RegistrationStatus::options())
                ->multiple(),
            SelectFilter::make('source')
                ->label('Kaynak')
                ->options(collect(RegistrationSource::cases())->mapWithKeys(static fn (RegistrationSource $source): array => [$source->value => $source->getLabel()])->all()),
            TernaryFilter::make('wants_continuation')
                ->label('Sonraki oturumlara katılmak istiyor'),
            TernaryFilter::make('consent')
                ->label('Rıza')
                ->trueLabel('Rızası var')
                ->falseLabel('Rızası yok veya geri aldı')
                ->queries(
                    true: static fn (Builder $query): Builder => $query->whereNotNull('consented_at')->whereNull('consent_withdrawn_at'),
                    false: static fn (Builder $query): Builder => $query->where(static fn (Builder $inner): Builder => $inner->whereNull('consented_at')->orWhereNotNull('consent_withdrawn_at')),
                ),
            ...$extensions->registrationFiltersFor(),
        ];

        if (! $event instanceof Event) {
            array_unshift($filters, SelectFilter::make('event_id')
                ->label('Etkinlik')
                ->options(static fn (): array => RegistrationForm::eventOptions())
                ->searchable());
        }

        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $extensions->applyRegistrationQuery($query->with([
                'event' => static fn ($events) => $events->select(['id', 'title', 'starts_at', 'ends_at', 'medium', 'zoom_mode', 'zoom_external_id']),
                'participant' => static fn ($participants) => $participants->scopes(['withApprovedCount']),
                'member' => static fn ($members) => $members->scopes(['withApprovedCount']),
                'joinPass',
            ])))
            ->columns($columns)
            ->filters($filters)
            ->defaultSort('created_at')
            // Telefon "0555 000 00 01" gibi boşluklu yazılır; kelimelere bölünmeden tek ifade aranır.
            ->splitSearchTerms(false)
            ->recordActions([
                ...RegistrationActions::statusActions(),
                ActionGroup::make([
                    EditAction::make(),
                    RegistrationActions::resetJoinPass(),
                    RegistrationActions::revokeJoinPass(),
                    RegistrationActions::transfer(),
                    RegistrationActions::blockEmail(),
                    RegistrationActions::blockNumber(),
                    ...$extensions->registrationRecordActionsFor(),
                    DeleteAction::make()
                        ->modalDescription('Başvuru kalıcı olarak silinir (kişisel veri silme). Yalnızca Admin.'),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    RegistrationActions::bulkApprove(),
                    RegistrationActions::bulkTransition(RegistrationStatus::Rejected),
                    RegistrationActions::bulkTransition(RegistrationStatus::Cancelled),
                    RegistrationActions::bulkTransfer(),
                    RegistrationActions::bulkExport($event),
                    ...$extensions->registrationBulkActionsFor(),
                    DeleteBulkAction::make(),
                ])->extraDropdownAttributes(['data-test' => 'toplu-islemler']),
            ])
            ->emptyStateHeading('Başvuru yok')
            ->emptyStateDescription('Site formundan gelen, elle eklenen veya aktarılan başvurular burada listelenir.');
    }

    /**
     * Ad veya telefonla arama: "0555 000 00 01", "+90 555…", "5550000001" aynı kişiyi bulur.
     *
     * @param  Builder<EventRegistration>  $query
     * @return Builder<EventRegistration>
     */
    public static function search(Builder $query, string $search): Builder
    {
        $search = trim($search);
        $phone = PhoneNumber::tryParse($search);
        $digits = (string) preg_replace('/\D+/', '', $search);

        return $query->where(static function (Builder $inner) use ($search, $phone, $digits): void {
            $inner->where('full_name', 'like', '%'.$search.'%')
                ->orWhere('email', 'like', '%'.$search.'%');

            if ($phone instanceof PhoneNumber) {
                $inner->orWhere('phone_e164', $phone->e164());
            }

            if (strlen($digits) >= 4) {
                $inner->orWhere('phone_e164', 'like', '%'.$digits.'%');
            }
        });
    }

    /**
     * Müdavim tanıma (#65, İG §4.7.3): üyenin (veya eski katılımcı kaydının) bu başvuru dışında onaylandığı etkinlik sayısı.
     */
    public static function history(EventRegistration $record): ?string
    {
        if ($record->isAnonymized()) {
            return null;
        }

        $totalApproved = null;

        if ($record->member !== null) {
            $totalApproved = (int) $record->member->approved_registrations_count;
        } elseif ($record->participant !== null) {
            $totalApproved = (int) $record->participant->approved_registrations_count;
        }

        if ($totalApproved === null) {
            return null;
        }

        $count = $totalApproved - ($record->status === RegistrationStatus::Approved ? 1 : 0);

        return $count > 0 ? 'Daha önce '.$count.' etkinliğe onaylandı' : null;
    }

    private static function joinPassStatus(EventRegistration $record): ?JoinPassStatus
    {
        if ($record->joinPass instanceof EventJoinPass) {
            return $record->joinPass->status();
        }

        if ($record->status === RegistrationStatus::Approved && $record->member_id !== null && $record->event->isApiEmbeddedZoom()) {
            return JoinPassStatus::NotJoined;
        }

        return null;
    }

    private static function joinPassDescription(EventRegistration $record): ?string
    {
        $pass = $record->joinPass;

        if (! $pass instanceof EventJoinPass) {
            return null;
        }

        $parts = [];
        $timezone = self::timezone();

        if ($pass->isRevoked() && $pass->is_in_meeting) {
            $parts[] = 'Hâlâ odada';
        }

        if ($pass->joined_at !== null) {
            $parts[] = 'Giriş '.$pass->joined_at->setTimezone($timezone)->format('H:i');
        }

        if ($pass->left_at !== null) {
            $parts[] = 'Çıkış '.$pass->left_at->setTimezone($timezone)->format('H:i');
        }

        if ($pass->reset_count > 0) {
            $parts[] = 'Sıfırlama: '.$pass->reset_count;
        }

        return $parts === [] ? null : implode(' · ', $parts);
    }

    private static function timezone(): string
    {
        $timezone = config('app.display_timezone', 'Europe/Istanbul');

        return is_string($timezone) ? $timezone : 'Europe/Istanbul';
    }
}
