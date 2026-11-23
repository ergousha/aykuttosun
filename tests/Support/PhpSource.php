<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Filesystem\Filesystem;
use Illuminate\View\Compilers\BladeCompiler;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Mimari testler için belirteç (token) tabanlı kaynak tarayıcı.
 *
 * Pest'in arch eklentisi yalnızca sınıfları inceler; routes/, config/, bootstrap/ ve Blade
 * şablonları gibi sınıf dışı PHP dosyalarındaki çağrılar da burada yakalanır. Her denetimin dosya
 * listesi alan ve kaynak metni alan (`…In`) iki biçimi vardır; ikincisi kuralların kendi testleri içindir.
 *
 * Ad çözümleme: `namespace` ve dosya düzeyindeki `use` (gruplu `use A\{B, C as D}`, `use function`)
 * bildirimleri izlenir; sınıf adları tam nitelikli ve küçük harfli olarak karşılaştırılır.
 */
final class PhpSource
{
    /**
     * Argümanlarından birini fonksiyon adı (callable) olarak çağıran fonksiyonlar. Bunlara dizgi olarak
     * verilen yasaklı fonksiyon adı da çağrı sayılır: call_user_func('exec', …), array_map('system', …).
     */
    public const array CALLABLE_ARGUMENT_FUNCTIONS = [
        'array_filter', 'array_map', 'array_reduce', 'array_walk', 'array_walk_recursive', 'call_user_func',
        'call_user_func_array', 'forward_static_call', 'forward_static_call_array', 'iterator_apply',
        'register_shutdown_function', 'register_tick_function', 'uasort', 'uksort', 'usort',
    ];

