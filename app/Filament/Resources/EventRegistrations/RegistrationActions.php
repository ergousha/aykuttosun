<?php

declare(strict_types=1);

namespace App\Filament\Resources\EventRegistrations;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\Events\ApprovalOutcome;
use App\Domain\Events\RegistrationStateMachine;
use App\Domain\Events\RegistrationStatus;
use App\Models\BlockedNumber;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\User;
use App\Support\Events\CapacityGuard;
use App\Support\Events\RegistrationExport;
use App\Support\Events\RegistrationTransfer;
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
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Başvuru işlemleri (İG §4.7.3, TG-APP-16; docs/kararlar.md K-D1-06, K-D1-07). Hem etkinliğin "Başvurular" ilişki
 * yöneticisinde hem genel Başvurular listesinde kullanılır.
 *
 * - Onay YALNIZCA CapacityGuard ile (işlem + etkinlik satırı kilidi): tekli "Onayla" ve toplu "Seçilenleri Onayla"
 *   başvuru sırasıyla onaylar, yer bitince kalanları Yedek Liste'ye alır ve sonucu sayılarla bildirir.
 * - Diğer durumlar (Reddet, Yedek listeye al, İptal et, Beklemeye al) RegistrationStateMachine'in izin verdiği
 *   geçişlerde görünür.
 * - Aktar: başka bir etkinliğe (RegistrationTransfer). Dışa aktar: CSV/XLSX (RegistrationExport; denetim kaydı).
 * Her işlem policy'den geçer (EventRegistrationPolicy); anonim başvuru düzenlenmez.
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
                $outcome = app(CapacityGuard::class)->approve($record, self::user());

                match ($outcome) {
                    ApprovalOutcome::Approved => Notification::make()->success()->title('Başvuru onaylandı')->send(),
                    ApprovalOutcome::Waitlisted => Notification::make()->warning()->title('Kontenjan dolu: başvuru yedek listeye alındı')->send(),
                    ApprovalOutcome::Unchanged => Notification::make()->info()->title('Başvurunun durumu değişmedi')->send(),
                };
            });
    }

    /**
     * Onay dışındaki durum geçişleri.
     */
    public static function transition(RegistrationStatus $to): Action
    {
        [$name, $label, $icon, $color] = match ($to) {
            RegistrationStatus::Rejected => ['reddet', 'Reddet', Heroicon::OutlinedXCircle, 'danger'],
            RegistrationStatus::Waitlisted => ['yedege-al', 'Yedek listeye al', Heroicon::OutlinedQueueList, 'info'],
            RegistrationStatus::Cancelled => ['iptal-et', 'İptal et', Heroicon::OutlinedNoSymbol, 'gray'],
            RegistrationStatus::Pending => ['beklemeye-al', 'Beklemeye al', Heroicon::OutlinedClock, 'warning'],
            RegistrationStatus::Approved => throw new \LogicException('Onay RegistrationActions::approve() ile verilir.'),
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
            self::transition(RegistrationStatus::Waitlisted),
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
            ->modalDescription('Başvurular başvuru sırasıyla onaylanır. Kontenjan dolunca kalanlar Yedek Liste’ye alınır; kontenjan hiçbir zaman aşılmaz.')
            ->visible(static fn (): bool => Gate::allows('updateAny', EventRegistration::class))
            ->extraAttributes(['data-test' => 'secilenleri-onayla'])
            ->deselectRecordsAfterCompletion()
            ->action(static function (Collection $records): void {
                abort_unless(Gate::allows('updateAny', EventRegistration::class), 403);
                $approved = 0;
                $waitlisted = 0;
                $unchanged = 0;

                $groups = [];

                foreach ($records as $record) {
                    if ($record instanceof EventRegistration && ! $record->isAnonymized()) {
                        $groups[$record->event_id][] = $record;
                    }
                }

                foreach ($groups as $eventId => $group) {
                    $summary = app(CapacityGuard::class)->approveMany($eventId, $group, self::user());
                    $approved += $summary->approved();
                    $waitlisted += $summary->waitlisted();
                    $unchanged += $summary->unchanged();
                }

                self::notifyApproval($approved, $waitlisted, $unchanged);
            });
    }

    /**
     * Etkinliğin "Onay Bekliyor" durumundaki bütün başvurularını başvuru sırasıyla onaylar ("Seçilenleri Onayla"nın
     * hepsini seçmeden kısayolu; aynı CapacityGuard yolu, kısmi sonuç bildirimi).
     */
    public static function approveAllPending(Event $event): Action
    {
        return Action::make('bekleyenlerin-hepsini-onayla')
            ->label('Bekleyenlerin hepsini onayla')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->requiresConfirmation()
            ->modalDescription('Onay bekleyen başvurular başvuru sırasıyla onaylanır. Kontenjan dolunca kalanlar Yedek Liste’ye alınır.')
            ->visible(static fn (): bool => Gate::allows('updateAny', EventRegistration::class) && $event->registrations()->where('status', RegistrationStatus::Pending->value)->exists())
            ->extraAttributes(['data-test' => 'bekleyenleri-onayla'])
            ->modalSubmitAction(static fn (Action $action): Action => $action->extraAttributes(['data-test' => 'bekleyenleri-onayla-onay']))
            ->action(static function () use ($event): void {
                abort_unless(Gate::allows('updateAny', EventRegistration::class), 403);
                $pending = $event->registrations()->where('status', RegistrationStatus::Pending->value)->whereNull('anonymized_at')->pluck('id')->all();
                $summary = app(CapacityGuard::class)->approveMany($event, $pending, self::user());
                self::notifyApproval($summary->approved(), $summary->waitlisted(), $summary->unchanged());
            });
    }

    /**
     * Toplu durum değişikliği (Reddet, İptal et): geçişi izinli olmayan kayıtlar atlanır ve sayılır.
     */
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

    /**
     * Listenin (süzgeçler ve arama uygulanmış) dışa aktarımı. Etkinlik verilirse dosya adı ve denetim kaydı ona bağlanır.
     */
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
            ->modalDescription('Bu numaradan gelen yeni talepler otomatik reddedilir ve bu numaraya WhatsApp mesajı gönderilmez.')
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

    /**
     * "3 başvuru onaylandı · 1 başvuru yedek listeye alındı (kontenjan dolu)" (kısmi sonuç, TG-APP-16).
     */
    public static function notifyApproval(int $approved, int $waitlisted, int $unchanged): void
    {
        $lines = [$approved.' başvuru onaylandı'];

        if ($waitlisted > 0) {
            $lines[] = $waitlisted.' başvuru yedek listeye alındı (kontenjan dolu)';
        }

        if ($unchanged > 0) {
            $lines[] = $unchanged.' başvuru zaten onaylıydı veya değişmedi';
        }

        $notification = Notification::make();
        $waitlisted > 0 ? $notification->warning() : $notification->success();
        $notification->title($lines[0])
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
                ->helperText('Kontenjan dolunca kalanlar Yedek Liste’ye alınır. Rıza kaydı kişiyle birlikte taşınır.')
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
