<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Blocks\BlockText;
use App\Domain\Events\ApprovalMode;
use App\Domain\Events\EventAvailability;
use App\Domain\Events\EventMedium;
use App\Domain\Events\EventSchedule;
use App\Domain\Events\EventStatus;
use App\Domain\Events\EventTimeLabel;
use App\Domain\Events\RegistrationStatus;
use App\Domain\Events\ZoomAccess;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Text\ExcerptGenerator;
use App\Domain\Zoom\ZoomMode;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasMedia;
use App\Models\Concerns\HasPublication;
use App\Models\Concerns\HasRevisions;
use App\Models\Concerns\HasSearchText;
use App\Models\Concerns\HasTurkishSlug;
use App\Models\Concerns\TracksAuthors;
use App\Models\Contracts\ShowcaseContent;
use App\Support\Events\EventEmailDispatcher;
use App\Support\PageCache\PageCache;
use Carbon\CarbonImmutable;
use Database\Factories\EventFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Etkinlik (İG §4.7.1; ContentType::Etkinlik → morph takma adı "etkinlik"; docs/kararlar.md K-D0-01).
 *
 *   Event::query()->visible()->upcoming()->ordered()->withApprovedCount()->get()   // /etkinlikler
 *   EventPublicView::fromModel($event)                                              // ziyaretçiye giden TEK biçim
 *   $event->availability()->closure()                                               // form kapalı mı, neden
 *   $event->zoomAccess()                                                            // yalnızca panel ve yetkili gönderim
 *
 * Mecra kuralları (EventMedium) kayıtta uygulanır: YouTube'da kayıt kapalı, Zoom'da zorunlu; Zoom dışındaki
 * mecrada Zoom bilgileri silinir; izleme bağlantısı yalnızca YouTube/Diğer'de. Zoom bilgileri şifreli
 * (TG-CFG-09) ve $hidden'dadır: toArray()/toJson() hiçbir zaman içermez (TG-APP-14).
 *
 * @property int $id
 * @property string $title
 * @property string|null $summary
 * @property list<array<string, mixed>>|null $description
 * @property int|null $talk_series_id
 * @property int|null $copied_from_id
 * @property EventMedium $medium
 * @property string|null $location
 * @property string|null $public_url
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property bool $registration_required
 * @property CarbonImmutable|null $registration_opens_at
 * @property CarbonImmutable|null $registration_closes_at
 * @property ApprovalMode $approval_mode
 * @property bool $note_required
 * @property bool $offers_continuation
 * @property string|null $zoom_url
 * @property string|null $zoom_meeting_id
 * @property string|null $zoom_passcode
 * @property ZoomMode $zoom_mode
 * @property string|null $zoom_external_id
 * @property CarbonImmutable|null $zoom_settings_synced_at
 * @property string|null $joining_note
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancellation_note
 * @property string $slug
 * @property int $sort_order
 * @property string|null $search_text
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property int|null $approved_registrations_count withApprovedCount() ile
 * @property-read TalkSeries|null $talkSeries
 */
#[Fillable([
    'title', 'summary', 'description', 'talk_series_id', 'copied_from_id', 'medium', 'location', 'public_url',
    'starts_at', 'ends_at', 'registration_required', 'registration_opens_at', 'registration_closes_at',
    'approval_mode', 'note_required', 'offers_continuation', 'zoom_url', 'zoom_meeting_id', 'zoom_passcode',
    'zoom_mode', 'zoom_external_id', 'zoom_settings_synced_at',
    'joining_note', 'cancelled_at', 'cancellation_note', 'slug', 'status', 'published_at', 'sort_order',
])]
#[Hidden(self::PRIVATE_ATTRIBUTES)]
class Event extends Model implements ShowcaseContent
{
    use Auditable;

    /** @use HasFactory<EventFactory> */
    use HasFactory;

    use HasMedia;
    use HasPublication;
    use HasRevisions;
    use HasSearchText;
    use HasTurkishSlug;
    use SoftDeletes;
    use TracksAuthors;

    /**
     * Ziyaretçiye hiçbir biçimde gitmeyen alanlar (TG-APP-14). Katılım notu yalnızca onaylı katılımcıya mesajla
     * iletilir (İG §4.7.1), bu yüzden o da gizlidir.
     */
    public const array PRIVATE_ATTRIBUTES = ['zoom_url', 'zoom_meeting_id', 'zoom_passcode', 'joining_note'];

