<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Events\PhoneNumber;
use App\Domain\Events\RegistrationStatus;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Katılımcı: etkinlikler arası kimlik, telefon numarasıyla (E.164) tek kişi (docs/kararlar.md K-D0-03).
 * Satırları EventRegistration kayıt anında açar/günceller (createOrFirst; aynı anda gelen iki başvuru da tek kişiye
 * bağlanır). Ad ve e-posta en son başvurudakidir.
 *
 *   Participant::query()->withApprovedCount()           // müdavim tanıma: "Daha önce N sohbete onaylandı"
 *   Participant::query()->dueForAnonymization($cutoff)  // TG-SEC-15 (cutoff: ParticipantRetention::cutoff())
 *
 * Anonimleştirme (D3) ve Admin'in silmesi: participants ve event_registrations satırlarında ad, telefon, e-posta
 * (başvuruda ayrıca şehir ve not) null + anonymized_at; satırlar ve durumlar (sayısal özet) kalır. Ardından
 * App\Events\ParticipantAnonymized yayınlanır (mesaj kayıtlarındaki kişisel veriyi gönderim modülü siler).
 *
 * @property int $id
 * @property string|null $phone_e164
 * @property string|null $full_name
 * @property string|null $email
 * @property CarbonImmutable|null $anonymized_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property int|null $approved_registrations_count withApprovedCount() ile
 */
#[Fillable(['phone_e164', 'full_name', 'email'])]
class Participant extends Model
{
    use Auditable;

    public function phone(): ?PhoneNumber
    {
        return PhoneNumber::tryParse($this->phone_e164);
    }

    public function maskedPhone(): string
    {
        return $this->phone()?->masked() ?? '—';
    }

    public function isAnonymized(): bool
    {
        return $this->anonymized_at !== null;
    }

    /**
     * En son başvurudaki adı/e-postayı yazar (boş değer var olanı silmez).
     */
    public function refreshContact(?string $fullName, ?string $email): void
    {
        if ($this->isAnonymized()) {
            return;
        }

        if ($fullName !== null && $fullName !== '') {
            $this->full_name = $fullName;
        }

        if ($email !== null && $email !== '') {
            $this->email = $email;
        }

        if ($this->isDirty()) {
            $this->save();
        }
    }

    /**
     * Kişinin başvurduğu son etkinliğin başlangıcı (çöp kutusundaki etkinlikler dahil); başvurusu yoksa null.
     */
    public function lastEventStartsAt(): ?CarbonImmutable
    {
        $value = Event::query()->withTrashed()
            ->whereIn('id', $this->registrations()->select('event_id'))
            ->max('starts_at');

        return is_string($value) ? CarbonImmutable::parse($value, 'UTC') : null;
    }

    /**
     * @return HasMany<EventRegistration, $this>
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withApprovedCount(Builder $query): void
    {
        $query->withCount(['registrations as approved_registrations_count' => static function (Builder $registrations): void {
            $registrations->where('status', RegistrationStatus::Approved->value);
        }]);
    }

    /**
     * Anonimleştirilecekler (TG-SEC-15): henüz anonim değil ve başlangıcı $cutoff'tan sonra (veya ona eşit) olan
     * hiçbir etkinliğe başvurusu yok. Başvurusu kalmamış katılımcı da (ör. numarası düzeltildi) anonimleştirilir.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function dueForAnonymization(Builder $query, DateTimeInterface $cutoff): void
    {
        $cutoff = CarbonImmutable::instance($cutoff)->utc();

        $query->whereNull($this->qualifyColumn('anonymized_at'))
            ->whereDoesntHave('registrations', static function (Builder $registrations) use ($cutoff): void {
                $registrations->whereHas('event', static function (Builder $events) use ($cutoff): void {
                    $events->where('starts_at', '>=', $cutoff);
                });
            });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'anonymized_at' => 'immutable_datetime',
        ];
    }
}
