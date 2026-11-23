<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Domain\Publishing\ContentStatus;
use App\Domain\Publishing\InvalidPublicationException;
use App\Domain\Publishing\PublicationStateMachine;
use App\Support\PageCache\PageCache;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Yayın durumu ve tarihi (TG-DB-04, TG-APP-02). Tablo: status (string), published_at (datetime, UTC).
 *
 * - Görünürlük sorgu anında belirlenir: status IN (published, scheduled) AND published_at <= şimdi.
 *   Zamanlanmış içerik, tarihi geldiğinde cron'a gerek kalmadan görünür.
 * - Her kayıtta status/published_at değiştiyse PublicationStateMachine kuralları uygulanır; kural ihlali
 *   ValidationException (status veya published_at alanında, Türkçe mesaj) fırlatır.
 * - Kaydetme, silme ve geri yükleme tam sayfa önbelleğini geçersiz kılar. İleri tarihli yayında önbellek
 *   ayrıca o an için işaretlenir (PageCache::bumpAt); sayfa saati gelince önbellekten de güncel sunulur.
 *
 * @property ContentStatus $status
 * @property CarbonImmutable|null $published_at
 */
trait HasPublication
{
    use BumpsPageCache;

    public static function bootHasPublication(): void
    {
        static::saving(static function (self $model): void {
            $model->applyPublicationRules();
        });

        static::saved(static function (self $model): void {
            if (in_array($model->status, ContentStatus::visibleCases(), true)
                && $model->published_at instanceof DateTimeInterface
                && $model->published_at->isFuture()) {
                PageCache::bumpAt($model->published_at);
            }
        });
    }

    public function initializeHasPublication(): void
    {
        $this->mergeCasts([
            'status' => ContentStatus::class,
            'published_at' => 'immutable_datetime',
        ]);

        if (! array_key_exists('status', $this->attributes)) {
            $this->attributes['status'] = ContentStatus::Draft->value;
        }
    }

    /**
     * Ziyaretçiye görünen kayıtlar.
     *
     * @param  Builder<static>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->whereIn($this->qualifyColumn('status'), ContentStatus::visibleValues())
            ->whereNotNull($this->qualifyColumn('published_at'))
            ->where($this->qualifyColumn('published_at'), '<=', Carbon::now());
    }

    public function isVisible(): bool
    {
        return app(PublicationStateMachine::class)->isVisible($this->status, $this->published_at, Carbon::now());
    }

    /**
     * Panelde gösterilecek durum (tarihi gelmiş Zamanlanmış → Yayında).
     */
    public function effectiveStatus(): ContentStatus
    {
        return app(PublicationStateMachine::class)->effectiveStatus($this->status, $this->published_at, Carbon::now());
    }

    /**
     * Durumu ve tarihi ayarlar (kaydetmez). Kurallar kayıt anında uygulanır.
     */
    public function transitionTo(ContentStatus $status, ?DateTimeInterface $publishedAt = null): static
    {
        $this->status = $status;

        if ($publishedAt instanceof DateTimeInterface) {
            $this->published_at = Carbon::instance($publishedAt)->toImmutable();
        }

        return $this;
    }

    /**
     * Hemen (tarih boşsa) veya verilen tarihte yayınlar; ileri tarih Zamanlanmış olur.
     */
    public function publish(?DateTimeInterface $at = null): static
    {
        if (! $at instanceof DateTimeInterface && $this->status !== ContentStatus::Published) {
            $this->published_at = null;
        }

        $this->transitionTo(ContentStatus::Published, $at)->save();

        return $this;
    }

    public function schedule(DateTimeInterface $at): static
    {
        $this->transitionTo(ContentStatus::Scheduled, $at)->save();

        return $this;
    }

    public function unpublish(): static
    {
        $this->transitionTo(ContentStatus::Draft)->save();

        return $this;
    }

    public function archive(): static
    {
        $this->transitionTo(ContentStatus::Archived)->save();

        return $this;
    }

    protected function applyPublicationRules(): void
    {
        if ($this->exists && ! $this->isDirty(['status', 'published_at'])) {
            return;
        }

        $original = $this->exists ? $this->getOriginal('status') : null;
        $from = $original instanceof ContentStatus ? $original : ContentStatus::Draft;

        try {
            $state = app(PublicationStateMachine::class)->transition(
                $from,
                $this->status,
                $this->published_at,
                Carbon::now(),
                dateChanged: ! $this->exists || $this->isDirty('published_at'),
            );
        } catch (InvalidPublicationException $exception) {
            throw ValidationException::withMessages([$exception->field() => $exception->getMessage()]);
        }

        $this->status = $state->status;
        $this->published_at = $state->publishedAt === null ? null : Carbon::instance($state->publishedAt)->toImmutable();
    }
}
