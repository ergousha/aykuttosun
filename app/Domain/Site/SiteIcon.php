<?php

declare(strict_types=1);

namespace App\Domain\Site;

use Filament\Support\Contracts\HasLabel;

/**
 * Eski sitenin satır içi SVG simgeleri (legacy assets/app.js "I" nesnesi ve şablondaki simgeler). Çizim stili
 * site.css'teki "svg{fill:none;stroke:currentColor…}" kuralından gelir; işaretleme sabittir (kullanıcı girdisi
 * içermez). Blade: {!! $icon->svg() !!} veya @include('site.partials.icon', ['icon' => SiteIcon::Share]).
 */
enum SiteIcon: string implements HasLabel
{
    case Home = 'home';
    case Play = 'play';
    case PlayTriangle = 'play-triangle';
    case Document = 'document';
    case Quote = 'quote';
    case Menu = 'menu';
    case Close = 'close';
    case Moon = 'moon';
    case Download = 'download';
    case Share = 'share';
    case Copy = 'copy';
    case Minus = 'minus';
    case Plus = 'plus';
    case Arrow = 'arrow';
    case Chevron = 'chevron';
    case External = 'external';
    case Book = 'book';
    case Pen = 'pen';
    case Feather = 'feather';
    case Mic = 'mic';
    case Calendar = 'calendar';
    case Shuffle = 'shuffle';
    case IosShare = 'ios-share';
    case Dots = 'dots';
    case PlusSquare = 'plus-square';
    case QrCode = 'qr-code';
    case Phone = 'phone';
    case Mail = 'mail';
    case WhatsApp = 'whatsapp';
    case Instagram = 'instagram';
    case Facebook = 'facebook';
    case TikTok = 'tiktok';
    case YouTube = 'youtube';
    case Telegram = 'telegram';
    case X = 'x';
    case Headphones = 'headphones';
    case Search = 'search';
    case Heart = 'heart';
    case Newspaper = 'newspaper';

    public function getLabel(): string
    {
        return match ($this) {
            self::Home => 'Ev (Ana Sayfa)',
            self::Play => 'Oynat (Sohbetler)',
            self::PlayTriangle => 'Oynat üçgeni',
            self::Document => 'Belge (Yazılar)',
            self::Quote => 'Tırnak (Sözler)',
            self::Menu => 'Menü',
            self::Close => 'Kapat',
            self::Moon => 'Ay (tema)',
            self::Download => 'İndir',
            self::Share => 'Paylaş',
            self::Copy => 'Kopyala',
            self::Minus => 'Eksi',
            self::Plus => 'Artı',
            self::Arrow => 'Ok',
            self::Chevron => 'Sağ ok',
            self::External => 'Dış bağlantı',
            self::Book => 'Kitap',
            self::Pen => 'Kalem',
            self::Feather => 'Tüy kalem',
            self::Mic => 'Mikrofon (Podcast)',
            self::Calendar => 'Takvim (Etkinlikler)',
            self::Shuffle => 'Karıştır',
            self::IosShare => 'iOS paylaş',
            self::Dots => 'Üç nokta',
            self::PlusSquare => 'Ana ekrana ekle',
            self::QrCode => 'QR kod',
            self::Phone => 'Telefon',
            self::Mail => 'E-posta',
            self::WhatsApp => 'WhatsApp',
            self::Instagram => 'Instagram',
            self::Facebook => 'Facebook',
            self::TikTok => 'TikTok',
            self::YouTube => 'YouTube',
            self::Telegram => 'Telegram',
            self::X => 'X (Twitter)',
            self::Headphones => 'Kulaklık (Sesli Dinle)',
            self::Search => 'Ara (Büyüteç)',
            self::Heart => 'Kalp (Beğen)',
            self::Newspaper => 'Gazete / Dergi (Basında Yayımlananlar)',
        };
    }

    /**
     * Tam <svg> öğesi (dekoratif: aria-hidden). Erişilebilir ad, simgeyi saran düğmenin aria-label'ındadır.
     */
    public function svg(): string
    {
        return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">'.$this->paths().'</svg>';
    }

