<?php

declare(strict_types=1);

namespace App\Filament\Resources\Sayings;

use App\Domain\Sayings\SimilarSaying;
use App\Models\Saying;
use App\Support\Sayings\SayingDuplicates;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\HtmlString;

/**
 * Söz formunun ortak alanları (düzenleme sayfası ve "Hızlı ekle"): metin, mükerrer söz uyarısı ve bilinçli
 * kaydetme onayı (TG-APP-11, İG §4.4, docs/kararlar.md K-C4-03). Editör yazarken (gecikmeli) normalleştirilmiş
 * tam eşleşme ve eşik üstü benzerlik aranır; bulunursa benzer sözler listelenir ve "yine de kaydet" onayı
 * işaretlenmeden kayıt yapılamaz.
 */
final class SayingFields
{
    /**
     * @return array{Textarea, Callout, Checkbox}
     */
    public static function components(): array
    {
        return [self::text(), self::duplicateWarning(), self::confirmDuplicate()];
    }

    public static function text(): Textarea
    {
        return Textarea::make('text')
            ->label('Söz')
            ->required()
            ->rows(3)
            ->autosize()
            ->maxLength(2000)
            ->live(debounce: 600)
            ->helperText('Tırnak işareti eklemeyin; sitede “…” — Aykut Tosun biçiminde gösterilir.')
            ->extraInputAttributes(['data-test' => 'soz-metin']);
    }

    public static function duplicateWarning(): Callout
    {
        return Callout::make('Benzer söz var')
            ->warning()
            ->description(static fn (Get $get, ?Saying $record): HtmlString => self::describe(self::similar($get, $record)))
            ->visible(static fn (Get $get, ?Saying $record): bool => self::similar($get, $record) !== [])
            ->extraAttributes(['data-test' => 'mukerrer-uyari']);
    }

    public static function confirmDuplicate(): Checkbox
    {
        return Checkbox::make('confirm_duplicate')
            ->label('Benzer söz olduğunu biliyorum, yine de kaydet')
            ->accepted()
            ->validationMessages(['accepted' => 'Benzer bir söz zaten var. Yine de kaydetmek için bu kutuyu işaretleyin.'])
            ->visible(static fn (Get $get, ?Saying $record): bool => self::similar($get, $record) !== [])
            ->dehydrated(false)
            ->extraInputAttributes(['data-test' => 'mukerrer-onay']);
    }

    /**
     * @return list<SimilarSaying>
     */
    public static function similar(Get $get, ?Saying $record): array
    {
        $text = $get('text');

        if (! is_string($text) || trim($text) === '') {
            return [];
        }

        return app(SayingDuplicates::class)->find($text, $record?->id);
    }

    /**
     * @param  list<SimilarSaying>  $similar
     */
    private static function describe(array $similar): HtmlString
    {
        $items = array_map(static fn (SimilarSaying $match): string => '<li>'
            .e(($match->exact ? 'Aynısı' : '%'.$match->percent().' benzer').' (#'.$match->id.'): ')
            .'<q>'.e(str($match->text)->limit(140)->toString()).'</q></li>', array_slice($similar, 0, 5));

        $more = count($similar) > 5 ? '<li>'.e('… ve '.(count($similar) - 5).' söz daha').'</li>' : '';

        return new HtmlString('<ul>'.implode('', $items).$more.'</ul>');
    }
}
