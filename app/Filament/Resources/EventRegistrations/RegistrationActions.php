<?php

declare(strict_types=1);

namespace App\Filament\Resources\EventRegistrations;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\Events\RegistrationStateMachine;
use App\Domain\Events\RegistrationStatus;
use App\Exceptions\JoinPassUnavailableException;
use App\Exceptions\ZoomException;
use App\Models\BlockedEmail;
use App\Models\BlockedNumber;
use App\Models\Event;
use App\Models\EventJoinPass;
use App\Models\EventRegistration;
use App\Models\User;
use App\Support\Events\EventEmailDispatcher;
use App\Support\Events\RegistrationApprover;
use App\Support\Events\RegistrationExport;
use App\Support\Events\RegistrationTransfer;
use App\Support\Zoom\JoinPassService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use LogicException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Başvuru işlemleri (#65, TG-APP-16): dört durumlu sadeleştirilmiş iş akışı (Onay Bekliyor, Onaylandı, Reddedildi,
 * İptal Edildi), tekli/toplu onay (RegistrationApprover → otomatik onay e-postası), aktarma, e-posta engelleme ve
 * CSV/XLSX dışa aktarma.
 */
final class RegistrationActions
{
    public static function approve(): Action
    {
        return Action::make('onayla')
            ->label('Onayla')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(static fn (EventRegistration $record): bool => self::canChange($record) && $record->status !== RegistrationStatus::Approved)
            ->extraAttributes(['data-test' => 'basvuru-onayla'])
            ->action(static function (EventRegistration $record): void {
                abort_unless(self::canChange($record), 403);
                $approved = app(RegistrationApprover::class)->approve($record, self::user());

                if ($approved) {
                    Notification::make()->success()->title('Başvuru onaylandı')->send();
                } else {
                    Notification::make()->info()->title('Başvurunun durumu değişmedi')->send();
                }
            });
    }

    /**
     * Onay dışındaki durum geçişleri.
     */
    public static function transition(RegistrationStatus $to): Action
    {
        [$name, $label, $icon, $color] = match ($to) {
            RegistrationStatus::Rejected => ['reddet', 'Reddet', Heroicon::OutlinedXCircle, 'danger'],
            RegistrationStatus::Cancelled => ['iptal-et', 'İptal et', Heroicon::OutlinedNoSymbol, 'gray'],
            RegistrationStatus::Pending => ['beklemeye-al', 'Beklemeye al', Heroicon::OutlinedClock, 'warning'],
            RegistrationStatus::Approved => throw new LogicException('Onay RegistrationActions::approve() ile verilir.'),
        };

        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->color($color)
            ->visible(static fn (EventRegistration $record): bool => self::canChange($record) && RegistrationStateMachine::canTransition($record->status, $to))
            ->requiresConfirmation(in_array($to, [RegistrationStatus::Rejected, RegistrationStatus::Cancelled], true))
            ->schema(in_array($to, [RegistrationStatus::Rejected, RegistrationStatus::Cancelled], true)
                ? [Textarea::make('note')->label('Karar notu (isteğe bağlı, yalnızca panelde görünür)')->rows(2)->maxLength(500)]
                : [])
            ->extraAttributes(['data-test' => 'basvuru-'.$name])
            ->action(static function (EventRegistration $record, array $data) use ($to, $label): void {
                abort_unless(self::canChange($record), 403);
                $note = $data['note'] ?? null;
                $record->transitionTo($to, is_string($note) ? $note : null)->save();
                Notification::make()->success()->title($label.': '.$to->getLabel())->send();
            });
    }

    /**
     * @return list<Action>
     */
    public static function statusActions(): array
    {
        return [
            self::approve(),
            self::transition(RegistrationStatus::Rejected),
            self::transition(RegistrationStatus::Cancelled),
            self::transition(RegistrationStatus::Pending),
        ];
    }

