<?php declare(strict_types=1);

namespace Bench\Support;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use STDW\Session\SessionConfig;
use Tests\Helpers\TestableSession;

final class SessionFixture
{
    public function __construct(
        public readonly string $dir,
        public readonly TestableSession $session,
    ) { }


    /**
     * @param array<string, mixed> $config
     */
    public static function start(array $config = []): self
    {
        $dir = self::tempDir();
        $session = new TestableSession(new SessionConfig(array_merge([
            'storage' => $dir,
        ], $config)));
        $session->start();

        return new self($dir, $session);
    }

    public static function tempDir(): string
    {
        $dir = sys_get_temp_dir() . '/stougeiro_session_bench_' . uniqid('', true);

        if ( ! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }

        return $dir;
    }

    public static function removeDir(string $dir): void
    {
        if ( ! is_dir($dir)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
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
    }

    public function cleanup(): void
    {
        $this->session->destroy();
        self::removeDir($this->dir);
    }
}
