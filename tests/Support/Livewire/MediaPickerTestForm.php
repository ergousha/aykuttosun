<?php

declare(strict_types=1);

namespace Tests\Support\Livewire;

use App\Domain\Media\MediaRole;
use App\Filament\Forms\Components\MediaPicker;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Livewire\Component;
use Tests\Support\Models\TestArticle;

/**
 * Yalnızca test: içerik formunda MediaPicker kullanımı (Dalga C modüllerinin kalıbı).
 *
 * @property-read Schema $form
 */
final class MediaPickerTestForm extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public TestArticle $record;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(TestArticle $record): void
    {
        $this->record = $record;
        // Düzenleme sayfası gibi: kayıt verisiyle doldurulunca bağlar ilişkiden yüklenir.
        $this->form->fill($record->attributesToArray());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                MediaPicker::make('cover')->role(MediaRole::Cover),
                MediaPicker::make('gallery')->role(MediaRole::Image)->label('Galeri'),
                MediaPicker::make('audio')->role(MediaRole::Audio),
            ])
            ->statePath('data')
            ->model($this->record);
    }

    public function save(): void
    {
        $this->form->getState();
        $this->form->saveRelationships();
    }

    public function render(): string
    {
        return '<div>{{ $this->form }} <x-filament-actions::modals /></div>';
    }
}
