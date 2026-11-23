<?php

declare(strict_types=1);

namespace Tests\Support;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Mimari testler için belirteç (token) tabanlı kaynak tarayıcı.
 *
 * Pest'in arch eklentisi yalnızca sınıfları inceler; routes/, config/, bootstrap/ ve Blade
 * şablonları gibi sınıf dışı PHP dosyalarındaki fonksiyon çağrıları da burada yakalanır.
 */
final class PhpSource
{
    /**
     * @param  list<string>  $directories  depo köküne göre dizinler
     * @return list<string> mutlak dosya yolları
     */
    public static function files(array $directories): array
    {
        $root = dirname(__DIR__, 2);
        $files = [];

        foreach ($directories as $directory) {
            $path = $root.'/'.$directory;

            if (is_file($path)) {
                $files[] = $path;

                continue;
            }

            if (! is_dir($path)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS));

            /** @var SplFileInfo $file */
            foreach ($iterator as $file) {
                if ($file->isFile() && str_ends_with($file->getFilename(), '.php')) {
                    $files[] = $file->getPathname();
                }
            }
        }

        sort($files);

        return $files;
    }

    /**
     * Verilen global fonksiyonların çağrıldığı yerleri döndürür (metot ve statik çağrılar hariç).
     *
     * @param  list<string>  $files
     * @param  list<string>  $functions  küçük harfle fonksiyon adları
     * @return list<string> "dosya:satır fonksiyon" biçiminde bulgular
     */
    public static function functionCalls(array $files, array $functions): array
    {
        $root = dirname(__DIR__, 2).'/';
        $findings = [];

        foreach ($files as $file) {
            $tokens = self::significantTokens((string) file_get_contents($file));

            foreach ($tokens as $i => $token) {
                if (! is_array($token)) {
                    if ($token === '`') {
                        $findings[] = str_replace($root, '', $file).' backtick (kabuk komutu)';
                    }

                    continue;
                }

                [$id, $text, $line] = $token;

                if (! in_array($id, [T_STRING, T_NAME_FULLY_QUALIFIED], true)) {
                    continue;
                }

                $name = strtolower(ltrim($text, '\\'));

                if (! in_array($name, $functions, true)) {
                    continue;
                }

                $next = $tokens[$i + 1] ?? null;
                $previous = $tokens[$i - 1] ?? null;

                if ($next !== '(') {
                    continue;
                }

                if (is_array($previous) && in_array($previous[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW, T_CONST], true)) {
                    continue;
                }

                $findings[] = str_replace($root, '', $file).':'.$line.' '.$name.'()';
            }
        }

        return $findings;
    }

    /**
     * Verilen metot adlarının (->ad( veya ::ad() çağrıldığı yerleri döndürür.
     *
     * @param  list<string>  $files
     * @param  list<string>  $patterns  küçük harfli düzenli ifadeler, ör. '/^where/'
     * @return list<string>
     */
    public static function methodCalls(array $files, array $patterns): array
    {
        $root = dirname(__DIR__, 2).'/';
        $findings = [];

        foreach ($files as $file) {
            $tokens = self::significantTokens((string) file_get_contents($file));

            foreach ($tokens as $i => $token) {
                if (! is_array($token) || $token[0] !== T_STRING) {
                    continue;
                }

                $previous = $tokens[$i - 1] ?? null;
                $next = $tokens[$i + 1] ?? null;

                if ($next !== '(' || ! is_array($previous) || ! in_array($previous[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], true)) {
                    continue;
                }

                foreach ($patterns as $pattern) {
                    if (preg_match($pattern, strtolower($token[1])) === 1) {
                        $findings[] = str_replace($root, '', $file).':'.$token[2].' '.$token[1].'()';
                    }
                }
            }
        }

        return $findings;
    }

    /**
     * @return list<array{0: int, 1: string, 2: int}|string>
     */
    private static function significantTokens(string $code): array
    {
        $tokens = [];

        foreach (token_get_all($code) as $token) {
            if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $tokens[] = $token;
        }

        return $tokens;
    }
}
