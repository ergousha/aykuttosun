<?php

declare(strict_types=1);

namespace App\Filament\Resources\ContactChannels\Schemas;

use App\Domain\Site\ContactChannelType;
use App\Domain\Site\ContactGroup;
use App\Rules\SafeLinkUrl;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class ContactChannelForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('group')
                            ->label('Sütun')
                            ->options(ContactGroup::class)
                            ->default(ContactGroup::School->value)
                            ->required()
                            ->native(false)
                            ->helperText('İletişim sayfasında hangi sütunda gösterileceği.')
                            ->extraAttributes(['data-test' => 'contact-channel-group']),
                        Select::make('type')
                            ->label('Tür')
                            ->options(ContactChannelType::class)
                            ->required()
                            ->live()
                            ->native(false)
                            ->helperText('Simgeyi ve rengi belirler.')
                            ->extraAttributes(['data-test' => 'contact-channel-type']),
                        TextInput::make('label')
                            ->label('Başlık')
                            ->required()
                            ->maxLength(120)
                            ->placeholder('Instagram')
                            ->extraInputAttributes(['data-test' => 'contact-channel-label']),
                        TextInput::make('handle')
                            ->label('Kısa metin')
                            ->maxLength(255)
                            ->placeholder('@tefekkurdeniziirfanokulu')
                            ->helperText('Kartta başlığın altında görünür: numara, @hesap veya e-posta adresi.')
                            ->extraInputAttributes(['data-test' => 'contact-channel-handle']),
                        TextInput::make('url')
                            ->label('Bağlantı')
                            ->maxLength(500)
                            ->columnSpanFull()
                            ->placeholder('https://www.instagram.com/…')
                            ->rule(new SafeLinkUrl)
                            ->required(fn (Get $get): bool => ! in_array(
                                $get('type') instanceof ContactChannelType ? $get('type') : ContactChannelType::tryFrom((string) $get('type')),
                                [ContactChannelType::Phone, ContactChannelType::Email, ContactChannelType::WhatsApp],
                                true,
                            ))
                            ->helperText('Telefon, WhatsApp ve e-postada boş bırakılırsa kısa metinden oluşturulur (tel:, wa.me, mailto:).')
                            ->extraInputAttributes(['data-test' => 'contact-channel-url']),
                        Toggle::make('show_in_footer')
                            ->label('Sayfa altında göster')
                            ->extraAttributes(['data-test' => 'contact-channel-footer']),
                        Toggle::make('is_active')
                            ->label('Yayında')
                            ->default(true)
                            ->extraAttributes(['data-test' => 'contact-channel-active']),
                    ]),
            ]);
    }
}
