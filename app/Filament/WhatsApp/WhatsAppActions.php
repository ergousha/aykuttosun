<?php

declare(strict_types=1);

namespace App\Filament\WhatsApp;

use App\Domain\Events\PhoneNumber;
use App\Domain\WhatsApp\SendAudience;
use App\Domain\WhatsApp\TemplateType;
use App\Exceptions\SendingBlocked;
use App\Filament\Pages\EventMessagesPage;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\MessageDelivery;
use App\Models\MessageSend;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Support\WhatsApp\DispatchReport;
use App\Support\WhatsApp\MessageDispatcher;
use App\Support\WhatsApp\TemplateValues;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * WhatsApp işlemleri (İG §4.7.4–4.7.5): hem "WhatsApp Gönderimi" sayfası hem de D1'in başvuru tablosu / etkinlik
 * düzenleme sayfası kullanır (yerleşim: docs/kararlar.md K-D2-09). Her işlem MessageDispatcher'a gider; mükerrerlik,
 * rıza ve engel denetimleri orada ve kuyruk işindedir.
 *
 *   ->recordActions([WhatsAppActions::preview(), WhatsAppActions::resend(), WhatsAppActions::fixPhone()])
 *   ->toolbarActions([WhatsAppActions::sendSelected()])
 *   EditEvent::getHeaderActions(): [WhatsAppActions::openEventMessages(), …]
 *
 * $type: hangi amaçtaki mesaj (varsayılan Zoom bağlantısı); sayfada seçime göre değişir (Closure).
 */
final class WhatsAppActions
{
    /**
     * Başvuru satırı: bu kişiye giden mesajın önizlemesi (kendi adı, etkinlik, tarih, saat, Zoom bağlantısı).
     *
     * @param  TemplateType|(Closure(): TemplateType)  $type
     */
    public static function preview(TemplateType|Closure $type = TemplateType::ZoomLink): Action
    {
        return Action::make('whatsappPreview')
            ->label('Mesajı önizle')
            ->icon(Heroicon::OutlinedEye)
            ->color('gray')
            ->modalHeading('Mesaj önizlemesi')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Kapat')
            ->schema(static fn (EventRegistration $record): array => [
                self::templateField($type),
                TextEntry::make('preview')
                    ->label('Bu kişiye gidecek metin')
                    ->state(static fn (Get $get): string => self::previewFor($record, self::template($get('template_id'))))
                    ->extraAttributes(['class' => 'whitespace-pre-line', 'data-test' => 'whatsapp-onizleme']),
            ])
            ->extraAttributes(['data-test' => 'whatsapp-onizle']);
    }

    /**
     * Başvuru satırı: "Bağlantıyı Yeniden Gönder" (yeni deneme grubu; İG §4.7.4).
     *
     * @param  TemplateType|(Closure(): TemplateType)  $type
     */
    public static function resend(TemplateType|Closure $type = TemplateType::ZoomLink): Action
    {
        return Action::make('whatsappResend')
            ->label('Yeniden Gönder')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('warning')
            ->modalHeading('Mesajı yeniden gönder')
            ->modalDescription('Bu kişiye mesaj daha önce gitmiş olsa bile yeniden gönderilir.')
            ->modalSubmitActionLabel('Yeniden Gönder')
            ->schema([self::templateField($type)])
            ->visible(static fn (EventRegistration $record): bool => self::canSend() && $record->status->occupiesSeat())
            ->action(static function (EventRegistration $record, array $data, Action $action): void {
                self::run($action, self::eventOf($record), $data, SendAudience::Selected, [$record->id], resend: true);
            })
            ->extraAttributes(['data-test' => 'whatsapp-yeniden-gonder']);
    }

