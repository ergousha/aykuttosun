<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Tests\Support\ArchRules;

/*
| Mimari kuralların kendisi (TG-TST-08): bilinen atlatma örnekleri yakalanmalı, meşru kod yakalanmamalı.
*/

beforeEach(function (): void {
    $this->fixtures = sys_get_temp_dir().'/arch-rules-'.bin2hex(random_bytes(6));
    mkdir($this->fixtures);
});

afterEach(function (): void {
    (new Filesystem)->deleteDirectory($this->fixtures);
});

/**
 * @return list<string>
 */
function archFixture(string $directory, string $name, string $code): array
{
    file_put_contents($directory.'/'.$name, $code);

    return [$directory.'/'.$name];
}

test('kapalı fonksiyon çağrısının her biçimi yakalanır', function (string $code): void {
    expect(ArchRules::forbiddenFunctionCalls(archFixture($this->fixtures, 'Bypass.php', $code)))->not->toBe([]);
})->with([
    'doğrudan' => "<?php exec('id');",
    'tam nitelikli' => "<?php namespace App\\Neg; \\shell_exec('id');",
    'namespace\\' => "<?php namespace App\\Neg; namespace\\popen('x', 'r');",
    'use function takma adı' => "<?php use function exec as run; run('id');",
    'call_user_func' => "<?php call_user_func('shell_exec', 'id');",
    'call_user_func_array' => "<?php call_user_func_array('\\\\system', ['id']);",
    'array_map' => "<?php array_map('system', ['id']);",
    'değişken fonksiyon' => "<?php \$f = 'exec'; \$f('id');",
    'dizgi çağrısı' => "<?php ('passthru')('id');",
    'backtick' => '<?php $x = `id`;',
    'symlink' => "<?php symlink('/a', '/b');",
])->group('TG-TST-08', 'TG-ARC-01');

test('aynı adlı metotlar ve sıradan dizgiler yakalanmaz', function (): void {
    $code = <<<'PHP'
        <?php
        namespace App\Ok;
        use Illuminate\Support\Facades\DB;
        DB::connection()->getPdo()->exec('SELECT 1');
        $menu = ['type' => 'link', 'theme' => 'system'];
        $closure = fn () => 1;
        $closure();
        function link_label(): string { return 'link'; }
        $this->system();
        PHP;

    expect(ArchRules::forbiddenFunctionCalls(archFixture($this->fixtures, 'Ok.php', $code)))->toBe([]);
})->group('TG-TST-08', 'TG-ARC-01');

test('Blade şablonunda env() ve kapalı fonksiyonlar her biçimde yakalanır', function (string $template): void {
    expect(ArchRules::bladeCalls(archFixture($this->fixtures, 'neg.blade.php', $template)))->not->toBe([]);
})->with([
    'env' => "<p>{{ env('APP_KEY') }}</p>",
    '\\env' => "<p>{{ \\env('APP_KEY') }}</p>",
    '\\exec yankı' => "<p>{{ \\exec('id') }}</p>",
    '@php \\exec' => "@php \\exec('id') @endphp",
    '@php \\shell_exec' => "@php \$x = \\shell_exec('id'); @endphp",
    'ham yankı' => "{!! system('id') !!}",
    'dizgi callable' => "{{ call_user_func('passthru', 'id') }}",
    'bileşen özniteliği' => "<x-kart :baslik=\"\\env('APP_NAME')\" />",
])->group('TG-TST-08', 'TG-CFG-03');

test('Blade şablonunda meşru içerik yakalanmaz', function (): void {
    $template = <<<'BLADE'
        <a href="{{ route('site.home') }}" rel="noopener" data-theme="system">Bağlantı</a>
        <p>{{ config('app.name') }} – {{ $article->system_note }}</p>
        @include('site.partials.link')
        BLADE;

    expect(ArchRules::bladeCalls(archFixture($this->fixtures, 'ok.blade.php', $template)))->toBe([]);
})->group('TG-TST-08', 'TG-CFG-03');

