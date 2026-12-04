<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Events\ConsentMethod;
use App\Domain\Events\RegistrationSource;
use App\Domain\Events\RegistrationStatus;
use App\Models\ConsentText;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Member;
use App\Support\Events\ConsentRecorder;
use App\Support\Events\EventEmailDispatcher;
use App\Support\Events\RegistrationApprover;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Başvuru fabrikası (#65). E-posta zorunludur, telefon isteğe bağlıdır. Telefonlar YALNIZCA +90 555 000 00 0X
 * aralığından gelir (TG-TST-06).
 *
 *     EventRegistration::factory()->for($event)->forMember($member)->create()
 *     EventRegistration::factory()->for($event)->consented()->approved()->create()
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

    public static function testEmail(int $index): string
    {
        return 'katilimci'.(abs($index) + 1).'@ornek.test';
    }

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $seq = self::$sequence++;
        $index = $seq % 10;

        return [
            'event_id' => Event::factory()->published(),
            'member_id' => null,
            'full_name' => self::NAMES[$index],
            'email' => self::testEmail($seq),
            'phone_e164' => self::testPhone($index),
            'status' => RegistrationStatus::Pending,
            'source' => RegistrationSource::Form,
        ];
    }

    public function phone(int $index): static
    {
        return $this->state(fn (): array => [
            'phone_e164' => self::testPhone($index),
            'full_name' => self::NAMES[abs($index) % 10],
            'email' => self::testEmail($index),
        ]);
    }

    public function withoutPhone(): static
    {
        return $this->state(fn (): array => ['phone_e164' => null]);
    }

    public function forMember(Member $member): static
    {
        return $this->state(fn (): array => [
            'member_id' => $member->id,
            'full_name' => $member->full_name,
            'email' => $member->email,
            'phone_e164' => $member->phone_e164,
            'city' => $member->city,
        ]);
    }

    public function status(RegistrationStatus $status): static
    {
        if ($status === RegistrationStatus::Approved) {
            return $this->approved();
        }

        return $this->state(fn (): array => ['status' => $status]);
    }

    /**
     * Onay RegistrationApprover ile verilir. Varsayılan olarak test tohumlarında otomatik onay e-postası
     * gönderilmez (withEmail: true ile gönderim tetiklenebilir).
     */
    public function approved(bool $withEmail = false): static
    {
        return $this->afterCreating(static function (EventRegistration $registration) use ($withEmail): void {
            if ($withEmail) {
                app(RegistrationApprover::class)->approve($registration);

                return;
            }

            EventEmailDispatcher::withoutAutoDispatch(static function () use ($registration): void {
                app(RegistrationApprover::class)->approve($registration);
            });
        });
    }

    /**
     * Geçerli onay metnine form onayı (TG-SEC-14). Onay metni yoksa ilk sürüm açılır.
     */
    public function consented(ConsentMethod $method = ConsentMethod::Form): static
    {
        return $this->afterMaking(static function (EventRegistration $registration) use ($method): void {
            $recorder = app(ConsentRecorder::class);
            $text = ConsentText::current() ?? $recorder->publishText('Etkinlik katılım bilgilendirmelerinin tarafıma iletilmesini kabul ediyorum.');
            $recorder->record($registration, $text, $method);
        });
    }
}
