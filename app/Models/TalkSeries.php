<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Site\ContactChannelType;
use App\Domain\Site\ContactGroup;
use App\Domain\Talks\Paragraphs;
use App\Domain\Talks\PlatformLink;
use App\Domain\Talks\YouTubePlaylist;
use App\Domain\Text\ExcerptGenerator;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasPublication;
use App\Models\Concerns\HasRevisions;
use App\Models\Concerns\HasSearchText;
use App\Models\Concerns\HasTurkishSlug;
use App\Models\Concerns\TracksAuthors;
use App\Models\Contracts\ShowcaseContent;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Sohbet serisi (İG 4.6, ContentType::Sohbet → morph takma adı "sohbet"). Ziyaretçi sayfaları: /sohbetler,
 * /sohbet/{slug}, /podcastler (TG-APP-13: Spotify veya Apple bağlantısı olan görünür seriler, ayrı veri yok).
 *
 *   TalkSeries::visible()->ordered()->get()                 // kartlar (ana sayfa, /sohbetler, yan menü)
 *   TalkSeries::visible()->withPodcast()->ordered()->get()  // /podcastler
 *
 * Oynatma listesi adres olarak da girilebilir; kayıtta kimliğe çevrilir (YouTubePlaylist). Platform bağlantıları
 * yalnızca https ve platformun alan adında olabilir (PlatformLink); geçersiz değer kaydedilmez.
 *
 * @property int $id
 * @property string $title
 * @property string|null $summary
 * @property list<string> $description
 * @property string|null $youtube_playlist_id
 * @property string|null $youtube_channel_url
 * @property string|null $spotify_url
 * @property string|null $apple_podcasts_url
 * @property string $slug
 * @property int $sort_order
 * @property string|null $search_text
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Unguarded]
#[Table(name: 'talk_series')]
class TalkSeries extends Model implements ShowcaseContent
{
    use Auditable;
    use HasPublication;
    use HasRevisions;
    use HasSearchText;
    use HasTurkishSlug;
    use SoftDeletes;
    use TracksAuthors;

    /** Kart metni (eski excerpt(text, 220)). */
    public const int CARD_EXCERPT_LENGTH = 220;

    /** Sayfa açıklaması (eski build.js clip(text), 158). */
    public const int META_EXCERPT_LENGTH = 158;

    /** JSON-LD açıklaması (eski build.js clip(text, 300)). */
    public const int SCHEMA_EXCERPT_LENGTH = 300;

    protected static function booted(): void
    {
        static::creating(static function (self $series): void {
            if ((int) $series->sort_order === 0) {
                $max = self::query()->withTrashed()->max('sort_order');
                $series->sort_order = (is_numeric($max) ? (int) $max : 0) + 1;
            }
        });

        static::saving(static function (self $series): void {
            $series->description = Paragraphs::normalize($series->description);
            $summary = trim((string) $series->summary);
            $series->summary = $summary === '' ? null : $summary;
            $series->ensureValidLinks();
        });
    }

    public function searchableText(): string
    {
        return implode("\n", [$this->title, (string) $this->summary, ...$this->paragraphs()]);
    }

    /**
     * @return list<string>
     */
    public function paragraphs(): array
    {
        return Paragraphs::normalize($this->description);
    }

    public function path(): string
    {
        return '/sohbet/'.$this->slug;
    }

    public function hasPlaylist(): bool
    {
        return $this->playlistId() !== null;
    }

    public function playlistId(): ?string
    {
        $id = (string) $this->youtube_playlist_id;

        return YouTubePlaylist::isValidId($id) ? $id : null;
    }

    public function playlistUrl(): ?string
    {
        $id = $this->playlistId();

        return $id === null ? null : YouTubePlaylist::playlistUrl($id);
    }

    public function hasPodcast(): bool
    {
        return $this->spotify_url !== null || $this->apple_podcasts_url !== null;
    }

    /**
     * Listesi olmayan serinin "YouTube Kanalı" bağlantısı: serinin kanalı, yoksa sitenin etkin YouTube iletişim
     * kanalı (önce Aykut Tosun sütunu).
     */
    public function channelUrl(): ?string
    {
        if ($this->youtube_channel_url !== null) {
            return $this->youtube_channel_url;
        }

        $channels = ContactChannel::query()->active()->where('type', ContactChannelType::YouTube->value)->ordered()->get();
        $channel = $channels->firstWhere('group', ContactGroup::Author) ?? $channels->first();
        $url = $channel?->href();

        return $url !== null && PlatformLink::YouTubeChannel->isValid($url) ? $url : null;
    }

    /**
     * Kart metni: açıklamanın başı (eski sitedeki gibi), açıklama yoksa kısa tanıtım.
     */
    public function excerpt(int $length = self::CARD_EXCERPT_LENGTH): string
    {
        $text = implode(' ', $this->paragraphs());

        return ExcerptGenerator::generate($text !== '' ? $text : (string) $this->summary, $length);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy($this->qualifyColumn('sort_order'))->orderBy($this->qualifyColumn('id'));
    }

    /**
     * Podcastler sayfası (TG-APP-13): Spotify veya Apple Podcasts bağlantısı olan seriler.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withPodcast(Builder $query): void
    {
        $query->where(fn (Builder $inner): Builder => $inner->whereNotNull($this->qualifyColumn('spotify_url'))
            ->orWhereNotNull($this->qualifyColumn('apple_podcasts_url')));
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
     * Oynatma listesi adres olarak da girilebilir; kimliğe çevrilir. Ayrıştırılamayan değer olduğu gibi kalır ve
     * kayıtta reddedilir.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function youtubePlaylistId(): Attribute
    {
        return Attribute::make(set: static fn (?string $value): ?string => YouTubePlaylist::parse($value) ?? PlatformLink::clean($value));
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function youtubeChannelUrl(): Attribute
    {
        return Attribute::make(set: PlatformLink::clean(...));
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function spotifyUrl(): Attribute
    {
        return Attribute::make(set: PlatformLink::clean(...));
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function applePodcastsUrl(): Attribute
    {
        return Attribute::make(set: PlatformLink::clean(...));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'description' => 'array',
            'sort_order' => 'integer',
        ];
    }

    private function ensureValidLinks(): void
    {
        $errors = [];

        if ($this->youtube_playlist_id !== null && ! YouTubePlaylist::isValidId($this->youtube_playlist_id)) {
            $errors['youtube_playlist_id'] = 'YouTube oynatma listesi kimliği veya adresi geçersiz.';
        }

        foreach (PlatformLink::cases() as $link) {
            $value = $this->getAttribute($link->value);

            if (! $link->isValid(is_string($value) ? $value : null)) {
                $errors[$link->value] = $link->errorMessage();
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    // Ana sayfa vitrini kartı (C1 K-C1-06, entegrasyon K-CE-03).
    public function showcaseTitle(): string
    {
        return (string) $this->title;
    }

    /** Eski ana sayfa kartı serinin kısa tanıtımını (`kisa`) gösterir; yoksa açıklamanın başı. */
    public function showcaseExcerpt(int $length): string
    {
        $summary = trim((string) $this->summary);

        return $summary !== '' ? ExcerptGenerator::generate($summary, $length) : $this->excerpt($length);
    }

    public function showcaseUrl(): string
    {
        return $this->path();
    }
}