test('Process API\'si her biçimde yakalanır', function (string $code): void {
    expect(ArchRules::processUsages(archFixture($this->fixtures, 'console.php', $code)))->not->toBe([]);
})->with([
    'facade import' => "<?php use Illuminate\\Support\\Facades\\Process; Process::run('ls');",
    'facade FQCN' => "<?php \\Illuminate\\Support\\Facades\\Process::run('ls');",
    'global takma ad' => "<?php Process::run('ls');",
    'Illuminate\\Process' => '<?php use Illuminate\\Process\\Factory; app(Factory::class);',
    'gruplu use' => '<?php use Illuminate\\Process\\{Factory, PendingProcess};',
    'Symfony' => "<?php new \\Symfony\\Component\\Process\\Process(['ls']);",
    'dizgi' => "<?php app('Illuminate\\\\Process\\\\Factory');",
])->group('TG-TST-08', 'TG-ARC-01');

test('süreç başlatan zamanlama her biçimde yakalanır', function (string $code): void {
    expect(ArchRules::processScheduling(archFixture($this->fixtures, 'console.php', $code)))->not->toBe([]);
})->with([
    'Schedule::command' => "<?php use Illuminate\\Support\\Facades\\Schedule; Schedule::command('inspire');",
    'Schedule::exec' => "<?php use Illuminate\\Support\\Facades\\Schedule; Schedule::exec('ls');",
    'global takma ad' => "<?php Schedule::command('inspire')->daily();",
    '$schedule->command' => "<?php return fn (\$schedule) => \$schedule->command('inspire');",
    '$schedule->exec' => "<?php return fn (\$schedule) => \$schedule->exec('ls');",
])->group('TG-TST-08', 'TG-ARC-01');

test('Schedule::call ve Schedule::job yakalanmaz', function (): void {
    $code = <<<'PHP'
        <?php
        use Illuminate\Support\Facades\Artisan;
        use Illuminate\Support\Facades\Schedule;
        Schedule::call(fn () => Artisan::call('queue:work'))->everyMinute();
        Schedule::job(new stdClass)->daily();
        Artisan::command('ornek', fn () => null);
        PHP;

    expect(ArchRules::processScheduling(archFixture($this->fixtures, 'console.php', $code)))->toBe([]);
})->group('TG-TST-08', 'TG-ARC-01');

test('denetleyicide sorgu yazımı yakalanır', function (string $statement): void {
    $code = "<?php\nnamespace App\\Http\\Controllers;\nuse App\\Models\\User;\nfinal class C { public function __invoke() { return {$statement}; } }";

    expect(ArchRules::controllerQueries(archFixture($this->fixtures, 'C.php', $code)))->not->toBe([]);
})->with([
    'User::latest()->take(10)->get()',
    'User::find(1)',
    'User::firstWhere(\'name\', \'x\')',
    'User::count()',
    'User::with(\'role\')->paginate()',
    'User::all()',
    'User::query()->get()',
    'User::pluck(\'name\')',
    '\\App\\Models\\User::exists()',
    '$user->posts()->latest()->get()',
    '$user->posts()->withCount(\'comments\')->get()',
])->group('TG-TST-08');

test('denetleyicide istek, koleksiyon ve görünüm metotları yakalanmaz', function (): void {
    $code = <<<'PHP'
        <?php
        namespace App\Http\Controllers;
        use App\Models\User;
        use Illuminate\Http\Request;
        final class C
        {
            public function __invoke(Request $request, User $user)
            {
                $data = $request->all();
                $count = collect($data)->count();
                User::create($data);

                return view('site.ornek')->with('user', $user)->with('count', $count);
            }
        }
        PHP;

    expect(ArchRules::controllerQueries(archFixture($this->fixtures, 'C.php', $code)))->toBe([]);
})->group('TG-TST-08');
