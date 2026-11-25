<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Events\RegistrationStatus;
use App\Domain\WhatsApp\DeliveryStatus;
use App\Domain\WhatsApp\MessagingSummary;
use App\Domain\WhatsApp\SendAudience;
use App\Domain\WhatsApp\TemplateType;
use App\Exceptions\SendingBlocked;
use App\Filament\NavigationGroup;
use App\Filament\WhatsApp\WhatsAppActions;
use App\Filament\WhatsApp\WhatsAppColumns;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\MessageDelivery;
use App\Models\MessageSend;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Support\WhatsApp\EventMessaging;
use App\Support\WhatsApp\MessageDispatcher;
use App\Support\WhatsApp\WhatsAppConfig;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Etkinlikler › WhatsApp Gönderimi (İG §4.7.4–4.7.5; TG-APP-17/18; docs/kararlar.md K-D2-09).
 *
 * Bir etkinlik ve mesaj amacı seçilir; ekranda:
 * - Etkinlik özeti: toplam başvuru, onaylı, iletilen, iletilemeyen, sonucu beklenen, henüz gönderilmeyen.
 * - "Tüm Onaylılara Gönder" (hemen veya zamanlanmış: etkinlikten N dakika önce / belirli an), "Gönderilmeyenlere
 *   Gönder", "İletilemeyenlere Yeniden Gönder", zamanlanmış gönderimi iptal.
 * - Katılımcı listesi: her kişinin son mesaj durumu ve neden; WhatsApp durumuna göre süzgeç; satırda önizleme,
 *   yeniden gönder, numarayı düzelt ve gönder; toplu "Seçilenlere Gönder".
 *
 * Canlıya yakın izleme: sonucu beklenen mesaj varken liste 5 saniyede bir yenilenir, ancak yalnızca son kullanıcı
 * işleminden sonraki 3 dakika boyunca (açık bırakılan sekme oturumu canlı tutmasın, K-B1-05).
 *
 * D1'in etkinlik düzenleme sayfası buraya WhatsAppActions::openEventMessages() ile bağlanır (?etkinlik={id}).
 */
class EventMessagesPage extends Page implements HasTable
{
    use InteractsWithTable;

    public const int POLL_WINDOW_SECONDS = 180;

    #[Url(as: 'etkinlik')]
    public ?int $eventId = null;

    #[Url(as: 'tur')]
    public string $templateType = 'zoom_link';

    #[Url(as: 'durum')]
    public string $deliveryFilter = '';

    public int $pollUntil = 0;

    private ?MessagingSummary $summaryCache = null;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaperAirplane;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Events;

    #[\Override]
    protected static ?int $navigationSort = 45;

    #[\Override]
    protected static ?string $navigationLabel = 'WhatsApp Gönderimi';

    #[\Override]
    protected static ?string $title = 'WhatsApp Gönderimi';

