<?php

declare(strict_types=1);

namespace Tests\Senaryo\Seeders;

use App\Domain\Pages\PageTemplate;
use App\Domain\Settings\Settings;
use App\Domain\Site\ContactChannelType;
use App\Domain\Site\ContactGroup;
use App\Models\ContactChannel;
use App\Models\Page;
use Database\Seeders\Modules\PageSeeder;
use Database\Seeders\Modules\SiteShellSeeder;
use Tests\Senaryo\ScenarioSeeder;

/**
 * `sabit-sayfalar` (tests/senaryolar/sayfalar): dört sistem sayfası (PageSeeder, yayında), site menüleri
 * (SiteShellSeeder) ve sahte iletişim kanalları (TG-TST-06: +90 555 000 00 0X, ornek.test). Parametreler:
 *   kullanici  editor | admin  panel kullanıcısı (PanelUserSeeder); yanıtta email, password
 *   yeni_kanal "Telegram"      Aykut Tosun sütununa sonradan eklenmiş bir kanal (en sonda)
 * Yanıt: veri.biyografi_id, veri.tefekkurilik_id, veri.iletisim_id, veri.uygulama_id (+ kullanıcı bilgileri).
 */
final class SabitSayfalarSeeder extends ScenarioSeeder
{
    public function run(): void
    {
        app(SiteShellSeeder::class)->run(app(Settings::class));
        app(PageSeeder::class)->run();

        $channels = [
            [ContactGroup::School, ContactChannelType::Phone, 'Telefon', '0555 000 00 01', 'tel:+905550000001'],
            [ContactGroup::School, ContactChannelType::WhatsApp, 'WhatsApp', 'Mesaj gönderin', 'https://wa.me/905550000001'],
            [ContactGroup::School, ContactChannelType::Email, 'E-posta', 'okul@ornek.test', 'mailto:okul@ornek.test'],
            [ContactGroup::School, ContactChannelType::Instagram, 'Instagram', '@ornekokul', 'https://www.instagram.com/ornekokul/'],
            [ContactGroup::Author, ContactChannelType::YouTube, 'YouTube', '@ornekyazar', 'https://www.youtube.com/@ornekyazar'],
            [ContactGroup::Author, ContactChannelType::Instagram, 'Instagram', '@ornekyazar', 'https://www.instagram.com/ornekyazar/'],
            [ContactGroup::Author, ContactChannelType::Email, 'E-posta', 'yazar@ornek.test', 'mailto:yazar@ornek.test'],
        ];

        $newChannel = $this->string('yeni_kanal', '');

        if ($newChannel !== '') {
            $channels[] = [ContactGroup::Author, ContactChannelType::Telegram, $newChannel, '@ornekyazar_kanal', 'https://t.me/ornekyazar_kanal'];
        }

        foreach ($channels as [$group, $type, $label, $handle, $url]) {
            ContactChannel::query()->create(['group' => $group, 'type' => $type, 'label' => $label, 'handle' => $handle, 'url' => $url]);
        }

        foreach (PageTemplate::systemCases() as $template) {
            $this->remember($template->value.'_id', Page::query()->ofTemplate($template)->sole()->id);
        }

        $role = $this->string('kullanici', '');

        if ($role !== '') {
            $user = new PanelUserSeeder()->withParameters([
                'role' => $role,
                'email' => $role === 'admin' ? 'yonetici@ornek.test' : 'editor@ornek.test',
            ]);
            $user->run();

            foreach ($user->facts() as $key => $value) {
                $this->remember($key, $value);
            }
        }
    }
}
