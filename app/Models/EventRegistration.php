<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Events\ConsentMethod;
use App\Domain\Events\InvalidPhoneNumber;
use App\Domain\Events\InvalidRegistrationTransition;
use App\Domain\Events\PhoneNumber;
use App\Domain\Events\RegistrationSource;
use App\Domain\Events\RegistrationStateMachine;
use App\Domain\Events\RegistrationStatus;
use App\Models\Concerns\Auditable;
use App\Support\Events\EventEmailDispatcher;
use App\Support\PageCache\PageCache;
use Carbon\CarbonImmutable;
use Database\Factories\EventRegistrationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Katılım talebi / başvuru (İG §4.7.2–4.7.3; docs/kararlar.md K-D0-02).
 *
 * Değişmezler (kayıtta zorlanır; kim yazarsa yazsın — form, panel, aktarma, tohum):
 * - E-posta zorunludur; telefon isteğe bağlıdır ve yazılırsa E.164 cep telefonu olarak doğrulanır (TG-APP-15).
 * - (event_id, member_id) ve (event_id, phone_e164) veritabanında benzersizdir (TG-DB-07).
 * - Durum geçişleri RegistrationStateMachine'e uyar; ihlal ValidationException('status').
 * - Onaylandı durumuna geçen başvurular için EventRegistrationApprovedMail otomatik kuyruğa alınır (#65).
 * - Rıza alanları (consent_*) yalnızca App\Support\Events\ConsentRecorder ile yazılır (TG-SEC-14).
 * - Karar zamanı/kişisi durum değişince yazılır (Onay Bekliyor'a dönünce silinir).
 *
 * Kişisel veri: ad, telefon, e-posta yalnızca panelde yetkili kullanıcıya gösterilir; günlüğe maskedPhone()
 * (TG-SEC-13). Silme gerçek silmedir ve yalnızca Admin'indir (EventRegistrationPolicy).
 *
 * @property int $id
 * @property int $event_id
 * @property int|null $participant_id
 * @property int|null $member_id
 * @property string|null $full_name
 * @property string|null $phone_e164
 * @property string|null $email
 * @property string|null $city
 * @property string|null $note
 * @property bool $wants_continuation
 * @property RegistrationStatus $status
 * @property RegistrationSource $source
 * @property int|null $transferred_from_id
 * @property string|null $consent_version
 * @property ConsentMethod|null $consent_method
 * @property CarbonImmutable|null $consented_at
 * @property CarbonImmutable|null $consent_withdrawn_at
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_note
 * @property int|null $created_by
 * @property CarbonImmutable|null $anonymized_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Event $event
 * @property-read Participant|null $participant
 * @property-read Member|null $member
 */
#[Fillable([
    'event_id', 'member_id', 'full_name', 'phone_e164', 'email', 'city', 'note', 'wants_continuation', 'status', 'source',
    'transferred_from_id', 'decision_note',
])]
class EventRegistration extends Model
{
    use Auditable;

    /** @use HasFactory<EventRegistrationFactory> */
    use HasFactory;

    public const string DUPLICATE_MESSAGE = 'Bu etkinlik için katılım talebiniz zaten alınmıştır.';

