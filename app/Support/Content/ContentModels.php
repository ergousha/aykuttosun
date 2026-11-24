<?php

declare(strict_types=1);

namespace App\Support\Content;

use App\Domain\Content\ContentType;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Model;

/**
 * ContentType → model sınıfı çözümleyicisi (K-C0-01). Varsayılan ContentType::modelClass()'tır; sınıf henüz
 * yoksa (modül yazılmadıysa) null döner. Testler gerçek modeller olmadan bir türü test modeline bağlayabilir:
 *
 *     app(ContentModels::class)->use(ContentType::Makale, TestArticle::class);
 */
#[Singleton]
final class ContentModels
{
    /** @var array<string, class-string<Model>> */
    private array $overrides = [];

    /**
     * @param  class-string<Model>  $class
     */
    public function use(ContentType $type, string $class): void
    {
        $this->overrides[$type->value] = $class;
    }

    /**
     * @return class-string<Model>|null
     */
    public function classFor(ContentType $type): ?string
    {
        $class = $this->overrides[$type->value] ?? $type->modelClass();

        return class_exists($class) && is_subclass_of($class, Model::class) ? $class : null;
    }

    public function typeFor(Model $model): ?ContentType
    {
        foreach ($this->overrides as $type => $class) {
            if ($model instanceof $class) {
                return ContentType::from($type);
            }
        }

        return ContentType::tryFromModel($model);
    }

    /**
     * Türün kaydı (çöp kutusundakiler hariç); ziyaretçiye görünmeyenler $visibleOnly ile elenir.
     */
    public function find(ContentType $type, int $id, bool $visibleOnly = true): ?Model
    {
        $class = $this->classFor($type);

        if ($class === null || $id < 1) {
            return null;
        }

        $query = $class::query()->whereKey($id);

        if ($visibleOnly && method_exists($class, 'scopeVisible')) {
            $query->scopes(['visible']);
        }

        return $query->first();
    }
}
