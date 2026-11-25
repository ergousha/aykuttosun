<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Domain\Blocks\BlockRenderer;
use App\Domain\Events\EventMedium;
use App\Domain\Events\EventSettings;
use App\Domain\Events\EventStatus;
use App\Domain\Events\PhoneCountries;
use App\Domain\Events\RegistrationResult;
use App\Domain\Settings\Settings;
use App\Domain\Site\ContactChannelType;
use App\Domain\Site\ContactGroup;
use App\Domain\Text\ExcerptGenerator;
use App\Models\ContactChannel;
use App\Models\Event;
use App\Support\Http\Turnstile;
use App\Support\Site\PageMeta;
use App\Support\Site\SiteShell;
use App\Support\Site\StructuredData;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;

/**
 * Etkinlik ziyaretçi sayfalarının görünüm verisi (docs/kararlar.md K-D1-01, K-D1-02): /etkinlikler,
 * /etkinlik/{slug}, önizleme, katılım talebi formu ve başarı sayfası. Görünümlere yalnızca EventPublicView gider
 * (TG-APP-14); JSON-LD (schema.org Event) da ondan üretilir: Zoom etkinliğinde "konum" etkinliğin kendi sayfasıdır.
 */
final readonly class EventPages
{
    public const string LIST_TITLE = 'Etkinlikler';

    /** Eski etkinlikler/index.html başlık bandı ve açıklaması. */
    public const string LIST_SUBTITLE = 'Seminerler, sohbet meclisleri ve eğitim programları.';

    public const string LIST_DESCRIPTION = 'Aykut Tosun seminerleri, sohbet meclisleri ve eğitim programları hakkında güncel duyurular.';

    private const int DESCRIPTION_LENGTH = 158;

    public function __construct(
        private EventCatalog $catalog,
        private Settings $settings,
        private SiteShell $shell,
        private StructuredData $schema,
    ) {}

    public function index(): View
    {
        $events = $this->catalog->upcoming();

        return view('site.etkinlik.index', [
            'meta' => new PageMeta(
                title: self::LIST_TITLE,
                description: self::LIST_DESCRIPTION,
                canonicalPath: '/etkinlikler',
                jsonLd: [$this->schema->breadcrumbs([[self::LIST_TITLE, '/etkinlikler']]), ...array_map($this->eventNode(...), $events)],
            ),
            'events' => $events,
            'emptyMessage' => $this->settings->string(EventSettings::EMPTY_MESSAGE, EventSettings::LEGACY_EMPTY_MESSAGE),
            'infoText' => $this->settings->string(EventSettings::INFO_TEXT, EventSettings::LEGACY_INFO_TEXT),
            'channels' => $this->schoolChannels(),
        ]);
    }

    public function show(Event $event, bool $preview = false): View
    {
        $view = EventPublicView::fromModel($event);

        return view('site.etkinlik.show', [
            'meta' => new PageMeta(
                title: $view->title.' – Etkinlik',
                description: $this->description($view),
                canonicalPath: $view->path,
                image: $view->cover?->url(),
                noindex: $preview,
                jsonLd: [$this->eventNode($view), $this->schema->breadcrumbs([[self::LIST_TITLE, '/etkinlikler'], [$view->title, $view->path]])],
            ),
            'event' => $view,
            'descriptionHtml' => new BlockRenderer()->render($view->description),
            'preview' => $preview,
        ]);
    }

    /**
     * Katılım talebi formu (web grubu; önbelleğe girmez). $notice null ise aydınlatma metni yayında değildir ve
     * form gösterilmez.
     */
    public function form(Event $event, ?ConsentNotice $notice, Turnstile $turnstile): View
    {
        $view = EventPublicView::fromModel($event);

        return view('site.etkinlik.katilim', [
            'meta' => new PageMeta(title: 'Katılım Talebi: '.$view->title, description: $this->description($view), canonicalPath: $view->path.'/katilim', noindex: true),
            'event' => $view,
            'notice' => $notice,
            'countries' => ['Sık kullanılanlar' => PhoneCountries::preferred(), 'Diğer ülkeler' => PhoneCountries::others()],
            'botFake' => $turnstile->usesFake(),
            'botSiteKey' => $turnstile->siteKey(),
        ]);
    }

    public function received(Event $event, RegistrationResult $result): View
    {
        $view = EventPublicView::fromModel($event);

        return view('site.etkinlik.alindi', [
            'meta' => new PageMeta(title: 'Katılım Talebi Alındı', canonicalPath: $view->path.'/katilim', noindex: true),
            'event' => $view,
            'result' => $result,
            'message' => $result->message($view->medium),
        ]);
    }

    /**
     * schema.org Event (Google "Event" zengin sonucu). Çevrim içi etkinlikte konum VirtualLocation'dır: YouTube'da
     * herkese açık izleme adresi, Zoom'da etkinliğin kendi sayfası (katılım bağlantısı hiçbir zaman).
     *
     * @return array<string, mixed>
     */
    public function eventNode(EventPublicView $event): array
    {
        $pageUrl = $this->shell->canonicalUrl($event->path);
        $online = $event->medium !== EventMedium::InPerson;
        $node = [
            '@type' => 'Event',
            'name' => $event->title,
            'description' => $this->description($event),
            'url' => $pageUrl,
            'startDate' => $event->time->startsAt->toIso8601String(),
            'eventStatus' => 'https://schema.org/'.($event->status === EventStatus::Cancelled ? 'EventCancelled' : 'EventScheduled'),
            'eventAttendanceMode' => 'https://schema.org/'.($online ? 'OnlineEventAttendanceMode' : 'OfflineEventAttendanceMode'),
            'location' => $online
                ? ['@type' => 'VirtualLocation', 'url' => $event->publicUrl ?? $pageUrl]
                : ['@type' => 'Place', 'name' => $event->place, 'address' => $event->place],
            'organizer' => $this->schema->author(),
            'performer' => $this->schema->author(),
            'inLanguage' => 'tr-TR',
            'isAccessibleForFree' => true,
        ];

        if ($event->time->endsAt instanceof CarbonImmutable) {
            $node['endDate'] = $event->time->endsAt->toIso8601String();
        }

        $cover = $event->cover?->url();

        if ($cover !== null) {
            $node['image'] = $this->shell->absoluteUrl($cover);
        }

        return $node;
    }

    public function description(EventPublicView $event): string
    {
        $summary = trim((string) $event->summary);

        return ExcerptGenerator::generate($summary !== '' ? $summary : $event->time->longDate().' · '.$event->time->timeRange().' · '.$event->place, self::DESCRIPTION_LENGTH);
    }

    /**
     * Bilgilendirme kartının düğmeleri (eski sitedeki gibi okulun Instagram ve WhatsApp kanalı).
     *
     * @return list<ContactChannel>
     */
    private function schoolChannels(): array
    {
        $channels = [];

        foreach ([ContactChannelType::Instagram, ContactChannelType::WhatsApp] as $type) {
            $channel = ContactChannel::query()->active()->inGroup(ContactGroup::School)->where('type', $type->value)->ordered()->first();

            if ($channel instanceof ContactChannel && $channel->href() !== null) {
                $channels[] = $channel;
            }
        }

        return $channels;
    }
}
