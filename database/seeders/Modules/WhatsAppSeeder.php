<?php

declare(strict_types=1);

namespace Database\Seeders\Modules;

use App\Domain\WhatsApp\TemplateType;
use App\Domain\WhatsApp\TemplateVariable;
use App\Models\MessageTemplate;
use Illuminate\Database\Seeder;

/**
 * WhatsApp örnek şablonları — YALNIZCA yerel geliştirme (K-D2-10). Üretimde ve hazırlıkta şablonu Admin, Meta'da
 * onaylanan adla birebir girer (TG §12); burada uydurulmuş ad Meta'da olmadığı için gönderim 132001 ile düşerdi.
 * Gönderim anahtarı (whatsapp.enabled) açılmaz: yerelde de Site › WhatsApp Ayarları'ndan bilinçli açılır.
 * İdempotenttir: (ad, dil) varsa dokunulmaz.
 */
final class WhatsAppSeeder extends Seeder
{
    /** @var array<string, array{label: string, type: TemplateType, body: string}> */
    public const array TEMPLATES = [
        'zoom_baglantisi' => [
            'label' => 'Zoom bağlantısı',
            'type' => TemplateType::ZoomLink,
            'body' => "Merhaba {{1}}, {{2}} için katılım talebiniz onaylandı.\nTarih: {{3}}, saat: {{4}}\nZoom bağlantısı: {{5}}\nToplantı şifresi: {{6}}\nNot: {{7}}",
        ],
        'basvuru_onayi' => [
            'label' => 'Başvuru onayı',
            'type' => TemplateType::Approval,
            'body' => 'Merhaba {{1}}, {{2}} ({{3}}, {{4}}) için katılım talebiniz onaylandı. Zoom bağlantısı etkinlikten önce bu hattan gönderilecektir.',
        ],
        'etkinlik_hatirlatma' => [
            'label' => 'Hatırlatma',
            'type' => TemplateType::Reminder,
            'body' => 'Merhaba {{1}}, {{2}} {{3}} saat {{4}}\'te başlıyor.',
        ],
        'etkinlik_iptal' => [
            'label' => 'İptal bildirimi',
            'type' => TemplateType::Cancellation,
            'body' => 'Merhaba {{1}}, {{2}} ({{3}}) iptal edildi. {{4}}',
        ],
    ];

    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        foreach (self::TEMPLATES as $name => $template) {
            MessageTemplate::query()->firstOrCreate(['name' => $name, 'language' => 'tr'], [
                'label' => $template['label'],
                'type' => $template['type'],
                'variables' => array_map(static fn (TemplateVariable $variable): string => $variable->value, $template['type']->suggestedVariables()),
                'body' => $template['body'],
            ]);
        }
    }
}