    /**
     * @param  list<string>  $directories  depo köküne göre dizinler veya dosyalar
     * @return list<string> mutlak dosya yolları
     */
    public static function files(array $directories): array
    {
        $root = self::root();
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
     * Verilen global fonksiyonların çağrıldığı yerler: doğrudan (`exec(`, `\exec(`, `namespace\exec(`,
     * `use function exec as x; x(`), backtick ve dizgi callable (`'exec'(`, `call_user_func('exec')`,
     * `$f = 'exec'; $f(`). Metot ve statik çağrılar sayılmaz.
     *
     * @param  list<string>  $files
     * @param  list<string>  $functions  küçük harfle fonksiyon adları
     * @return list<string> "dosya:satır fonksiyon" biçiminde bulgular
     */
    public static function functionCalls(array $files, array $functions): array
    {
        return self::each($files, static fn (string $code, string $label): array => self::functionCallsIn($code, $functions, $label));
    }

    /**
     * @param  list<string>  $functions
     * @return list<string>
     */
    public static function functionCallsIn(string $code, array $functions, string $label = 'kod'): array
    {
        $tokens = self::significantTokens($code);
        $names = self::names($tokens);
        $findings = [];
        $stringVariables = [];
        $calledVariables = [];

        foreach ($tokens as $i => $token) {
            if (! is_array($token)) {
                if ($token === '`') {
                    $findings[] = $label.' backtick (kabuk komutu)';
                }

                continue;
            }

            [$id, $text, $line] = $token;
            $next = $tokens[$i + 1] ?? null;
            $previous = $tokens[$i - 1] ?? null;

            // $f = 'exec'; … $f(…)
            if ($id === T_VARIABLE) {
                if ($next === '=' && self::forbiddenString($tokens[$i + 2] ?? null, $functions) !== null && ($tokens[$i + 3] ?? null) === ';') {
                    $stringVariables[$text] = [$line, self::forbiddenString($tokens[$i + 2], $functions)];
                }

                if ($next === '(' && ! self::isMemberAccess($previous)) {
                    $calledVariables[$text] = true;
                }

                continue;
            }

            // 'exec'(…) ve ('exec')(…)
            if ($id === T_CONSTANT_ENCAPSED_STRING) {
                $name = self::forbiddenString($token, $functions);

                $wrapped = $previous === '(' && $next === ')' && ($tokens[$i + 2] ?? null) === '(';

                if ($name !== null && ($next === '(' || $wrapped)) {
                    $findings[] = $label.':'.$line.' '.$name.'() (dizgi callable)';
                }

                continue;
            }

            if (! in_array($id, [T_STRING, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE], true) || $next !== '(') {
                continue;
            }

            if (is_array($previous) && in_array($previous[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW, T_CONST], true)) {
                continue;
            }

            $name = $names->functionName($token);

            if (in_array($name, $functions, true)) {
                $findings[] = $label.':'.$line.' '.$name.'()';

                continue;
            }

            if (in_array($name, self::CALLABLE_ARGUMENT_FUNCTIONS, true)) {
                foreach (self::argumentTokens($tokens, $i + 1) as $argument) {
                    $callable = self::forbiddenString($argument, $functions);

                    if ($callable !== null) {
                        $findings[] = $label.':'.$line.' '.$name.'(\''.$callable.'\')';
                    }
                }
            }
        }

        foreach ($stringVariables as $variable => [$line, $name]) {
            if (isset($calledVariables[$variable])) {
                $findings[] = $label.':'.$line.' '.$variable.'() = '.$name.'() (dizgi callable)';
            }
        }

        return $findings;
    }

    /**
     * Blade şablonlarında fonksiyon çağrıları. İki katman:
     *   1. Ham metinde `ad(` veya `\ad(` (ör. bileşen özniteliklerinde ya da PHP dışı metinde).
     *   2. Şablon PHP'ye derlenir ve functionCallsIn() ile taranır ({{ }}, {!! !!}, @php, yönerge argümanları).
     *
     * @param  list<string>  $files
     * @param  list<string>  $functions
     * @return list<string>
     */
    public static function bladeFunctionCalls(array $files, array $functions): array
    {
        return self::each($files, static fn (string $code, string $label): array => self::bladeFunctionCallsIn($code, $functions, $label));
    }

    /**
     * @param  list<string>  $functions
     * @return list<string>
     */
    public static function bladeFunctionCallsIn(string $template, array $functions, string $label = 'şablon'): array
    {
        $findings = [];
        $pattern = '/(?<![\w>:$\\\\])\\\\?('.implode('|', array_map(preg_quote(...), $functions)).')\s*\(/i';

        if (preg_match_all($pattern, $template, $matches) > 0) {
            foreach (array_unique(array_map(strtolower(...), $matches[1])) as $name) {
                $findings[] = $label.' '.$name.'()';
            }
        }

        $compiler = new BladeCompiler(new Filesystem, sys_get_temp_dir());
        $compiler->withoutComponentTags();

        foreach (self::functionCallsIn($compiler->compileString($template), $functions, $label.' (derlenmiş)') as $finding) {
            $findings[] = $finding;
        }

        return $findings;
    }

    /**
     * Statik çağrılar: `Sinif::metot(`. Sınıf adı use/namespace ile tam nitelikli adına çözülür.
     *
     * @param  list<string>  $files
     * @return list<array{location: string, class: string, method: string}>
     */
    public static function staticCalls(array $files): array
    {
        return self::each($files, static fn (string $code, string $label): array => self::staticCallsIn($code, $label));
    }

    /**
     * @return list<array{location: string, class: string, method: string}>
     */
    public static function staticCallsIn(string $code, string $label = 'kod'): array
    {
        $tokens = self::significantTokens($code);
        $names = self::names($tokens);
        $calls = [];

        foreach ($tokens as $i => $token) {
            if (! is_array($token) || ! in_array($token[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE, T_STATIC], true)) {
                continue;
            }

            $method = $tokens[$i + 2] ?? null;

            if (! is_array($tokens[$i + 1] ?? null) || $tokens[$i + 1][0] !== T_DOUBLE_COLON
                || ! is_array($method) || $method[0] !== T_STRING || ($tokens[$i + 3] ?? null) !== '(') {
                continue;
            }

            $calls[] = [
                'location' => $label.':'.$token[2],
                'class' => $names->className($token),
                'method' => strtolower($method[1]),
            ];
        }

        return $calls;
    }

    /**
     * Sınıf/ad alanı başvuruları: use bildirimleri, nitelikli adlar, `new X`, `X::`, `X::class` ve sınıf adı
     * içeren dizgiler. Hepsi tam nitelikli, küçük harfli ve baştaki "\" atılmış olarak döner.
     *
     * @param  list<string>  $files
     * @return list<array{location: string, name: string}>
     */
    public static function classReferences(array $files): array
    {
        return self::each($files, static fn (string $code, string $label): array => self::classReferencesIn($code, $label));
    }

    /**
     * @return list<array{location: string, name: string}>
     */
    public static function classReferencesIn(string $code, string $label = 'kod'): array
    {
        $tokens = self::significantTokens($code);
        $names = self::names($tokens);
        $references = [];

        foreach ($names->imports() as [$line, $name]) {
            $references[] = ['location' => $label.':'.$line, 'name' => $name];
        }

        foreach ($tokens as $i => $token) {
            if (! is_array($token)) {
                continue;
            }

            [$id, $text, $line] = $token;
            $previous = $tokens[$i - 1] ?? null;
            $next = $tokens[$i + 1] ?? null;

            $name = match (true) {
                in_array($id, [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE], true) => $names->className($token),
                $id === T_STRING && (
                    (is_array($next) && $next[0] === T_DOUBLE_COLON)
                    || (is_array($previous) && in_array($previous[0], [T_NEW, T_INSTANCEOF], true))
                ) => $names->className($token),
                $id === T_CONSTANT_ENCAPSED_STRING && str_contains($text, '\\') => strtolower(ltrim(str_replace('\\\\', '\\', substr($text, 1, -1)), '\\')),
                default => null,
            };

            if ($name !== null) {
                $references[] = ['location' => $label.':'.$line, 'name' => $name];
            }
        }

        return $references;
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
        return self::each($files, static fn (string $code, string $label): array => self::methodCallsIn($code, $patterns, $label));
    }

    /**
     * @param  list<string>  $patterns
     * @return list<string>
     */
    public static function methodCallsIn(string $code, array $patterns, string $label = 'kod'): array
    {
        $tokens = self::significantTokens($code);
        $findings = [];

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
                    $findings[] = $label.':'.$token[2].' '.$token[1].'()';

                    break;
                }
            }
        }

        return $findings;
    }

    /**
     * `$degisken->metot(` biçimindeki çağrılar (ör. `$schedule->command(`).
     *
     * @param  list<string>  $files
     * @param  list<string>  $methods  küçük harfli metot adları
     * @return list<string>
     */
    public static function variableMethodCalls(array $files, string $variable, array $methods): array
    {
        return self::each($files, static function (string $code, string $label) use ($variable, $methods): array {
            $tokens = self::significantTokens($code);
            $findings = [];

            foreach ($tokens as $i => $token) {
                $method = $tokens[$i + 2] ?? null;

                if (is_array($token) && $token[0] === T_VARIABLE && strtolower($token[1]) === '$'.strtolower($variable)
                    && is_array($tokens[$i + 1] ?? null) && in_array($tokens[$i + 1][0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true)
                    && is_array($method) && $method[0] === T_STRING && in_array(strtolower($method[1]), $methods, true)
                    && ($tokens[$i + 3] ?? null) === '(') {
                    $findings[] = $label.':'.$token[2].' $'.$variable.'->'.$method[1].'()';
                }
            }

            return $findings;
        });
    }

    /**
     * @template T
     *
     * @param  list<string>  $files
     * @param  callable(string, string): list<T>  $scan
     * @return list<T>
     */
    private static function each(array $files, callable $scan): array
    {
        $root = self::root().'/';
        $results = [];

        foreach ($files as $file) {
            foreach ($scan((string) file_get_contents($file), str_replace($root, '', $file)) as $result) {
                $results[] = $result;
            }
        }

        return $results;
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * @param  array{0: int, 1: string, 2: int}|string|null  $token
     * @param  list<string>  $functions
     */
    private static function forbiddenString(array|string|null $token, array $functions): ?string
    {
        if (! is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
            return null;
        }

        $name = strtolower(ltrim(str_replace('\\\\', '\\', substr($token[1], 1, -1)), '\\'));

        return in_array($name, $functions, true) ? $name : null;
    }

    /**
     * @param  array{0: int, 1: string, 2: int}|string|null  $token
     */
    private static function isMemberAccess(array|string|null $token): bool
    {
        return is_array($token) && in_array($token[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], true);
    }

    /**
     * `(` konumundan başlayan argüman listesinin belirteçleri (iç içe parantezler dahil).
     *
     * @param  list<array{0: int, 1: string, 2: int}|string>  $tokens
     * @return list<array{0: int, 1: string, 2: int}|string>
     */
    private static function argumentTokens(array $tokens, int $open): array
    {
        $depth = 0;
        $arguments = [];

        for ($i = $open, $count = count($tokens); $i < $count; $i++) {
            $token = $tokens[$i];

            if (in_array($token, ['(', '[', '{'], true)) {
                $depth++;
            } elseif (in_array($token, [')', ']', '}'], true)) {
                $depth--;
            }

            if ($depth === 0) {
                break;
            }

            if ($i > $open) {
                $arguments[] = $token;
            }
        }

        return $arguments;
    }

    /**
     * @param  list<array{0: int, 1: string, 2: int}|string>  $tokens
     */
    private static function names(array $tokens): PhpNames
    {
        return PhpNames::fromTokens($tokens);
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
