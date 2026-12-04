<?php

declare(strict_types=1);

namespace Tests\Senaryo\Seeders;

use App\Domain\Events\ApprovalMode;
use App\Domain\Events\EventMedium;
use App\Domain\Events\RegistrationSource;
use App\Domain\Events\RegistrationStatus;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Settings\Settings;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Member;
use App\Models\Page;
use App\Support\Events\ConsentRecorder;
use App\Support\Events\EventEmailDispatcher;
use App\Support\Events\RegistrationApprover;
use Database\Seeders\Modules\EtkinlikSeeder as ModuleSeeder;
use Database\Seeders\Modules\SiteShellSeeder;
use Illuminate\Support\Carbon;
use Tests\Senaryo\ScenarioSeeder;

/**
 * `etkinlik` (tests/senaryolar/etkinlik): etkinlik modülünün temeli (ayarlar, yayında aydınlatma metni, onay metni v1)
 * ve istenen etkinlikler. Telefonlar yalnızca +90 555 000 00 0X (TG-TST-06); Zoom bilgileri sahte. Parametreler:
 *   etkinlikler  liste; her öğe (hepsi isteğe bağlı):
 *                  anahtar (yanıttaki ad), baslik ("Kelâm-ı Kadîm Dersi"), mecra (zoom | youtube | yuz-yuze),
 *                  gun (bugünden kaç gün sonra; varsayılan 7), kontenjan, onayli (onaylı başvuru sayısı),
 *                  bekleyen (Onay Bekliyor başvuru sayısı), son_basvuru_gecti, otomatik, not_zorunlu, devam
 *   kullanicilar  ["editor", "admin"] → editor@ornek.test, admin@ornek.test (PanelUserSeeder parolası)
 * Başvurular sırayla +90 555 000 00 01, 02 … numaralarını alır (önce onaylılar, sonra bekleyenler).
 * Yanıt: veri.etkinlikler.<anahtar> = {id, slug, yol, katilimcilar}, veri.parola, veri.zoom (sayfada OLMAMASI gereken değerler).
 */
final class EtkinlikSeeder extends ScenarioSeeder
{
    public const string ZOOM_URL = 'https://us02web.zoom.us/j/89990001112?pwd=SenaryoGizliParola';

    public const string ZOOM_PASSCODE = 'senaryo-sifre-77';

    public const string ZOOM_MEETING_ID = '899 9000 1112';

    public const array NAMES = ['Ayşe Yılmaz', 'Mehmet Demir', 'Fatma Kaya', 'Ahmet Çelik', 'Zeynep Şahin', 'Mustafa Öztürk', 'Elif Aydın', 'Hüseyin Arslan', 'Meryem Doğan'];

    public function run(): void
    {
        app(SiteShellSeeder::class)->run(app(Settings::class));
        app(ModuleSeeder::class)->run(app(Settings::class), app(ConsentRecorder::class));
        Page::query()->where('slug', 'aydinlatma-metni')->update(['status' => ContentStatus::Published->value, 'published_at' => Carbon::now()->subDay()]);

        $events = [];
        $list = $this->parameters['etkinlikler'] ?? [];

        foreach (is_array($list) ? $list : [] as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            $event = $this->event($item);
            $key = is_string($item['anahtar'] ?? null) ? $item['anahtar'] : 'etkinlik'.$index;
            $events[$key] = [
                'id' => $event->id,
                'slug' => $event->slug,
                'yol' => $event->path(),
                // Başvuru sırasıyla katılımcı kimlikleri (Katılımcılar ekranı senaryoları, K-DE-06).
                'katilimcilar' => $event->registrations()->orderBy('created_at')->orderBy('id')->pluck('participant_id')->all(),
            ];
        }

        $this->remember('etkinlikler', $events);
        $this->remember('zoom', [self::ZOOM_URL, self::ZOOM_PASSCODE, self::ZOOM_MEETING_ID, 'zoom.us']);
        $this->remember('parola', PanelUserSeeder::PASSWORD);

        $users = $this->parameters['kullanicilar'] ?? [];

        foreach (is_array($users) ? $users : [] as $role) {
            if (in_array($role, ['editor', 'admin'], true)) {
                new PanelUserSeeder()->withParameters(['email' => $role.'@ornek.test', 'role' => $role])->run();
            }
        }

        $memberParam = $this->parameters['uye'] ?? null;

        if (is_array($memberParam)) {
            $verified = ($memberParam['dogrulanmis'] ?? true) === true;
            $member = Member::factory()->create([
                'full_name' => is_string($memberParam['ad'] ?? null) ? $memberParam['ad'] : 'Ayşe Yılmaz',
                'email' => is_string($memberParam['eposta'] ?? null) ? $memberParam['eposta'] : 'uye@ornek.test',
                'password' => 'Guvenli-Uye-Parola-2026!',
                'city' => 'Konya',
                'email_verified_at' => $verified ? Carbon::now() : null,
            ]);
            $this->remember('uye', [
                'id' => $member->id,
                'ad' => $member->full_name,
                'eposta' => $member->email,
                'parola' => 'Guvenli-Uye-Parola-2026!',
            ]);
        }
    }