    #[\Override]
    protected $attributes = [
        'status' => 'pending',
        'source' => 'form',
        'wants_continuation' => false,
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $registration): void {
            $registration->normalizeContact();
            $registration->guardStatusChange();
            $registration->linkParticipant();

            if ($registration->created_by === null && ! $registration->exists) {
                $userId = Auth::guard('web')->id();
                $registration->created_by = is_numeric($userId) ? (int) $userId : null;
            }
        });

        static::saved(static function (self $registration): void {
            if ($registration->touchesSeats()) {
                PageCache::bump();
            }

            $becameApproved = $registration->status === RegistrationStatus::Approved
                && ($registration->wasRecentlyCreated || $registration->wasChanged('status'));

            if ($becameApproved && ! $registration->isAnonymized()) {
                app(EventEmailDispatcher::class)->queueApprovalIfAuto($registration);
            }
        });

        static::deleted(static function (self $registration): void {
            if ($registration->status === RegistrationStatus::Approved) {
                PageCache::bump();
            }
        });
    }

    /**
     * Durumu ayarlar (kaydetmez).
     *
     * @throws InvalidRegistrationTransition
     */
    public function transitionTo(RegistrationStatus $status, ?string $note = null): static
    {
        RegistrationStateMachine::assertCanTransition($this->status, $status);

        $this->status = $status;

        if ($note !== null) {
            $this->decision_note = trim($note) === '' ? null : trim($note);
        }

        return $this;
    }

    public function phone(): ?PhoneNumber
    {
        return PhoneNumber::tryParse($this->phone_e164);
    }

    /**
     * Günlük ve bildirimlerde kullanılacak biçim (TG-SEC-13).
     */
    public function maskedPhone(): string
    {
        return $this->phone()?->masked() ?? '—';
    }

    public function hasConsent(): bool
    {
        return $this->consent_version !== null && $this->consented_at !== null;
    }

    public function isAnonymized(): bool
    {
        return $this->anonymized_at !== null;
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Participant, $this>
     */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * @return HasMany<EmailDelivery, $this>
     */
    public function emailDeliveries(): HasMany
    {
        return $this->hasMany(EmailDelivery::class, 'event_registration_id');
    }

    /**
     * @return HasOne<EventJoinPass, $this>
     */
    public function joinPass(): HasOne
    {
        return $this->hasOne(EventJoinPass::class, 'event_registration_id');
    }

    /**
     * Onay metninin bu başvurunun onay verdiği sürümü.
     *
     * @return BelongsTo<ConsentText, $this>
     */
    public function consentText(): BelongsTo
    {
        return $this->belongsTo(ConsentText::class, 'consent_version', 'version');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function transferredFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'transferred_from_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withStatus(Builder $query, RegistrationStatus ...$statuses): void
    {
        $query->whereIn($this->qualifyColumn('status'), array_map(static fn (RegistrationStatus $status): string => $status->value, $statuses));
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function approved(Builder $query): void
    {
        $query->where($this->qualifyColumn('status'), RegistrationStatus::Approved->value);
    }

    /**
     * Aynı etkinlikte bu numaranın başvurusu (mükerrer başvuru ön denetimi; asıl güvence benzersiz indekstir).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function forPhone(Builder $query, int $eventId, PhoneNumber $phone): void
    {
        $query->where($this->qualifyColumn('event_id'), $eventId)->where($this->qualifyColumn('phone_e164'), $phone->e164());
    }

    /**
     * Aynı etkinlikte bu üyenin başvurusu.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function forMember(Builder $query, int $eventId, int $memberId): void
    {
        $query->where($this->qualifyColumn('event_id'), $eventId)->where($this->qualifyColumn('member_id'), $memberId);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => RegistrationStatus::class,
            'source' => RegistrationSource::class,
            'consent_method' => ConsentMethod::class,
            'wants_continuation' => 'boolean',
            'consented_at' => 'immutable_datetime',
            'consent_withdrawn_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'anonymized_at' => 'immutable_datetime',
        ];
    }

    /**
     * Denetim kaydına kişisel veri yazılmaz; yalnızca alan adları (Auditable) — durum değeri kişisel veri değildir.
     *
     * @return list<string>
     */
    protected function auditExcluded(): array
    {
        return ['updated_at', 'created_at', 'participant_id', 'decided_at', 'decided_by'];
    }

    private function normalizeContact(): void
    {
        foreach (['full_name', 'email', 'city', 'decision_note'] as $field) {
            $value = $this->getAttribute($field);

            if (is_string($value)) {
                $value = trim((string) preg_replace('/\s+/u', ' ', $value));
                $this->setAttribute($field, $value === '' ? null : $value);
            }
        }

        if (is_string($this->note)) {
            $note = trim(str_replace(["\r\n", "\r"], "\n", $this->note));
            $this->note = $note === '' ? null : $note;
        }

        if ($this->isAnonymized()) {
            return;
        }

        $errors = [];

        if ($this->full_name === null) {
            $errors['full_name'] = 'Ad ve soyad zorunludur.';
        }

        if (is_string($this->phone_e164)) {
            $trimmedPhone = trim($this->phone_e164);
            $this->phone_e164 = $trimmedPhone === '' ? null : $trimmedPhone;
        }

        if ($this->phone_e164 !== null && ($this->isDirty('phone_e164') || ! $this->exists)) {
            try {
                $this->phone_e164 = PhoneNumber::parseMobile($this->phone_e164)->e164();
            } catch (InvalidPhoneNumber $exception) {
                $errors['phone_e164'] = $exception->getMessage();
            }
        }

        if ($this->email === null) {
            $errors['email'] = 'E-posta adresi zorunludur.';
        } else {
            $this->email = mb_strtolower($this->email);

            if (filter_var($this->email, FILTER_VALIDATE_EMAIL) === false) {
                $errors['email'] = 'Geçerli bir e-posta adresi girin.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function guardStatusChange(): void
    {
        if (! $this->isDirty('status')) {
            return;
        }

        $original = $this->exists ? $this->getOriginal('status') : null;
        $from = $original instanceof RegistrationStatus ? $original : null;

        if ($from instanceof RegistrationStatus && ! RegistrationStateMachine::canTransition($from, $this->status)) {
            throw ValidationException::withMessages(['status' => InvalidRegistrationTransition::between($from, $this->status)->getMessage()]);
        }

        if ($this->status === RegistrationStatus::Pending) {
            $this->decided_at = null;
            $this->decided_by = null;

            return;
        }

        if (! $this->isDirty('decided_at')) {
            $this->decided_at = CarbonImmutable::now();
        }

        if (! $this->isDirty('decided_by')) {
            $userId = Auth::guard('web')->id();
            $this->decided_by = is_numeric($userId) ? (int) $userId : null;
        }
    }

    private function linkParticipant(): void
    {
        if ($this->phone_e164 === null || ($this->participant_id !== null && ! $this->isDirty('phone_e164'))) {
            if ($this->participant_id !== null && ($this->isDirty('full_name') || $this->isDirty('email'))) {
                $this->participant?->refreshContact($this->full_name, $this->email);
            }

            return;
        }

        $participant = Participant::query()->createOrFirst(
            ['phone_e164' => $this->phone_e164],
            ['full_name' => $this->full_name, 'email' => $this->email],
        );

        if (! $participant->wasRecentlyCreated) {
            $participant->refreshContact($this->full_name, $this->email);
        }

        $this->participant_id = $participant->id;
        $this->unsetRelation('participant');
    }

    private function touchesSeats(): bool
    {
        if (! $this->wasChanged('status') && ! $this->wasRecentlyCreated) {
            return false;
        }

        $original = $this->getOriginal('status');

        return $this->status === RegistrationStatus::Approved || $original === RegistrationStatus::Approved;
    }
}
