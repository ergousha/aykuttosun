<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Events\EmailDeliveryStatus;
use App\Domain\Events\EmailDeliveryType;
use App\Models\EmailDelivery;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailDelivery>
 */
class EmailDeliveryFactory extends Factory
{
    #[\Override]
    protected $model = EmailDelivery::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory()->published(),
            'event_registration_id' => null,
            'member_id' => null,
            'type' => EmailDeliveryType::Approval,
            'status' => EmailDeliveryStatus::Queued,
            'subject' => null,
            'body' => null,
            'error_summary' => null,
            'sent_at' => null,
        ];
    }

    public function sent(): static
    {
        return $this->state(fn (): array => [
            'status' => EmailDeliveryStatus::Sent,
            'sent_at' => CarbonImmutable::now(),
            'error_summary' => null,
        ]);
    }

    public function failed(string $summary = 'SMTP bağlantı hatası.'): static
    {
        return $this->state(fn (): array => [
            'status' => EmailDeliveryStatus::Failed,
            'sent_at' => null,
            'error_summary' => $summary,
        ]);
    }
}