    public static function bulkApprove(): BulkAction
    {
        return BulkAction::make('secilenleri-onayla')
            ->label('Seçilenleri Onayla')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading('Seçilen başvurular onaylansın mı?')
            ->modalDescription('Seçilen başvurular onaylanır ve onay e-postaları kuyruğa alınır.')
            ->visible(static fn (): bool => Gate::allows('updateAny', EventRegistration::class))
            ->extraAttributes(['data-test' => 'secilenleri-onayla'])
            ->deselectRecordsAfterCompletion()
            ->action(static function (Collection $records): void {
                abort_unless(Gate::allows('updateAny', EventRegistration::class), 403);
                $approved = 0;
                $unchanged = 0;
                $groups = [];

                foreach ($records as $record) {
                    if ($record instanceof EventRegistration && ! $record->isAnonymized()) {
                        $groups[$record->event_id][] = $record;
                    }
                }

                foreach ($groups as $eventId => $group) {
                    $summary = app(RegistrationApprover::class)->approveMany($eventId, $group, self::user());
                    $approved += $summary['approved'];
                    $unchanged += $summary['unchanged'];
                }

                self::notifyApproval($approved, $unchanged);
            });
    }

    public static function approveAllPending(Event $event): Action
    {
        return Action::make('bekleyenlerin-hepsini-onayla')
            ->label('Bekleyenlerin hepsini onayla')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->requiresConfirmation()
            ->modalDescription('Onay bekleyen bütün başvurular onaylanır ve onay e-postaları kuyruğa alınır.')
            ->visible(static fn (): bool => Gate::allows('updateAny', EventRegistration::class) && $event->registrations()->where('status', RegistrationStatus::Pending->value)->exists())
            ->extraAttributes(['data-test' => 'bekleyenleri-onayla'])
            ->modalSubmitAction(static fn (Action $action): Action => $action->extraAttributes(['data-test' => 'bekleyenleri-onayla-onay']))
            ->action(static function () use ($event): void {
                abort_unless(Gate::allows('updateAny', EventRegistration::class), 403);
                $pending = $event->registrations()->where('status', RegistrationStatus::Pending->value)->whereNull('anonymized_at')->pluck('id')->all();
                $summary = app(RegistrationApprover::class)->approveMany($event, $pending, self::user());
                self::notifyApproval($summary['approved'], $summary['unchanged']);
            });
    }

    public static function bulkTransition(RegistrationStatus $to): BulkAction
    {
        [$name, $label, $color] = match ($to) {
            RegistrationStatus::Rejected => ['secilenleri-reddet', 'Seçilenleri Reddet', 'danger'],
            default => ['secilenleri-iptal-et', 'Seçilenleri İptal Et', 'gray'],
        };

        return BulkAction::make($name)
            ->label($label)
            ->color($color)
            ->icon($to === RegistrationStatus::Rejected ? Heroicon::OutlinedXCircle : Heroicon::OutlinedNoSymbol)
            ->requiresConfirmation()
            ->visible(static fn (): bool => Gate::allows('updateAny', EventRegistration::class))
            ->deselectRecordsAfterCompletion()
            ->action(static function (Collection $records) use ($to): void {
                abort_unless(Gate::allows('updateAny', EventRegistration::class), 403);
                $changed = 0;
                $skipped = 0;

                /** @var EventRegistration $record */
                foreach ($records as $record) {
                    if ($record->isAnonymized() || ! RegistrationStateMachine::canTransition($record->status, $to)) {
                        $skipped++;

                        continue;
                    }

                    $record->transitionTo($to)->save();
                    $changed++;
                }

                Notification::make()->success()
                    ->title($changed.' başvuru: '.$to->getLabel())
                    ->body($skipped > 0 ? $skipped.' başvurunun durumu bu geçişe uygun olmadığı için değişmedi.' : null)
                    ->send();
            });
    }

    public static function transfer(): Action
    {
        return Action::make('aktar')
            ->label('Başka etkinliğe aktar')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('gray')
            ->visible(static fn (EventRegistration $record): bool => Gate::allows('create', EventRegistration::class) && ! $record->isAnonymized())
            ->schema(self::transferSchema())
            ->action(static function (EventRegistration $record, array $data): void {
                self::runTransfer([$record], $data);
            });
    }

