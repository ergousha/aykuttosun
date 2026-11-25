<?php

declare(strict_types=1);

namespace App\Filament\Resources\ConsentTexts\Pages;

use App\Filament\Resources\ConsentTexts\ConsentTextResource;
use App\Models\Page;
use App\Support\Events\ConsentRecorder;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * Yeni onay metni sürümü: ConsentRecorder::publishText (sürüm numarası ve aydınlatma sayfasının sürümü otomatik).
 */
class CreateConsentText extends CreateRecord
{
    #[\Override]
    protected static string $resource = ConsentTextResource::class;

    #[\Override]
    protected static bool $canCreateAnother = false;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $page = Page::query()->find($data['privacy_page_id'] ?? null);

        return app(ConsentRecorder::class)->publishText(is_string($data['checkbox_text'] ?? null) ? $data['checkbox_text'] : '', $page instanceof Page ? $page : null);
    }
}
