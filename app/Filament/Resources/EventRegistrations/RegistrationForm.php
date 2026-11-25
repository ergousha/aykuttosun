<?php

declare(strict_types=1);

namespace App\Filament\Resources\EventRegistrations;

use App\Domain\Events\ConsentMethod;
use App\Domain\Events\InvalidPhoneNumber;
use App\Domain\Events\PhoneNumber;
use App\Domain\Events\RegistrationSource;
use App\Domain\Events\RegistrationStatus;
use App\Models\BlockedNumber;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\User;
use App\Support\Events\CapacityGuard;
use App\Support\Events\ConsentRecorder;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Validation\ValidationException;

/**
 * Başvuru formu (panel): elle kayıt ekleme ve kişi bilgilerinin düzeltilmesi (İG §4.7.3 "Site dışından ulaşan
 * kişiler de editör tarafından katılımcı listesine elle eklenebilmelidir"; docs/kararlar.md K-D1-06). Durum burada
 * değil, satır işlemleriyle (Onayla, Reddet …) değişir: onay yalnızca CapacityGuard ile verilir (TG-APP-16).
 */
final class RegistrationForm
{
    /**
     * Kişi alanları (oluşturma ve düzenleme). Yeni kayıtta etkinlik biliniyorsa telefon alanı aynı etkinlikteki
     * numarayı ve engelli numarayı alanın altında reddeder.
     *
     * @param  (Closure(Get): ?int)|null  $newRegistrationEvent
     * @return list<mixed>
     */
    public static function contactFields(?Closure $newRegistrationEvent = null): array
    {
        return [
            TextInput::make('full_name')
                ->label('Ad ve soyad')
                ->required()
                ->maxLength(120)
                ->extraInputAttributes(['data-test' => 'basvuru-alan-ad']),
            TextInput::make('phone_e164')
                ->label('Cep telefonu (WhatsApp)')
                ->required()
                ->tel()
                ->maxLength(PhoneNumber::MAX_INPUT_LENGTH)
                ->placeholder('0555 000 00 01 veya +49 151 2345 6789')
                ->helperText('Ülke kodu yazılmazsa Türkiye kabul edilir. Kaydedilince +90… biçimine çevrilir.')
                ->formatStateUsing(static fn (?string $state): ?string => PhoneNumber::tryParse($state)?->international() ?? $state)
                ->rule(static fn (Get $get): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($get, $newRegistrationEvent): void {
                    try {
                        $phone = PhoneNumber::parseMobile(is_string($value) ? $value : '');
                    } catch (InvalidPhoneNumber $exception) {
                        $fail($exception->getMessage());

                        return;
                    }

                    $eventId = $newRegistrationEvent instanceof Closure ? $newRegistrationEvent($get) : null;

                    if ($eventId !== null && EventRegistration::query()->forPhone($eventId, $phone)->exists()) {
                        $fail('Bu numara bu etkinliğe zaten kayıtlı.');
                    } elseif ($eventId !== null && BlockedNumber::isBlocked($phone)) {
                        $fail('Bu numara Engellenenler listesinde; önce listeden çıkarın.');
                    }
                })
                ->extraInputAttributes(['data-test' => 'basvuru-alan-telefon']),
            TextInput::make('email')
                ->label('E-posta')
                ->email()
                ->maxLength(190),
            TextInput::make('city')
                ->label('Şehir / ülke')
                ->maxLength(120),
            Textarea::make('note')
                ->label('Katılım notu')
                ->rows(2)
                ->maxLength(1000),
            Toggle::make('wants_continuation')
                ->label('Sonraki oturumlara da katılmak istiyor'),
        ];
    }

    /**
     * Elle kayıt: kişi alanları + rıza beyanı + hemen onay. Genel listede etkinlik de seçilir.
     *
     * @return list<mixed>
     */
    public static function manualFields(bool $withEvent, ?Event $event = null): array
    {
        $fields = [];

        if ($withEvent) {
            $fields[] = Select::make('event_id')
                ->label('Etkinlik')
                ->options(static fn (): array => self::eventOptions())
                ->searchable()
                ->required()
                ->extraAttributes(['data-test' => 'basvuru-alan-etkinlik']);
        }

        $fixedEventId = $event instanceof Event ? $event->id : null;

        return [
            Section::make('Kişi')->schema([...$fields, ...self::contactFields(static fn (Get $get): ?int => $fixedEventId ?? (is_numeric($get('event_id')) ? (int) $get('event_id') : null))])->columns(2)->columnSpanFull(),
            Section::make('Rıza ve durum')
                ->columnSpanFull()
                ->schema([
                    Toggle::make('consent_attested')
                        ->label('Kişi, Zoom bağlantısının ve etkinlik bilgilendirmelerinin WhatsApp ile gönderilmesini kabul etti')
                        ->helperText('Telefonla veya yüz yüze alınan onayın editör beyanı. İşaretlenmezse kişiye WhatsApp mesajı gönderilmez (TG-SEC-14).')
                        ->default(false),
                    Toggle::make('approve_now')
                        ->label('Hemen onayla')
                        ->helperText('Kontenjan doluysa kişi Yedek Liste’ye alınır.')
                        ->default(true),
                ]),
        ];
    }

    /**
     * Elle kayıt oluşturur (kaynak: Elle eklendi). Aynı etkinlikte aynı numara veya engelli numara alanın altında
     * hata verir.
     *
     * @param  array<string, mixed>  $data
     */
    public static function createManual(Event $event, array $data, ?User $by): EventRegistration
    {
        $phone = PhoneNumber::parseMobile(is_string($data['phone_e164'] ?? null) ? $data['phone_e164'] : '');

        if (EventRegistration::query()->forPhone($event->id, $phone)->exists()) {
            throw ValidationException::withMessages(['data.phone_e164' => 'Bu numara bu etkinliğe zaten kayıtlı.']);
        }

        if (BlockedNumber::isBlocked($phone)) {
            throw ValidationException::withMessages(['data.phone_e164' => 'Bu numara Engellenenler listesinde; önce listeden çıkarın.']);
        }

        $registration = new EventRegistration([
            'event_id' => $event->id,
            'full_name' => $data['full_name'] ?? null,
            'phone_e164' => $phone->e164(),
            'email' => $data['email'] ?? null,
            'city' => $data['city'] ?? null,
            'note' => $data['note'] ?? null,
            'wants_continuation' => (bool) ($data['wants_continuation'] ?? false),
            'status' => RegistrationStatus::Pending,
            'source' => RegistrationSource::Panel,
        ]);

        if (($data['consent_attested'] ?? false) === true) {
            app(ConsentRecorder::class)->record($registration, method: ConsentMethod::Attested);
        }

        $registration->save();

        if (($data['approve_now'] ?? false) === true) {
            app(CapacityGuard::class)->approve($registration, $by, 'Elle eklendi.');
        }

        return $registration;
    }

    /**
     * Başvuru alan etkinlikler: yaklaşanlar önce, en çok 200 (tarih + başlık).
     *
     * @return array<int, string>
     */
    public static function eventOptions(bool $upcomingOnly = false, ?int $except = null): array
    {
        $query = Event::query()->when($upcomingOnly, static fn ($events) => $events->upcoming())->orderByDesc('starts_at')->limit(200);
        $options = [];

        foreach ($query->get(['id', 'title', 'starts_at', 'medium', 'registration_required']) as $event) {
            if ($event->id === $except || ! $event->medium->registrationRule()->resolve($event->registration_required)) {
                continue;
            }

            $options[$event->id] = $event->timeLabel()->startsAt->format('d.m.Y H:i').' · '.$event->title;
        }

        return $options;
    }
}
