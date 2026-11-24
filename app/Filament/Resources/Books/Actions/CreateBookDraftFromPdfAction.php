<?php

declare(strict_types=1);

namespace App\Filament\Resources\Books\Actions;

use App\Domain\Content\ContentType;
use App\Filament\Content\CreateDraftFromPdfAction;
use App\Filament\Resources\Books\BookResource;
use App\Models\BookSeries;
use Filament\Forms\Components\Select;

/**
 * "PDF'ten bölümlü taslak" (İG §4.5, TG-APP-09): C0'ın işlemi + seri seçimi (varsayılan: sıradaki ilk seri).
 * Book::createDraftFromPdf() PDF'teki bölüm başlıklarını H2 bölümlere çevirir; numara serideki sıradaki boş
 * numaradır, durum her zaman Taslak'tır. Kaynak PDF esere "PDF olarak indir" dosyası olarak bağlanır.
 */
class CreateBookDraftFromPdfAction extends CreateDraftFromPdfAction
{
    protected function setUp(): void
    {
        parent::setUp();

        // PDF seçim kutusu ve onun `pdf-taslak-dosya` adı üst sınıftan gelir (K-C2-10); yalnızca seri seçimi eklenir.
        $pdfField = is_array($this->schema) ? $this->schema : [];

        $this->label('PDF\'ten bölümlü taslak')
            ->modalHeading('PDF\'ten bölümlü taslak')
            ->modalDescription('PDF\'teki metin bölüm başlıkları, paragraflar, listeler ve dipnotlarla TASLAK eser olarak eklenir; bölüm başlıkları içindekilerde görünür. Yayımlanmaz. Hazır olunca bildirimlerde "Taslağı aç" bağlantısı görünür (bir iki dakika sürebilir).')
            ->schema([
                ...$pdfField,
                Select::make('series_id')
                    ->label('Seri')
                    ->options(static fn (): array => BookSeries::query()->ordered()->pluck('title', 'id')->all())
                    ->default(static fn (): ?int => BookResource::defaultSeriesId())
                    ->required()
                    ->helperText('Taslak bu serinin sıradaki numarasıyla eklenir.')
                    ->extraInputAttributes(['data-test' => 'pdf-taslak-seri']),
            ])
            ->contentType(ContentType::Eser)
            ->draftOptions(static fn (array $data): array => ['series_id' => is_numeric($data['series_id'] ?? null) ? (int) $data['series_id'] : null])
            ->attachPdf();
    }
}
