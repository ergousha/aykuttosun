<?php

declare(strict_types=1);

namespace App\Filament\Resources\PressPublications\Pages;

use App\Domain\Press\PressMedium;
use App\Filament\Content\Pages\CreateContentRecord;
use App\Filament\Resources\PressPublications\PressPublicationResource;
use Filament\Actions\Action;

class CreatePressPublication extends CreateContentRecord
{
    #[\Override]
    protected static string $resource = PressPublicationResource::class;

    #[\Override]
    public function getTitle(): string
    {
        return 'Yeni Yayın Kaydı';
    }

    #[\Override]
    protected function fillForm(): void
    {
        parent::fillForm();

        $medium = PressMedium::tryFrom((string) request()->query('medium', ''));

        if ($medium instanceof PressMedium) {
            $state = $this->form->getRawState();
            $this->form->fill([
                ...(is_array($state) ? $state : []),
                'medium' => $medium->value,
            ]);
        }
    }

    #[\Override]
    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->extraAttributes(['data-test' => 'basinda-kaydet']);
    }
}
