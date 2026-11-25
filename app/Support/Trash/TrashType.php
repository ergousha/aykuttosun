<?php

declare(strict_types=1);

namespace App\Support\Trash;

use Illuminate\Database\Eloquent\Model;

/**
 * Çöp kutusuna atılabilen bir kayıt türü.
 */
final readonly class TrashType
{
    /**
     * @param  class-string<Model>  $modelClass
     * @param  list<string>  $columns  listede okunacak kolonlar (gövde kolonları okunmaz)
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $modelClass,
        public array $columns,
    ) {}
}
