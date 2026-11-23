<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\Eloquent\Attributes\Scope;
use ReflectionClass;

/**
 * Belirteç taramasıyla uygulanan mimari kurallar (TG-TST-08, TG-ARC-01, TG-CFG-03). tests/Arch/ArchTest.php
 * bunları uygulama koduna, tests/Arch/ArchRulesTest.php ise bilinen atlatma örneklerine uygular.
 * Her kural bulguların listesini döndürür; boş liste = kural sağlanıyor.
 */
final class ArchRules
{
    public const array FORBIDDEN_FUNCTIONS = ['exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'symlink', 'link'];

    /** Uygulama kodu sayılan, sınıf dışı dosyaları da içeren dizinler. */
    public const array APPLICATION_SOURCES = ['app', 'bootstrap/app.php', 'bootstrap/providers.php', 'config', 'database', 'routes', 'resources/views'];

    /** Zamanlayıcı: facade, global takma ad ve sınıfın kendisi. */
    public const array SCHEDULE_CLASSES = ['illuminate\support\facades\schedule', 'schedule', 'illuminate\console\scheduling\schedule'];

    /**
     * Denetleyicilerde sorgu kuran metotlar (-> ve :: ile). Request/Collection/View ile çakışan adlar
     * (all, count, get, with, pluck …) burada değil, yalnızca model sınıflarına statik çağrıda yasaktır.
     */
    public const array CONTROLLER_QUERY_METHODS = [
        '/^query$/',
        '/^(or)?where/',
        '/^(left|right|cross)?join/',
        '/^(order|group)by/',
        '/^having/',
        '/raw$/',
        '/^select/',
        '/^(latest|oldest|limit|offset|take|skip|reorder|inrandomorder|distinct)$/',
        '/^(simple|cursor)?paginate$/',
        '/^find(orfail|many|or|sole)?$/',
        '/^first(orfail|where|ornew|orcreate|or)$/',
        '/^(updateorcreate|upsert|insert|insertorignore|sole|tobase|getquery)$/',
        '/^with(count|sum|avg|min|max|exists|aggregate|wherehas)$/',
        '/^(has|doesnthave|orhas|ordoesnthave)morph/',
        '/^doesnthave$/',
        '/^(chunk|chunkbyid|lazy|lazybyid|cursor)$/',
    ];

    /** Model sınıflarına denetleyicide yapılabilecek, sorgu kurmayan statik çağrılar (yerel scope'lar ayrıca serbest). */
    public const array CONTROLLER_MODEL_STATIC_ALLOWED = ['create', 'make'];

    /**
     * TG-ARC-01: kapalı fonksiyonlar ve backtick (doğrudan, \ad, namespace\ad, use function, dizgi callable).
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public static function forbiddenFunctionCalls(array $files): array
    {
        return PhpSource::functionCalls($files, self::FORBIDDEN_FUNCTIONS);
    }

    /**
     * TG-CFG-03 / TG-ARC-01: Blade şablonlarında env() ve kapalı fonksiyonlar.
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public static function bladeCalls(array $files): array
    {
        return PhpSource::bladeFunctionCalls($files, ['env', ...self::FORBIDDEN_FUNCTIONS]);
    }

    /**
     * TG-ARC-01: Illuminate\Process, Process facade'ı ve Symfony Process (use, FQCN, X::class, dizgi).
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public static function processUsages(array $files): array
    {
        $findings = [];

        foreach (PhpSource::classReferences($files) as $reference) {
            $name = $reference['name'];

            if (in_array($name, ['illuminate\support\facades\process', 'process', 'illuminate\process', 'symfony\component\process'], true)
                || str_starts_with($name, 'illuminate\process\\')
                || str_starts_with($name, 'symfony\component\process\\')) {
                $findings[] = $reference['location'].' '.$name;
            }
        }

        return $findings;
    }

    /**
     * TG-ARC-01: süreç başlatan zamanlayıcı çağrıları (Schedule::command/exec, $schedule->command/exec).
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public static function processScheduling(array $files): array
    {
        $findings = [];

        foreach (PhpSource::staticCalls($files) as $call) {
            if (in_array($call['class'], self::SCHEDULE_CLASSES, true) && in_array($call['method'], ['command', 'exec'], true)) {
                $findings[] = $call['location'].' Schedule::'.$call['method'].'()';
            }
        }

        return [...$findings, ...PhpSource::variableMethodCalls($files, 'schedule', ['command', 'exec'])];
    }

    /**
     * TG-TST-08: denetleyiciler sorgu yazmaz. Sorgu kuran metotlar ve model sınıflarına, yerel scope veya
     * create/make dışındaki statik çağrılar (Model::all(), ::find(), ::count(), ::with() …) yasaktır.
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public static function controllerQueries(array $files): array
    {
        $findings = PhpSource::methodCalls($files, self::CONTROLLER_QUERY_METHODS);

        foreach (PhpSource::staticCalls($files) as $call) {
            if (str_starts_with($call['class'], 'app\models\\')
                && ! in_array($call['method'], self::CONTROLLER_MODEL_STATIC_ALLOWED, true)
                && ! self::isModelScope($call['class'], $call['method'])) {
                $findings[] = $call['location'].' '.$call['class'].'::'.$call['method'].'()';
            }
        }

        return $findings;
    }

    /**
     * Model sınıfının yerel scope'u mu (scopeX metodu veya #[Scope] özniteliği)?
     */
    private static function isModelScope(string $class, string $method): bool
    {
        if (! class_exists($class)) {
            return false;
        }

        if (method_exists($class, 'scope'.$method)) {
            return true;
        }

        return array_any(new ReflectionClass($class)->getMethods(), fn (\ReflectionMethod $reflection): bool => strtolower($reflection->getName()) === $method && $reflection->getAttributes(Scope::class) !== []);
    }
}
