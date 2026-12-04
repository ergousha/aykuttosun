<?php

declare(strict_types=1);

namespace Database\Seeders\Modules;

use App\Domain\Blocks\BlockType;
use App\Domain\Events\ApprovalMode;
use App\Domain\Events\ConsentMethod;
use App\Domain\Events\EventMedium;
use App\Domain\Events\EventSettings;
use App\Domain\Events\RegistrationRule;
use App\Domain\Events\RegistrationSource;
use App\Domain\Events\RegistrationStatus;
use App\Domain\Pages\PageTemplate;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Settings\Settings;
use App\Models\BlockedNumber;
use App\Models\ConsentText;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Page;
use App\Models\TalkSeries;
use App\Support\Events\ConsentRecorder;
use App\Support\Events\EventEmailDispatcher;
use App\Support\Events\RegistrationApprover;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Etkinlik ve başvuru temeli (Dalga D0; docs/kararlar.md K-D0-07).
 *
 * Her ortamda (gerçek başvuru verisi değil, çalışmak için gereken başlangıç değerleri):
 *   - events.* ayar varsayılanları (EventSettings). Var olan değere dokunulmaz.
 *   - Aydınlatma metni sayfası (C7 genel sayfa, /sayfa/aydinlatma-metni) yoksa TASLAK olarak bir şablonla; Admin hukuki
 *     metni tamamlayıp yayınlar (yerelde yayında).
 *   - Açık rıza onay kutusu metninin ilk sürümü (v1), hiç sürüm yoksa.
 *
 * Yalnızca yerelde: örnek etkinlikler (açık, dolu, son başvurusu geçmiş, iptal, YouTube, yüz yüze, geçmiş) ve
 * başvurular. Telefonlar yalnızca +90 555 000 00 0X (TG-TST-06). Tekrar çalıştırılabilir: örnekler sabit kısa
 * adlarıyla bulunur (çöp kutusu dahil) ve atlanır; tarihler ilk çalıştırma anına göredir.
 */
class EtkinlikSeeder extends Seeder
{
    public const string CONSENT_TEXT = 'Site üyeliği, e-posta doğrulaması, etkinlik ve duyuru bilgilendirmelerinin e-posta ile tarafıma iletilmesini ve kişisel verilerimin bu kapsamda işlenmesini kabul ediyorum. Aydınlatma Metni’ni okudum.';

    public const string PRIVACY_TITLE = 'Kişisel Verilerin Korunması Aydınlatma Metni';

    public const string PRIVACY_SUBTITLE = 'Site üyeliği, e-posta bilgilendirmeleri ve etkinlik katılımları hakkında.';

    /** Yerel örneklerin kısa adları (idempotentlik). */
    public const array SAMPLE_SLUGS = [
        'ornek-zoom-dersi-basvuruya-acik',
        'ornek-zoom-dersi-kontenjan-dolu',
        'ornek-zoom-dersi-son-basvuru-gecti',
        'ornek-zoom-dersi-iptal',
        'ornek-youtube-canli-yayin',
        'ornek-yuz-yuze-sohbet',
        'ornek-gecmis-zoom-dersi',
    ];

    public function run(Settings $settings, ConsentRecorder $consents): void
    {
        $this->seedSettings($settings);

        $privacyPage = $this->privacyPage();

        if (! ConsentText::query()->exists()) {
            $consents->publishText(self::CONSENT_TEXT, $privacyPage);
        }

        if (app()->environment('local')) {
            // Dosya adı sırası sohbet serilerinden önce: örnekler serilere bağlansın diye (idempotent tohum).
            $this->call(TalkSeriesSeeder::class, silent: true);
            $this->seedSamples($consents);
        }
    }

    private function seedSettings(Settings $settings): void
    {
        foreach (EventSettings::DEFAULTS as $key => $value) {
            $settings->setDefault($key, $value);
        }
    }

    private function privacyPage(): Page
    {
        $page = Page::query()->withTrashed()->where('slug', EventSettings::PRIVACY_PAGE_DEFAULT_SLUG)->first();

        if ($page instanceof Page) {
            return $page;
        }

        $local = app()->environment('local');

        return Page::query()->create([
            'template' => PageTemplate::General,
            'slug' => EventSettings::PRIVACY_PAGE_DEFAULT_SLUG,
            'title' => self::PRIVACY_TITLE,
            'nav_label' => 'Aydınlatma Metni',
            'subtitle' => self::PRIVACY_SUBTITLE,
            'body' => self::defaultPrivacyBody(),
            'status' => $local ? ContentStatus::Published : ContentStatus::Draft,
            'published_at' => $local ? Carbon::now() : null,
        ]);
    }

