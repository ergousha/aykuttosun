<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events\RelationManagers;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\Events\EmailDeliveryStatus;
use App\Domain\Events\EmailDeliveryType;
use App\Models\EmailDelivery;
use App\Models\Event;
use App\Support\Events\EventEmailDispatcher;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use LogicException;

/**
 * Etkinlik düzenleme sayfası: E-posta Gönderimleri (#65, Epic #41).
 * - Gönderim listesi ve durumları (Gönderildi / Bekleyen / Hata)
 * - Satır bazlı "Yeniden Gönder"
 * - Başlıkta "Gönderilmeyenlere Onay E-postası Gönder" ve "Onaylılara Duyuru Gönder"
 */
class EmailDeliveriesRelationManager extends RelationManager
{
    #[\Override]
    protected static string $relationship = 'emailDeliveries';

    #[\Override]
    protected static ?string $title = 'E-posta Gönderimleri';

    #[\Override]
    protected static ?string $modelLabel = 'E-posta Gönderimi';

    #[\Override]
    protected static ?string $pluralModelLabel = 'E-posta Gönderimleri';

    #[\Override]
    protected static bool $isLazy = false;

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        if (! $ownerRecord instanceof Event) {
            return null;
        }

        $failed = $ownerRecord->emailDeliveries()->where('status', EmailDeliveryStatus::Failed->value)->count();

        return $failed > 0 ? (string) $failed : null;
    }

    public static function getBadgeColor(Model $ownerRecord, string $pageClass): ?string
    {
        return 'danger';
    }

    public function table(Table $table): Table
    {
        $event = $this->event();

        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with(['member', 'registration']))
            ->description($this->summary($event))
            ->columns([
                TextColumn::make('recipient_name')
                    ->label('Alıcı')
                    ->state(static fn (EmailDelivery $record): string => $record->recipientName())
                    ->description(static fn (EmailDelivery $record): ?string => $record->recipientEmail()),
                TextColumn::make('type')
                    ->label('Tür')
                    ->badge()
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Durum')
                    ->badge()
                    ->sortable(),
                TextColumn::make('error_summary')
                    ->label('Hata özeti')
                    ->limit(60)
                    ->tooltip(static fn (?string $state): ?string => $state)
                    ->placeholder('—'),
                TextColumn::make('sent_at')
                    ->label('Gönderim')
                    ->dateTime('d.m.Y H:i')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Kuyruğa alındı')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Tür')
                    ->options(EmailDeliveryType::options()),
                SelectFilter::make('status')
                    ->label('Durum')
                    ->options(EmailDeliveryStatus::options()),
            ])
            ->headerActions([
                $this->sendMissingApprovalsAction($event),
                $this->sendAnnouncementAction($event),
            ])
            ->recordActions([
                Action::make('yeniden-gonder')
                    ->label('Yeniden Gönder')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(static fn (EmailDelivery $record): bool => Gate::allows('update', $event) && $record->canResend())
                    ->extraAttributes(['data-test' => 'eposta-yeniden-gonder'])
                    ->action(static function (EmailDelivery $record) use ($event): void {
                        abort_unless(Gate::allows('update', $event), 403);

                        app(EventEmailDispatcher::class)->resend($record);
                        app(AuditLogger::class)->log(AuditAction::Update, $event, [
                            'action' => 'email_resend',
                            'delivery_id' => $record->id,
                            'type' => $record->type->value,
                        ]);

                        Notification::make()->success()->title('E-posta yeniden kuyruğa alındı')->send();
                    }),
            ])
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('Henüz e-posta gönderimi yok')
            ->emptyStateDescription('Başvuru onayı, hatırlatma, saat değişikliği, iptal ve duyuru e-postaları burada izlenir.');
    }

    private function sendMissingApprovalsAction(Event $event): Action
    {
        return Action::make('gonderilmeyenlere-onay-epostasi')
            ->label('Gönderilmeyenlere Onay E-postası Gönder')
            ->icon(Heroicon::OutlinedEnvelope)
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription('Onaylı olup henüz onay e-postası gönderilmemiş tüm katılımcılara onay e-postası kuyruğa alınır.')
            ->visible(static fn (): bool => Gate::allows('update', $event) && $event->availability()->requiresRegistration())
            ->extraAttributes(['data-test' => 'onay-epostasi-gonder'])
            ->action(static function () use ($event): void {
                abort_unless(Gate::allows('update', $event), 403);

                $count = app(EventEmailDispatcher::class)->queueMissingApprovals($event);

                if ($count === 0) {
                    Notification::make()->info()->title('Gönderilmemiş onay e-postası bulunmuyor')->send();

                    return;
                }

                app(AuditLogger::class)->log(AuditAction::Update, $event, [
                    'action' => 'email_missing_approvals',
                    'count' => $count,
                ]);

                Notification::make()->success()->title($count.' katılımcı için onay e-postası kuyruğa alındı')->send();
            });
    }

    private function sendAnnouncementAction(Event $event): Action
    {
        return Action::make('onaylilara-duyuru-gonder')
            ->label('Onaylılara Duyuru Gönder')
            ->icon(Heroicon::OutlinedMegaphone)
            ->color('primary')
            ->visible(static fn (): bool => Gate::allows('update', $event) && $event->availability()->requiresRegistration())
            ->schema([
                TextInput::make('subject')
                    ->label('Konu')
                    ->required()
                    ->maxLength(160)
                    ->placeholder('Ders hakkında önemli bilgilendirme')
                    ->extraInputAttributes(['data-test' => 'duyuru-konu']),
                Textarea::make('body')
                    ->label('Duyuru metni')
                    ->required()
                    ->rows(5)
                    ->maxLength(4000)
                    ->helperText('Düz metin olarak yazın; onaylı katılımcılara e-posta ile iletilir.')
                    ->extraInputAttributes(['data-test' => 'duyuru-metin']),
            ])
            ->modalSubmitActionLabel('Duyuruyu Gönder')
            ->extraAttributes(['data-test' => 'duyuru-gonder'])
            ->action(static function (array $data) use ($event): void {
                abort_unless(Gate::allows('update', $event), 403);

                $subject = is_string($data['subject'] ?? null) ? trim($data['subject']) : '';
                $body = is_string($data['body'] ?? null) ? trim($data['body']) : '';
                $count = app(EventEmailDispatcher::class)->queueAnnouncement($event, $subject, $body);

                if ($count === 0) {
                    Notification::make()->warning()->title('Duyuru gönderilecek onaylı katılımcı bulunamadı')->send();

                    return;
                }

                app(AuditLogger::class)->log(AuditAction::Update, $event, [
                    'action' => 'email_announcement',
                    'count' => $count,
                ]);

                Notification::make()->success()->title($count.' onaylı katılımcıya duyuru kuyruğa alındı')->send();
            });
    }

    private function event(): Event
    {
        $event = $this->getOwnerRecord();

        if (! $event instanceof Event) {
            throw new LogicException('E-posta gönderimleri yalnızca etkinlikte gösterilir.');
        }

        return $event;
    }

    private function summary(Event $event): string
    {
        $counts = $event->emailDeliveries()
            ->toBase()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $count = static fn (EmailDeliveryStatus $status): int => (int) ($counts[$status->value] ?? 0);

        return sprintf(
            'Gönderildi %d · Bekleyen %d · Hata %d',
            $count(EmailDeliveryStatus::Sent),
            $count(EmailDeliveryStatus::Queued),
            $count(EmailDeliveryStatus::Failed),
        );
    }
}
