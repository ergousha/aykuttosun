<?php

declare(strict_types=1);

namespace App\Filament\Actions;

use App\Domain\Content\ContentType;
use App\Domain\Publishing\PreviewUrl;
use Closure;
use Filament\Actions\Action;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * Panelde "Önizle" (TG-APP-03, İG 3 Canlı önizleme): kaydı ziyaretçinin gözünden, imzalı ve süreli önizleme
 * adresinde (PreviewUrl) bir çerçeve içinde gösterir. Çerçevenin üstünde açık/koyu tema ve mobil (390 px) /
 * masaüstü (1280 px) genişlik seçimi vardır. Tema, adrese eklenen "tema" parametresiyle uygulanır; site düzeni
 * bu parametreyi ziyaretçinin kayıtlı seçiminden önce dikkate alır ve saklamaz.
 *
 * İçerik modülünde (önizleme rotası ve görünümü modüle aittir, bkz. K-A2-03):
 *
 *     PreviewAction::make()->previewType(ContentType::Makale)              // /onizleme/makale/{id}
 *     PreviewAction::make()->previewType('makale')                         // aynısı (dizgi)
 *     PreviewAction::make()->previewUrlUsing(fn (Article $record): string => …) // özel adres
 */
class PreviewAction extends Action
{
    /** Mobil ve masaüstü çerçeve genişlikleri (TG-TST-07 görünümleriyle aynı). */
    public const array VIEWPORTS = ['mobile' => [390, 844], 'desktop' => [1280, 800]];

    protected ContentType|string|Closure|null $previewType = null;

    protected ?Closure $previewUrlUsing = null;

    public static function getDefaultName(): ?string
    {
        return 'preview';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Önizle')
            ->icon(Heroicon::OutlinedEye)
            ->color('gray')
            ->modalHeading('Önizleme')
            ->modalDescription('Ziyaretçinin göreceği hâl. Önizleme bağlantısı 60 dakika geçerlidir.')
            ->modalWidth(Width::Screen)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Kapat')
            ->modalContent(fn (?Model $record): Factory|\Illuminate\Contracts\View\View => view('filament.actions.preview-frame', [
                'url' => $this->getPreviewUrl($record),
                'viewports' => self::VIEWPORTS,
            ]))
            ->extraAttributes(['data-test' => 'preview-action']);
    }

    public function previewType(ContentType|string|Closure|null $type): static
    {
        $this->previewType = $type;

        return $this;
    }

    /**
     * @param  Closure(Model|null): (string|null)  $callback
     */
    public function previewUrlUsing(Closure $callback): static
    {
        $this->previewUrlUsing = $callback;

        return $this;
    }

    public function getPreviewUrl(?Model $record = null): ?string
    {
        if ($this->previewUrlUsing instanceof Closure) {
            $url = $this->evaluate($this->previewUrlUsing, ['record' => $record], is_object($record) ? [$record::class => $record] : []);

            return is_string($url) && $url !== '' ? $url : null;
        }

        $type = $this->evaluate($this->previewType);
        $type = $type instanceof ContentType ? $type->value : $type;
        $key = $record?->getKey();

        if (! is_string($type) || $type === '' || ! is_int($key) && ! is_string($key)) {
            return null;
        }

        return app(PreviewUrl::class)->generate($type, $key);
    }
}
