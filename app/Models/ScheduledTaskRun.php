<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Zamanlanmış bir işin son çalışması (özet ekranı, TG-APP-05). App\Support\Operations\ScheduledTaskRuns yazar.
 *
 * @property int $id
 * @property string $name
 * @property Carbon|null $last_started_at
 * @property Carbon|null $last_finished_at
 * @property Carbon|null $last_succeeded_at
 * @property Carbon|null $last_failed_at
 * @property string|null $last_error
 * @property int|null $last_runtime_ms
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name'])]
class ScheduledTaskRun extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_started_at' => 'datetime',
            'last_finished_at' => 'datetime',
            'last_succeeded_at' => 'datetime',
            'last_failed_at' => 'datetime',
            'last_runtime_ms' => 'integer',
        ];
    }
}
