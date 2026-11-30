<?php

declare(strict_types=1);

namespace App\Filament\Resources\Books\Pages;

use App\Domain\Blocks\ContentBlocks;
use App\Domain\Blocks\TableOfContents;
use App\Domain\Content\ContentType;
use App\Domain\Kulliyat\BookSections;
use App\Filament\Actions\PreviewAction;
use App\Filament\Resources\Books\BookResource;
use App\Models\Book;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Bir bölümün düzenlenmesi (İG §4.5 bölümlü dijital kitap): uzun risaleler tek bir sayfada yüzlerce blokla
 * açılmasın diye gövde bölüm bölüm düzenlenir. Bölüm başlığı (H2) ve bloklar kaydedilince gövdenin yalnızca bu
 * bölümü değişir (BookSections::replace); sürüm geçmişi, denetim kaydı ve önbellek modelden gelir. Bölüm bu arada
 * başka bir yerde değiştiyse kayıt yazılmaz (parmak izi).
 *
 * @property-read Book $record
 */
class EditBookSection extends EditRecord
{
    #[\Override]
    protected static string $resource = BookResource::class;

    public int $section = 0;

    public string $fingerprint = '';

    public function mount(int|string $record, int|string $section = 0): void
    {
        $this->section = (int) $section;

        parent::mount($record);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('heading')
                ->label('Bölüm başlığı')
                ->helperText('Okuyucudaki içindekiler listesinde görünür.')
                ->required(fn (): bool => $this->section > 0 || $this->isTitledSection())
                ->maxLength(255)
                ->visible(fn (): bool => $this->section > 0 || $this->isTitledSection())
                ->extraInputAttributes(['data-test' => 'bolum-basligi-duzenle']),
            ContentBlocks::make('blocks', sectionFootnotes: true)
                ->label('Bölüm metni')
                ->helperText('Paragraf, maddeli liste, Arapça metin, kaynaklı alıntı, beyit, dipnot, imza ve görsel. Araya "H2" bölüm başlığı eklerseniz bölüm o noktadan ikiye ayrılır. Dipnot numaraları: Numara yalnızca bu bölümde geçerlidir (her bölüm 1\'den başlayabilir).'),
        ])->columns(1);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Bölüm: '.$this->sectionLabel();
    }

    public function getBreadcrumb(): string
    {
        return $this->sectionLabel();
    }

    /**
     * @return array<string>
     */
    public function getBreadcrumbs(): array
    {
        return [
            BookResource::getUrl('index') => BookResource::getBreadcrumb(),
            BookResource::getUrl('edit', ['record' => $this->record]) => $this->record->title,
            $this->getBreadcrumb(),
        ];
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToBook')
                ->label('Esere dön')
                ->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')
                ->url(fn (): string => BookResource::getUrl('edit', ['record' => $this->record]))
                ->extraAttributes(['data-test' => 'esere-don']),
            PreviewAction::make()
                ->previewUrlUsing(fn (?Model $record): ?string => ($url = PreviewAction::make()->previewType(ContentType::Eser)->getPreviewUrl($record)) === null ? null : $url.$this->anchor()),
            Action::make('moveUp')
                ->label('Yukarı taşı')
                ->icon(Heroicon::OutlinedArrowUp)
                ->color('gray')
                ->authorize('update')
                ->visible(fn (): bool => BookSections::canMove(BookSections::split($this->record->body), $this->section, -1))
                ->action(fn () => $this->move(-1)),
            Action::make('moveDown')
                ->label('Aşağı taşı')
                ->icon(Heroicon::OutlinedArrowDown)
                ->color('gray')
                ->authorize('update')
                ->visible(fn (): bool => BookSections::canMove(BookSections::split($this->record->body), $this->section, 1))
                ->action(fn () => $this->move(1)),
            Action::make('deleteSection')
                ->label('Bölümü sil')
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading(fn (): string => '"'.$this->sectionLabel().'" bölümünü sil')
                ->modalDescription(fn (): string => '"'.$this->sectionLabel().'" bölümünün başlığı ve metni gövdeden çıkarılır. Gerekirse sürüm geçmişinden geri alınabilir.')
                ->authorize('update')
                ->action(function () {
                    $this->ensureSectionUnchanged();
                    $this->record->body = BookSections::remove($this->record->body, $this->section);
                    $this->record->save();

                    Notification::make()->success()->title('Bölüm silindi')->send();

                    return $this->redirect(BookResource::getUrl('edit', ['record' => $this->record]));
                })
                ->extraAttributes(['data-test' => 'bolum-sil']),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $section = $this->currentSection();
        $this->fingerprint = BookSections::fingerprint($section);

        return ['heading' => $section['title'], 'blocks' => $section['blocks']];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Book $record */
        $this->ensureSectionUnchanged($record);

        try {
            $record->body = BookSections::replace($record->body, $this->section, is_string($data['heading'] ?? null) ? $data['heading'] : null, $data['blocks'] ?? []);
        } catch (InvalidArgumentException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
            $this->halt();
        }

        $record->save();

        $this->fingerprint = BookSections::fingerprint(BookSections::split($record->body)[$this->section] ?? ['title' => null, 'blocks' => []]);

        return $record;
    }

    /**
     * Sayfa açıldığından beri bölüm başka bir yerden değiştiyse (başka bir editör taşıdı, sildi veya düzenledi)
     * kaydetme, taşıma ve silme yapılmaz: aynı sıra numarası artık başka bir bölümü gösterebilir.
     */
    private function ensureSectionUnchanged(?Book $record = null): void
    {
        $record ??= $this->record;
        $record->refresh();
        $sections = BookSections::split($record->body);

        if (isset($sections[$this->section]) && BookSections::fingerprint($sections[$this->section]) === $this->fingerprint) {
            return;
        }

        Notification::make()
            ->danger()
            ->title('Bölüm bu arada değişti')
            ->body('Metin başka bir yerden güncellendi. Sayfayı yenileyip değişikliğinizi yeniden yapın.')
            ->persistent()
            ->send();

        $this->halt();
    }

    private function move(int $direction): void
    {
        $this->ensureSectionUnchanged();
        $this->record->body = BookSections::move($this->record->body, $this->section, $direction);
        $this->record->save();

        $this->redirect(self::getUrl(['record' => $this->record, 'section' => $this->section + ($direction < 0 ? -1 : 1)]));
    }

    /**
     * @return array{title: string|null, blocks: list<array{type: string, data: array<string, mixed>}>}
     */
    private function currentSection(): array
    {
        $sections = BookSections::split($this->record->body);

        abort_unless(isset($sections[$this->section]), 404);

        return $sections[$this->section];
    }

    private function isTitledSection(): bool
    {
        return (BookSections::split($this->record->body)[$this->section]['title'] ?? null) !== null;
    }

    private function sectionLabel(): string
    {
        $title = BookSections::split($this->record->body)[$this->section]['title'] ?? null;

        return $title ?? 'Giriş (başlıksız)';
    }

    /**
     * Önizlemede bu bölüme kaydıran çapa (içindekilerle aynı kimlik).
     */
    private function anchor(): string
    {
        $sections = BookSections::split($this->record->body);

        if (($sections[$this->section]['title'] ?? null) === null) {
            return '';
        }

        $position = count(array_filter(array_slice($sections, 0, $this->section), static fn (array $section): bool => $section['title'] !== null));
        $entries = TableOfContents::fromBlocks($this->record->body);

        return isset($entries[$position]) ? '#'.$entries[$position]->id : '';
    }
}