    #[\Override]
    protected static ?string $slug = 'whatsapp-gonderimi';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('viewAny', MessageSend::class);
    }

    public function mount(): void
    {
        if (TemplateType::tryFrom($this->templateType) === null) {
            $this->templateType = TemplateType::ZoomLink->value;
        }

        if ($this->eventId === null || ! Event::query()->whereKey($this->eventId)->exists()) {
            $this->eventId = $this->defaultEventId();
        }

        $this->touch();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['eventId', 'templateType', 'deliveryFilter'], true)) {
            $this->resetTable();
            $this->touch();
        }
    }

    public function selection(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(['default' => 1, 'md' => 3])->schema([
                Select::make('eventId')
                    ->label('Etkinlik')
                    ->options(fn (): array => $this->eventOptions())
                    ->searchable()
                    ->live()
                    ->placeholder('Etkinlik seçin')
                    ->extraAttributes(['data-test' => 'whatsapp-etkinlik']),
                Select::make('templateType')
                    ->label('Mesaj amacı')
                    ->options(TemplateType::options())
                    ->selectablePlaceholder(false)
                    ->live()
                    ->extraInputAttributes(['data-test' => 'whatsapp-mesaj-turu']),
                Select::make('deliveryFilter')
                    ->label('WhatsApp durumu')
                    ->options([WhatsAppColumns::NOT_SENT => WhatsAppColumns::NOT_SENT_LABEL, ...DeliveryStatus::options()])
                    ->placeholder('Tümü')
                    ->live()
                    ->extraInputAttributes(['data-test' => 'whatsapp-durum-suzgeci']),
            ]),
        ]);
    }

    /**
     * Sayfa şeması önbelleğe alındığından (işlemden sonra aynı istekte yeniden çizilir) bütün değişken değerler
     * kapanışlarla, çizim anında okunur.
     */
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('selection'),
            Callout::make('Gönderim kapalı')
                ->description(static fn (): ?string => app(WhatsAppConfig::class)->sendingBlockedReason())
                ->warning()
                ->visible(static fn (): bool => app(WhatsAppConfig::class)->sendingBlockedReason() !== null),
            Section::make('Etkinlik özeti')
                ->description(function (): ?string {
                    $event = $this->event();

                    return $event instanceof Event ? $event->title.' · '.$event->timeLabel()->longDate().' '.$event->timeLabel()->timeRange() : null;
                })
                ->visible(fn (): bool => $this->summary() instanceof MessagingSummary)
                ->columns(['default' => 2, 'md' => 3, 'xl' => 6])
                ->schema($this->summaryEntries())
                ->extraAttributes(['data-test' => 'whatsapp-ozet']),
            Section::make('Zamanlanmış gönderimler')
                ->visible(fn (): bool => $this->scheduledSends() !== [])
                ->schema([
                    TextEntry::make('scheduled')
                        ->hiddenLabel()
                        ->state(fn (): array => array_values($this->scheduledSends()))
                        ->listWithLineBreaks()
                        ->bulleted()
                        ->extraAttributes(['data-test' => 'whatsapp-zamanlananlar']),
                ]),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->recipientsQuery())
            ->defaultSort('full_name')
            ->poll(fn (): ?string => $this->shouldPoll() ? '5s' : null)
            ->emptyStateHeading($this->eventId === null ? 'Etkinlik seçin' : 'Bu etkinlikte onaylı katılımcı yok')
            ->columns([
                TextColumn::make('full_name')
                    ->label('Katılımcı')
                    ->searchable()
                    ->sortable()
                    ->description(static fn (EventRegistration $record): string => WhatsAppColumns::summaryOf($record))
                    ->extraAttributes(['data-test' => 'whatsapp-alici']),
                TextColumn::make('phone_e164')
                    ->label('Telefon')
                    ->searchable()
                    ->formatStateUsing(static fn (EventRegistration $record): string => $record->phone()?->international() ?? '—'),
                TextColumn::make('status')->label('Başvuru')->badge(),
                WhatsAppColumns::status(),
                WhatsAppColumns::reason(),
                WhatsAppColumns::updatedAt(),
            ])
            ->recordActions([
                WhatsAppActions::preview(fn (): TemplateType => $this->type()),
                WhatsAppActions::resend(fn (): TemplateType => $this->type())->after(fn () => $this->touch()),
                WhatsAppActions::fixPhone(fn (): TemplateType => $this->type())
                    ->visible(fn (EventRegistration $record): bool => WhatsAppActions::canSend()
                        && $record->status === RegistrationStatus::Approved
                        && WhatsAppColumns::statusOf($record) === DeliveryStatus::Failed
                        && (auth()->user()?->can('update', $record) ?? false))
                    ->after(fn () => $this->touch()),
            ])
            ->toolbarActions([
                WhatsAppActions::sendSelected(fn (): TemplateType => $this->type())->after(fn () => $this->touch()),
            ])
            ->headerActions([
                $this->sendApprovedAction(),
                $this->audienceAction('sendUnsent', 'Gönderilmeyenlere Gönder', SendAudience::Unsent, 'whatsapp-gonderilmeyenlere', 'Bu mesajı henüz almamış onaylı katılımcılara gönderilir; daha önce alanlara ikinci kez gitmez.'),
                $this->audienceAction('resendFailed', 'İletilemeyenlere Yeniden Gönder', SendAudience::Failed, 'whatsapp-iletilemeyenlere', 'Son mesajı iletilemeyen onaylı katılımcılara yeniden gönderilir.'),
                $this->cancelScheduledAction(),
                Action::make('refresh')
                    ->label('Yenile')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('gray')
                    ->action(fn () => $this->touch())
                    ->extraAttributes(['data-test' => 'whatsapp-yenile']),
            ]);
    }

    public function type(): TemplateType
    {
        return TemplateType::tryFrom($this->templateType) ?? TemplateType::ZoomLink;
    }

    public function event(): ?Event
    {
        return $this->eventId === null ? null : Event::query()->find($this->eventId);
    }

    /**
     * Sonucu beklenen mesaj varken ve son işlemden sonraki pencere içinde yenile.
     */
    public function shouldPoll(): bool
    {
        if ($this->eventId === null || Carbon::now()->getTimestamp() > $this->pollUntil) {
            return false;
        }

        return MessageDelivery::query()
            ->where('event_id', $this->eventId)
            ->where('template_type', $this->type()->value)
            ->whereIn('status', [DeliveryStatus::Queued->value, DeliveryStatus::Sent->value])
            ->exists();
    }

    public function touch(): void
    {
        $this->summaryCache = null;
        $this->pollUntil = Carbon::now()->getTimestamp() + self::POLL_WINDOW_SECONDS;
    }

    /**
     * @return Builder<EventRegistration>
     */
    private function recipientsQuery(): Builder
    {
        if ($this->eventId === null) {
            return EventRegistration::query()->whereRaw('0 = 1');
        }

        $query = EventMessaging::recipientsQuery($this->eventId, $this->type());

        if ($this->deliveryFilter !== '') {
            EventMessaging::whereLatestStatus(
                $query,
                $this->type(),
                $this->deliveryFilter === WhatsAppColumns::NOT_SENT ? null : DeliveryStatus::tryFrom($this->deliveryFilter),
            );
        }

        return $query;
    }

    private function sendApprovedAction(): Action
    {
        $config = app(WhatsAppConfig::class);

        return Action::make('sendApproved')
            ->label('Tüm Onaylılara Gönder')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->visible(fn (): bool => $this->eventId !== null && WhatsAppActions::canSend())
            ->modalHeading('Onaylı katılımcılara gönder')
            ->modalDescription('Her katılımcıya kendi bilgileriyle ayrı mesaj gider. Bu mesajı daha önce almış olanlar "Yeniden gönder" seçilmedikçe atlanır; rızası olmayan veya engelli numaralara gönderilmez.')
            ->modalSubmitActionLabel('Gönder')
            ->modalSubmitAction(static fn (Action $action): Action => $action->extraAttributes(['data-test' => 'whatsapp-gonder-onay']))
            ->schema([
                WhatsAppActions::templateField(fn (): TemplateType => $this->type()),
                Radio::make('timing')
                    ->label('Ne zaman?')
                    ->options([
                        'now' => 'Şimdi',
                        'before' => 'Etkinlikten belirli süre önce (saat değişirse gönderim de kayar)',
                        'at' => 'Belirli bir anda',
                    ])
                    ->default('now')
                    ->required()
                    ->live()
                    ->extraAttributes(['data-test' => 'whatsapp-zaman']),
                TextInput::make('offset')
                    ->label('Etkinlikten kaç dakika önce')
                    ->integer()
                    ->minValue(0)
                    ->maxValue(10080)
                    ->default($config->defaultSendOffsetMinutes())
                    ->visible(static fn (Get $get): bool => $get('timing') === 'before')
                    ->required(static fn (Get $get): bool => $get('timing') === 'before')
                    ->extraInputAttributes(['data-test' => 'whatsapp-dakika']),
                DateTimePicker::make('at')
                    ->label('Gönderim anı')
                    ->seconds(false)
                    ->visible(static fn (Get $get): bool => $get('timing') === 'at')
                    ->required(static fn (Get $get): bool => $get('timing') === 'at'),
                Toggle::make('resend')
                    ->label('Daha önce alanlara da yeniden gönder')
                    ->helperText('Örneğin saat değişikliği bildirimi ikinci kez gönderilecekse.')
                    ->default(false),
                TextEntry::make('preview')
                    ->label('Önizleme (ilk onaylı katılımcı için)')
                    ->state(fn (Get $get): string => $this->firstRecipientPreview(WhatsAppActions::template($get('template_id'))))
                    ->extraAttributes(['class' => 'whitespace-pre-line', 'data-test' => 'whatsapp-onizleme']),
            ])
            ->action(function (array $data, Action $action): void {
                $this->touch();
                $event = $this->event();

                if (! $event instanceof Event) {
                    $action->halt();

                    return;
                }

                $timing = $data['timing'] ?? 'now';
                $resend = (bool) ($data['resend'] ?? false);

                if ($timing === 'now') {
                    WhatsAppActions::run($action, $event, $data, SendAudience::Approved, [], $resend);

                    return;
                }

                $template = WhatsAppActions::template($data['template_id'] ?? null);
                $user = auth()->user();

                if (! $template instanceof MessageTemplate) {
                    $action->halt();

                    return;
                }

                try {
                    $send = app(MessageDispatcher::class)->schedule(
                        $event,
                        $template,
                        at: $timing === 'at' && is_string($data['at'] ?? null) ? CarbonImmutable::parse($data['at']) : null,
                        offsetMinutes: $timing === 'before' ? (int) ($data['offset'] ?? 0) : null,
                        audience: SendAudience::Approved,
                        resend: $resend,
                        by: $user instanceof User ? $user : null,
                    );
                } catch (SendingBlocked $exception) {
                    Notification::make()->danger()->title('Gönderim zamanlanamadı')->body($exception->getMessage())->send();
                    $action->halt();

                    return;
                }

                Notification::make()->success()->title('Gönderim zamanlandı')->body($this->scheduleLabel($send))->send();
            })
            ->extraAttributes(['data-test' => 'whatsapp-tum-onaylilara']);
    }

    private function audienceAction(string $name, string $label, SendAudience $audience, string $dataTest, string $description): Action
    {
        return Action::make($name)
            ->label($label)
            ->color('gray')
            ->icon($audience === SendAudience::Failed ? Heroicon::OutlinedExclamationTriangle : Heroicon::OutlinedUserPlus)
            ->visible(fn (): bool => $this->eventId !== null && WhatsAppActions::canSend())
            ->modalHeading($label)
            ->modalDescription($description)
            ->modalSubmitActionLabel('Gönder')
            ->modalSubmitAction(static fn (Action $action): Action => $action->extraAttributes(['data-test' => $dataTest.'-onay']))
            ->schema([WhatsAppActions::templateField(fn (): TemplateType => $this->type())])
            ->action(function (array $data, Action $action) use ($audience): void {
                $this->touch();
                $event = $this->event();

                if ($event instanceof Event) {
                    WhatsAppActions::run($action, $event, $data, $audience);
                }
            })
            ->extraAttributes(['data-test' => $dataTest]);
    }

    private function cancelScheduledAction(): Action
    {
        return Action::make('cancelScheduled')
            ->label('Zamanlanmışı İptal Et')
            ->color('danger')
            ->icon(Heroicon::OutlinedXCircle)
            ->visible(fn (): bool => $this->scheduledSends() !== [] && WhatsAppActions::canSend())
            ->modalHeading('Zamanlanmış gönderimi iptal et')
            ->modalSubmitActionLabel('İptal et')
            ->schema([
                Select::make('send_id')
                    ->label('Gönderim')
                    ->options(fn (): array => $this->scheduledSends())
                    ->required(),
            ])
            ->action(function (array $data): void {
                $send = MessageSend::query()->where('event_id', $this->eventId)->find($data['send_id'] ?? null);

                if ($send instanceof MessageSend && (auth()->user()?->can('update', $send) ?? false) && app(MessageDispatcher::class)->cancel($send)) {
                    Notification::make()->success()->title('Zamanlanmış gönderim iptal edildi')->send();
                }
            })
            ->extraAttributes(['data-test' => 'whatsapp-zamanlanmis-iptal']);
    }

    /**
     * @return array<int, string> emir kimliği → "2 Aralık 2026 20:00 · Zoom Bağlantısı (zoom_baglantisi) · Tüm onaylılar"
     */
    private function scheduledSends(): array
    {
        if ($this->eventId === null) {
            return [];
        }

        $sends = [];

        foreach (MessageSend::query()->with(['event', 'template'])->where('event_id', $this->eventId)->scheduled()->orderBy('id')->get() as $send) {
            $sends[$send->id] = $this->scheduleLabel($send);
        }

        return $sends;
    }

    private function scheduleLabel(MessageSend $send): string
    {
        $at = $send->effectiveScheduledFor()?->setTimezone((string) config('app.display_timezone', 'Europe/Istanbul'));
        $when = $at?->format('d.m.Y H:i') ?? '—';

        if ($send->offset_minutes !== null) {
            $when .= ' (etkinlikten '.$send->offset_minutes.' dk önce)';
        }

        $template = $send->template instanceof MessageTemplate ? $send->template->label : $send->template_type->getLabel();

        return $when.' · '.$template.' · '.$send->audience->getLabel();
    }

    /**
     * Etkinlik sonu özeti (İG §4.7.5); bir çizimde bir kez hesaplanır.
     */
    public function summary(): ?MessagingSummary
    {
        $event = $this->event();

        if (! $event instanceof Event) {
            return null;
        }

        return $this->summaryCache ??= app(EventMessaging::class)->summary($event, $this->type());
    }

    /**
     * @return list<TextEntry>
     */
    private function summaryEntries(): array
    {
        $entry = fn (string $name, string $label, \Closure $value, string $test): TextEntry => TextEntry::make($name)
            ->label($label)
            ->state(function () use ($value): string {
                $summary = $this->summary();

                return $summary instanceof MessagingSummary ? (string) $value($summary) : '0';
            })
            ->size('lg')
            ->weight('bold')
            ->extraAttributes(['data-test' => $test]);

        return [
            $entry('total', 'Toplam başvuru', static fn (MessagingSummary $s): int => $s->totalRegistrations, 'ozet-toplam-basvuru'),
            $entry('approved', 'Onaylanan', static fn (MessagingSummary $s): int => $s->approved, 'ozet-onayli'),
            $entry('delivered', 'İletilen', static fn (MessagingSummary $s): int => $s->delivered(), 'ozet-iletilen'),
            $entry('failed', 'İletilemeyen', static fn (MessagingSummary $s): int => $s->failed(), 'ozet-iletilemeyen'),
            $entry('progress', 'Sonucu beklenen', static fn (MessagingSummary $s): int => $s->inProgress(), 'ozet-bekleyen'),
            $entry('not_sent', 'Henüz gönderilmeyen', static fn (MessagingSummary $s): int => $s->notSent(), 'ozet-gonderilmeyen'),
        ];
    }

    private function firstRecipientPreview(?MessageTemplate $template): string
    {
        $first = $this->eventId === null ? null : EventRegistration::query()->where('event_id', $this->eventId)->approved()->orderBy('id')->first();

        if (! $first instanceof EventRegistration) {
            return 'Onaylı katılımcı yok.';
        }

        return $first->full_name.":\n".WhatsAppActions::previewFor($first, $template);
    }

    /**
     * @return array<int, string>
     */
    private function eventOptions(): array
    {
        $timezone = (string) config('app.display_timezone', 'Europe/Istanbul');
        $options = [];

        foreach (Event::query()->orderByDesc('starts_at')->limit(200)->get(['id', 'title', 'starts_at']) as $event) {
            $options[$event->id] = $event->starts_at->setTimezone($timezone)->format('d.m.Y H:i').' · '.$event->title;
        }

        return $options;
    }

    private function defaultEventId(): ?int
    {
        $upcoming = Event::query()
            ->where('starts_at', '>=', Carbon::now()->subHours(3))
            ->orderBy('starts_at')
            ->value('id');

        $id = $upcoming ?? Event::query()->orderByDesc('starts_at')->value('id');

        return is_numeric($id) ? (int) $id : null;
    }
}
