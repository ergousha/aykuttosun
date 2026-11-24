<?php

declare(strict_types=1);

namespace App\Filament\Content;

use App\Domain\Content\ContentType;
use App\Domain\Media\MediaRole;
use App\Filament\Forms\Components\MediaPicker;
use App\Jobs\CreateDraftFromPdf;
use App\Models\Media;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use LogicException;

/**
 * "PDF'ten taslak oluştur" (TG-APP-09, K-C0-09): liste sayfasının üst işlemi. Editör kütüphaneden bir PDF seçer
 * veya "+" ile yükler (MediaPicker; aynı dosya denetimleri); App\Jobs\CreateDraftFromPdf kuyruğa alınır ve
 * "Taslak hazırlanıyor" bildirimi gösterilir. Sonuç (Taslağı aç / hata nedeni) panel bildirimlerine düşer.
 * Hedef model App\Models\Contracts\DraftableFromPdf uygulamalıdır. Yetki: policy "create".
 *
 *     protected function getHeaderActions(): array
 *     {
 *         return [CreateAction::make(), CreateDraftFromPdfAction::make()->contentType(ContentType::Makale)->attachPdf()];
 *     }
 */
class CreateDraftFromPdfAction extends Action
{
    protected ContentType|Closure|null $contentType = null;

    /** @var array<string, mixed>|Closure */
    protected array|Closure $draftOptions = [];

    public static function getDefaultName(): ?string
    {
        return 'pdfDraft';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('PDF\'ten taslak oluştur')
            ->icon(Heroicon::OutlinedDocumentArrowUp)
            ->color('gray')
            ->modalHeading('PDF\'ten taslak oluştur')
            ->modalDescription('PDF\'teki metin başlık, paragraf, liste ve dipnotlara ayrılarak TASLAK olarak eklenir; yayımlanmaz. Hazır olunca bildirimlerde "Taslağı aç" bağlantısı görünür (bir iki dakika sürebilir).')
            ->modalSubmitActionLabel('Taslak oluştur')
            ->authorize('create')
            ->schema([
                MediaPicker::make('pdf')
                    ->role(MediaRole::Pdf)
                    ->label('PDF dosyası')
                    ->required()
                    // Kayıt yok: seçim forma değer olarak döner (MediaPicker varsayılanı ilişkiye yazmaktır).
                    ->dehydrated()
                    // Senaryolar seçim kutusunu açabilsin (arama kutulu seçimde düğme JS ile kurulur).
                    ->extraAlpineAttributes(['data-test' => 'pdf-taslak-dosya']),
            ])
            ->action(function (array $data): void {
                $media = is_numeric($data['pdf'] ?? null) ? Media::query()->find((int) $data['pdf']) : null;
                $userId = Auth::id();

                if (! $media instanceof Media || ! $media->isPdf() || ! is_numeric($userId)) {
                    Notification::make()->danger()->title('Bir PDF dosyası seçin.')->send();

                    return;
                }

                CreateDraftFromPdf::dispatch($this->getContentType(), $media->id, (int) $userId, $this->getDraftOptions());

                Notification::make()
                    ->info()
                    ->title('Taslak hazırlanıyor')
                    ->body('"'.$media->displayName().'" işleniyor. Taslak hazır olunca bildirimlerde "Taslağı aç" bağlantısı görünecek.')
                    ->send();
            })
            ->extraAttributes(['data-test' => 'pdf-taslak']);
    }

    public function contentType(ContentType|Closure $type): static
    {
        $this->contentType = $type;

        return $this;
    }

    public function getContentType(): ContentType
    {
        $type = $this->evaluate($this->contentType);

        return $type instanceof ContentType ? $type : throw new LogicException('CreateDraftFromPdfAction için ->contentType(ContentType::…) zorunludur.');
    }

    /**
     * Modelin createDraftFromPdf() metoduna geçen seçenekler.
     *
     * @param  array<string, mixed>|Closure  $options
     */
    public function draftOptions(array|Closure $options): static
    {
        $this->draftOptions = $options;

        return $this;
    }

    /**
     * Kaynak PDF, oluşan kayda "pdf" rolüyle bağlansın (ziyaretçi sayfasında "PDF olarak indir").
     */
    public function attachPdf(bool $attach = true): static
    {
        $options = $this->draftOptions;

        return $this->draftOptions(fn (): array => [...(is_array($options) ? $options : (array) $this->evaluate($options)), 'attach_pdf' => $attach]);
    }

    /**
     * @return array<string, mixed>
     */
    public function getDraftOptions(): array
    {
        $options = $this->evaluate($this->draftOptions);

        return is_array($options) ? $options : [];
    }
}