    public const int CARD_EXCERPT_LENGTH = 220;

    #[\Override]
    protected $attributes = [
        'medium' => 'zoom',
        'approval_mode' => 'manual',
        'registration_required' => false,
        'note_required' => false,
        'offers_continuation' => false,
        'zoom_mode' => 'manual_shared',
    ];

    protected function blockContentAttribute(): string
    {
        return 'description';
    }

    protected static function booted(): void
    {
        static::saving(static function (self $event): void {
            $event->applyMediumRules();
            $event->ensureValid();
        });

        static::saved(static function (self $event): void {
            if (! in_array($event->status, ContentStatus::visibleCases(), true)) {
                return;
            }

            foreach ($event->eventSchedule()->boundariesAfter(Carbon::now()) as $moment) {
                PageCache::bumpAt($moment);
            }
        });

        static::updated(static function (self $event): void {
            if ($event->eventSchedule()->isOver(Carbon::now())) {
                return;
            }

            $cancelledNow = $event->wasChanged('cancelled_at')
                && $event->cancelled_at !== null
                && $event->getOriginal('cancelled_at') === null;

            if ($cancelledNow) {
                app(EventEmailDispatcher::class)->queueCancellationIfAuto($event);

                return;
            }

            if ($event->wasChanged('starts_at') && $event->isVisible() && ! $event->isCancelled()) {
                $original = $event->getOriginal('starts_at');
                $previous = $original instanceof DateTimeInterface
                    ? CarbonImmutable::instance($original)->utc()
                    : (is_string($original) && $original !== '' ? CarbonImmutable::parse($original, 'UTC') : null);

                app(EventEmailDispatcher::class)->queueScheduleChangeIfAuto($event, $previous);
            }
        });
    }

    /**
     * Kısa adres başlık + İstanbul tarihi: aynı adlı haftalık etkinlikler ayırt edilir ("irfan-sohbetleri-2026-11-25").
     */
    public function slugSource(): string
    {
        return 'slug_seed';
    }

    public function slugFallback(): string
    {
        return 'etkinlik';
    }

    public function searchableText(): string
    {
        return implode("\n", [$this->title, (string) $this->summary, BlockText::plain($this->description), (string) $this->location]);
    }

    /**
     * Etkinlik adresi: açık etkinlik /etkinlik/{slug}, Tevhidhâne /etkinlikler/tevhidhane/{slug} (#65).
     */
    public function path(): string
    {
        return $this->registration_required
            ? '/etkinlikler/tevhidhane/'.$this->slug
            : '/etkinlik/'.$this->slug;
    }

    public function eventSchedule(): EventSchedule
    {
        return new EventSchedule($this->starts_at, $this->ends_at, $this->registration_opens_at, $this->registration_closes_at);
    }

    /**
     * Verilen andaki durum ve başvuru penceresi (#65; kontenjan kontrolü kaldırılmıştır).
     */
    public function availability(?DateTimeInterface $now = null): EventAvailability
    {
        return new EventAvailability(
            $this->medium,
            $this->registration_required,
            $this->isCancelled(),
            $this->eventSchedule(),
            $now ?? Carbon::now(),
        );
    }

    public function eventStatus(?DateTimeInterface $now = null): EventStatus
    {
        return $this->availability($now)->status();
    }