    public function paths(): string
    {
        return match ($this) {
            self::Home => '<path d="M3 11 12 4l9 7v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
            self::Play => '<path d="M5 4h14a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1z"/><path d="m10 9 5 3-5 3z"/>',
            // Eski sitenin ana sayfa düğmesi ve kart simgesi (çerçevesiz üçgen).
            self::PlayTriangle => '<path d="M7 4v16l13-8z"/>',
            self::Document => '<path d="M4 5a2 2 0 0 1 2-2h9l5 5v11a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2z"/><path d="M8 12h8M8 16h6"/>',
            self::Quote => '<path d="M7 7h4v4c0 3-2 5-4 6M15 7h4v4c0 3-2 5-4 6"/>',
            self::Menu => '<path d="M4 7h16M4 12h16M4 17h16"/>',
            self::Close => '<path d="M6 6l12 12M18 6 6 18"/>',
            self::Moon => '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>',
            self::Download => '<path d="M12 3v12m0 0-4-4m4 4 4-4M5 21h14"/>',
            self::Share => '<circle cx="18" cy="5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="19" r="2.5"/><path d="m8.2 10.8 7.6-4.4M8.2 13.2l7.6 4.4"/>',
            self::Copy => '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3"/>',
            self::Minus => '<path d="M5 12h14"/>',
            self::Plus => '<path d="M12 5v14M5 12h14"/>',
            self::Arrow => '<path d="M5 12h14M13 6l6 6-6 6"/>',
            self::Chevron => '<path d="m9 6 6 6-6 6"/>',
            self::External => '<path d="M14 4h6v6M20 4 10 14M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
            self::Book => '<path d="M4 5a2 2 0 0 1 2-2h13v16H6a2 2 0 0 0-2 2z"/><path d="M4 19V5M9 7h6"/>',
            self::Pen => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13 7 4 4"/>',
            self::Feather => '<path d="M20 4C10 4 6 10 5 19M20 4c0 8-5 12-12 12M9 12h6"/>',
            self::Mic => '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/>',
            self::Calendar => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
            self::Shuffle => '<path d="M16 3h5v5M4 20 21 3M21 16v5h-5M15 15l6 6M4 4l5 5"/>',
            self::IosShare => '<path d="M12 3v12M8 7l4-4 4 4"/><path d="M6 11H5a1 1 0 0 0-1 1v8a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-8a1 1 0 0 0-1-1h-1"/>',
            self::Dots => '<circle cx="12" cy="5" r="1.4"/><circle cx="12" cy="12" r="1.4"/><circle cx="12" cy="19" r="1.4"/>',
            self::PlusSquare => '<rect x="4" y="4" width="16" height="16" rx="3"/><path d="M12 8v8M8 12h8"/>',
            self::QrCode => '<rect x="4" y="4" width="6" height="6" rx="1"/><rect x="14" y="4" width="6" height="6" rx="1"/><rect x="4" y="14" width="6" height="6" rx="1"/><path d="M14 14h2v2h-2zM18 14h2M14 18h2M18 18h2v2"/>',
            self::Phone => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a1 1 0 0 1-1 1A16 16 0 0 1 4 5a1 1 0 0 1 1-1"/>',
            self::Mail => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
            self::WhatsApp => '<path d="M4 20l1.3-3.8A8 8 0 1 1 8 19z"/><path d="M9 9.5c0 3 2.5 5.5 5.5 5.5l1-1.5-2-1-1 .8a4 4 0 0 1-1.8-1.8l.8-1-1-2z"/>',
            self::Instagram => '<rect x="4" y="4" width="16" height="16" rx="5"/><circle cx="12" cy="12" r="3.5"/><circle cx="16.8" cy="7.2" r=".6"/>',
            self::Facebook => '<path d="M14 8h3V4h-3a4 4 0 0 0-4 4v3H7v4h3v6h4v-6h3l1-4h-4V8z"/>',
            self::TikTok => '<path d="M14 4v10.5a3.5 3.5 0 1 1-3.5-3.5M14 4c.5 2.5 2.5 4 5 4"/>',
            self::YouTube => '<rect x="3" y="6" width="18" height="12" rx="4"/><path d="m10.5 9.5 4 2.5-4 2.5z"/>',
            self::Telegram => '<path d="M21 4 3 11l6 2 2 6 3-4 5 4z"/><path d="m9 13 8-6"/>',
            self::X => '<path d="M4 4l16 16M20 4 4 20"/>',
            // "Sesli Dinle" (K-C0-02); eski sitede ses oynatıcı yoktu, çizim dili diğer simgelerle aynı.
            self::Headphones => '<path d="M4 15v-3a8 8 0 0 1 16 0v3"/><rect x="3" y="14" width="4" height="7" rx="1.5"/><rect x="17" y="14" width="4" height="7" rx="1.5"/>',
            self::Search => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
            self::Heart => '<path d="M12 20.5 4.9 13.8a4.8 4.8 0 0 1 6.8-6.8L12 7.3l.3-.3a4.8 4.8 0 0 1 6.8 6.8z"/>',
            self::Newspaper => '<path d="M4 5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2z"/><path d="M18 8h2a1 1 0 0 1 1 1v10a2 2 0 0 1-2 2h-1"/><path d="M8 7h6v4H8zM8 14h6M8 17h4"/>',
        };
    }
}
