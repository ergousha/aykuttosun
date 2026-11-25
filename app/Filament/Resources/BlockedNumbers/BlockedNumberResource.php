<?php

declare(strict_types=1);

namespace App\Filament\Resources\BlockedNumbers;

use App\Domain\Events\InvalidPhoneNumber;
use App\Domain\Events\PhoneNumber;
use App\Filament\NavigationGroup;
use App\Filament\Resources\BlockedNumbers\Pages\CreateBlockedNumber;
use App\Filament\Resources\BlockedNumbers\Pages\EditBlockedNumber;
use App\Filament\Resources\BlockedNumbers\Pages\ListBlockedNumbers;
use App\Models\BlockedNumber;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Etkinlikler › Engellenenler (İG §4.7.3; docs/kararlar.md K-D1-06): kurallara uymayan numaralar. Bu numaralardan gelen
 * yeni talepler otomatik "Reddedildi" açılır (ziyaretçi fark etmez) ve bu numaralara WhatsApp mesajı gönderilmez
 * (MessagingGate). Numara hangi biçimde yazılırsa yazılsın E.164'e çevrilir. Editör ve Admin yönetir.
 */
class BlockedNumberResource extends Resource
{
    #[\Override]
    protected static ?string $model = BlockedNumber::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Events;

    #[\Override]
    protected static ?string $navigationLabel = 'Engellenenler';

    #[\Override]
    protected static ?int $navigationSort = 40;

    #[\Override]
    protected static ?string $modelLabel = 'Engellenen numara';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Engellenen numaralar';

    #[\Override]
    protected static ?string $slug = 'engellenenler';

    #[\Override]
    protected static bool $isGloballySearchable = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('phone_e164')
                ->label('Telefon numarası')
                ->required()
                ->tel()
                ->maxLength(PhoneNumber::MAX_INPUT_LENGTH)
                ->placeholder('0555 000 00 01 veya +49 151 2345 6789')
                ->formatStateUsing(static fn (?string $state): ?string => PhoneNumber::tryParse($state)?->international() ?? $state)
                ->dehydrateStateUsing(static fn (?string $state): ?string => PhoneNumber::tryParse($state)?->e164() ?? $state)
                ->rule(static fn (?BlockedNumber $record): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    try {
                        $phone = PhoneNumber::parse(is_string($value) ? $value : '');
                    } catch (InvalidPhoneNumber $exception) {
                        $fail($exception->getMessage());

                        return;
                    }

                    if (BlockedNumber::query()->forPhone($phone)->when($record instanceof BlockedNumber, static fn (Builder $query): Builder => $query->whereKeyNot($record?->id))->exists()) {
                        $fail('Bu numara zaten engellenmiş.');
                    }
                })
                ->extraInputAttributes(['data-test' => 'engel-alan-telefon']),
            TextInput::make('reason')
                ->label('Neden (yalnızca panelde görünür)')
                ->maxLength(255),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('phone_e164')
                    ->label('Numara')
                    ->formatStateUsing(static fn (?string $state): string => PhoneNumber::tryParse($state)?->international() ?? (string) $state)
                    ->searchable(query: static function (Builder $query, string $search): Builder {
                        $phone = PhoneNumber::tryParse($search);
                        $digits = (string) preg_replace('/\D+/', '', $search);

                        return $query->where(static fn (Builder $inner): Builder => $inner
                            ->when($phone instanceof PhoneNumber, static fn (Builder $q): Builder => $q->orWhere('phone_e164', $phone?->e164()))
                            ->when(strlen($digits) >= 4, static fn (Builder $q): Builder => $q->orWhere('phone_e164', 'like', '%'.$digits.'%'))
                            ->orWhere('reason', 'like', '%'.trim($search).'%'));
                    }),
                TextColumn::make('reason')->label('Neden')->placeholder('—')->wrap(),
                TextColumn::make('blocker.name')->label('Ekleyen')->placeholder('—'),
                TextColumn::make('created_at')->label('Tarih')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()->label('Engeli kaldır')])
            ->toolbarActions([DeleteBulkAction::make()->label('Seçilenlerin engelini kaldır')])
            ->defaultSort('created_at', 'desc')
            // Telefon "0555 000 00 01" gibi boşluklu yazılır; kelimelere bölünmeden tek ifade aranır.
            ->splitSearchTerms(false);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBlockedNumbers::route('/'),
            'create' => CreateBlockedNumber::route('/create'),
            'edit' => EditBlockedNumber::route('/{record}/edit'),
        ];
    }
}
