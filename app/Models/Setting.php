<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Settings\Settings;
use App\Models\Concerns\BumpsPageCache;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * settings tablosu satırı. Doğrudan değil App\Domain\Settings\Settings (settings() yardımcısı) üzerinden
 * kullanılır: value ham JSON metnidir, şifreli satırlarda şifreli metnin JSON dizgisidir.
 *
 * @property int $id
 * @property string $key
 * @property string|null $value
 * @property bool $is_encrypted
 */
#[Fillable(['key'])]
class Setting extends Model
{
    use BumpsPageCache;

    protected static function booted(): void
    {
        $flush = static function (): void {
            app(Settings::class)->flush();
        };

        static::saved($flush);
        static::deleted($flush);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_encrypted' => 'boolean',
        ];
    }
}
