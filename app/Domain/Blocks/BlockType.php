<?php

declare(strict_types=1);

namespace App\Domain\Blocks;

use Filament\Support\Contracts\HasLabel;

/**
 * İçerik bloğu türleri (docs/uygulama-plani.md §3). Değerler Filament Builder'daki blok adlarıdır.
 *
 * Veri alanları (data):
 *   heading    level (2|3), text
 *   paragraph  text — satır içi **kalın**, *italik*, dipnot göndermesi [1]
 *   list       style (unordered|ordered), items (list<string>)
 *   arabic     text — dir=rtl, lang=ar
 *   quote      text, source (kaynak/râvi, isteğe bağlı)
 *   couplet    text — her satır bir mısra
 *   footnote   number, text
 *   signature  author, date (isteğe bağlı serbest metin)
 *   image      media_id (int), caption (isteğe bağlı), alt (isteğe bağlı)
 */
enum BlockType: string implements HasLabel
{
    case Heading = 'heading';
    case Paragraph = 'paragraph';
    case List = 'list';
    case Arabic = 'arabic';
    case Quote = 'quote';
    case Couplet = 'couplet';
    case Footnote = 'footnote';
    case Signature = 'signature';
    case Image = 'image';

    public function getLabel(): string
    {
        return match ($this) {
            self::Heading => 'Başlık',
            self::Paragraph => 'Paragraf',
            self::List => 'Liste',
            self::Arabic => 'Arapça metin',
            self::Quote => 'Alıntı',
            self::Couplet => 'Beyit',
            self::Footnote => 'Dipnot',
            self::Signature => 'İmza',
            self::Image => 'Görsel',
        };
    }
}
