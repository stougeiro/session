<?php declare(strict_types=1);

use Bench\Support\HandlerFixture;
use Bench\Support\SessionFixture;
use STDW\Bench\Scenario;
use STDW\Session\Flash;
use STDW\Session\Session;
use STDW\Session\SessionConfig;
use Tests\Helpers\TestableSession;

$sessionScenarios = [
    'session.config.default' => Scenario::make(
        iterations: 10_000,
        run: static fn (): SessionConfig => new SessionConfig([]),
    ),
    'session.config.custom' => Scenario::make(
        iterations: 10_000,
        run: static fn (): SessionConfig => new SessionConfig([
            'name' => 'BENCH_SESSID',
            'handler' => 'file',
            'storage' => sys_get_temp_dir(),
            'gc' => ['maxlifetime' => 1800, 'probability' => 1, 'divisor' => 100],
            'guard' => ['regeneration' => 300],
        ]),
    ),
    'session.start' => Scenario::make(
        iterations: 1000,
        setup: static fn (): string => SessionFixture::tempDir(),
        run: static function (string $dir, int $i): void {
            $session = new TestableSession(new SessionConfig(['storage' => $dir]));
            $session->start();
        },
        teardown: static function (string $dir): void { SessionFixture::removeDir($dir); },
    ),
    'session.set_get_remove' => Scenario::make(
        iterations: 10_000,
        setup: static fn (): SessionFixture => SessionFixture::start(),
        run: static function (SessionFixture $fixture, int $i): void {
            $fixture->session->set("key_{$i}", $i);
            $fixture->session->get("key_{$i}");
            $fixture->session->remove("key_{$i}");
        },
        teardown: static function (SessionFixture $fixture): void { $fixture->cleanup(); },
    ),
    'session.clear' => Scenario::make(
        iterations: 1,
        samples: 5,
        warmup: 0,
        setup: static function (): SessionFixture {
            $fixture = SessionFixture::start();

            for ($i = 0; $i < 10; $i++) {
                $fixture->session->set("key_{$i}", $i);
            }

            return $fixture;
        },
        run: static fn (SessionFixture $fixture, int $i): mixed => $fixture->session->clear(),
        teardown: static function (SessionFixture $fixture): void { $fixture->cleanup(); },
    ),
    'session.id_validation.valid' => Scenario::make(
        iterations: 10_000,
        setup: static fn (): HandlerFixture => HandlerFixture::file(),
        run: static fn (HandlerFixture $fixture, int $i): bool => $fixture->handler->validateId('abc123XYZ'),
        teardown: static function (HandlerFixture $fixture): void { $fixture->cleanup(); },
    ),
    'session.id_validation.invalid' => Scenario::make(
        iterations: 10_000,
        setup: static fn (): HandlerFixture => HandlerFixture::file(),
        run: static fn (HandlerFixture $fixture, int $i): bool => $fixture->handler->validateId('../etc/passwd'),
        teardown: static function (HandlerFixture $fixture): void { $fixture->cleanup(); },
    ),
    'session.regenerate' => Scenario::make(
        iterations: 10_000,
        setup: static fn (): SessionFixture => SessionFixture::start(),
        run: static fn (SessionFixture $fixture, int $i): mixed => $fixture->session->regenerate(),
        teardown: static function (SessionFixture $fixture): void { $fixture->cleanup(); },
    ),
    'flash.set_get_clear' => Scenario::make(
        iterations: 10_000,
        setup: static function (): array {
            $fixture = SessionFixture::start();

            return [
                'fixture' => $fixture,
                'flash' => new Flash($fixture->session),
            ];
        },
        run: static function (array $state, int $i): void {
            $state['flash']->set("key_{$i}", $i);
            $state['flash']->get("key_{$i}");
            $state['flash']->clear();
        },
        teardown: static function (array $state): void { $state['fixture']->cleanup(); },
    ),
    'session.native_start' => Scenario::make(
        optional: true,
        iterations: 50,
        samples: 3,
        warmup: 0,
        setup: static fn (): string => SessionFixture::tempDir(),
        run: static function (string $dir, int $i): void {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            $session = new Session(new SessionConfig([
                'name' => 'BENCH_NATIVE',
                'storage' => $dir,
            ]));

            $session->start();
            $session->destroy();
        },
        teardown: static function (string $dir): void { SessionFixture::removeDir($dir); },
    ),
];

