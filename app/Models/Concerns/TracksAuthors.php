<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * created_by / updated_by kolonlarını oturumdaki kullanıcıyla doldurur (TG-DB-04 ortak kolonları).
 */
trait TracksAuthors
{
    public static function bootTracksAuthors(): void
    {
        static::creating(static function (self $model): void {
            $userId = Auth::id();

            if (is_numeric($userId)) {
                $model->setAttribute('created_by', $model->getAttribute('created_by') ?? (int) $userId);
                $model->setAttribute('updated_by', (int) $userId);
            }
        });

        static::updating(static function (self $model): void {
            $userId = Auth::id();

            if (is_numeric($userId)) {
                $model->setAttribute('updated_by', (int) $userId);
            }
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function lastEditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
