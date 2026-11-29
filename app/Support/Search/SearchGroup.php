<?php

declare(strict_types=1);

namespace App\Support\Search;

use App\Domain\Content\ContentType;

/**
 * Bir içerik türünün arama sonuçları (en çok SiteSearch::PER_TYPE); $more daha fazla eşleşme olduğunu söyler.
 */
final readonly class SearchGroup
{
    /**
     * @param  list<SearchHit>  $hits
     */
    public function __construct(
        public ContentType $type,
        public array $hits,
        public bool $more,
    ) {}
}
