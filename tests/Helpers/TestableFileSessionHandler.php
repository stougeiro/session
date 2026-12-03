<?php declare(strict_types=1);

namespace Tests\Helpers;

use STDW\Session\Handler\FileSessionHandler;

final class TestableFileSessionHandler extends FileSessionHandler
{
    public static bool $failCreateDirectory = false;

    public static bool $failWrite = false;

    protected function createDirectory(string $path): bool
    {
        return self::$failCreateDirectory ? false : parent::createDirectory($path);
    }

    protected function writeFile(string $file, string $data): int|false
    {
        return self::$failWrite ? false : parent::writeFile($file, $data);
    }
}
