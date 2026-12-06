<?php

declare(strict_types=1);

namespace App\Filament\Content;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\Content\ContentOrder;
use App\Domain\Writings\WritingOrder;
use App\Support\PageCache\PageCache;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * İçerik listelerinde "Sitede sıralama" başlık aksiyonu (yeniden eskiye / elle sıra).
 * Ayarı kaydeder, denetim kaydı oluşturur ve tam sayfa önbelleğini temizler.
 */
final class SiteOrderAction
{
    /**
     * @param  class-string<ContentOrder|WritingOrder>  $enumClass
     * @param  Closure(): (ContentOrder|WritingOrder)  $current
     * @param  Closure(ContentOrder|WritingOrder): void  $save
     */
    public static function make(
        string $enumClass,
        Closure $current,
        Closure $save,
        string $settingKey,
        string $modalDescription,
        string $buttonTest,
        string $submitTest,
    ): Action {
        return Action::make('listOrder')
            ->label(static fn (): string => 'Sitede sıralama: '.$current()->shortLabel())
            ->icon(Heroicon::OutlinedArrowsUpDown)
            ->color('gray')
            ->authorize('reorder')
            ->modalHeading('Sitede sıralama')
            ->modalDescription($modalDescription)
            ->fillForm(static fn (): array => ['order' => $current()->value])
            ->schema([
                Radio::make('order')
                    ->label('Liste sırası')
                    ->options($enumClass)
                    ->required(),
            ])
            ->modalSubmitActionLabel('Kaydet')
            ->modalSubmitAction(static fn (Action $action): Action => $action->extraAttributes(['data-test' => $submitTest]))
            ->action(static function (array $data) use ($enumClass, $current, $save, $settingKey): void {
                $raw = $data['order'] ?? null;
                $order = $raw instanceof $enumClass ? $raw : $enumClass::tryFrom(is_string($raw) ? $raw : '');

                if (! $order instanceof ContentOrder && ! $order instanceof WritingOrder) {
                    return;
                }

                $before = $current();

                if ($before === $order) {
                    Notification::make()->info()->title('Sıralama zaten güncel')->body($order->getLabel())->send();

                    return;
                }

                $save($order);
                app(AuditLogger::class)->log(AuditAction::Update, summary: [
                    'settings' => [$settingKey],
                    'from' => $before->value,
                    'to' => $order->value,
                ]);
                PageCache::bump();

                Notification::make()->success()->title('Sıralama kaydedildi')->body($order->getLabel())->send();
            })
            ->extraAttributes(['data-test' => $buttonTest]);
    }
}
