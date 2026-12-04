<?php

declare(strict_types=1);

namespace App\Filament\Resources\BlockedEmails\Pages;

use App\Filament\Resources\BlockedEmails\BlockedEmailResource;
use Filament\Resources\Pages\CreateRecord;

class CreateBlockedEmail extends CreateRecord
{
    #[\Override]
    protected static string $resource = BlockedEmailResource::class;
}
