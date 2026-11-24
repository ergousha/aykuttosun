<?php

declare(strict_types=1);

namespace App\Support\Content;

use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Önizleme rotalarının kayıt bulucusu (TG-APP-03): yayın durumundan bağımsız (taslak, zamanlanmış, arşiv)
 * kaydı döndürür; çöp kutusundaki veya olmayan kayıt 404. Denetleyiciler sorgu yazmadığı için buradadır.
 */
final class PreviewRecords
{
    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $class
     * @param  list<string>  $with
     * @return TModel
     */
    public function record(string $class, string $id, array $with = []): Model
    {
        $record = ctype_digit($id) ? $class::query()->with($with)->whereKey((int) $id)->first() : null;

        if (! $record instanceof $class) {
            throw new NotFoundHttpException;
        }

        return $record;
    }
}
