<?php declare(strict_types=1);

use STDW\Session\Flash;
use STDW\Session\Handler\FileSessionHandler;
use STDW\Session\Handler\SqliteSessionHandler;
use STDW\Session\Session;
use STDW\Session\SessionConfig;
use Tests\Helpers\TestableSession;

/**
 * @return array<string, array{
 *   iterations?: int,
 *   samples?: int,
 *   warmup?: int,
 *   optional?: bool,
 *   setup?: callable(): mixed,
 *   run: callable(mixed, int): mixed,
 *   teardown?: callable(mixed): void
 * }>
 */
$tempDir = static function (): string {
    $dir = sys_get_temp_dir() . '/stougeiro_session_bench_' . uniqid('', true);

    if ( ! is_dir($dir)) {
        mkdir($dir, 0700, true);
    }

    return $dir;
};

$cleanup = static function (mixed $state): void {
    $dir = is_array($state) && isset($state['dir']) ? (string) $state['dir'] : (string) $state;

    if ( ! is_dir($dir)) {
        return;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($iterator as $item) {
        if ($item->isDir()) {
            rmdir($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }

    rmdir($dir);
};

return [
    'session.config.default' => [
        'iterations' => 10000,
        'run' => static fn (mixed $state, int $i): SessionConfig => new SessionConfig([]),
    ],
    'session.config.custom' => [
        'iterations' => 10000,
        'run' => static fn (mixed $state, int $i): SessionConfig => new SessionConfig([
            'name' => 'BENCH_SESSID',
            'handler' => 'file',
            'storage' => sys_get_temp_dir(),
            'gc' => ['maxlifetime' => 1800, 'probability' => 1, 'divisor' => 100],
            'guard' => ['regeneration' => 300],
        ]),
    ],
    'session.start' => [
        'iterations' => 1000,
        'setup' => static fn (): string => $tempDir(),
        'run' => static function (mixed $state, int $i): void {
            $session = new TestableSession(new SessionConfig(['storage' => $state]));
            $session->start();
        },
        'teardown' => $cleanup,
    ],
    'session.set_get_remove' => [
        'iterations' => 10000,
        'setup' => static function () use ($tempDir): array {
            $dir = $tempDir();
            $session = new TestableSession(new SessionConfig(['storage' => $dir]));
            $session->start();

            return ['session' => $session, 'dir' => $dir];
        },
        'run' => static function (mixed $state, int $i): void {
            $state['session']->set("key_{$i}", $i);
            $state['session']->get("key_{$i}");
            $state['session']->remove("key_{$i}");
        },
        'teardown' => static function (mixed $state) use ($cleanup): void {
            $state['session']->destroy();
            $cleanup($state);
        },
    ],
    'session.clear' => [
        'iterations' => 1,
        'samples' => 5,
        'warmup' => 0,
        'setup' => static function () use ($tempDir): array {
            $dir = $tempDir();
            $session = new TestableSession(new SessionConfig(['storage' => $dir]));
            $session->start();

            for ($i = 0; $i < 10; $i++) {
                $session->set("key_{$i}", $i);
            }

            return ['session' => $session, 'dir' => $dir];
        },
        'run' => static fn (mixed $state, int $i): mixed => $state['session']->clear(),
        'teardown' => static function (mixed $state) use ($cleanup): void {
            $state['session']->destroy();
            $cleanup($state);
        },
    ],
    'session.id_validation.valid' => [
        'iterations' => 10000,
        'setup' => static function () use ($tempDir): array {
            $dir = $tempDir();

            return ['handler' => new FileSessionHandler($dir), 'dir' => $dir];
        },
        'run' => static fn (mixed $state, int $i): bool => $state['handler']->validateId('abc123XYZ'),
        'teardown' => $cleanup,
    ],
    'session.id_validation.invalid' => [
        'iterations' => 10000,
        'setup' => static function () use ($tempDir): array {
            $dir = $tempDir();

            return ['handler' => new FileSessionHandler($dir), 'dir' => $dir];
        },
        'run' => static fn (mixed $state, int $i): bool => $state['handler']->validateId('../etc/passwd'),
        'teardown' => $cleanup,
    ],
    'session.regenerate' => [
        'iterations' => 10000,
        'setup' => static function () use ($tempDir): array {
            $dir = $tempDir();
            $session = new TestableSession(new SessionConfig(['storage' => $dir]));
            $session->start();

            return ['session' => $session, 'dir' => $dir];
        },
        'run' => static fn (mixed $state, int $i): mixed => $state['session']->regenerate(),
        'teardown' => static function (mixed $state) use ($cleanup): void {
            $state['session']->destroy();
            $cleanup($state);
        },
    ],
    'flash.set_get_clear' => [
        'iterations' => 10000,
        'setup' => static function () use ($tempDir): array {
            $dir = $tempDir();
            $session = new TestableSession(new SessionConfig(['storage' => $dir]));
            $session->start();
            $flash = new Flash($session);

            return ['flash' => $flash, 'session' => $session, 'dir' => $dir];
        },
        'run' => static function (mixed $state, int $i): void {
            $state['flash']->set("key_{$i}", $i);
            $state['flash']->get("key_{$i}");
            $state['flash']->clear();
        },
        'teardown' => static function (mixed $state) use ($cleanup): void {
            $state['session']->destroy();
            $cleanup($state);
        },
    ],

    'file.write_close' => [
        'iterations' => 1000,
        'setup' => static function () use ($tempDir): array {
            $dir = $tempDir();

            return ['handler' => new FileSessionHandler($dir), 'dir' => $dir];
        },
        'run' => static function (mixed $state, int $i): void {
            $state['handler']->write("bench_{$i}", str_repeat('x', 1024));
            $state['handler']->close();
        },
        'teardown' => $cleanup,
    ],
    'file.read_disk' => [
        'iterations' => 100,
        'samples' => 3,
        'warmup' => 0,
        'setup' => static function () use ($tempDir): array {
            $dir = $tempDir();
            $seed = new FileSessionHandler($dir);

            for ($i = 0; $i < 1000; $i++) {
                $seed->write("seed_{$i}", str_repeat('y', 1024));
            }

            $seed->close();

            return ['reader' => new FileSessionHandler($dir), 'dir' => $dir];
        },
        'run' => static fn (mixed $state, int $i): string|false => $state['reader']->read("seed_{$i}"),
        'teardown' => $cleanup,
    ],
    'file.handler_construct' => [
        'iterations' => 1000,
        'setup' => static fn (): string => $tempDir(),
        'run' => static function (mixed $state, int $i): void {
            new FileSessionHandler($state);
        },
        'teardown' => $cleanup,
    ],
    'file.read_cache_hit' => [
        'iterations' => 10000,
        'setup' => static function () use ($tempDir): array {
            $dir = $tempDir();
            $handler = new FileSessionHandler($dir);
            $handler->write('seed', str_repeat('y', 1024));
            $handler->close();
            $handler->read('seed');

            return ['handler' => $handler, 'dir' => $dir];
        },
        'run' => static fn (mixed $state, int $i): string|false => $state['handler']->read('seed'),
        'teardown' => $cleanup,
    ],
    'file.gc_200' => [
        'iterations' => 1,
        'samples' => 5,
        'warmup' => 0,
        'setup' => static function () use ($tempDir): array {
            $dir = $tempDir();
            $handler = new FileSessionHandler($dir);

            for ($i = 0; $i < 200; $i++) {
                $handler->write("gc_{$i}", 'data');
            }

            $handler->close();

            foreach (glob($dir . '/sess_*') ?: [] as $file) {
                touch($file, time() - 3600);
            }

            return ['handler' => $handler, 'dir' => $dir];
        },
        'run' => static fn (mixed $state, int $i): int|false => $state['handler']->gc(1800),
        'teardown' => $cleanup,
    ],
    'file.update_timestamp' => [
        'iterations' => 1000,
        'setup' => static function () use ($tempDir): array {
            $dir = $tempDir();
            $handler = new FileSessionHandler($dir);
            $handler->write('seed', 'data');
            $handler->close();

            return ['handler' => $handler, 'dir' => $dir];
        },
        'run' => static fn (mixed $state, int $i): bool => $state['handler']->updateTimestamp('seed', 'data'),
        'teardown' => $cleanup,
    ],

    'sqlite.write_close' => [
        'iterations' => 1000,
        'setup' => static function () use ($tempDir): array {
            $dir = $tempDir();

            return ['handler' => new SqliteSessionHandler($dir), 'dir' => $dir];
        },
        'run' => static function (mixed $state, int $i): void {
            $state['handler']->write("bench_{$i}", str_repeat('x', 1024));
            $state['handler']->close();
        },
        'teardown' => $cleanup,
    ],
    'sqlite.read_disk' => [
        'iterations' => 100,
        'samples' => 3,
        'warmup' => 0,
        'setup' => static function () use ($tempDir): array {
            $dir = $tempDir();
            $seed = new SqliteSessionHandler($dir);

            for ($i = 0; $i < 1000; $i++) {
                $seed->write("seed_{$i}", str_repeat('y', 1024));
            }

            $seed->close();

            return ['reader' => new SqliteSessionHandler($dir), 'dir' => $dir];
        },
        'run' => static fn (mixed $state, int $i): string|false => $state['reader']->read("seed_{$i}"),
        'teardown' => $cleanup,
    ],
    'sqlite.handler_construct' => [
        'iterations' => 100,
        'samples' => 3,
        'setup' => static fn (): string => $tempDir(),
        'run' => static function (mixed $state, int $i): void {
            new SqliteSessionHandler($state);
        },
        'teardown' => $cleanup,
    ],
    'sqlite.read_cache_hit' => [
        'iterations' => 10000,
        'setup' => static function () use ($tempDir): array {
            $dir = $tempDir();
            $handler = new SqliteSessionHandler($dir);
            $handler->write('seed', str_repeat('y', 1024));
            $handler->close();
            $handler->read('seed');

            return ['handler' => $handler, 'dir' => $dir];
        },
        'run' => static fn (mixed $state, int $i): string|false => $state['handler']->read('seed'),
        'teardown' => $cleanup,
    ],
    'sqlite.gc_200' => [
        'iterations' => 1,
        'samples' => 5,
        'warmup' => 0,
        'setup' => static function () use ($tempDir): array {
            $dir = $tempDir();
            $handler = new SqliteSessionHandler($dir);

            for ($i = 0; $i < 200; $i++) {
                $handler->write("gc_{$i}", 'data');
            }

            $handler->close();

            return ['handler' => $handler, 'dir' => $dir];
        },
        'run' => static fn (mixed $state, int $i): int|false => $state['handler']->gc(-1),
        'teardown' => $cleanup,
    ],
    'session.native_start' => [
        'optional' => true,
        'iterations' => 50,
        'samples' => 3,
        'warmup' => 0,
        'setup' => static fn (): string => $tempDir(),
        'run' => static function (mixed $state, int $i): void {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            $session = new Session(new SessionConfig([
                'name' => 'BENCH_NATIVE',
                'storage' => $state,
            ]));

            $session->start();
            $session->destroy();
        },
        'teardown' => $cleanup,
    ],
    'sqlite.update_timestamp' => [
        'iterations' => 1000,
        'setup' => static function () use ($tempDir): array {
            $dir = $tempDir();
            $handler = new SqliteSessionHandler($dir);
            $handler->write('seed', 'data');
            $handler->close();

            return ['handler' => $handler, 'dir' => $dir];
        },
        'run' => static fn (mixed $state, int $i): bool => $state['handler']->updateTimestamp('seed', 'data'),
        'teardown' => $cleanup,
    ],
];