    /**
     * Şablon metin: yayından önce Admin tarafından hukuki olarak tamamlanır (veri sorumlusu unvanı, iletişim).
     *
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public static function defaultPrivacyBody(): array
    {
        $paragraph = static fn (string $text): array => ['type' => BlockType::Paragraph->value, 'data' => ['text' => $text]];
        $heading = static fn (string $text): array => ['type' => BlockType::Heading->value, 'data' => ['level' => 2, 'text' => $text]];

        return [
            $paragraph('Bu metin, 6698 sayılı Kişisel Verilerin Korunması Kanunu kapsamında aykuttosun.org site üyeliği, e-posta doğrulaması ve Tevhidhâne / etkinlik katılım süreçlerinde toplanan kişisel verilerin işlenmesine ilişkin olarak hazırlanmıştır.'),
            $heading('İşlenen veriler'),
            $paragraph('Üyelik ve etkinlik başvurularında ad ve soyad, e-posta adresi, isteğe bağlı olarak şehir ve cep telefonu numarası; isteğe bağlı iki adımlı doğrulama (MFA) açıldıysa şifreli doğrulama verileri ve güvenlik/oturum kayıtları.'),
            $heading('İşleme amacı'),
            $paragraph('Üyelik hesabının oluşturulması ve e-posta adresinin doğrulanması, etkinlik başvurularının değerlendirilmesi, onay, hatırlatma ve iptal bildirimlerinin e-posta ile iletilmesi ve onaylanan etkinliklere site içi gömülü Zoom odası üzerinden güvenli katılımın sağlanması.'),
            $heading('Saklama süresi'),
            $paragraph('Üyelik verileri hesabınız açık kaldığı sürece, etkinlik katılım kayıtları ise son etkinlikten 12 ay sonrasına kadar saklanır; süre dolduğunda veya hesap silme talebinizde kişisel verileriniz anonimleştirilir.'),
            $heading('Haklarınız'),
            $paragraph('Hesabım sayfasından profil bilgilerinizi güncelleyebilir veya hesabınızı kalıcı olarak silebilir (anonimleştirebilir); verilerinize erişme ve dışa aktarma talepleriniz için iletişim sayfasındaki kanallardan bize ulaşabilirsiniz.'),
        ];
    }

    private function seedSamples(ConsentRecorder $consents): void
    {
        $now = CarbonImmutable::now()->utc();
        $series = TalkSeries::query()->pluck('id', 'slug');
        $text = $consents->current();

        // [kısa ad, öznitelikler, başvurular: [telefon sırası, durum]]
        $samples = [
            [self::SAMPLE_SLUGS[0], [
                'title' => 'Kelâm-ı Kadîm Dersi',
                'summary' => 'Haftalık Zoom dersi. Katılım talebiniz onaylanınca katılım bilgileri etkinlik öncesinde iletilir.',
                'talk_series_id' => $series['kelam-i-kadim'] ?? null,
                'medium' => EventMedium::Zoom,
                'starts_at' => $now->addDays(3)->setTime(19, 0),
                'note_required' => true,
                'offers_continuation' => true,
            ], [[0, RegistrationStatus::Approved], [1, RegistrationStatus::Pending], [2, RegistrationStatus::Pending], [3, RegistrationStatus::Rejected]]],
            [self::SAMPLE_SLUGS[1], [
                'title' => 'İrfan Sohbetleri (Zoom)',
                'summary' => 'Haftalık Tevhidhâne sohbeti.',
                'talk_series_id' => $series['irfan'] ?? null,
                'medium' => EventMedium::Zoom,
                'starts_at' => $now->addDays(5)->setTime(19, 0),
            ], [[0, RegistrationStatus::Approved], [4, RegistrationStatus::Approved], [5, RegistrationStatus::Approved], [7, RegistrationStatus::Pending]]],
            [self::SAMPLE_SLUGS[2], [
                'title' => 'Mesnevî-i Şerîf Dersi (Zoom)',
                'summary' => 'Son başvuru tarihi geçmiş ders.',
                'talk_series_id' => $series['mesnevi'] ?? null,
                'medium' => EventMedium::Zoom,
                'starts_at' => $now->addDay()->setTime(19, 0),
                'registration_closes_at' => $now->subHour(),
            ], [[1, RegistrationStatus::Approved], [8, RegistrationStatus::Cancelled]]],
            [self::SAMPLE_SLUGS[3], [
                'title' => 'Nutukların İrfân Dili (Zoom)',
                'summary' => 'İptal edilen ders.',
                'talk_series_id' => $series['nutuklar'] ?? null,
                'medium' => EventMedium::Zoom,
                'starts_at' => $now->addDays(4)->setTime(19, 0),
                'cancelled_at' => $now->subHour(),
                'cancellation_note' => 'Hocamızın rahatsızlığı nedeniyle bu haftaki ders yapılmayacaktır.',
            ], [[2, RegistrationStatus::Approved]]],
            [self::SAMPLE_SLUGS[4], [
                'title' => 'İrfan Sohbetleri',
                'summary' => 'YouTube kanalından canlı yayın; kayıt gerekmez.',
                'talk_series_id' => $series['irfan'] ?? null,
                'medium' => EventMedium::YouTube,
                'public_url' => 'https://www.youtube.com/@aykuttosunofficial/live',
                'starts_at' => $now->addDays(2)->setTime(19, 0),
            ], []],
            [self::SAMPLE_SLUGS[5], [
                'title' => 'Mesnevî Sohbeti (yüz yüze)',
                'summary' => 'Konya’da yüz yüze sohbet; başvurular otomatik onaylanır.',
                'medium' => EventMedium::InPerson,
                'location' => 'Konya, Mevlânâ Kültür Merkezi',
                'starts_at' => $now->addDays(10)->setTime(16, 0),
                'registration_required' => true,
                'approval_mode' => ApprovalMode::Automatic,
            ], [[3, RegistrationStatus::Approved], [5, RegistrationStatus::Approved]]],
            [self::SAMPLE_SLUGS[6], [
                'title' => 'Kelâm-ı Kadîm Dersi',
                'summary' => 'Geçen haftanın dersi (geçmiş etkinlik arşivi).',
                'talk_series_id' => $series['kelam-i-kadim'] ?? null,
                'medium' => EventMedium::Zoom,
                'starts_at' => $now->subWeek()->setTime(19, 0),
                'offers_continuation' => true,
            ], [[0, RegistrationStatus::Approved], [1, RegistrationStatus::Approved], [4, RegistrationStatus::Approved], [9, RegistrationStatus::Rejected]]],
        ];

        foreach ($samples as [$slug, $attributes, $registrations]) {
            if (Event::query()->withTrashed()->where('slug', $slug)->exists()) {
                continue;
            }

            $event = $this->createEvent($slug, $attributes);

            foreach ($registrations as [$index, $status]) {
                $this->createRegistration($event, $index, $status, $consents, $text);
            }
        }

        if (! BlockedNumber::query()->exists()) {
            BlockedNumber::query()->create(['phone_e164' => $this->phone(9), 'reason' => 'Örnek: kurallara uymayan mesajlar (yerel).']);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createEvent(string $slug, array $attributes): Event
    {
        $medium = $attributes['medium'];
        $start = $attributes['starts_at'];
        if (! $medium instanceof EventMedium || ! $start instanceof CarbonImmutable) {
            throw new LogicException('Örnek etkinlikte mecra ve başlangıç zorunludur.');
        }

        $zoom = $medium === EventMedium::Zoom ? [
            'zoom_url' => 'https://us02web.zoom.us/j/81234567890?pwd=OrnekYerelParola',
            'zoom_meeting_id' => '812 3456 7890',
            'zoom_passcode' => 'ornek2026',
            'joining_note' => 'Derse 5 dakika önce giriş yapınız; kameranızın açık olması rica olunur.',
        ] : [];

        return Event::query()->create([
            'slug' => $slug,
            'ends_at' => $start->addMinutes(90),
            'registration_required' => $medium->registrationRule() === RegistrationRule::Always,
            'description' => [['type' => BlockType::Paragraph->value, 'data' => ['text' => (string) $attributes['summary']]]],
            ...$zoom,
            ...$attributes,
            'status' => ContentStatus::Published,
            'published_at' => Carbon::now()->subDay(),
        ]);
    }

    private function createRegistration(Event $event, int $index, RegistrationStatus $status, ConsentRecorder $consents, ConsentText $text): void
    {
        $names = ['Ayşe Yılmaz', 'Mehmet Demir', 'Fatma Kaya', 'Ahmet Çelik', 'Zeynep Şahin', 'Mustafa Öztürk', 'Elif Aydın', 'Hüseyin Arslan', 'Meryem Doğan', 'Yusuf Kılıç'];

        $registration = new EventRegistration([
            'event_id' => $event->id,
            'full_name' => $names[$index],
            'email' => 'ornek'.($index + 1).'@ornek.test',
            'phone_e164' => $this->phone($index),
            'city' => $index % 2 === 0 ? 'İstanbul' : 'Konya',
            'note' => $event->note_required ? 'Derslere düzenli katılmak istiyorum.' : null,
            'wants_continuation' => $event->offers_continuation && $index % 2 === 0,
            'source' => RegistrationSource::Form,
            'status' => $status === RegistrationStatus::Approved ? RegistrationStatus::Pending : $status,
        ]);
        $consents->record($registration, $text, ConsentMethod::Form);
        $registration->save();

        if ($status === RegistrationStatus::Approved) {
            EventEmailDispatcher::withoutAutoDispatch(static function () use ($registration): void {
                app(RegistrationApprover::class)->approve($registration);
            });
        }
    }

    private function phone(int $index): string
    {
        return '+90555000000'.$index;
    }
}
