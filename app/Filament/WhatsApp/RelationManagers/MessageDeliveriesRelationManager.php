<?php

declare(strict_types=1);

namespace App\Filament\WhatsApp\RelationManagers;

use App\Domain\WhatsApp\DeliveryStatus;
use App\Domain\WhatsApp\TemplateType;
use App\Models\Event;
use App\Models\MessageDelivery;
use App\Models\User;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Etkinlik düzenleme sayfasında "WhatsApp mesajları" sekmesi (İG §4.7.5): etkinliğin bütün mesaj denemeleri
 * (kişi, amaç, deneme, durum, zamanlar, neden). Yalnızca okunur; gönderim işlemleri WhatsAppActions'tadır.
 *
 * D1'in EventResource'una bağlanır: getRelations(): [MessageDeliveriesRelationManager::class]. Event modelinde ilişki
 * yöntemi gerekmez (ilişki burada kurulur; K-D2-09).
 */
class MessageDeliveriesRelationManager extends RelationManager
{
    #[\Override]
    protected static string $relationship = 'messageDeliveries';

    #[\Override]
    protected static ?string $title = 'WhatsApp mesajları';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $ownerRecord instanceof Event && $user instanceof User && $user->can('viewAny', MessageDelivery::class);
    }

    /**
     * @return HasMany<MessageDelivery, Event>
     */
    public function getRelationship(): HasMany
    {
        /** @var Event $event */
        $event = $this->getOwnerRecord();

        return $event->hasMany(MessageDelivery::class, 'event_id');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with('registration'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('registration.full_name')->label('Katılımcı')->searchable()->placeholder('—'),
                TextColumn::make('recipient_masked')->label('Numara')->placeholder('—'),
                TextColumn::make('template_type')->label('Amaç')->badge(),
                TextColumn::make('attempt_group')->label('Deneme'),
                TextColumn::make('status')->label('Durum')->badge(),
                TextColumn::make('error_title')
                    ->label('Neden')
                    ->state(static fn (MessageDelivery $record): ?string => $record->reasonText())
                    ->placeholder('—')
                    ->wrap(),
                TextColumn::make('sent_at')->label('Gönderildi')->dateTime('d.m.Y H:i')->placeholder('—'),
                TextColumn::make('delivered_at')->label('İletildi')->dateTime('d.m.Y H:i')->placeholder('—'),
                TextColumn::make('read_at')->label('Okundu')->dateTime('d.m.Y H:i')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('template_type')->label('Amaç')->options(TemplateType::class),
                SelectFilter::make('status')->label('Durum')->options(DeliveryStatus::class),
            ]);
    }
}
