<?php

declare(strict_types=1);

namespace App\Filament\Resources\EventRegistrations;

use App\Domain\Events\ConsentMethod;
use App\Domain\Events\InvalidPhoneNumber;
use App\Domain\Events\PhoneNumber;
use App\Domain\Events\RegistrationSource;
use App\Domain\Events\RegistrationStatus;
use App\Models\BlockedEmail;
use App\Models\BlockedNumber;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Member;
use App\Models\User;
use App\Support\Events\ConsentRecorder;
use App\Support\Events\RegistrationApprover;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Validation\ValidationException;

/**
 * Başvuru formu (panel, #65): elle kayıt ekleme (kayıtlı üye seçerek veya e-posta ile) ve kişi bilgilerini düzenleme.
 * E-posta zorunlu, telefon isteğe bağlıdır; engellenen e-posta ve pasif/engelli üye kontrolü uygulanır.
 */
final class RegistrationForm
{
    /**
     * Kişi alanları (oluşturma ve düzenleme).
     *
     * @param  (Closure(Get): ?int)|null  $newRegistrationEvent
     * @return list<mixed>
     */
    public static function contactFields(?Closure $newRegistrationEvent = null): array
    {
        return [
            Select::make('member_id')
                ->label('Kayıtlı üye (isteğe bağlı)')
                ->searchable()
                ->getSearchResultsUsing(static fn (string $search): array => Member::query()
                    ->whereNull('anonymized_at')
                    ->where(static function ($query) use ($search): void {
                        $query->where('full_name', 'like', '%'.$search.'%')
                            ->orWhere('email', 'like', '%'.$search.'%');
                    })
                    ->orderBy('full_name')
                    ->limit(25)
                    ->get(['id', 'full_name', 'email'])
                    ->mapWithKeys(static fn (Member $member): array => [
                        $member->id => trim(($member->full_name ?? 'Üye').' ('.($member->email ?? '—').')'),
                    ])
                    ->all())
                ->getOptionLabelUsing(static function (mixed $value): ?string {
                    $member = is_numeric($value) ? Member::query()->find((int) $value) : null;

                    return $member instanceof Member
                        ? trim(($member->full_name ?? 'Üye').' ('.($member->email ?? '—').')')
                        : null;
                })
                ->live()
                ->afterStateUpdated(static function (mixed $state, Set $set): void {
                    if (! is_numeric($state)) {
                        return;
                    }

                    $member = Member::query()->find((int) $state);

                    if (! $member instanceof Member) {
                        return;
                    }

                    $set('full_name', $member->full_name);
                    $set('email', $member->email);
                    $set('city', $member->city);

                    if ($member->phone_e164 !== null) {
                        $set('phone_e164', PhoneNumber::tryParse($member->phone_e164)?->international() ?? $member->phone_e164);
                    }
                })
                ->helperText('Seçilirse ad soyad, e-posta, şehir ve telefon üye profilinden otomatik doldurulur.')
                ->columnSpanFull(),
            TextInput::make('full_name')
                ->label('Ad ve soyad')
                ->required()
                ->maxLength(120)
                ->extraInputAttributes(['data-test' => 'basvuru-alan-ad']),
            TextInput::make('email')
                ->label('E-posta')
                ->required()
                ->email()
                ->maxLength(190)
                ->rule(static fn (Get $get): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($get, $newRegistrationEvent): void {
                    $email = is_string($value) ? mb_strtolower(trim($value)) : '';

                    if ($email === '') {
                        return;
                    }

                    $eventId = $newRegistrationEvent instanceof Closure ? $newRegistrationEvent($get) : null;

                    if ($eventId !== null && BlockedEmail::isBlocked($email)) {
                        $fail('Bu e-posta adresi Engellenenler listesinde; önce listeden çıkarın.');
                    }
                })
                ->extraInputAttributes(['data-test' => 'basvuru-alan-eposta']),
            TextInput::make('phone_e164')
                ->label('Cep telefonu (isteğe bağlı)')
                ->tel()
                ->maxLength(PhoneNumber::MAX_INPUT_LENGTH)
                ->placeholder('0555 000 00 01 veya +49 151 2345 6789')
                ->helperText('İsteğe bağlı. Yazılırsa kaydedilince +90… biçimine çevrilir.')
                ->formatStateUsing(static fn (?string $state): ?string => PhoneNumber::tryParse($state)?->international() ?? $state)
                ->rule(static fn (Get $get): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($get, $newRegistrationEvent): void {
                    $raw = is_string($value) ? trim($value) : '';

                    if ($raw === '') {
                        return;
                    }

                    try {
                        $phone = PhoneNumber::parseMobile($raw);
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
                        ->label('Kişi, etkinlik bilgilendirmelerinin e-posta ile iletilmesini ve kişisel verilerinin bu kapsamda işlenmesini kabul etti')
                        ->helperText('Editör beyanı (TG-SEC-14).')
                        ->default(false),
                    Toggle::make('approve_now')
                        ->label('Hemen onayla')
                        ->helperText('Onaylandığında onay e-postası otomatik olarak kuyruğa alınır.')
                        ->default(true),
                ]),
        ];
    }

    /**
     * Elle kayıt oluşturur (kaynak: Elle eklendi).
     *
     * @param  array<string, mixed>  $data
     */
    public static function createManual(Event $event, array $data, ?User $by): EventRegistration
    {
        $memberId = is_numeric($data['member_id'] ?? null) ? (int) $data['member_id'] : null;
        $member = $memberId !== null ? Member::query()->find($memberId) : null;

        $rawEmail = is_string($data['email'] ?? null) ? mb_strtolower(trim($data['email'])) : ($member instanceof Member ? (string) $member->email : '');

        if ($rawEmail === '' || filter_var($rawEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages(['data.email' => 'Geçerli bir e-posta adresi girin.']);
        }

        if (! $member instanceof Member) {
            $member = Member::query()->where('email', $rawEmail)->whereNull('anonymized_at')->first();
        }

        if ($member instanceof Member) {
            if (! $member->canSignIn()) {
                throw ValidationException::withMessages(['data.member_id' => 'Bu üye hesabı pasif veya engelli olduğu için başvuru açılamaz.']);
            }

            if (EventRegistration::query()->forMember($event->id, $member->id)->exists()) {
                throw ValidationException::withMessages(['data.member_id' => 'Bu üye bu etkinliğe zaten kayıtlı.']);
            }
        }

        if (BlockedEmail::isBlocked($rawEmail)) {
            throw ValidationException::withMessages(['data.email' => 'Bu e-posta adresi Engellenenler listesinde; önce listeden çıkarın.']);
        }

        $rawPhone = is_string($data['phone_e164'] ?? null) ? trim($data['phone_e164']) : '';
        $phoneE164 = null;

        if ($rawPhone !== '') {
            $phone = PhoneNumber::parseMobile($rawPhone);

            if (EventRegistration::query()->forPhone($event->id, $phone)->exists()) {
                throw ValidationException::withMessages(['data.phone_e164' => 'Bu numara bu etkinliğe zaten kayıtlı.']);
            }

            if (BlockedNumber::isBlocked($phone)) {
                throw ValidationException::withMessages(['data.phone_e164' => 'Bu numara Engellenenler listesinde; önce listeden çıkarın.']);
            }

            $phoneE164 = $phone->e164();
        }

        $registration = new EventRegistration([
            'event_id' => $event->id,
            'member_id' => $member?->id,
            'full_name' => $data['full_name'] ?? $member?->full_name,
            'phone_e164' => $phoneE164,
            'email' => $rawEmail,
            'city' => $data['city'] ?? $member?->city,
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
            app(RegistrationApprover::class)->approve($registration, $by, 'Elle eklendi.');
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
