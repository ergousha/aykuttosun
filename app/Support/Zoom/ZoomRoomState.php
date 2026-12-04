<?php

declare(strict_types=1);

namespace App\Support\Zoom;

use App\Domain\Zoom\ZoomMode;
use Carbon\CarbonImmutable;

/**
 * GET /etkinlikler/tevhidhane/{slug}/katil ekranının salt okunur durum nesnesi (#66).
 *
 * Durumlar:
 * - cancelled    : Etkinlik iptal edilmiştir
 * - ended        : Etkinlik sona ermiştir
 * - not_approved : Üyenin onaylı başvurusu yok
 * - not_zoom     : Etkinlik Zoom mecrasında değil
 * - early        : Açılış penceresinden önce (canlı geri sayım)
 * - locked       : Tek kullanımlık giriş hakkı daha önce tüketilmiş
 * - revoked      : Erişim yönetici tarafından iptal edilmiş
 * - unavailable  : Zoom toplantısı / SDK ayarları henüz hazır değil
 * - manual_ready : manual_shared acil durum yedeği (yalnızca onaylı üyeye açılış penceresinde)
 * - ready        : api_embedded gömülü oda başlatılmaya hazır
 */
final readonly class ZoomRoomState
{
    public const string CANCELLED = 'cancelled';

    public const string ENDED = 'ended';

    public const string NOT_APPROVED = 'not_approved';

    public const string NOT_ZOOM = 'not_zoom';

    public const string EARLY = 'early';

    public const string LOCKED = 'locked';

    public const string REVOKED = 'revoked';

    public const string UNAVAILABLE = 'unavailable';

    public const string MANUAL_READY = 'manual_ready';

    public const string READY = 'ready';

    public function __construct(
        public string $status,
        public ZoomMode $mode,
        public int $joinWindowMinutes,
        public CarbonImmutable $opensAt,
        public int $secondsUntilOpen = 0,
        public ?string $manualLink = null,
        public ?string $manualMeetingLabel = null,
        public ?string $manualSecretLabel = null,
        public ?string $noteText = null,
        public bool $inAppBrowser = false,
    ) {}
}
