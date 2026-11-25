<?php

declare(strict_types=1);

use App\Domain\WhatsApp\TemplateType;
use App\Models\MessageTemplate;
use Database\Seeders\Modules\WhatsAppSeeder;

/*
| Örnek şablonlar yalnızca yerelde ve idempotent (K-D2-10); gönderim anahtarı açılmaz.
*/

test('yerelde dört amaç için örnek şablon; ikinci çalıştırma değiştirmez; diğer ortamlarda hiçbir şey', function (): void {
    $this->seed(WhatsAppSeeder::class);
    expect(MessageTemplate::query()->count())->toBe(0);

    $this->app->detectEnvironment(fn (): string => 'local');
    $this->seed(WhatsAppSeeder::class);
    $this->seed(WhatsAppSeeder::class);

    expect(MessageTemplate::query()->count())->toBe(4)
        ->and(MessageTemplate::query()->pluck('type')->map->value->sort()->values()->all())->toBe(['approval', 'cancellation', 'reminder', 'zoom_link'])
        ->and(MessageTemplate::query()->where('type', TemplateType::ZoomLink->value)->firstOrFail()->message()->sample()->parameters)->toHaveCount(7)
        ->and(settings()->bool('whatsapp.enabled'))->toBeFalse();
})->group('TG-APP-17');