    /**
     * Başvuru satırı: numarayı düzelt ve yeniden gönder (İG §4.7.5 "Hatalı Gönderimleri Telafi Etme").
     *
     * @param  TemplateType|(Closure(): TemplateType)  $type
     */
    public static function fixPhone(TemplateType|Closure $type = TemplateType::ZoomLink): Action
    {
        return Action::make('whatsappFixPhone')
            ->label('Numarayı düzelt ve gönder')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->modalHeading('Numarayı düzelt ve yeniden gönder')
            ->modalSubmitActionLabel('Kaydet ve gönder')
            ->fillForm(static fn (EventRegistration $record): array => ['phone' => $record->phone()?->international()])
            ->schema([
                TextInput::make('phone')
                    ->label('WhatsApp numarası')
                    ->tel()
                    ->required()
                    ->maxLength(32)
                    ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                        if (! is_string($value) || ! PhoneNumber::isValid($value, mobile: true)) {
                            $fail('Lütfen geçerli bir cep telefonu numarası girin.');
                        }
                    })
                    ->extraInputAttributes(['data-test' => 'whatsapp-numara']),
                self::templateField($type),
            ])
            ->visible(static fn (EventRegistration $record): bool => self::canSend()
                && $record->status->occupiesSeat()
                && (auth()->user()?->can('update', $record) ?? false))
            ->action(static function (EventRegistration $record, array $data, Action $action): void {
                try {
                    $record->phone_e164 = (string) $data['phone'];
                    $record->save();
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Numara kaydedilemedi')->body(implode(' ', $exception->validator->errors()->all()))->send();
                    $action->halt();
                } catch (UniqueConstraintViolationException) {
                    Notification::make()->danger()->title('Numara kaydedilemedi')->body('Bu numarayla bu etkinliğe başka bir başvuru var.')->send();
                    $action->halt();
                }

                self::run($action, self::eventOf($record), $data, SendAudience::Selected, [$record->id], resend: true);
            })
            ->extraAttributes(['data-test' => 'whatsapp-numara-duzelt']);
    }

    /**
     * Başvuru tablosu toplu işlemi: "Seçilenlere Gönder" (İG §4.7.4). Seçilenlerin hepsi aynı etkinlikte olmalıdır.
     *
     * @param  TemplateType|(Closure(): TemplateType)  $type
     */
    public static function sendSelected(TemplateType|Closure $type = TemplateType::ZoomLink): BulkAction
    {
        return BulkAction::make('whatsappSendSelected')
            ->label('Seçilenlere WhatsApp Gönder')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->modalHeading('Seçilen katılımcılara gönder')
            ->modalDescription('Yalnızca onaylı katılımcılara gider; bu mesajı daha önce almış olanlar "Yeniden gönder" seçilmedikçe atlanır.')
            ->modalSubmitActionLabel('Gönder')
            ->schema([
                self::templateField($type),
                Toggle::make('resend')->label('Daha önce alanlara da yeniden gönder')->default(false),
            ])
            ->visible(static fn (): bool => self::canSend())
            ->deselectRecordsAfterCompletion()
            ->action(static function (Collection $records, array $data, BulkAction $action): void {
                $events = $records->pluck('event_id')->unique();

                if ($events->count() !== 1) {
                    Notification::make()->danger()->title('Seçilenler tek bir etkinliğe ait olmalıdır.')->send();
                    $action->halt();
                }

                /** @var EventRegistration $first */
                $first = $records->first();
                self::run($action, self::eventOf($first), $data, SendAudience::Selected, array_values(array_map(intval(...), $records->modelKeys())), (bool) ($data['resend'] ?? false));
            })
            ->extraAttributes(['data-test' => 'whatsapp-secilenlere']);
    }

    /**
     * Etkinlik düzenleme sayfası başlık işlemi: o etkinliğin WhatsApp gönderim ekranını açar.
     */
    public static function openEventMessages(): Action
    {
        return Action::make('whatsappMessages')
            ->label('WhatsApp Gönderimi')
            ->icon(Heroicon::OutlinedChatBubbleLeftRight)
            ->color('gray')
            ->url(static fn (Event $record): string => EventMessagesPage::getUrl(['etkinlik' => $record->id]))
            ->visible(static fn (): bool => self::canSend())
            ->extraAttributes(['data-test' => 'whatsapp-gonderim-ac']);
    }

    /**
     * Şablon seçimi: amaca uygun, kullanımdaki şablonlar; tek şablon varsa seçili gelir.
     *
     * @param  TemplateType|(Closure(): TemplateType)  $type
     */
    public static function templateField(TemplateType|Closure $type): Select
    {
        $resolve = static fn (): TemplateType => $type instanceof Closure ? $type() : $type;

        return Select::make('template_id')
            ->label('Şablon')
            ->options(static fn (): array => self::templateOptions($resolve()))
            ->default(static fn (): ?int => array_key_first(self::templateOptions($resolve())))
            ->required()
            ->live()
            ->validationMessages(['required' => 'Bu amaç için kullanımda bir mesaj şablonu seçin (Etkinlikler › Mesaj Şablonları).'])
            ->extraInputAttributes(['data-test' => 'whatsapp-sablon']);
    }

    /**
     * @return array<int, string>
     */
    public static function templateOptions(TemplateType $type): array
    {
        $options = [];

        foreach (MessageTemplate::query()->active()->ofType($type)->orderBy('label')->get() as $template) {
            $options[$template->id] = $template->displayName();
        }

        return $options;
    }

    public static function template(mixed $id): ?MessageTemplate
    {
        return is_numeric($id) ? MessageTemplate::query()->find((int) $id) : null;
    }

    /**
     * Bu kişi için doldurulmuş metin (yalnızca panelde, yetkili kullanıcıya; TG-SEC-13).
     */
    public static function previewFor(EventRegistration $registration, ?MessageTemplate $template): string
    {
        if (! $template instanceof MessageTemplate) {
            return 'Şablon seçin.';
        }

        try {
            return $template->message()->fill(TemplateValues::for($registration, self::eventOf($registration)))->preview();
        } catch (Throwable $exception) {
            return 'Önizleme oluşturulamadı: '.$exception->getMessage();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $ids
     */
    public static function run(Action $action, Event $event, array $data, SendAudience $audience, array $ids = [], bool $resend = false): ?MessageSend
    {
        $template = self::template($data['template_id'] ?? null);
        $user = auth()->user();

        if (! $template instanceof MessageTemplate) {
            Notification::make()->danger()->title('Şablon bulunamadı.')->send();
            $action->halt();

            return null;
        }

        try {
            $send = app(MessageDispatcher::class)->sendNow($event, $template, $audience, $ids, $resend, $user instanceof User ? $user : null);
        } catch (SendingBlocked $exception) {
            Notification::make()->danger()->title('Gönderim başlatılamadı')->body($exception->getMessage())->send();
            $action->halt();

            return null;
        }

        self::notify(new DispatchReport($send->queued_count, $send->skipped_reasons ?? []));

        return $send;
    }

    public static function notify(DispatchReport $report): void
    {
        $notification = Notification::make()->title($report->queued > 0 ? 'Gönderim başlatıldı' : 'Gönderilecek mesaj yok')->body($report->summary());

        // Atlanan kişi varsa nedenleri okunana kadar ekranda kalır (rıza yok, engelli, daha önce gönderilmiş …).
        if ($report->skippedTotal() > 0) {
            $notification->persistent();
        }

        ($report->queued > 0 ? $notification->success() : $notification->warning())->send();
    }

    /**
     * Başvurunun etkinliği, bütün kolonlarıyla. Başvuru tablosu etkinliği yalnızca liste kolonlarıyla önceden yükler
     * (RegistrationTable); gönderim ve önizleme mecra ile Zoom bilgilerine ihtiyaç duyar (K-DE-03).
     */
    public static function eventOf(EventRegistration $registration): Event
    {
        return Event::query()->withTrashed()->findOrFail($registration->event_id);
    }

    public static function canSend(): bool
    {
        return auth()->user()?->can('create', MessageSend::class) ?? false;
    }

    /**
     * Bu kişinin bu türdeki son denemesi.
     */
    public static function latestDelivery(EventRegistration $registration, TemplateType $type): ?MessageDelivery
    {
        return MessageDelivery::query()
            ->where('event_registration_id', $registration->id)
            ->where('template_type', $type->value)
            ->orderByDesc('attempt_group')
            ->first();
    }
}
