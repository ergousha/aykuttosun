<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Events\ConsentMethod;
use App\Domain\Events\RegistrationSource;
use App\Domain\Events\RegistrationStatus;
use App\Models\ConsentText;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Support\Events\CapacityGuard;
use App\Support\Events\ConsentRecorder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Başvuru fabrikası. Telefonlar YALNIZCA +90 555 000 00 0X aralığından gelir (TG-TST-06): sıra numarası 0–9'u
 * dolaşır; aynı etkinliğe en çok 10 farklı numara (TG-DB-07). Onay CapacityGuard ile verilir (approved()).
 *
 *     EventRegistration::factory()->for($event)->consented()->create()
 *     EventRegistration::factory()->for($event)->phone(3)->approved()->create()
 *
 * @extends Factory<EventRegistration>
 */
class EventRegistrationFactory extends Factory
{
    public const array NAMES = [
        'Ayşe Yılmaz', 'Mehmet Demir', 'Fatma Kaya', 'Ahmet Çelik', 'Zeynep Şahin',
        'Mustafa Öztürk', 'Elif Aydın', 'Hüseyin Arslan', 'Meryem Doğan', 'Yusuf Kılıç',
    ];

    private static int $sequence = 0;

    #[\Override]
    protected $model = EventRegistration::class;

    /**
     * Test numarası: +90 555 000 00 0X (X = 0–9).
     */
    public static function testPhone(int $index): string
    {
        return '+90555000000'.(abs($index) % 10);
    }

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $index = self::$sequence++ % 10;

        return [
            'event_id' => Event::factory()->published(),
            'full_name' => self::NAMES[$index],
            'phone_e164' => self::testPhone($index),
            'status' => RegistrationStatus::Pending,
            'source' => RegistrationSource::Form,
        ];
    }

    public function phone(int $index): static
    {
        return $this->state(fn (): array => ['phone_e164' => self::testPhone($index), 'full_name' => self::NAMES[abs($index) % 10]]);
    }

    public function status(RegistrationStatus $status): static
    {
        if ($status === RegistrationStatus::Approved) {
            return $this->approved();
        }

        return $this->state(fn (): array => ['status' => $status]);
    }

    /**
     * Onay CapacityGuard ile (kontenjan doluysa Yedek Liste olur).
     */
    public function approved(): static
    {
        return $this->afterCreating(static function (EventRegistration $registration): void {
            app(CapacityGuard::class)->approve($registration);
        });
    }

    /**
     * Geçerli onay metnine form onayı (TG-SEC-14). Onay metni yoksa ilk sürüm açılır.
     */
    public function consented(ConsentMethod $method = ConsentMethod::Form): static
    {
        return $this->afterMaking(static function (EventRegistration $registration) use ($method): void {
            $recorder = app(ConsentRecorder::class);
            $text = ConsentText::current() ?? $recorder->publishText('Zoom bağlantısının ve etkinlik bilgilendirmelerinin WhatsApp üzerinden gönderilmesini kabul ediyorum.');
            $recorder->record($registration, $text, $method);
        });
    }
}