$handlerScenarios = static function (string $prefix, string $kind): array {
    $fixture = static fn (): HandlerFixture => $kind === 'file'
        ? HandlerFixture::file()
        : HandlerFixture::sqlite();

    $newFixture = static fn (string $dir): HandlerFixture => $kind === 'file'
        ? HandlerFixture::file($dir)
        : HandlerFixture::sqlite($dir);

    return [
        "{$prefix}.write_close" => Scenario::make(
            iterations: 1000,
            setup: $fixture,
            run: static function (HandlerFixture $fixture, int $i): void {
                $fixture->handler->write("bench_{$i}", str_repeat('x', 1024));
                $fixture->handler->close();
            },
            teardown: static function (HandlerFixture $fixture): void { $fixture->cleanup(); },
        ),
        "{$prefix}.read_disk" => Scenario::make(
            iterations: 100,
            samples: 3,
            warmup: 0,
            setup: static function () use ($fixture): array {
                $seed = $fixture();

                for ($i = 0; $i < 1000; $i++) {
                    $seed->handler->write("seed_{$i}", str_repeat('y', 1024));
                }

                $seed->close();

                return ['seed' => $seed, 'reader' => $seed->reader()];
            },
            run: static fn (array $state, int $i): string|false => $state['reader']->handler->read("seed_{$i}"),
            teardown: static function (array $state): void {
                $state['reader']->close();
                $state['seed']->cleanup();
            },
        ),
        "{$prefix}.handler_construct" => Scenario::make(
            iterations: $kind === 'file' ? 1000 : 100,
            samples: $kind === 'file' ? 5 : 3,
            setup: static fn (): string => SessionFixture::tempDir(),
            run: static function (string $dir, int $i) use ($newFixture): void {
                $fixture = $newFixture($dir);
                $fixture->close();
            },
            teardown: static function (string $dir): void { SessionFixture::removeDir($dir); },
        ),
        "{$prefix}.read_cache_hit" => Scenario::make(
            iterations: 10_000,
            setup: static function () use ($fixture): HandlerFixture {
                $fixture = $fixture();
                $fixture->handler->write('seed', str_repeat('y', 1024));
                $fixture->close();
                $fixture->handler->read('seed');

                return $fixture;
            },
            run: static fn (HandlerFixture $fixture, int $i): string|false => $fixture->handler->read('seed'),
            teardown: static function (HandlerFixture $fixture): void { $fixture->cleanup(); },
        ),
        "{$prefix}.gc_200" => Scenario::make(
            iterations: 1,
            samples: 5,
            warmup: 0,
            setup: static function () use ($fixture, $kind): HandlerFixture {
                $fixture = $fixture();

                for ($i = 0; $i < 200; $i++) {
                    $fixture->handler->write("gc_{$i}", 'data');
                }

                $fixture->close();

                if ($kind === 'file') {
                    foreach (glob($fixture->dir . '/sess_*') ?: [] as $file) {
                        touch($file, time() - 3600);
                    }
                }

                return $fixture;
            },
            run: static fn (HandlerFixture $fixture, int $i): int|false => $fixture->handler->gc(
                $kind === 'file' ? 1800 : -1
            ),
            teardown: static function (HandlerFixture $fixture): void { $fixture->cleanup(); },
        ),
        "{$prefix}.update_timestamp" => Scenario::make(
            iterations: 1000,
            setup: static function () use ($fixture): HandlerFixture {
                $fixture = $fixture();
                $fixture->handler->write('seed', 'data');
                $fixture->close();

                return $fixture;
            },
            run: static fn (HandlerFixture $fixture, int $i): bool => $fixture->handler->updateTimestamp('seed', 'data'),
            teardown: static function (HandlerFixture $fixture): void { $fixture->cleanup(); },
        ),
    ];
};

return [
    ...$sessionScenarios,
    ...$handlerScenarios('file', 'file'),
    ...$handlerScenarios('sqlite', 'sqlite'),
];
