<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Application as ConsoleApplication;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\EventDispatcher\EventDispatcher as SymfonyEventDispatcher;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Daftar perintah Artisan destruktif terhadap skema dan isi database.
     *
     * @var array<int, string>
     */
    private const array DESTRUCTIVE_DATABASE_COMMANDS = [
        'migrate:fresh',
        'migrate:refresh',
        'migrate:reset',
        'migrate:rollback',
        'db:wipe',
    ];

    /**
     * Pemetaan perintah terminal manual terhadap sub-perintah internal yang sah dipanggilnya.
     *
     * @var array<string, array<int, string>>
     */
    private const array MANUAL_TERMINAL_CHILD_COMMANDS = [
        'migrate:fresh' => ['db:wipe'],
        'migrate:refresh' => ['migrate:reset', 'migrate:rollback'],
        'migrate:reset' => [],
        'migrate:rollback' => [],
        'db:wipe' => [],
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        $this->registerDestructiveDatabaseCommandGuard();

        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(Str::transliterate(
                Str::lower($request->string('email')).'|'.$request->ip()
            ));
        });

        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        // AI peringkas (Journal Recall) dibatasi 5 kali per hari per pengguna
        RateLimiter::for('ai-recap', function (Request $request) {
            return Limit::perDay(5)->by((string) ($request->user()?->id ?: $request->ip()));
        });

        // AI pendamping (Socratic CBT) dibatasi 10 kali per hari per pengguna
        RateLimiter::for('ai-socratic', function (Request $request) {
            return Limit::perDay(10)->by((string) ($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('comments', function (Request $request) {
            return Limit::perMinute(20)->by((string) ($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('reports', function (Request $request) {
            return Limit::perMinute(10)->by((string) ($request->user()?->id ?: $request->ip()));
        });
    }

    /**
     * Memastikan perintah destruktif seperti migrate:fresh tidak pernah berjalan
     * kecuali dari terminal manual developer atau pengujian terisolasi pada sqlite :memory:.
     */
    private function registerDestructiveDatabaseCommandGuard(): void
    {
        if (! $this->isInMemoryTestingEnvironment() && $this->resolveManualTerminalCommand() === null) {
            DB::prohibitDestructiveCommands();
        }

        // Kernel melewati rerouteSymfonyCommandEvents() saat unit test; pasang dispatcher Symfony langsung pada Artisan
        ConsoleApplication::starting(function (ConsoleApplication $artisan): void {
            $dispatcher = new SymfonyEventDispatcher;
            $dispatcher->addListener(ConsoleEvents::COMMAND, function (ConsoleCommandEvent $event): void {
                $this->guardDestructiveDatabaseCommand(
                    $event->getCommand()?->getName() ?? '',
                    $event->getInput()
                );
            });

            $artisan->setDispatcher($dispatcher);
        });

        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            $this->guardDestructiveDatabaseCommand($event->command, $event->input);
        });
    }

    private function guardDestructiveDatabaseCommand(string $commandName, InputInterface $input): void
    {
        if (! in_array($commandName, self::DESTRUCTIVE_DATABASE_COMMANDS, true)) {
            return;
        }

        if ($this->isInMemoryTestingDatabaseTarget($input)) {
            return;
        }

        if ($this->isDirectManualTerminalCommand($commandName, $input)) {
            return;
        }

        throw new RuntimeException(sprintf(
            'Perintah "%s" diblokir karena tidak dijalankan langsung dari terminal manual developer dan tidak menargetkan database uji sqlite :memory:.',
            $commandName,
        ));
    }

    private function isInMemoryTestingEnvironment(): bool
    {
        if (! $this->app->environment('testing') || ! $this->isRunningUnderTestRunner()) {
            return false;
        }

        return $this->isInMemorySqliteConnection((string) config('database.default'));
    }

    private function isInMemoryTestingDatabaseTarget(InputInterface $input): bool
    {
        if (! $this->app->environment('testing') || ! $this->isRunningUnderTestRunner()) {
            return false;
        }

        $requestedConnection = $input->getParameterOption(['--database'], null);
        $connectionName = is_string($requestedConnection) && trim($requestedConnection) !== ''
            ? trim($requestedConnection)
            : (string) config('database.default');

        return $this->isInMemorySqliteConnection($connectionName);
    }

    private function isInMemorySqliteConnection(string $connectionName): bool
    {
        return config("database.connections.{$connectionName}.driver") === 'sqlite'
            && config("database.connections.{$connectionName}.database") === ':memory:';
    }

    private function isRunningUnderTestRunner(): bool
    {
        return $this->app->runningUnitTests()
            || defined('PHPUNIT_COMPOSER_INSTALL')
            || class_exists(TestCase::class, false);
    }

    private function resolveManualTerminalCommand(): ?string
    {
        if (
            ! $this->app->runningInConsole()
            || ! in_array(PHP_SAPI, ['cli', 'phpdbg'], true)
            || $this->isRunningUnderTestRunner()
        ) {
            return null;
        }

        $argv = $_SERVER['argv'] ?? [];
        if (! is_array($argv) || basename((string) ($argv[0] ?? '')) !== 'artisan') {
            return null;
        }

        $cliCommand = $this->extractTopLevelArtisanCommand($argv);

        return $cliCommand !== null && array_key_exists($cliCommand, self::MANUAL_TERMINAL_CHILD_COMMANDS)
            ? $cliCommand
            : null;
    }

    private function isDirectManualTerminalCommand(string $commandName, InputInterface $input): bool
    {
        $cliCommand = $this->resolveManualTerminalCommand();
        if ($cliCommand === null) {
            return false;
        }

        if ($input instanceof ArgvInput && ! ($input instanceof StringInput)) {
            return true;
        }

        return in_array($commandName, self::MANUAL_TERMINAL_CHILD_COMMANDS[$cliCommand], true);
    }

    /**
     * Mengambil nama subcommand Artisan utama dari argv CLI tanpa terkecoh flag global seperti --env.
     *
     * @param  array<int, mixed>  $argv
     */
    private function extractTopLevelArtisanCommand(array $argv): ?string
    {
        $skipNextToken = false;

        foreach (array_slice($argv, 1) as $token) {
            if (! is_string($token) || $token === '') {
                continue;
            }

            if ($skipNextToken) {
                $skipNextToken = false;

                continue;
            }

            if ($token === '--env') {
                $skipNextToken = true;

                continue;
            }

            if (str_starts_with($token, '-')) {
                continue;
            }

            return $token;
        }

        return null;
    }
}
