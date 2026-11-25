<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events\Pages;

use Closure;
use Illuminate\Validation\ValidationException;

/**
 * Event modelinin kural ihlalleri (mecra, Zoom adresi, yer, tarih sırası; ValidationException, anahtar alan adı)
 * formun durum yoluna ("data.location") taşınır: Türkçe ileti ilgili alanın altında görünür.
 */
trait MapsEventErrors
{
    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    protected function mapEventErrors(Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (ValidationException $exception) {
            $messages = [];

            foreach ($exception->errors() as $key => $errors) {
                $messages[str_starts_with($key, 'data.') ? $key : 'data.'.$key] = $errors;
            }

            throw ValidationException::withMessages($messages);
        }
    }
}
