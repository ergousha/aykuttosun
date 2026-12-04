<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\BlockedEmail;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BlockedEmail>
 */
class BlockedEmailFactory extends Factory
{
    #[\Override]
    protected $model = BlockedEmail::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'email' => mb_strtolower(fake()->unique()->safeEmail()),
            'reason' => 'Örnek engelleme nedeni.',
        ];
    }
}