    public function approvedCount(): int
    {
        $loaded = $this->getAttribute('approved_registrations_count');

        if (is_numeric($loaded)) {
            return (int) $loaded;
        }

        return $this->exists ? $this->registrations()->where('status', RegistrationStatus::Approved->value)->count() : 0;
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function isApiEmbeddedZoom(): bool
    {
        return $this->medium === EventMedium::Zoom && $this->zoom_mode === ZoomMode::ApiEmbedded;
    }

    public function timeLabel(?string $timezone = null): EventTimeLabel
    {
        $timezone ??= config('app.display_timezone', 'Europe/Istanbul');

        return new EventTimeLabel($this->starts_at, $this->ends_at, is_string($timezone) ? $timezone : 'Europe/Istanbul');
    }

    /**
     * Ziyaretçiye gösterilen yer/mecra adı ("YouTube", "Yüz Yüze · Konya …", "Instagram Canlı").
     */
    public function placeName(): string
    {
        $location = trim((string) $this->location);

        return match ($this->medium) {
            EventMedium::InPerson => $location === '' ? $this->medium->getLabel() : $location,
            default => $this->medium->displayName($location),
        };
    }

    /**
     * Zoom katılım bilgileri (çözülmüş). YALNIZCA panel ve yetkili gönderim kullanır; ziyaretçi kodu kullanmaz
     * (mimari test: tests/Arch/EventPrivacyTest.php).
     */
    public function zoomAccess(): ?ZoomAccess
    {
        $url = trim((string) $this->zoom_url);

        if (! $this->medium->hasPrivateJoinDetails() || $url === '') {
            return null;
        }

        $meetingId = trim((string) $this->zoom_meeting_id);
        $passcode = trim((string) $this->zoom_passcode);

        return new ZoomAccess($url, $meetingId === '' ? null : $meetingId, $passcode === '' ? null : $passcode);
    }

    /**
     * @return BelongsTo<TalkSeries, $this>
     */
    public function talkSeries(): BelongsTo
    {
        return $this->belongsTo(TalkSeries::class);
    }

    /**
     * Kopyalandığı etkinlik (haftalık tekrar; önceki haftadan katılımcı aktarma).
     *
     * @return BelongsTo<self, $this>
     */
    public function copiedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'copied_from_id');
    }

    /**
     * @return HasMany<EventRegistration, $this>
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class);
    }

    /**
     * @return HasMany<EmailDelivery, $this>
     */
    public function emailDeliveries(): HasMany
    {
        return $this->hasMany(EmailDelivery::class);
    }

    /**
     * @return HasMany<EventJoinPass, $this>
     */
    public function joinPasses(): HasMany
    {
        return $this->hasMany(EventJoinPass::class);
    }

    /**
     * Açık etkinlikler (kayıt gerektirmez; /etkinlikler sekmesi ve sitemap).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->where($this->qualifyColumn('registration_required'), false);
    }

    /**
     * Tevhidhâne etkinlikleri (kayıt gerektirir; /etkinlikler/tevhidhane sekmesi).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function tevhidhane(Builder $query): void
    {
        $query->where($this->qualifyColumn('registration_required'), true);
    }

    /**
     * Henüz bitmemiş etkinlikler (bitişsiz etkinlik EventSchedule::OPEN_ENDED_MINUTES sürer). Bitenler listeden
     * kendiliğinden düşer; cron gerekmez.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function upcoming(Builder $query, ?DateTimeInterface $now = null): void
    {
        $now = CarbonImmutable::instance($now ?? Carbon::now())->utc();
        $endsAt = $this->qualifyColumn('ends_at');
        $startsAt = $this->qualifyColumn('starts_at');

        $query->where(static fn (Builder $outer): Builder => $outer
            ->where(static fn (Builder $inner): Builder => $inner->whereNotNull($endsAt)->where($endsAt, '>', $now))
            ->orWhere(static fn (Builder $inner): Builder => $inner->whereNull($endsAt)
                ->where($startsAt, '>', $now->subMinutes(EventSchedule::OPEN_ENDED_MINUTES))));
    }

    /**
     * Bitmiş etkinlikler (panelde geçmiş etkinlik arşivi).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function past(Builder $query, ?DateTimeInterface $now = null): void
    {
        $now = CarbonImmutable::instance($now ?? Carbon::now())->utc();
        $endsAt = $this->qualifyColumn('ends_at');
        $startsAt = $this->qualifyColumn('starts_at');

        $query->where(static fn (Builder $outer): Builder => $outer
            ->where(static fn (Builder $inner): Builder => $inner->whereNotNull($endsAt)->where($endsAt, '<=', $now))
            ->orWhere(static fn (Builder $inner): Builder => $inner->whereNull($endsAt)
                ->where($startsAt, '<=', $now->subMinutes(EventSchedule::OPEN_ENDED_MINUTES))));
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy($this->qualifyColumn('starts_at'))->orderBy($this->qualifyColumn('id'));
    }

    /**
     * Onaylı başvuru sayısını approved_registrations_count olarak yükler (listelerde N+1 olmadan kontenjan).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withApprovedCount(Builder $query): void
    {
        $query->withCount(['registrations as approved_registrations_count' => static function (Builder $registrations): void {
            $registrations->where('status', RegistrationStatus::Approved->value);
        }]);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withSlug(Builder $query, string $slug): void
    {
        $query->where($this->qualifyColumn('slug'), $slug);
    }

    /**
     * Önizleme: durumundan bağımsız (taslak, zamanlanmış) tek kayıt.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function forPreview(Builder $query, int $id): void
    {
        $query->whereKey($id);
    }

    /**
     * @return Attribute<string, never>
     */
    protected function slugSeed(): Attribute
    {
        return Attribute::get(function (): string {
            $timezone = config('app.display_timezone', 'Europe/Istanbul');
            $date = $this->starts_at instanceof CarbonImmutable
                ? $this->starts_at->setTimezone(is_string($timezone) ? $timezone : 'Europe/Istanbul')->format('Y-m-d')
                : '';

            return trim($this->title.' '.$date);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'description' => 'array',
            'medium' => EventMedium::class,
            'approval_mode' => ApprovalMode::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'registration_opens_at' => 'immutable_datetime',
            'registration_closes_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'registration_required' => 'boolean',
            'note_required' => 'boolean',
            'offers_continuation' => 'boolean',
            'sort_order' => 'integer',
            'zoom_url' => 'encrypted',
            'zoom_meeting_id' => 'encrypted',
            'zoom_passcode' => 'encrypted',
            'zoom_mode' => ZoomMode::class,
            'zoom_settings_synced_at' => 'immutable_datetime',
        ];
    }

    /**
     * Mecra kuralları ve boş değerlerin temizlenmesi (İG §4.7.1).
     */
    private function applyMediumRules(): void
    {
        foreach (['summary', 'location', 'public_url', 'zoom_url', 'zoom_meeting_id', 'zoom_passcode', 'zoom_external_id', 'joining_note', 'cancellation_note'] as $field) {
            $value = $this->getAttribute($field);
            $value = is_string($value) ? trim($value) : $value;
            $this->setAttribute($field, $value === '' ? null : $value);
        }

        $this->registration_required = $this->medium->registrationRule()->resolve((bool) $this->registration_required);

        if (! $this->medium->hasPrivateJoinDetails()) {
            foreach (['zoom_url', 'zoom_meeting_id', 'zoom_passcode', 'zoom_external_id', 'zoom_settings_synced_at'] as $field) {
                if ($this->getAttribute($field) !== null) {
                    $this->setAttribute($field, null);
                }
            }

            $this->zoom_mode = ZoomMode::ManualShared;
        } elseif ($this->zoom_mode === ZoomMode::ManualShared) {
            foreach (['zoom_external_id', 'zoom_settings_synced_at'] as $field) {
                if ($this->getAttribute($field) !== null) {
                    $this->setAttribute($field, null);
                }
            }
        }

        if (! $this->medium->allowsPublicUrl()) {
            $this->public_url = null;
        }

        if ($this->cancelled_at === null) {
            $this->cancellation_note = null;
        }
    }

    private function ensureValid(): void
    {
        $errors = [];

        if (trim((string) $this->title) === '') {
            $errors['title'] = 'Etkinlik adı zorunludur.';
        }

        if (! $this->starts_at instanceof CarbonImmutable) {
            throw ValidationException::withMessages([...$errors, 'starts_at' => 'Başlangıç tarihi ve saati zorunludur.']);
        }

        if ($this->public_url !== null && ! $this->medium->acceptsPublicUrl($this->public_url)) {
            $errors['public_url'] = $this->medium === EventMedium::YouTube
                ? 'İzleme bağlantısı https ile başlayan bir YouTube adresi olmalıdır.'
                : 'İzleme bağlantısı https ile başlamalıdır.';
        }

        if ($this->zoom_url !== null && ! EventMedium::isValidZoomUrl($this->zoom_url)) {
            $errors['zoom_url'] = 'Zoom bağlantısı https ile başlayan bir zoom.us adresi olmalıdır.';
        }

        if ($this->medium->requiresLocation() && $this->location === null) {
            $errors['location'] = 'Yüz yüze etkinlikte yer (salon / adres) zorunludur.';
        }

        $errors = [...$errors, ...$this->eventSchedule()->errors()];

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    // Ana sayfa vitrini kartı (K-C1-06, K-CE-03).
    public function showcaseTitle(): string
    {
        return $this->title;
    }

    public function showcaseExcerpt(int $length): string
    {
        $text = trim((string) $this->summary);

        if ($text === '') {
            $text = BlockText::plain($this->description);
        }

        if (trim($text) === '') {
            $text = $this->timeLabel()->longDate().' · '.$this->placeName();
        }

        return ExcerptGenerator::generate($text, $length);
    }

    public function showcaseUrl(): string
    {
        return $this->path();
    }
}
