<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use LogicException;

/**
 * Açık rıza onay kutusu metninin bir sürümü (TG-SEC-14; docs/kararlar.md K-D0-04). Yalnızca eklenir: metin
 * değişecekse App\Support\Events\ConsentRecorder::publishText() yeni sürüm açar; eski sürümler değişmez ve silinemez
 * (başvurular sürüme yabancı anahtarla bağlıdır). Geçerli sürüm en son eklenendir (ConsentText::current()).
 *
 * @property int $id
 * @property string $version
 * @property string $checkbox_text
 * @property int|null $privacy_page_id
 * @property int|null $privacy_page_revision
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property-read Page|null $privacyPage
 */
#[Fillable(['version', 'checkbox_text', 'privacy_page_id', 'privacy_page_revision'])]
class ConsentText extends Model
{
    use Auditable;

    public const null UPDATED_AT = null;

    protected static function booted(): void
    {
        static::creating(static function (self $text): void {
            if ($text->created_by === null) {
                $userId = Auth::id();
                $text->created_by = is_numeric($userId) ? (int) $userId : null;
            }
        });

        static::updating(static function (): never {
            throw new LogicException('Onay metni sürümleri değiştirilemez; yeni sürüm açılır (TG-SEC-14).');
        });

        static::deleting(static function (): never {
            throw new LogicException('Onay metni sürümleri silinemez (TG-SEC-14).');
        });
    }

    public static function current(): ?self
    {
        return self::query()->latest('id')->first();
    }

    /**
     * Bu sürüme onay veren başvurular (panelde sayı).
     *
     * @return HasMany<EventRegistration, $this>
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class, 'consent_version', 'version');
    }

    /**
     * Aydınlatma metni sayfası (C7 genel sayfa; çöp kutusundaysa da bulunur).
     *
     * @return BelongsTo<Page, $this>
     */
    public function privacyPage(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'privacy_page_id')->withTrashed();
    }
}
