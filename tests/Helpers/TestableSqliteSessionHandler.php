<?php declare(strict_types=1);

namespace Tests\Helpers;

use PDOStatement;
use STDW\Session\Handler\SqliteSessionHandler;

final class TestableSqliteSessionHandler extends SqliteSessionHandler
{
    public static bool $failCreateDirectory = false;

    public static bool $failRead = false;

    public static bool $failGc = false;

    public static bool $failInsert = false;

    public static bool $failBegin = false;

    public static bool $failCommit = false;

    public static bool $rolledBack = false;

    protected function createDirectory(string $path): bool
    {
        return self::$failCreateDirectory ? false : parent::createDirectory($path);
    }

    /**
     * @param array<string, mixed> $params
     */
    protected function executeStatement(PDOStatement $stmt, array $params = []): bool
    {
        if (self::$failRead && $stmt === $this->stmtRead) {
            return false;
        }

        if (self::$failGc && $stmt === $this->stmtDeleteExpired) {
            return false;
        }

        if (self::$failInsert && $stmt === $this->stmtInsert) {
            return false;
        }

        return parent::executeStatement($stmt, $params);
    }

    protected function beginTransaction(): bool
    {
        return self::$failBegin ? false : parent::beginTransaction();
    }

    protected function commit(): bool
    {
        return self::$failCommit ? false : parent::commit();
    }

    protected function rollback(): bool
    {
        self::$rolledBack = true;

        return parent::rollback();
    }
}
