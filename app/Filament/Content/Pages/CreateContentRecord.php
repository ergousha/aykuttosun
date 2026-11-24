<?php

declare(strict_types=1);

namespace App\Filament\Content\Pages;

use App\Filament\Content\Concerns\MapsPublicationErrors;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * İçerik kaynaklarının oluşturma sayfası tabanı (K-C0-04): yayın kuralı ihlali alanın altında görünür.
 */
abstract class CreateContentRecord extends CreateRecord
{
    use MapsPublicationErrors;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return $this->mapPublicationErrors(fn (): Model => parent::handleRecordCreation($data));
    }
}
