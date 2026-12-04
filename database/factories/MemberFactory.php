<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Members\RecoveryCodes;
use App\Domain\Members\Totp;
use App\Models\Member;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @extends Factory<Member>
 */
class MemberFactory extends Factory
{
    #[\Override]
    protected $model = Member::class;

    public const string DEFAULT_PASSWORD = 'UyeParola-2026!#Guvenli';

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'full_name' => fake()->name(),
            'email' => mb_strtolower(fake()->unique()->safeEmail()),
            'email_verified_at' => Carbon::now(),
            'password' => self::DEFAULT_PASSWORD,
            'remember_token' => Str::random(10),
            'city' => 'İstanbul',
            'phone_e164' => null,
            'is_active' => true,
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (): array => [
            'email_verified_at' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }

    public function blocked(?string $reason = 'Kurallara aykırı davranış.'): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
            'blocked_at' => Carbon::now(),
            'block_reason' => $reason,
        ]);
    }

    /**
     * @param  list<string>|null  $recoveryCodes
     */
    public function withMfa(?string $secret = null, ?array $recoveryCodes = null): static
    {
        return $this->state(fn (): array => [
            'mfa_secret' => $secret ?? Totp::generateSecret(),
            'mfa_recovery_codes' => $recoveryCodes ?? RecoveryCodes::generate(),
            'mfa_confirmed_at' => Carbon::now(),
        ]);
    }

    public function anonymized(): static
    {
        return $this->state(fn (): array => [
            'full_name' => null,
            'email' => null,
            'city' => null,
            'phone_e164' => null,
            'mfa_secret' => null,
            'mfa_recovery_codes' => null,
            'mfa_confirmed_at' => null,
            'is_active' => false,
            'anonymized_at' => Carbon::now(),
        ]);
    }
}
