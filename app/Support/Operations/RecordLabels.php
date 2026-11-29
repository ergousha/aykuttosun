<?php

declare(strict_types=1);

namespace App\Support\Operations;

use App\Domain\Content\ContentType;
use App\Models\Contracts\ShowcaseContent;
use App\Models\Hadith;
use App\Models\Media;
use App\Models\Saying;
use App\Models\Verse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Yönetim ekranlarının (istatistik, çöp kutusu, özet) kayıt adları. Listelerde büyük gövde kolonları (eser metni,
 * makale blokları) okunmasın diye tür başına yalnızca adı kurmaya yeten kolonlar seçilir.
 */
final class RecordLabels
{
    /** Ad için yeterli kolonlar (tür değeri → kolonlar). */
    public const array COLUMNS = [
        'ayet' => ['id', 'surah_name', 'surah_number', 'ayah', 'deleted_at'],
        'hadis' => ['id', 'text', 'deleted_at'],
        'soz' => ['id', 'text', 'deleted_at'],
        'sayfa' => ['id', 'title', 'slug', 'template', 'deleted_at'],
    ];

    public const array DEFAULT_COLUMNS = ['id', 'title', 'slug', 'deleted_at'];

    public const int MAX_LENGTH = 90;

    /**
     * @return list<string>
     */
    public static function columns(ContentType $type): array
    {
        return self::COLUMNS[$type->value] ?? self::DEFAULT_COLUMNS;
    }

    public static function title(Model $record): string
    {
        $title = match (true) {
            $record instanceof ShowcaseContent => $record->showcaseTitle(),
            $record instanceof Verse => $record->source_label,
            $record instanceof Hadith, $record instanceof Saying => $record->excerpt,
            $record instanceof Media => $record->displayName(),
            default => '',
        };

        $title = trim(preg_replace('/\s+/u', ' ', $title) ?? '');

        if ($title === '') {
            $key = $record->getKey();

            return '#'.(is_scalar($key) ? (string) $key : '');
        }

        return Str::limit($title, self::MAX_LENGTH, '…');
    }
}
