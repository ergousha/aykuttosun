<?php

declare(strict_types=1);

namespace Tests\Senaryo\Seeders;

use App\Domain\Access\RoleName;
use App\Domain\Events\PhoneMasker;
use App\Domain\Settings\Settings;
use App\Domain\WhatsApp\DeliveryStatus;
use App\Domain\WhatsApp\TemplateType;
use App\Domain\WhatsApp\TemplateVariable;
use App\Domain\WhatsApp\WhatsAppSettings;
use App\Models\ConsentText;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\MessageDelivery;
use App\Models\MessageTemplate;
use App\Models\Role;
use App\Models\User;
use App\Support\Events\CapacityGuard;
use App\Support\Events\ConsentRecorder;
use Database\Factories\EventFactory;
use Database\Factories\EventRegistrationFactory;
use Database\Factories\MessageTemplateFactory;
use Illuminate\Support\Carbon;
use Tests\Senaryo\ScenarioSeeder;

/**
 * `whatsapp` (D2, tests/senaryolar/whatsapp): yayında bir Zoom etkinliği, onaylı "Zoom bağlantısı" şablonu, gönderim
 * açık ve bir editör. Meta bilgileri (telefon kimliği, erişim anahtarı, uygulama sırrı, taklidin adresi) bin/senaryo'nun
 * verdiği ortam değişkenlerinden gelir (config/services.php whatsapp); gerçek Meta'ya gidilmez.
 *
 * Parametre `katilimcilar`: [{ad, telefon (0–9), onayli (true), riza (true), gonderildi (false)}]. Telefon
 * +90 555 000 00 0X'tir (TG-TST-06); son rakamı 9 olan taklitte "WhatsApp kullanmıyor" hatası alır.
 * `gonderildi`: bu kişiye Zoom bağlantısı daha önce gönderilmiş ve okunmuş sayılır.
 *
 * Yanıt: email, password, etkinlik (başlık), adres (gönderim ekranı), kimlikler {ad: başvuru kimliği}.
 */
final class WhatsappSeeder extends ScenarioSeeder
{
    public function run(): void
    {
        app(Settings::class)->set(WhatsAppSettings::ENABLED, true);

        User::query()->updateOrCreate(['email' => 'editor@ornek.test'], [
            'name' => 'Senaryo Editörü',
            'password' => PanelUserSeeder::PASSWORD,
            'role_id' => Role::idFor(RoleName::Editor),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $start = Carbon::now()->addDays(3)->setTime(18, 0);
        $event = Event::factory()->published()->startingAt($start)->create(['title' => 'Kelâm-ı Kadîm Dersi']);
        $template = MessageTemplate::query()->create([
            'label' => 'Zoom bağlantısı',
            'name' => 'zoom_baglantisi',
            'type' => TemplateType::ZoomLink,
            'variables' => array_map(static fn (TemplateVariable $variable): string => $variable->value, TemplateType::ZoomLink->suggestedVariables()),
            'body' => MessageTemplateFactory::ZOOM_BODY,
        ]);

        $ids = [];
        $people = $this->parameters['katilimcilar'] ?? [];

        foreach (is_array($people) ? $people : [] as $person) {
            if (! is_array($person)) {
                continue;
            }

            $registration = $this->registration($event, $person);
            $ids[(string) $registration->full_name] = $registration->id;

            if (($person['gonderildi'] ?? false) === true) {
                $this->alreadySent($event, $template, $registration);
            }
        }

        $label = $event->timeLabel();

        $this->remember('email', 'editor@ornek.test');
        $this->remember('password', PanelUserSeeder::PASSWORD);
        $this->remember('etkinlik', $event->title);
        $this->remember('tarih', $label->longDate());
        $this->remember('saat', $label->timeRange());
        $this->remember('zoom', EventFactory::ZOOM_URL);
        $this->remember('adres', '/panel/whatsapp-gonderimi?etkinlik='.$event->id);
        $this->remember('kimlikler', $ids);
    }

    /**
     * @param  array<mixed>  $person
     */
    private function registration(Event $event, array $person): EventRegistration
    {
        $phone = is_int($person['telefon'] ?? null) ? $person['telefon'] : 0;
        $registration = new EventRegistration([
            'event_id' => $event->id,
            'full_name' => is_string($person['ad'] ?? null) ? $person['ad'] : 'Katılımcı',
            'phone_e164' => EventRegistrationFactory::testPhone($phone),
        ]);

        if (($person['riza'] ?? true) === true) {
            $recorder = app(ConsentRecorder::class);
            $recorder->record($registration, ConsentText::current() ?? $recorder->publishText('Zoom bağlantısının WhatsApp ile gönderilmesini kabul ediyorum.'));
        }

        $registration->save();

        if (($person['onayli'] ?? true) === true) {
            app(CapacityGuard::class)->approve($registration);
        }

        return $registration->refresh();
    }

    private function alreadySent(Event $event, MessageTemplate $template, EventRegistration $registration): void
    {
        $delivery = new MessageDelivery;
        $delivery->forceFill([
            'event_id' => $event->id,
            'event_registration_id' => $registration->id,
            'message_template_id' => $template->id,
            'template_type' => TemplateType::ZoomLink,
            'attempt_group' => 1,
            'status' => DeliveryStatus::Read,
            'wamid' => 'wamid.onceki.'.$registration->id,
            'recipient_masked' => PhoneMasker::mask((string) $registration->phone_e164),
            'attempts' => 1,
            'queued_at' => now()->subHour(),
            'sent_at' => now()->subHour(),
            'delivered_at' => now()->subHour(),
            'read_at' => now()->subMinutes(50),
        ])->save();
    }
}
