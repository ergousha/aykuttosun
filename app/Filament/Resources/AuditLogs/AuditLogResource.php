<?php

declare(strict_types=1);

namespace App\Filament\Resources\AuditLogs;

use App\Domain\Audit\AuditAction;
use App\Filament\NavigationGroup;
use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Models\AuditLog;
use App\Models\User;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Denetim Kaydı (TG-SEC-06): salt okunur liste, yalnızca Yönetici (App\Policies\AuditLogPolicy).
 * Kullanıcıya, işleme ve tarih aralığına göre süzülür. Tarih süzgeci gösterim saat dilimindedir
 * (Europe/Istanbul); kayıtlar UTC'dir.
 */
class AuditLogResource extends Resource
{
    #[\Override]
    protected static ?string $model = AuditLog::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Administration;

    #[\Override]
    protected static ?int $navigationSort = 20;

    /** Denetim kayıtları genel aramada yok (başlığı olmayan salt okunur kayıt; liste ekranında aranır, K-CD2-01). */
    #[\Override]
    protected static bool $isGloballySearchable = false;

    #[\Override]
    protected static ?string $modelLabel = 'denetim kaydı';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Denetim Kaydı';

    #[\Override]
    protected static ?string $navigationLabel = 'Denetim Kaydı';

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(2)->schema([
                TextEntry::make('created_at')->label('Zaman')->dateTime('d.m.Y H:i:s'),
                TextEntry::make('user_name')->label('Kullanıcı')->placeholder('Bilinmeyen hesap'),
                TextEntry::make('action')->label('İşlem')->badge(),
                TextEntry::make('target')->label('Hedef')
                    ->state(fn (AuditLog $record): ?string => AuditLogPresenter::target($record))
                    ->placeholder('—'),
                TextEntry::make('details')->label('Ayrıntı')
                    ->state(fn (AuditLog $record): ?string => AuditLogPresenter::summary($record))
                    ->placeholder('—')
                    ->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label('Zaman')
                    ->dateTime('d.m.Y H:i:s')
                    ->sortable(),
                TextColumn::make('user_name')
                    ->label('Kullanıcı')
                    ->placeholder('Bilinmeyen hesap')
                    ->searchable(),
                TextColumn::make('action')
                    ->label('İşlem')
                    ->badge(),
                TextColumn::make('target')
                    ->label('Hedef')
                    ->state(fn (AuditLog $record): ?string => AuditLogPresenter::target($record))
                    ->placeholder('—'),
                TextColumn::make('details')
                    ->label('Ayrıntı')
                    ->state(fn (AuditLog $record): ?string => AuditLogPresenter::summary($record))
                    ->placeholder('—')
                    ->wrap()
                    ->limit(80),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('user_id')
                    ->label('Kullanıcı')
                    ->options(fn (): array => User::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable(),
                SelectFilter::make('action')
                    ->label('İşlem')
                    ->options(AuditAction::class)
                    ->multiple(),
                Filter::make('created_at')
                    ->label('Tarih')
                    ->schema([
                        DatePicker::make('from')->label('Başlangıç'),
                        DatePicker::make('until')->label('Bitiş'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => self::filterByDate($query, $data))
                    ->indicateUsing(fn (array $data): array => AuditLogPresenter::dateIndicators($data)),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->paginated([25, 50, 100]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuditLogs::route('/'),
        ];
    }

    /**
     * @param  Builder<AuditLog>  $query
     * @param  array<string, mixed>  $data
     * @return Builder<AuditLog>
     */
    private static function filterByDate(Builder $query, array $data): Builder
    {
        $timezone = config('app.display_timezone');
        $timezone = is_string($timezone) ? $timezone : 'Europe/Istanbul';

        if (is_string($data['from'] ?? null) && $data['from'] !== '') {
            $query->where('created_at', '>=', Carbon::parse($data['from'], $timezone)->startOfDay()->utc());
        }

        if (is_string($data['until'] ?? null) && $data['until'] !== '') {
            $query->where('created_at', '<=', Carbon::parse($data['until'], $timezone)->endOfDay()->utc());
        }

        return $query;
    }
}
