<?php

declare(strict_types=1);

namespace Tests\Senaryo\Seeders;

use App\Domain\Events\ApprovalMode;
use App\Domain\Events\EventMedium;
use App\Domain\Events\RegistrationSource;
use App\Domain\Events\RegistrationStatus;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Settings\Settings;
use App\Domain\Zoom\ZoomMode;
use App\Domain\Zoom\ZoomSettings;
use App\Models\Event;
use App\Models\EventJoinPass;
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

        $memberParam = $this->parameters['uye'] ?? null;
        $seededMember = null;

        if (is_array($memberParam)) {
            $verified = ($memberParam['dogrulanmis'] ?? true) === true;
            $seededMember = Member::factory()->create([
                'full_name' => is_string($memberParam['ad'] ?? null) ? $memberParam['ad'] : 'Ayşe Yılmaz',
                'email' => is_string($memberParam['eposta'] ?? null) ? $memberParam['eposta'] : 'uye@ornek.test',
                'password' => 'Guvenli-Uye-Parola-2026!',
                'city' => 'Konya',
                'email_verified_at' => $verified ? Carbon::now() : null,
            ]);
            $this->remember('uye', [
                'id' => $seededMember->id,
                'ad' => $seededMember->full_name,
                'eposta' => $seededMember->email,
                'parola' => 'Guvenli-Uye-Parola-2026!',
            ]);
        }

        if (($this->parameters['zoom_etkin'] ?? false) === true) {
            $settings = app(Settings::class);
            $settings->set(ZoomSettings::ENABLED, true);
            $settings->set(ZoomSettings::ACCOUNT_ID, 'senaryo-acc', encrypted: true);
            $settings->set(ZoomSettings::CLIENT_ID, 'senaryo-cli', encrypted: true);
            $settings->set(ZoomSettings::CLIENT_SECRET, 'senaryo-sec', encrypted: true);
            $settings->set(ZoomSettings::HOST_USER_ID, 'me');
            $settings->set(ZoomSettings::SDK_CLIENT_ID, 'senaryo-sdk-id', encrypted: true);
            $settings->set(ZoomSettings::SDK_CLIENT_SECRET, 'senaryo-sdk-sec', encrypted: true);
            $settings->set(ZoomSettings::JOIN_WINDOW_MINUTES, 15);
        }

        $events = [];
        $list = $this->parameters['etkinlikler'] ?? [];

        foreach (is_array($list) ? $list : [] as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            $event = $this->event($item, $seededMember);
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
    }

    /**
     * @param  array<mixed>  $item
     */
    private function event(array $item, ?Member $seededMember = null): Event
    {
        $medium = match ($item['mecra'] ?? 'zoom') {
            'youtube' => EventMedium::YouTube,
            'yuz-yuze' => EventMedium::InPerson,
            default => EventMedium::Zoom,
        };
        $start = is_int($item['dakika'] ?? null)
            ? Carbon::now()->addMinutes($item['dakika'])->toImmutable()
            : Carbon::now()->addDays(is_int($item['gun'] ?? null) ? $item['gun'] : 7)->setTime(19, 0)->toImmutable();
        $zoomMode = ($item['zoom_modu'] ?? 'manual_shared') === 'api_embedded'
            ? ZoomMode::ApiEmbedded
            : ZoomMode::ManualShared;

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
            'zoom_mode' => $medium === EventMedium::Zoom ? $zoomMode : ZoomMode::ManualShared,
            'zoom_external_id' => $medium === EventMedium::Zoom && $zoomMode === ZoomMode::ApiEmbedded ? '89990001112' : null,
            'zoom_settings_synced_at' => $medium === EventMedium::Zoom && $zoomMode === ZoomMode::ApiEmbedded ? Carbon::now()->toImmutable() : null,
            'joining_note' => 'Derse beş dakika önce giriş yapınız.',
            'status' => ContentStatus::Published,
            'published_at' => Carbon::now()->subDay(),
        ]);

        if ($seededMember instanceof Member && ($item['uye_onayli'] ?? false) === true) {
            $memberRegistration = new EventRegistration([
                'event_id' => $event->id,
                'member_id' => $seededMember->id,
                'full_name' => $seededMember->full_name,
                'email' => $seededMember->email,
                'city' => $seededMember->city,
                'status' => RegistrationStatus::Pending,
                'source' => RegistrationSource::Form,
            ]);
            app(ConsentRecorder::class)->record($memberRegistration);
            $memberRegistration->save();

            EventEmailDispatcher::withoutAutoDispatch(static function () use ($memberRegistration): void {
                app(RegistrationApprover::class)->approve($memberRegistration);
            });

            if (is_string($item['oda_durumu'] ?? null)) {
                $status = $item['oda_durumu'];
                EventJoinPass::factory()->forRegistration($memberRegistration)->create([
                    'zoom_registrant_id' => null,
                    'zoom_join_url' => null,
                    'claimed_at' => in_array($status, ['kilitli', 'odada', 'cikti'], true) ? Carbon::now()->subMinutes(10) : null,
                    'joined_at' => in_array($status, ['odada', 'cikti'], true) ? Carbon::now()->subMinutes(9) : null,
                    'left_at' => $status === 'cikti' ? Carbon::now()->subMinutes(2) : null,
                    'is_in_meeting' => $status === 'odada',
                    'revoked_at' => $status === 'iptal' ? Carbon::now()->subMinutes(5) : null,
                ]);
            }
        }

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
