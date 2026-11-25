<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\BlockedNumber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Engellenen numara fabrikası; yalnızca test numaraları (+90 555 000 00 0X, TG-TST-06).
 *
 * @extends Factory<BlockedNumber>
 */
class BlockedNumberFactory extends Factory
{
    #[\Override]
    protected $model = BlockedNumber::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'phone_e164' => EventRegistrationFactory::testPhone(9),
            'reason' => 'Kurallara uymayan mesajlar.',
        ];
    }
}
