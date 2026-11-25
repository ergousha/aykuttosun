<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Events\InvalidPhoneNumber;
use App\Domain\Events\PhoneNumber;
use App\Models\Concerns\Auditable;
use Database\Factories\BlockedNumberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Engellenenler listesi (İG §4.7.3, Etkinlikler › Engellenenler). Numara hangi biçimde girilirse girilsin E.164'e
 * çevrilir (herhangi bir geçerli numara; cep şartı yok). Bu numaradan gelen yeni başvuru otomatik reddedilir
 * (RegistrationStateMachine::initialStatus) ve bu numaraya mesaj gönderilmez (MessagingGate).
 *
 * @property int $id
 * @property string $phone_e164
 * @property string|null $reason
 * @property int|null $blocked_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['phone_e164', 'reason'])]
class BlockedNumber extends Model
{
    use Auditable;

    /** @use HasFactory<BlockedNumberFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(static function (self $blocked): void {
            try {
                $blocked->phone_e164 = PhoneNumber::parse($blocked->phone_e164)->e164();
            } catch (InvalidPhoneNumber $exception) {
                throw ValidationException::withMessages(['phone_e164' => $exception->getMessage()]);
            }

            $reason = trim((string) $blocked->reason);
            $blocked->reason = $reason === '' ? null : $reason;

            if (! $blocked->exists && $blocked->blocked_by === null) {
                $userId = Auth::id();
                $blocked->blocked_by = is_numeric($userId) ? (int) $userId : null;
            }
        });
    }

    public static function isBlocked(PhoneNumber|string|null $phone): bool
    {
        $phone = is_string($phone) ? PhoneNumber::tryParse($phone) : $phone;

        return $phone instanceof PhoneNumber && self::query()->forPhone($phone)->exists();
    }

    public function phone(): ?PhoneNumber
    {
        return PhoneNumber::tryParse($this->phone_e164);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_by');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function forPhone(Builder $query, PhoneNumber $phone): void
    {
        $query->where($this->qualifyColumn('phone_e164'), $phone->e164());
    }
}
