<?php

declare(strict_types=1);

namespace App\Filament\Resources\BlockedEmails;

use App\Domain\Members\InvalidMemberEmail;
use App\Domain\Members\MemberEmail;
use App\Filament\NavigationGroup;
use App\Filament\Resources\BlockedEmails\Pages\CreateBlockedEmail;
use App\Filament\Resources\BlockedEmails\Pages\EditBlockedEmail;
use App\Filament\Resources\BlockedEmails\Pages\ListBlockedEmails;
use App\Models\BlockedEmail;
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
 * Etkinlikler › Engellenen E-postalar (#64): engellenen e-posta adresleriyle yeni üyelik kaydı veya giriş
 * yapılamaz. E-posta her yazımda küçük harfe normalleştirilir. Editör ve Admin yönetir.
 */
class BlockedEmailResource extends Resource
{
    #[\Override]
    protected static ?string $model = BlockedEmail::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelopeOpen;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Events;

    #[\Override]
    protected static ?string $navigationLabel = 'Engellenen E-postalar';

    #[\Override]
    protected static ?int $navigationSort = 45;

    #[\Override]
    protected static ?string $modelLabel = 'Engellenen e-posta';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Engellenen e-postalar';

    #[\Override]
    protected static ?string $slug = 'engellenen-epostalar';

    #[\Override]
    protected static bool $isGloballySearchable = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('email')
                ->label('E-posta adresi')
                ->required()
                ->trim()
                ->maxLength(MemberEmail::MAX_LENGTH)
                ->dehydrateStateUsing(static fn (?string $state): ?string => MemberEmail::tryParse($state)?->value() ?? $state)
                ->rule(static fn (?BlockedEmail $record): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    try {
                        $email = MemberEmail::parse(is_string($value) ? $value : '');
                    } catch (InvalidMemberEmail $exception) {
                        $fail($exception->getMessage());

                        return;
                    }

                    if (BlockedEmail::query()->forEmail($email)->when($record instanceof BlockedEmail, static fn (Builder $query): Builder => $query->whereKeyNot($record?->id))->exists()) {
                        $fail('Bu e-posta adresi zaten engellenmiş.');
                    }
                })
                ->extraInputAttributes(['data-test' => 'engel-alan-eposta']),
            TextInput::make('reason')
                ->label('Neden (yalnızca panelde görünür)')
                ->maxLength(255)
                ->extraInputAttributes(['data-test' => 'engel-alan-eposta-neden']),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('email')
                    ->label('E-posta')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('reason')
                    ->label('Neden')
                    ->placeholder('—')
                    ->wrap()
                    ->searchable(),
                TextColumn::make('blocker.name')
                    ->label('Ekleyen')
                    ->placeholder('—'),
                TextColumn::make('created_at')
                    ->label('Tarih')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->label('Engeli kaldır'),
            ])
            ->toolbarActions([
                DeleteBulkAction::make()->label('Seçilenlerin engelini kaldır'),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBlockedEmails::route('/'),
            'create' => CreateBlockedEmail::route('/create'),
            'edit' => EditBlockedEmail::route('/{record}/edit'),
        ];
    }
}
