<?php

declare(strict_types=1);

namespace App\Filament\Resources\Media\Pages;

use App\Domain\Media\FileSize;
use App\Domain\Media\MediaFormat;
use App\Domain\Media\MediaStatus;
use App\Domain\Media\MediaType;
use App\Domain\Media\RejectedUpload;
use App\Filament\Forms\Components\MediaFileUpload;
use App\Filament\Resources\Media\MediaResource;
use App\Support\Media\MediaUploader;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;
use Livewire\Attributes\Url;

final class ListMedia extends ListRecords
{
    public const string LAYOUT_GRID = 'grid';

    public const string LAYOUT_LIST = 'list';

    #[\Override]
    protected static string $resource = MediaResource::class;

    #[\Override]
    protected static ?string $title = 'Medya Kütüphanesi';

    #[\Override]
    protected ?string $subheading = 'Görseller, ses kayıtları ve PDF belgeleri; içeriklerde tekrar kullanılabilir.';

    /** Izgara veya liste görünümü (adres çubuğunda saklanır). */
    #[Url]
    public string $gorunum = self::LAYOUT_GRID;

    public function isGridLayout(): bool
    {
        return $this->gorunum !== self::LAYOUT_LIST;
    }

    public function setLayout(string $layout): void
    {
        $this->gorunum = $layout === self::LAYOUT_LIST ? self::LAYOUT_LIST : self::LAYOUT_GRID;
        $this->resetTable();
    }

    /**
     * @param  list<UploadedFile>  $files
     * @return array{uploaded: int, queued: int, rejected: list<string>}
     */
    public static function storeUploads(array $files, ?string $credit, MediaUploader $uploader): array
    {
        $result = ['uploaded' => 0, 'queued' => 0, 'rejected' => []];

        foreach ($files as $file) {
            try {
                $media = $uploader->uploadFile($file, ['credit' => $credit]);
                $result['uploaded']++;

                if ($media->status === MediaStatus::Pending) {
                    $result['queued']++;
                }
            } catch (RejectedUpload $exception) {
                $result['rejected'][] = MediaUploader::cleanName($file->getClientOriginalName()).': '.$exception->getMessage();
            } finally {
                if (is_file((string) $file->getRealPath())) {
                    @unlink((string) $file->getRealPath());
                }
            }
        }

        return $result;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')
                ->label('Dosya yükle')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->visible(static fn (): bool => MediaResource::canCreate())
                ->modalHeading('Medya yükle')
                ->modalDescription($this->uploadHelp())
                ->modalSubmitActionLabel('Yükle')
                ->schema([
                    MediaFileUpload::make('files')
                        ->label('Dosyalar')
                        ->helperText('Dosyaları buraya sürükleyip bırakın veya seçin; birden çok dosya seçebilirsiniz.')
                        ->multiple()
                        ->appendFiles()
                        ->maxFiles(20)
                        ->acceptedFileTypes(MediaFormat::acceptedMimeTypes())
                        ->panelLayout('grid')
                        ->required(),
                    TextInput::make('credit')
                        ->label('Kaynak / telif (isteğe bağlı)')
                        ->helperText('Yüklenen tüm dosyalara yazılır; sonradan dosya başına değiştirilebilir.')
                        ->maxLength(255),
                ])
                ->action(function (array $data, MediaUploader $uploader): void {
                    abort_unless(MediaResource::canCreate(), 403);

                    $files = array_values(array_filter(
                        is_array($data['files'] ?? null) ? $data['files'] : [],
                        static fn (mixed $file): bool => $file instanceof UploadedFile,
                    ));
                    $credit = is_string($data['credit'] ?? null) && $data['credit'] !== '' ? $data['credit'] : null;

                    $this->notify(self::storeUploads($files, $credit, $uploader));
                    $this->resetTable();
                }),
        ];
    }

    /**
     * @param  array{uploaded: int, queued: int, rejected: list<string>}  $result
     */
    private function notify(array $result): void
    {
        if ($result['uploaded'] > 0) {
            Notification::make()
                ->success()
                ->title($result['uploaded'].' dosya yüklendi.')
                ->body($result['queued'] > 0
                    ? $result['queued'].' büyük dosya arka planda işleniyor; birkaç dakika içinde hazır olur.'
                    : null)
                ->send();
        }

        if ($result['rejected'] !== []) {
            Notification::make()
                ->danger()
                ->title(count($result['rejected']).' dosya yüklenemedi')
                ->body(implode('<br>', array_map(e(...), $result['rejected'])))
                ->persistent()
                ->send();
        }
    }

    private function uploadHelp(): string
    {
        return sprintf(
            'İzinli türler: JPEG, PNG, WebP, AVIF (görsel, en fazla %s), PDF (en fazla %s), MP3 ve M4A (ses, en fazla %s). '
            .'Dosya türü içeriğinden anlaşılır; SVG yüklenemez. Görseller küçültülür, WebP kopyaları üretilir ve konum gibi üst veriler silinir.',
            FileSize::human($this->maxBytes(MediaType::Image)),
            FileSize::human($this->maxBytes(MediaType::Pdf)),
            FileSize::human($this->maxBytes(MediaType::Audio)),
        );
    }

    private function maxBytes(MediaType $type): int
    {
        $value = config('media.max_bytes.'.$type->value);

        return is_numeric($value) ? (int) $value : 0;
    }
}
