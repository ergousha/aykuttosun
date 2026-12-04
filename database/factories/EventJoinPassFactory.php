<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Zoom\SyntheticEmail;
use App\Models\Event;
use App\Models\EventJoinPass;
use App\Models\EventRegistration;
use App\Models\Member;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<EventJoinPass>
 */
class EventJoinPassFactory extends Factory
{
    #[\Override]
    protected $model = EventJoinPass::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $member = Member::factory()->create();
        $event = Event::factory()->published()->create();
        $registration = EventRegistration::factory()->for($event)->forMember($member)->approved()->create();

        return [
            'event_id' => $event->id,
            'event_registration_id' => $registration->id,
            'member_id' => $member->id,
            'synthetic_email' => SyntheticEmail::generate($event->id, $member->id, 'test-secret-key'),
            'zoom_registrant_id' => null,
            'zoom_join_url' => null,
            'claimed_at' => null,
            'joined_at' => null,
            'left_at' => null,
            'is_in_meeting' => false,
            'reset_count' => 0,
            'revoked_at' => null,
        ];
    }

    public function forRegistration(EventRegistration $registration): static
    {
        return $this->state(function () use ($registration): array {
            $memberId = $registration->member_id;

            if ($memberId === null) {
                $member = Member::factory()->create();
                $memberId = $member->id;
            }

            return [
                'event_id' => $registration->event_id,
                'event_registration_id' => $registration->id,
                'member_id' => $memberId,
                'synthetic_email' => SyntheticEmail::generate($registration->event_id, $memberId, (string) config('app.key', 'test-secret-key')),
            ];
        });
    }

    public function claimed(?Carbon $at = null): static
    {
        return $this->state(fn (): array => [
            'claimed_at' => ($at ?? Carbon::now())->toImmutable(),
        ]);
    }

    public function revoked(?Carbon $at = null): static
    {
        return $this->state(fn (): array => [
            'revoked_at' => ($at ?? Carbon::now())->toImmutable(),
        ]);
    }
}
