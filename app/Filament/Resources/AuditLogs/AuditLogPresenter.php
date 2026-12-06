<?php

declare(strict_types=1);

namespace App\Filament\Resources\AuditLogs;

use App\Domain\Content\ContentType;
use App\Models\AuditLog;
use App\Models\BlockedEmail;
use App\Models\BlockedNumber;
use App\Models\ConsentText;
use App\Models\ContactChannel;
use App\Models\DailyWisdomEntry;
use App\Models\EventRegistration;
use App\Models\HomeFeaturedItem;
use App\Models\Media;
use App\Models\Member;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;

/**
 * Denetim kaydı satırının Türkçe gösterimi: hedef ("Kullanıcı #3") ve özet ("Alanlar: … · Rol: …").
 * Özette alan değerleri yoktur (K-A2-05); yalnızca alan adları, durum/rol geçişi ve giriş hatasının nedeni.
 */
final class AuditLogPresenter
{
    /**
     * İçerik modelleri ContentType'ın Türkçe adını alır ("Makale #3"); diğer denetlenen modeller buradadır.
     *
     * @var array<class-string, string>
     */
    private const array MODEL_LABELS = [
        User::class => 'Kullanıcı',
        Media::class => 'Medya',
        Menu::class => 'Menü',
        MenuItem::class => 'Menü öğesi',
        ContactChannel::class => 'İletişim kanalı',
        DailyWisdomEntry::class => 'Günlük hikmet takvimi',
        HomeFeaturedItem::class => 'Ana sayfa vitrini',
        EventRegistration::class => 'Başvuru',
        Participant::class => 'Katılımcı',
        Member::class => 'Üye',
        BlockedEmail::class => 'Engellenen e-posta',
        BlockedNumber::class => 'Engellenen numara',
        ConsentText::class => 'Onay metni',
    ];

    /** @var array<string, string> */
    private const array REASONS = [
        'invalid_credentials' => 'hatalı parola',
        'unknown_account' => 'kayıtlı olmayan e-posta',
        'inactive' => 'devre dışı hesap veya rol yok',
        'locked' => 'bekleme süresinde deneme',
    ];

    public static function target(AuditLog $log): ?string
    {
        if ($log->auditable_type === null) {
            return null;
        }

        $class = Relation::getMorphedModel($log->auditable_type) ?? $log->auditable_type;
        $label = self::MODEL_LABELS[$class] ?? ContentType::tryFromMorph($log->auditable_type)?->label() ?? class_basename($class);

        return $log->auditable_id === null ? $label : $label.' #'.$log->auditable_id;
    }

    public static function summary(AuditLog $log): ?string
    {
        $summary = $log->summary ?? [];
        $parts = [];

        if (is_array($summary['fields'] ?? null)) {
            $parts[] = 'Alanlar: '.implode(', ', array_map(strval(...), array_filter($summary['fields'], is_scalar(...))));
        }

        foreach (['status' => 'Durum', 'role' => 'Rol'] as $key => $label) {
            $change = $summary[$key] ?? null;

            if (is_array($change)) {
                $parts[] = sprintf('%s: %s → %s', $label, self::scalar($change['from'] ?? null), self::scalar($change['to'] ?? null));
            }
        }

        if (is_array($summary['reorder'] ?? null)) {
            $parts[] = 'Yeni sıra: '.implode(', ', array_map(static fn (mixed $key): string => '#'.self::scalar($key), $summary['reorder']));
        }

        foreach (['count' => 'Kayıt sayısı', 'format' => 'Biçim', 'scope' => 'Kapsam'] as $key => $label) {
            if (is_scalar($summary[$key] ?? null)) {
                $parts[] = $label.': '.self::scalar($summary[$key]);
            }
        }

        // Operasyon kayıtları (D3): ayar anahtarları, yedek adı, sayfa önbelleğinin temizlenmesi.
        if (is_array($summary['settings'] ?? null)) {
            $parts[] = 'Ayarlar: '.implode(', ', array_map(strval(...), array_filter($summary['settings'], is_scalar(...))));
        }

        if (is_string($summary['backup'] ?? null)) {
            $parts[] = 'Yedek: '.$summary['backup'];
        }

        if (($summary['page_cache'] ?? null) === 'cleared') {
            $parts[] = 'Sayfa önbelleği temizlendi';
        }

        if (($summary['action'] ?? null) === 'zoom_join_pass_reset') {
            $resetCount = is_numeric($summary['reset_count'] ?? null) ? (int) $summary['reset_count'] : null;
            $parts[] = $resetCount !== null
                ? "Zoom oda erişimi yeniden açıldı (işlem #{$resetCount})"
                : 'Zoom oda erişimi yeniden açıldı';
        } elseif (($summary['action'] ?? null) === 'zoom_join_pass_revoked') {
            $parts[] = 'Zoom oda erişimi iptal edildi';
        }

        $reason = $summary['reason'] ?? null;

        if (is_string($reason)) {
            $parts[] = 'Neden: '.(self::REASONS[$reason] ?? $reason);
        }

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public static function dateIndicators(array $data): array
    {
        $indicators = [];

        foreach (['from' => 'Başlangıç', 'until' => 'Bitiş'] as $key => $label) {
            if (is_string($data[$key] ?? null) && $data[$key] !== '') {
                $indicators[] = $label.': '.Carbon::parse($data[$key])->format('d.m.Y');
            }
        }

        return $indicators;
    }

    private static function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '—';
    }
}