    public static function bulkTransfer(): BulkAction
    {
        return BulkAction::make('secilenleri-aktar')
            ->label('Seçilenleri başka etkinliğe aktar')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('gray')
            ->visible(static fn (): bool => Gate::allows('create', EventRegistration::class))
            ->schema(self::transferSchema())
            ->deselectRecordsAfterCompletion()
            ->action(static function (Collection $records, array $data): void {
                /** @var list<EventRegistration> $list */
                $list = $records->all();
                self::runTransfer($list, $data);
            });
    }

    public static function export(?Event $event = null): Action
    {
        return Action::make('disari-aktar')
            ->label('Dışa aktar')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->visible(static fn (): bool => Gate::allows('export', EventRegistration::class))
            ->schema([self::formatSelect()])
            ->modalSubmitActionLabel('İndir')
            ->extraAttributes(['data-test' => 'basvurular-disari-aktar'])
            ->modalSubmitAction(static fn (Action $action): Action => $action->extraAttributes(['data-test' => 'disari-aktar-indir']))
            ->action(static function (array $data, HasTable $livewire) use ($event): BinaryFileResponse {
                /** @var Builder<EventRegistration> $query */
                $query = $livewire->getFilteredTableQuery() ?? EventRegistration::query()->whereRaw('1 = 0');

                return self::download($query, self::format($data), $event);
            });
    }

    public static function bulkExport(?Event $event = null): BulkAction
    {
        return BulkAction::make('secilenleri-disari-aktar')
            ->label('Seçilenleri dışa aktar')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->visible(static fn (): bool => Gate::allows('export', EventRegistration::class))
            ->schema([self::formatSelect()])
            ->modalSubmitActionLabel('İndir')
            ->action(static fn (Collection $records, array $data): BinaryFileResponse => self::download(EventRegistration::query()->whereKey($records->modelKeys()), self::format($data), $event));
    }

    public static function resetJoinPass(): Action
    {
        return Action::make('giris-hakkini-sifirla')
            ->label('Giriş Hakkını Sıfırla')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading('Oda giriş hakkı sıfırlansın mı?')
            ->modalDescription('Üyenin Zoom kaydı yeniden onaylanır (approve) ve kilitli/iptal edilmiş oda giriş hakkı açılır.')
            ->schema([
                Toggle::make('send_email')
                    ->label('Üyeye bilgilendirme e-postası gönder')
                    ->helperText('Etkinleştirilirse üyeye giriş hakkının yenilendiğini bildiren e-posta kuyruğa alınır.')
                    ->default(false),
            ])
            ->visible(static function (EventRegistration $record): bool {
                if (! self::canChange($record)) {
                    return false;
                }

                $pass = $record->joinPass;

                return $pass instanceof EventJoinPass
                    && ($pass->isLocked() || $pass->isRevoked() || $pass->isClaimed());
            })
            ->extraAttributes(['data-test' => 'basvuru-giris-sifirla'])
            ->action(static function (EventRegistration $record, array $data): void {
                abort_unless(self::canChange($record), 403);
                $pass = $record->joinPass;

                if (! $pass instanceof EventJoinPass) {
                    return;
                }

                try {
                    $updated = app(JoinPassService::class)->resetPass($pass);
                } catch (ZoomException $exception) {
                    Notification::make()
                        ->danger()
                        ->title('Zoom giriş hakkı sıfırlanamadı')
                        ->body($exception->getMessage())
                        ->send();

                    return;
                }

                $emailQueued = false;

                if (($data['send_email'] ?? false) === true) {
                    $emailQueued = app(EventEmailDispatcher::class)->queueJoinReset($record) !== null;
                }

                app(AuditLogger::class)->log(AuditAction::Update, $record, [
                    'action' => 'zoom_join_pass_reset',
                    'reset_count' => $updated->reset_count,
                    'email_queued' => $emailQueued,
                ]);

                Notification::make()
                    ->success()
                    ->title('Oda giriş hakkı sıfırlandı')
                    ->body($emailQueued ? 'Üyeye bilgilendirme e-postası kuyruğa alındı.' : null)
                    ->send();
            });
    }

