<?php declare(strict_types=1);

namespace Bench\Support;

use Closure;
use STDW\Session\Handler\FileSessionHandler;
use STDW\Session\Handler\SqliteSessionHandler;

final class HandlerFixture
{
    /**
     * @param Closure(string): (FileSessionHandler|SqliteSessionHandler) $factory
     */
    public function __construct(
        public readonly string $dir,
        public readonly FileSessionHandler|SqliteSessionHandler $handler,
        private readonly Closure $factory,
    ) { }


    public static function file(?string $dir = null): self
    {
        $dir ??= SessionFixture::tempDir();
        $factory = static fn (string $path): FileSessionHandler => new FileSessionHandler($path);

        return new self($dir, $factory($dir), $factory);
    }

    public static function sqlite(?string $dir = null): self
    {
        $dir ??= SessionFixture::tempDir();
        $factory = static fn (string $path): SqliteSessionHandler => new SqliteSessionHandler($path);

        return new self($dir, $factory($dir), $factory);
    }

    public function reader(): self
    {
        return new self($this->dir, ($this->factory)($this->dir), $this->factory);
    }

    public function close(): void
    {
        $this->handler->close();
    }

    public function cleanup(): void
    {
        $this->handler->close();
        SessionFixture::removeDir($this->dir);
    }
}
