<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Bir PHP dosyasının ad çözümleme bağlamı (PhpSource için): ad alanı ve dosya düzeyindeki use bildirimleri.
 * Tüm adlar küçük harfli ve baştaki "\" atılmış olarak tutulur.
 */
final readonly class PhpNames
{
    /**
     * @param  array<string, string>  $classes  takma ad => tam ad
     * @param  array<string, string>  $functions  takma ad => tam ad (use function)
     * @param  list<array{0: int, 1: string}>  $imports  [satır, tam sınıf adı]
     */
    private function __construct(
        private string $namespace,
        private array $classes,
        private array $functions,
        private array $imports,
    ) {}

    /**
     * @param  list<array{0: int, 1: string, 2: int}|string>  $tokens  boşluk ve yorumlar atılmış belirteçler
     */
    public static function fromTokens(array $tokens): self
    {
        $namespace = '';
        $classes = [];
        $functions = [];
        $imports = [];
        $depth = 0;
        $namespaceDepth = 0;
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if ($token === '{' || (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;

                continue;
            }

            if ($token === '}') {
                $depth--;

                continue;
            }

            if (! is_array($token)) {
                continue;
            }

            if ($token[0] === T_NAMESPACE && is_array($tokens[$i + 1] ?? null) && in_array($tokens[$i + 1][0], [T_STRING, T_NAME_QUALIFIED], true)) {
                $namespace = strtolower($tokens[$i + 1][1]);
                $namespaceDepth = ($tokens[$i + 2] ?? null) === '{' ? $depth + 1 : $depth;

                continue;
            }

            // Yalnızca dosya/ad alanı düzeyindeki use; closure "use (" ve sınıf içi trait use değil.
            if ($token[0] !== T_USE || $depth !== $namespaceDepth || ($tokens[$i + 1] ?? null) === '(') {
                continue;
            }

            $kind = 'class';
            $i++;

            if (is_array($tokens[$i] ?? null) && in_array($tokens[$i][0], [T_FUNCTION, T_CONST], true)) {
                $kind = $tokens[$i][0] === T_FUNCTION ? 'function' : 'const';
                $i++;
            }

            $prefix = '';

            for (; $i < $count && $tokens[$i] !== ';'; $i++) {
                $current = $tokens[$i];

                if ($current === '}') {
                    $prefix = '';

                    continue;
                }

                if (! is_array($current)) {
                    continue;
                }

                if (in_array($current[0], [T_FUNCTION, T_CONST], true)) {
                    $kind = $current[0] === T_FUNCTION ? 'function' : 'const';

                    continue;
                }

                if (! in_array($current[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
                    continue;
                }

                $name = strtolower(ltrim($current[1], '\\'));

                // Gruplu use: Önek\{A, B as C}
                if (is_array($tokens[$i + 1] ?? null) && $tokens[$i + 1][0] === T_NS_SEPARATOR && ($tokens[$i + 2] ?? null) === '{') {
                    $prefix = $name.'\\';
                    $i += 2;

                    continue;
                }

                $full = $prefix.$name;
                $alias = substr($full, (int) strrpos('\\'.$full, '\\'));

                if (is_array($tokens[$i + 1] ?? null) && $tokens[$i + 1][0] === T_AS && is_array($tokens[$i + 2] ?? null)) {
                    $alias = strtolower($tokens[$i + 2][1]);
                    $i += 2;
                }

                if ($kind === 'class') {
                    $classes[$alias] = $full;
                    $imports[] = [$current[2], $full];
                } elseif ($kind === 'function') {
                    $functions[$alias] = $full;
                }
            }
        }

        return new self($namespace, $classes, $functions, $imports);
    }

    /**
     * @return list<array{0: int, 1: string}>
     */
    public function imports(): array
    {
        return $this->imports;
    }

    /**
     * Sınıf konumundaki adı (X::, new X, X::class, nitelikli ad) tam adına çözer.
     *
     * @param  array{0: int, 1: string, 2: int}  $token
     */
    public function className(array $token): string
    {
        $name = strtolower($token[1]);

        return match ($token[0]) {
            T_NAME_FULLY_QUALIFIED => ltrim($name, '\\'),
            T_NAME_RELATIVE => $this->qualify(substr($name, strlen('namespace\\'))),
            T_NAME_QUALIFIED => $this->resolveQualified($name),
            default => in_array($name, ['self', 'static', 'parent'], true) ? $name : ($this->classes[$name] ?? $this->qualify($name)),
        };
    }

    /**
     * Çağrı konumundaki fonksiyon adını çözer. Nitelenmemiş ad (ad alanı içinde de) global fonksiyona düşer;
     * `namespace\ad` temkinli olarak çıplak ada indirgenir.
     *
     * @param  array{0: int, 1: string, 2: int}  $token
     */
    public function functionName(array $token): string
    {
        $name = strtolower($token[1]);

        return match ($token[0]) {
            T_NAME_FULLY_QUALIFIED => ltrim($name, '\\'),
            T_NAME_RELATIVE => substr($name, strlen('namespace\\')),
            default => $this->functions[$name] ?? $name,
        };
    }

    private function resolveQualified(string $name): string
    {
        $first = strstr($name, '\\', true);

        if ($first !== false && isset($this->classes[$first])) {
            return $this->classes[$first].substr($name, strlen($first));
        }

        return $this->qualify($name);
    }

    private function qualify(string $name): string
    {
        return $this->namespace === '' ? $name : $this->namespace.'\\'.$name;
    }
}