    /**
     * @param  array<mixed>  $item
     */
    private function event(array $item): Event
    {
        $medium = match ($item['mecra'] ?? 'zoom') {
            'youtube' => EventMedium::YouTube,
            'yuz-yuze' => EventMedium::InPerson,
            default => EventMedium::Zoom,
        };
        $start = Carbon::now()->addDays(is_int($item['gun'] ?? null) ? $item['gun'] : 7)->setTime(19, 0)->toImmutable();

        $event = Event::query()->create([
            'title' => is_string($item['baslik'] ?? null) ? $item['baslik'] : 'Kelâm-ı Kadîm Dersi',
            'summary' => 'Senaryo testi için örnek etkinlik.',
            'description' => [['type' => 'paragraph', 'data' => ['text' => 'Ders Zoom üzerinden yapılır; katılım bilgileri onaylı katılımcılara etkinlik öncesinde iletilir.']]],
            'medium' => $medium,
            'location' => $medium === EventMedium::InPerson ? 'Konya, Mevlânâ Kültür Merkezi' : null,
            'public_url' => $medium === EventMedium::YouTube ? 'https://www.youtube.com/@aykuttosunofficial/live' : null,
            'starts_at' => $start,
            'ends_at' => $start->addMinutes(90),
            'registration_required' => $medium !== EventMedium::YouTube,
            'registration_closes_at' => ($item['son_basvuru_gecti'] ?? false) === true ? Carbon::now()->subHour()->toImmutable() : null,
            'approval_mode' => ($item['otomatik'] ?? false) === true ? ApprovalMode::Automatic : ApprovalMode::Manual,
            'note_required' => ($item['not_zorunlu'] ?? false) === true,
            'offers_continuation' => ($item['devam'] ?? false) === true,
            'zoom_url' => $medium === EventMedium::Zoom ? self::ZOOM_URL : null,
            'zoom_meeting_id' => $medium === EventMedium::Zoom ? self::ZOOM_MEETING_ID : null,
            'zoom_passcode' => $medium === EventMedium::Zoom ? self::ZOOM_PASSCODE : null,
            'joining_note' => 'Derse beş dakika önce giriş yapınız.',
            'status' => ContentStatus::Published,
            'published_at' => Carbon::now()->subDay(),
        ]);

        $phone = 1;
        $approved = is_int($item['onayli'] ?? null) ? $item['onayli'] : 0;
        $pending = is_int($item['bekleyen'] ?? null) ? $item['bekleyen'] : 0;

        for ($i = 0; $i < $approved + $pending; $i++, $phone++) {
            $registration = new EventRegistration([
                'event_id' => $event->id,
                'full_name' => self::NAMES[($phone - 1) % count(self::NAMES)],
                'email' => 'senaryo'.$phone.'@ornek.test',
                'phone_e164' => '+90555000000'.$phone,
                'status' => RegistrationStatus::Pending,
                'source' => RegistrationSource::Form,
            ]);
            app(ConsentRecorder::class)->record($registration);
            // Başvuru sırası belirgin olsun (toplu onay başvuru sırasıyla onaylar).
            $registration->created_at = Carbon::now()->subMinutes(60 - $phone);
            $registration->save();

            if ($i < $approved) {
                EventEmailDispatcher::withoutAutoDispatch(static function () use ($registration): void {
                    app(RegistrationApprover::class)->approve($registration);
                });
            }
        }

        return $event;
    }
}
