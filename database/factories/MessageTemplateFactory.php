<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\WhatsApp\TemplateCategory;
use App\Domain\WhatsApp\TemplateType;
use App\Domain\WhatsApp\TemplateVariable;
use App\Models\MessageTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * WhatsApp şablon fabrikası. Varsayılan: Zoom bağlantısı şablonu (İG §4.7.4'teki bütün değişkenlerle). Meta adı
 * (name, language) benzersizdir: aynı türden ikinci şablonda ad verilir.
 *
 *     MessageTemplate::factory()->create()                       // zoom_baglantisi
 *     MessageTemplate::factory()->type(TemplateType::Reminder)->create()
 *
 * @extends Factory<MessageTemplate>
 */
class MessageTemplateFactory extends Factory
{
    public const string ZOOM_BODY = "Merhaba {{1}}, {{2}} için katılım talebiniz onaylandı.\nTarih: {{3}}, saat: {{4}}\nZoom bağlantısı: {{5}}\nToplantı şifresi: {{6}}\nNot: {{7}}";

    #[\Override]
    protected $model = MessageTemplate::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'label' => 'Zoom bağlantısı',
            'name' => 'zoom_baglantisi',
            'language' => 'tr',
            'category' => TemplateCategory::Utility,
            'type' => TemplateType::ZoomLink,
            'variables' => array_map(static fn (TemplateVariable $variable): string => $variable->value, TemplateType::ZoomLink->suggestedVariables()),
            'body' => self::ZOOM_BODY,
            'is_active' => true,
        ];
    }

    public function type(TemplateType $type): static
    {
        $variables = $type->suggestedVariables();
        $body = implode(' ', array_map(static fn (TemplateVariable $variable, int $index): string => $variable->getLabel().': {{'.($index + 1).'}}', $variables, array_keys($variables)));

        return $this->state(fn (): array => [
            'label' => $type->getLabel(),
            'name' => $type->value,
            'type' => $type,
            'variables' => array_map(static fn (TemplateVariable $variable): string => $variable->value, $variables),
            'body' => $body,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
