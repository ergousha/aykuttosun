<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Domain\Blocks\BlockRenderer;
use App\Domain\Events\EventMedium;
use App\Domain\Events\EventSettings;
use App\Domain\Events\EventStatus;
use App\Domain\Settings\Settings;
use App\Domain\Site\ContactChannelType;
use App\Domain\Site\ContactGroup;
use App\Domain\Text\ExcerptGenerator;
use App\Models\ContactChannel;
use App\Models\Event;
use App\Models\Member;
use App\Support\Site\PageMeta;
use App\Support\Site\SiteShell;
use App\Support\Site\StructuredData;
use App\Support\Zoom\JoinButtonState;
use App\Support\Zoom\ZoomConfig;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;

/**
 * Etkinlik sayfalarının görünüm verisi (#65):
 * - Açık Etkinlikler: /etkinlikler ve /etkinlik/{slug} ("site" grubu, tam sayfa önbellekli, JSON-LD ve sitemap dâhil).
 * - Tevhidhâne: /etkinlikler/tevhidhane ve /etkinlikler/tevhidhane/{slug} ("web" grubu, no-store, noindex).
 * Görünümlere yalnızca EventPublicView gider (TG-APP-14).
 */
final readonly class EventPages
{
    public const string LIST_TITLE = 'Etkinlikler';

    /** Eski etkinlikler/index.html başlık bandı ve açıklaması. */
    public const string LIST_SUBTITLE = 'Seminerler, sohbet meclisleri ve eğitim programları.';

    public const string LIST_DESCRIPTION = 'Aykut Tosun seminerleri, sohbet meclisleri ve eğitim programları hakkında güncel duyurular.';

    public const string TEVHIDHANE_TITLE = 'Tevhidhâne';

    public const string TEVHIDHANE_SUBTITLE = 'Üyelere açık sohbet meclisleri ve canlı dersler.';

    private const int DESCRIPTION_LENGTH = 158;

    public function __construct(
        private EventCatalog $catalog,
        private Settings $settings,
        private SiteShell $shell,
        private StructuredData $schema,
        private ZoomConfig $zoomConfig,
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
                jsonLd: $preview || $view->registrationRequired
                    ? []
                    : [$this->eventNode($view), $this->schema->breadcrumbs([[self::LIST_TITLE, '/etkinlikler'], [$view->title, $view->path]])],
            ),
            'event' => $view,
            'descriptionHtml' => new BlockRenderer()->render($view->description),
            'preview' => $preview,
        ]);
    }

    public function tevhidhaneGuest(): View
    {
        return view('site.etkinlik.tevhidhane', [
            'meta' => new PageMeta(
                title: self::TEVHIDHANE_TITLE.' – '.self::LIST_TITLE,
                description: self::TEVHIDHANE_SUBTITLE,
                canonicalPath: '/etkinlikler/tevhidhane',
                noindex: true,
            ),
            'gate' => 'guest',
            'member' => null,
            'events' => [],
            'registrations' => [],
            'joinButtons' => [],
            'emptyMessage' => $this->settings->string(EventSettings::EMPTY_MESSAGE, EventSettings::LEGACY_EMPTY_MESSAGE),
        ]);
    }

    public function tevhidhaneUnverified(Member $member): View
    {
        return view('site.etkinlik.tevhidhane', [
            'meta' => new PageMeta(
                title: self::TEVHIDHANE_TITLE.' – '.self::LIST_TITLE,
                description: self::TEVHIDHANE_SUBTITLE,
                canonicalPath: '/etkinlikler/tevhidhane',
                noindex: true,
            ),
            'gate' => 'unverified',
            'member' => $member,
            'events' => [],
            'registrations' => [],
            'joinButtons' => [],
            'emptyMessage' => $this->settings->string(EventSettings::EMPTY_MESSAGE, EventSettings::LEGACY_EMPTY_MESSAGE),
        ]);
    }

    public function tevhidhaneIndex(Member $member): View
    {
        $now = Carbon::now();
        $windowMinutes = $this->zoomConfig->joinWindowMinutes();
        $events = $this->catalog->upcomingTevhidhane($now);
        $eventIds = array_map(static fn (EventPublicView $event): int => $event->id, $events);
        $registrations = $this->catalog->memberRegistrationsForEvents($member, $eventIds);
        $joinButtons = [];

        foreach ($events as $event) {
            $joinButtons[$event->id] = JoinButtonState::forPublicView(
                $event,
                $registrations[$event->id] ?? null,
                $windowMinutes,
                $now,
            );
        }

        return view('site.etkinlik.tevhidhane', [
            'meta' => new PageMeta(
                title: self::TEVHIDHANE_TITLE.' – '.self::LIST_TITLE,
                description: self::TEVHIDHANE_SUBTITLE,
                canonicalPath: '/etkinlikler/tevhidhane',
                noindex: true,
            ),
            'gate' => 'verified',
            'member' => $member,
            'events' => $events,
            'registrations' => $registrations,
            'joinButtons' => $joinButtons,
            'emptyMessage' => $this->settings->string(EventSettings::EMPTY_MESSAGE, EventSettings::LEGACY_EMPTY_MESSAGE),
        ]);
    }

    public function tevhidhaneShow(Event $event, Member $member): View
    {
        $now = Carbon::now();
        $view = EventPublicView::fromModel($event, $now);
        $registration = $this->catalog->memberRegistrationForEvent($member, $event);
        $joinButton = JoinButtonState::forPublicView($view, $registration, $this->zoomConfig->joinWindowMinutes(), $now);

        return view('site.etkinlik.tevhidhane-show', [
            'meta' => new PageMeta(
                title: $view->title.' – '.self::TEVHIDHANE_TITLE,
                description: $this->description($view),
                canonicalPath: $view->path,
                image: $view->cover?->url(),
                noindex: true,
            ),
            'event' => $view,
            'member' => $member,
            'registration' => $registration,
            'joinButton' => $joinButton,
            'descriptionHtml' => new BlockRenderer()->render($view->description),
        ]);
    }

    /**
     * schema.org Event (Google "Event" zengin sonucu — yalnızca Açık Etkinlikler).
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
