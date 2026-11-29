<?php

declare(strict_types=1);

namespace App\Filament\Resources\Sayings;

use App\Domain\Publishing\ContentStatus;
use App\Domain\Sayings\ImportLine;
use App\Domain\Sayings\SayingImport;
use App\Models\Saying;
use App\Support\Sayings\SayingDuplicates;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Sözler › "Toplu içe aktar" (İG §4.4, TG §9.3): 1) yapıştırılan metin (her satıra bir söz) ve/veya CSV dosyası,
 * 2) mükerrer işaretli önizleme: havuzdaki sözlere ve aynı aktarımdaki önceki satırlara benzeyenler işaretli ve
 * seçilmemiş gelir, editör isterse yine de seçer (TG-APP-11, K-C4-05). Seçilenler sona eklenir.
 */
final class SayingImportAction
{
    public static function make(): Action
    {
        return Action::make('import')
            ->label('Toplu içe aktar')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->color('gray')
            ->modalHeading('Toplu söz içe aktarma')
            ->modalSubmitActionLabel('Seçilenleri ekle')
            ->modalSubmitAction(static fn (Action $action): Action => $action->extraAttributes(['data-test' => 'toplu-aktar-onay']))
            ->modifyWizardUsing(static fn (Wizard $wizard): Wizard => $wizard->nextAction(
                static fn (Action $action): Action => $action->extraAttributes(['data-test' => 'toplu-aktar-ileri']),
            ))
            ->authorize('create')
            ->steps([
                Step::make('Sözler')
                    ->description('Her satıra bir söz yapıştırın veya CSV dosyası seçin.')
                    ->schema([
                        Textarea::make('lines')
                            ->label('Sözler (her satıra bir söz)')
                            ->rows(10)
                            ->helperText('Boş satırlar, baştaki madde işaretleri ("- ", "1. ") ve sözü saran tırnaklar atılır.')
                            ->requiredWithout('csv')
                            ->validationMessages(['required_without' => 'Söz yapıştırın veya bir CSV dosyası seçin.'])
                            ->extraInputAttributes(['data-test' => 'toplu-sozler']),
                        FileUpload::make('csv')
                            ->label('CSV dosyası')
                            ->helperText('UTF-8; ayraç virgül, noktalı virgül veya sekme. "metin" ya da "söz" başlıklı sütun, yoksa ilk sütun okunur.')
                            ->storeFiles(false)
                            ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])
                            ->maxSize(1024),
                    ])
                    ->afterValidation(static function (Get $get, Set $set): void {
                        $preview = self::preview($get('lines'), $get('csv'));
                        $set('selected', array_values(array_map(
                            static fn (int $index): string => (string) $index,
                            array_keys(array_filter($preview, static fn (ImportLine $line): bool => ! $line->isDuplicate())),
                        )));
                    }),
                Step::make('Önizleme')
                    ->description('İşaretli (benzer) sözler seçilmemiş gelir; isterseniz yine de seçebilirsiniz.')
                    ->schema([
                        CheckboxList::make('selected')
                            ->label('Eklenecek sözler')
                            ->options(static fn (Get $get): array => array_map(static fn (ImportLine $line): string => $line->text, self::preview($get('lines'), $get('csv'))))
                            ->descriptions(static fn (Get $get): array => array_map(
                                static fn (ImportLine $line): string => $line->label().' — '.($line->warning() ?? 'yeni'),
                                self::preview($get('lines'), $get('csv')),
                            ))
                            ->bulkToggleable()
                            ->required()
                            ->validationMessages(['required' => 'En az bir söz seçin.'])
                            ->extraAttributes(['data-test' => 'toplu-onizleme']),
                        Select::make('status')
                            ->label('Durum')
                            ->options([ContentStatus::Published->value => 'Hemen yayımla', ContentStatus::Draft->value => 'Taslak olarak ekle'])
                            ->default(ContentStatus::Published->value)
                            ->selectablePlaceholder(false)
                            ->required(),
                    ]),
            ])
            ->action(static function (array $data): void {
                $preview = self::preview($data['lines'] ?? null, $data['csv'] ?? null);
                $status = ContentStatus::tryFrom((string) ($data['status'] ?? '')) ?? ContentStatus::Draft;
                $added = 0;

                DB::transaction(static function () use ($data, $preview, $status, &$added): void {
                    foreach ((array) ($data['selected'] ?? []) as $index) {
                        $line = $preview[(int) $index] ?? null;

                        if ($line instanceof ImportLine) {
                            Saying::query()->create(['text' => $line->text, 'status' => $status]);
                            $added++;
                        }
                    }
                });

                Notification::make()->success()->title($added.' söz eklendi')->send();
            })
            ->extraAttributes(['data-test' => 'soz-toplu-aktar']);
    }

    /**
     * @return list<ImportLine>
     */
    public static function preview(mixed $lines, mixed $csvState): array
    {
        $csv = self::csvContent($csvState);
        $parsed = [...SayingImport::fromText(is_string($lines) ? $lines : ''), ...($csv === '' ? [] : SayingImport::fromSource(SayingImport::fromCsv($csv), 'CSV'))];

        return app(SayingDuplicates::class)->preview(array_slice($parsed, 0, SayingImport::MAX_LINES));
    }

    private static function csvContent(mixed $state): string
    {
        $files = is_array($state) ? $state : [$state];
        $content = '';

        foreach ($files as $file) {
            if (is_string($file) && str_starts_with($file, 'livewire-file:')) {
                $file = TemporaryUploadedFile::createFromLivewire($file);
            }

            if ($file instanceof TemporaryUploadedFile && $file->exists()) {
                $content .= $file->get()."\n";
            }
        }

        return trim($content);
    }
}