    public static function revokeJoinPass(): Action
    {
        return Action::make('erisimi-iptal-et')
            ->label('Erişimi İptal Et')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Oda erişimi iptal edilsin mi?')
            ->modalDescription('Üyenin Zoom kaydı engellenir (deny) ve bu etkinlik için yeni giriş erişimi iptal edilir. Devam eden toplantıda hâlihazırda odada bulunan katılımcıyı çıkarmaz; gerekiyorsa Zoom içinden çıkarılmalıdır. Daha sonra "Giriş Hakkını Sıfırla" ile yeniden açılabilir.')
            ->visible(static function (EventRegistration $record): bool {
                if (! self::canChange($record)) {
                    return false;
                }

                if ($record->status !== RegistrationStatus::Approved || $record->member_id === null) {
                    return false;
                }

                if (! $record->event->isApiEmbeddedZoom()) {
                    return false;
                }

                $pass = $record->joinPass;

                return ! $pass instanceof EventJoinPass || ! $pass->isRevoked();
            })
            ->extraAttributes(['data-test' => 'basvuru-erisimi-iptal-et'])
            ->action(static function (EventRegistration $record): void {
                abort_unless(self::canChange($record), 403);

                try {
                    app(JoinPassService::class)->revokeForRegistration($record);
                } catch (ZoomException|JoinPassUnavailableException $exception) {
                    Notification::make()
                        ->danger()
                        ->title('Oda erişimi iptal edilemedi')
                        ->body($exception->getMessage())
                        ->send();

                    return;
                }

                app(AuditLogger::class)->log(AuditAction::Update, $record, [
                    'action' => 'zoom_join_pass_revoked',
                ]);

                Notification::make()
                    ->success()
                    ->title('Oda erişimi iptal edildi')
                    ->send();
            });
    }

    public static function blockEmail(): Action
    {
        return Action::make('epostayi-engelle')
            ->label('E-postayı engelle')
            ->icon(Heroicon::OutlinedShieldExclamation)
            ->color('danger')
            ->visible(static fn (EventRegistration $record): bool => $record->email !== null && Gate::allows('create', BlockedEmail::class) && ! BlockedEmail::isBlocked($record->email))
            ->schema([
                TextInput::make('reason')->label('Neden (yalnızca panelde görünür)')->maxLength(255),
                Toggle::make('reject')->label('Bu başvuruyu da reddet')->default(true),
            ])
            ->requiresConfirmation()
            ->modalDescription('Bu e-posta adresi engellenenler listesine eklenir; yeni kayıt ve başvuru yapamaz.')
            ->action(static function (EventRegistration $record, array $data): void {
                abort_unless(Gate::allows('create', BlockedEmail::class), 403);
                BlockedEmail::query()->create(['email' => $record->email, 'reason' => $data['reason'] ?? null]);

                if (($data['reject'] ?? false) === true && RegistrationStateMachine::canTransition($record->status, RegistrationStatus::Rejected)) {
                    $record->transitionTo(RegistrationStatus::Rejected, 'E-posta adresi engellendi.')->save();
                }

                Notification::make()->success()->title('E-posta Engellenenler listesine eklendi')->send();
            });
    }

