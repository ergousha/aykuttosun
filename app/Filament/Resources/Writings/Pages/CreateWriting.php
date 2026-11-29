<?php

declare(strict_types=1);

namespace App\Filament\Resources\Writings\Pages;

use App\Filament\Content\Pages\CreateContentRecord;
use Filament\Actions\Action;

/**
 * Makale/deneme oluşturma: yayın kuralı ihlali alanın altında (K-C0-04).
 */
abstract class CreateWriting extends CreateContentRecord
{
    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->extraAttributes(['data-test' => 'yazi-kaydet']);
    }
}
