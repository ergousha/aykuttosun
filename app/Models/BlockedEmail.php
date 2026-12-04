<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Members\InvalidMemberEmail;
use App\Domain\Members\MemberEmail;
use App\Models\Concerns\Auditable;
use Database\Factories\BlockedEmailFactory;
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
 * Engellenen e-posta adresleri (#64): bu listedeki e-posta ile yeni üyelik kaydı veya giriş yapılamaz.
 *
 * @property int $id
 * @property string $email
 * @property string|null $reason
 * @property int|null $blocked_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $blocker
 */
#[Fillable(['email', 'reason'])]
class BlockedEmail extends Model
{
    use Auditable;

    /** @use HasFactory<BlockedEmailFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(static function (self $blocked): void {
            try {
                $blocked->email = MemberEmail::parse($blocked->email)->value();
            } catch (InvalidMemberEmail $exception) {
                throw ValidationException::withMessages(['email' => $exception->getMessage()]);
            }

            $reason = trim((string) $blocked->reason);
            $blocked->reason = $reason === '' ? null : $reason;

            if (! $blocked->exists && $blocked->blocked_by === null) {
                $actor = Auth::guard('web')->user();
                $blocked->blocked_by = $actor instanceof User ? $actor->id : null;
            }
        });
    }

    public static function isBlocked(MemberEmail|string|null $email): bool
    {
        $parsed = is_string($email) ? MemberEmail::tryParse($email) : $email;

        return $parsed instanceof MemberEmail && self::query()->forEmail($parsed)->exists();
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
    protected function forEmail(Builder $query, MemberEmail $email): void
    {
        $query->where($this->qualifyColumn('email'), $email->value());
    }
}
