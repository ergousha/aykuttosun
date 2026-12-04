<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Events\PhoneNumber;
use App\Domain\Events\RegistrationStatus;
use App\Domain\Members\InvalidMemberEmail;
use App\Domain\Members\MemberEmail;
use App\Domain\Members\MemberStatus;
use App\Models\Concerns\Auditable;
use App\Notifications\ResetMemberPassword;
use App\Notifications\VerifyMemberEmail;
use Database\Factories\MemberFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Site üyesi (#64, Epic #41): panel kullanıcılarından (users) tamamen ayrı tablo ve "member" auth guard'ı.
 * FilamentUser uygulamaz; /panel'e hiçbir koşulda erişemez.
 *
 * @property int $id
 * @property string|null $full_name
 * @property string|null $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property string|null $city
 * @property string|null $phone_e164
 * @property string|null $mfa_secret
 * @property list<string>|null $mfa_recovery_codes
 * @property Carbon|null $mfa_confirmed_at
 * @property bool $is_active
 * @property Carbon|null $blocked_at
 * @property string|null $block_reason
 * @property string|null $consent_version
 * @property Carbon|null $consented_at
 * @property Carbon|null $last_login_at
 * @property Carbon|null $anonymized_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property int|null $approved_registrations_count withApprovedCount() ile
 * @property-read ConsentText|null $consentText
 */
#[Fillable(['full_name', 'email', 'password', 'city', 'phone_e164', 'is_active', 'blocked_at', 'block_reason'])]
#[Hidden(['password', 'remember_token', 'mfa_secret', 'mfa_recovery_codes'])]
class Member extends Authenticatable implements MustVerifyEmail
{
    use Auditable;

    /** @use HasFactory<MemberFactory> */
    use HasFactory;

    use Notifiable;

    protected static function booted(): void
    {
        static::saving(static function (self $member): void {
            if ($member->email !== null) {
                try {
                    $member->email = MemberEmail::parse($member->email)->value();
                } catch (InvalidMemberEmail $exception) {
                    throw ValidationException::withMessages(['email' => $exception->getMessage()]);
                }
            }

            if ($member->full_name !== null) {
                $name = trim($member->full_name);
                $member->full_name = $name === '' ? null : $name;
            }

            if ($member->city !== null) {
                $city = trim($member->city);
                $member->city = $city === '' ? null : $city;
            }

            if ($member->block_reason !== null) {
                $reason = trim($member->block_reason);
                $member->block_reason = $reason === '' ? null : $reason;
            }
        });
    }

    /**
     * @return BelongsTo<ConsentText, $this>
     */
    public function consentText(): BelongsTo
    {
        return $this->belongsTo(ConsentText::class, 'consent_version', 'version');
    }

    /**
     * @return HasMany<EventRegistration, $this>
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class, 'member_id');
    }

    /**
     * @return HasMany<EmailDelivery, $this>
     */
    public function emailDeliveries(): HasMany
    {
        return $this->hasMany(EmailDelivery::class, 'member_id');
    }

    public function hasMfaEnabled(): bool
    {
        return $this->mfa_confirmed_at !== null && is_string($this->mfa_secret) && $this->mfa_secret !== '';
    }

    public function isAnonymized(): bool
    {
        return $this->anonymized_at !== null;
    }

    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    public function canSignIn(): bool
    {
        return $this->is_active
            && ! $this->isBlocked()
            && ! $this->isAnonymized()
            && is_string($this->email)
            && $this->email !== '';
    }

    public function status(): MemberStatus
    {
        return match (true) {
            $this->isAnonymized() => MemberStatus::Anonymized,
            $this->isBlocked() => MemberStatus::Blocked,
            ! $this->is_active => MemberStatus::Inactive,
            default => MemberStatus::Active,
        };
    }

    public function phone(): ?PhoneNumber
    {
        return PhoneNumber::tryParse($this->phone_e164);
    }

    /**
     * @return list<string>
     */
    public function recoveryCodes(): array
    {
        $codes = $this->mfa_recovery_codes;

        if (! is_array($codes)) {
            return [];
        }

        return array_values(array_filter($codes, is_string(...)));
    }

    #[\Override]
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyMemberEmail);
    }

    #[\Override]
    public function sendPasswordResetNotification(#[SensitiveParameter] $token): void
    {
        $this->notify(new ResetMemberPassword((string) $token));
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function byEmail(Builder $query, MemberEmail $email): void
    {
        $query->where($this->qualifyColumn('email'), $email->value());
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function verified(Builder $query): void
    {
        $query->whereNotNull($this->qualifyColumn('email_verified_at'));
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withMfa(Builder $query): void
    {
        $query->whereNotNull($this->qualifyColumn('mfa_confirmed_at'));
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function anonymized(Builder $query): void
    {
        $query->whereNotNull($this->qualifyColumn('anonymized_at'));
    }

    /**
     * Üyenin onaylandığı etkinlik sayısını approved_registrations_count olarak yükler (müdavim tanıma, #65).
     *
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
     * @return list<string>
     */
    protected function auditExcluded(): array
    {
        return [
            'updated_at',
            'created_at',
            'remember_token',
            'last_login_at',
            'password',
            'mfa_secret',
            'mfa_recovery_codes',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'mfa_secret' => 'encrypted',
            'mfa_recovery_codes' => 'encrypted:array',
            'mfa_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
            'blocked_at' => 'datetime',
            'consented_at' => 'datetime',
            'last_login_at' => 'datetime',
            'anonymized_at' => 'datetime',
        ];
    }
}
