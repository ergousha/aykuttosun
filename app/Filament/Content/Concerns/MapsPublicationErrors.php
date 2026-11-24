<?php

declare(strict_types=1);

namespace App\Filament\Content\Concerns;

use Closure;
use Illuminate\Validation\ValidationException;

/**
 * HasPublication kural ihlallerini (ValidationException, anahtar "status" / "published_at") formun durum
 * yoluna ("data.status") taşır; Türkçe ileti kaybolmaz, ilgili alanın altında görünür (TG-APP-02, K-C0-04).
 * Pages\CreateContentRecord ve Pages\EditContentRecord bunu kullanır; başka bir sayfa:
 *
 *     protected function handleRecordUpdate(Model $record, array $data): Model
 *     {
 *         return $this->mapPublicationErrors(fn (): Model => parent::handleRecordUpdate($record, $data));
 *     }
 */
trait MapsPublicationErrors
{
    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    protected function mapPublicationErrors(Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (ValidationException $exception) {
            $messages = [];

            foreach ($exception->errors() as $key => $errors) {
                $messages[in_array($key, ['status', 'published_at'], true) ? $this->publicationStatePath().'.'.$key : $key] = $errors;
            }

            throw ValidationException::withMessages($messages);
        }
    }

    protected function publicationStatePath(): string
    {
        return 'data';
    }
}