    public static function blockNumber(): Action
    {
        return Action::make('numarayi-engelle')
            ->label('Numarayı engelle')
            ->icon(Heroicon::OutlinedShieldExclamation)
            ->color('danger')
            ->visible(static fn (EventRegistration $record): bool => $record->phone_e164 !== null && Gate::allows('create', BlockedNumber::class) && ! BlockedNumber::isBlocked($record->phone_e164))
            ->schema([
                TextInput::make('reason')->label('Neden (yalnızca panelde görünür)')->maxLength(255),
                Toggle::make('reject')->label('Bu başvuruyu da reddet')->default(true),
            ])
            ->requiresConfirmation()
            ->modalDescription('Bu numaradan gelen talepler reddedilir.')
            ->action(static function (EventRegistration $record, array $data): void {
                abort_unless(Gate::allows('create', BlockedNumber::class), 403);
                BlockedNumber::query()->create(['phone_e164' => $record->phone_e164, 'reason' => $data['reason'] ?? null]);

                if (($data['reject'] ?? false) === true && RegistrationStateMachine::canTransition($record->status, RegistrationStatus::Rejected)) {
                    $record->transitionTo(RegistrationStatus::Rejected, 'Numara engellendi.')->save();
                }

                Notification::make()->success()->title('Numara Engellenenler listesine eklendi')->send();
            });
    }

    /**
     * @param  iterable<EventRegistration>  $registrations
     * @param  array<string, mixed>  $data
     */
    public static function runTransfer(iterable $registrations, array $data): void
    {
        abort_unless(Gate::allows('create', EventRegistration::class), 403);
        $target = Event::query()->find($data['target_event_id'] ?? null);

        if (! $target instanceof Event) {
            Notification::make()->danger()->title('Hedef etkinlik bulunamadı')->send();

            return;
        }

        $summary = app(RegistrationTransfer::class)->transfer($registrations, $target, ($data['approve'] ?? false) === true, self::user());

        Notification::make()->success()->title('Aktarma tamamlandı: '.$target->title)->body($summary->message())->send();
    }

    public static function notifyApproval(int $approved, int $unchanged): void
    {
        $lines = [$approved.' başvuru onaylandı'];

        if ($unchanged > 0) {
            $lines[] = $unchanged.' başvuru zaten onaylıydı veya değişmedi';
        }

        Notification::make()
            ->success()
            ->title($lines[0])
            ->body(count($lines) > 1 ? implode(' · ', array_slice($lines, 1)) : null)
            ->send();
    }

    /**
     * @return list<mixed>
     */
    private static function transferSchema(): array
    {
        return [
            Select::make('target_event_id')
                ->label('Hedef etkinlik')
                ->options(static fn (?EventRegistration $record): array => RegistrationForm::eventOptions(upcomingOnly: true, except: $record?->event_id))
                ->searchable()
                ->required(),
            Toggle::make('approve')
                ->label('Aktarılanları onayla')
                ->helperText('Onaylanan üyelere onay e-postası kuyruğa alınır. Rıza kaydı kişiyle birlikte taşınır.')
                ->default(false),
        ];
    }

    private static function formatSelect(): Select
    {
        return Select::make('format')
            ->label('Biçim')
            ->options(RegistrationExport::FORMATS)
            ->default(RegistrationExport::XLSX)
            ->selectablePlaceholder(false)
            ->native()
            ->required()
            ->extraInputAttributes(['data-test' => 'disari-aktar-bicim']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function format(array $data): string
    {
        $format = $data['format'] ?? null;

        return is_string($format) && isset(RegistrationExport::FORMATS[$format]) ? $format : RegistrationExport::XLSX;
    }

    /**
     * @param  Builder<EventRegistration>  $query
     */
    private static function download(Builder $query, string $format, ?Event $event): BinaryFileResponse
    {
        abort_unless(Gate::allows('export', EventRegistration::class), 403);

        $count = (clone $query)->count();
        $path = app(RegistrationExport::class)->write($query, $format);
        app(AuditLogger::class)->log(AuditAction::Export, $event, ['scope' => 'basvurular', 'count' => $count, 'format' => $format]);

        return response()->download($path, RegistrationExport::filename($event, $format))->deleteFileAfterSend();
    }

    private static function canChange(EventRegistration $record): bool
    {
        return Gate::allows('update', $record) && ! $record->isAnonymized();
    }

    private static function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
}
