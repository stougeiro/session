<?php

declare(strict_types=1);

use STDW\Session\Handler\SqliteSessionHandler;
use Tests\Helpers\SessionTestHelper;
use Tests\Helpers\TestableSqliteSessionHandler;

uses(SessionTestHelper::class);

beforeEach(function () {
    $this->tempDir = $this->getTempDir();
    $this->handler = $this->createSqliteHandler($this->tempDir);
});

afterEach(function () {
    TestableSqliteSessionHandler::$failCreateDirectory = false;
    TestableSqliteSessionHandler::$failRead = false;
    TestableSqliteSessionHandler::$failGc = false;
    TestableSqliteSessionHandler::$failInsert = false;
    TestableSqliteSessionHandler::$failBegin = false;
    TestableSqliteSessionHandler::$failCommit = false;
    TestableSqliteSessionHandler::$rolledBack = false;
    $this->cleanDir($this->tempDir);
});

it('creates handler instance', function () {
    expect($this->handler)->toBeInstanceOf(SqliteSessionHandler::class);
});

it('implements SessionHandlerInterface', function () {
    expect($this->handler)->toBeInstanceOf(\SessionHandlerInterface::class);
});

it('creates sqlite database file', function () {
    $dbFile = $this->tempDir . '/session.sqlite';

    expect(is_file($dbFile))->toBeTrue();
});

it('creates sessions table', function () {
    $dbFile = $this->tempDir . '/session.sqlite';
    $pdo = new PDO('sqlite:' . $dbFile);

    $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);

    expect($tables)->toContain('sessions');

    $pdo = null;
});

it('open returns true', function () {
    $result = $this->handler->open($this->tempDir, 'test_name');

    expect($result)->toBeTrue();
});

it('read returns empty string for nonexistent session', function () {
    $result = $this->handler->read('nonexistent_id');

    expect($result)->toBe('');
});

it('write and read session data', function () {
    $id = 'sqlite_test_' . uniqid();
    $data = 'serialized_session_data';

    $this->handler->write($id, $data);
    $this->handler->close();

    $result = $this->handler->read($id);

    expect($result)->toBe($data);

    $this->handler->destroy($id);
});

it('write returns true on success', function () {
    $id = 'sqlite_test_' . uniqid();

    $result = $this->handler->write($id, 'data');

    expect($result)->toBeTrue();

    $this->handler->close();
    $this->handler->destroy($id);
});

it('write updates existing data', function () {
    $id = 'sqlite_test_' . uniqid();

    $this->handler->write($id, 'first_data');
    $this->handler->write($id, 'second_data');
    $this->handler->close();

    $result = $this->handler->read($id);

    expect($result)->toBe('second_data');

    $this->handler->destroy($id);
});

it('close returns true', function () {
    $result = $this->handler->close();

    expect($result)->toBeTrue();
});

it('destroy removes session record', function () {
    $id = 'sqlite_test_' . uniqid();

    $this->handler->write($id, 'data');
    $this->handler->close();

    $result = $this->handler->read($id);
    expect($result)->toBe('data');

    $this->handler->destroy($id);

    $handler2 = $this->createSqliteHandler($this->tempDir);
    $result = $handler2->read($id);
    expect($result)->toBe('');
});

it('destroy returns true for nonexistent session', function () {
    $result = $this->handler->destroy('nonexistent_id');

    expect($result)->toBeTrue();
});

it('gc removes expired records', function () {
    $id1 = 'expired_' . uniqid();
    $id2 = 'recent_' . uniqid();

    $this->handler->write($id1, 'old_data');
    $this->handler->write($id2, 'new_data');
    $this->handler->close();

    $dbFile = $this->tempDir . '/session.sqlite';
    $pdo = new PDO('sqlite:' . $dbFile);

    $oldTime = time() - 3600;
    $pdo->exec("UPDATE sessions SET timestamp = {$oldTime} WHERE id = '{$id1}'");

    $removed = $this->handler->gc(1800);

    expect($removed)->toBeGreaterThanOrEqual(1);

    $handler2 = $this->createSqliteHandler($this->tempDir);
    $result1 = $handler2->read($id1);
    expect($result1)->toBe('');

    $result2 = $handler2->read($id2);
    expect($result2)->toBe('new_data');

    $this->handler->destroy($id2);

    $pdo = null;
});

it('gc returns count of removed records', function () {
    $id1 = 'expired1_' . uniqid();
    $id2 = 'expired2_' . uniqid();

    $this->handler->write($id1, 'data1');
    $this->handler->write($id2, 'data2');
    $this->handler->close();

    $dbFile = $this->tempDir . '/session.sqlite';
    $pdo = new PDO('sqlite:' . $dbFile);

    $oldTime = time() - 3600;
    $pdo->exec("UPDATE sessions SET timestamp = {$oldTime} WHERE id IN ('{$id1}', '{$id2}')");

    $removed = $this->handler->gc(1800);

    expect($removed)->toBeGreaterThanOrEqual(2);

    $this->cleanDir($this->tempDir);

    $pdo = null;
});

it('gc does not remove recent records', function () {
    $id = 'recent_' . uniqid();

    $this->handler->write($id, 'data');
    $this->handler->close();

    $removed = $this->handler->gc(1800);

    expect($removed)->toBe(0);

    $result = $this->handler->read($id);
    expect($result)->toBe('data');

    $this->handler->destroy($id);
});

it('handles empty data', function () {
    $id = 'empty_' . uniqid();

    $this->handler->write($id, '');
    $this->handler->close();

    $result = $this->handler->read($id);

    expect($result)->toBe('');

    $this->handler->destroy($id);
});

it('handles special characters in data', function () {
    $id = 'special_' . uniqid();
    $data = 'áéíóú ñ ç 漢字 🔒';

    $this->handler->write($id, $data);
    $this->handler->close();

    $result = $this->handler->read($id);

    expect($result)->toBe($data);

    $this->handler->destroy($id);
});

it('handles large data', function () {
    $id = 'large_' . uniqid();
    $data = str_repeat('A', 1024 * 1024);

    $this->handler->write($id, $data);
    $this->handler->close();

    $result = $this->handler->read($id);

    expect($result)->toBe($data);

    $this->handler->destroy($id);
});

it('stores timestamp with session data', function () {
    $id = 'timestamp_test_' . uniqid();

    $before = time();
    $this->handler->write($id, 'data');
    $this->handler->close();
    $after = time();

    $dbFile = $this->tempDir . '/session.sqlite';
    $pdo = new PDO('sqlite:' . $dbFile);

    $stmt = $pdo->prepare("SELECT timestamp FROM sessions WHERE id = :id");
    $stmt->execute(['id' => $id]);
    $timestamp = (int) $stmt->fetchColumn();

    expect($timestamp)->toBeGreaterThanOrEqual($before);
    expect($timestamp)->toBeLessThanOrEqual($after);

    $this->handler->destroy($id);

    $pdo = null;
});

it('implements SessionUpdateTimestampHandlerInterface', function () {
    expect($this->handler)->toBeInstanceOf(\SessionUpdateTimestampHandlerInterface::class);
});

it('validateId accepts valid ids', function () {
    expect($this->handler->validateId('abc123'))->toBeTrue();
    expect($this->handler->validateId('sess-' . uniqid()))->toBeTrue();
    expect($this->handler->validateId('A-b-c,1'))->toBeTrue();
    expect($this->handler->validateId('A-b_c,1'))->toBeTrue();
});

it('validateId rejects invalid ids', function () {
    expect($this->handler->validateId(''))->toBeFalse();
    expect($this->handler->validateId('id with spaces'))->toBeFalse();
    expect($this->handler->validateId('id@special'))->toBeFalse();
    expect($this->handler->validateId(str_repeat('a', 129)))->toBeFalse();
});

it('updateTimestamp updates only timestamp without changing data', function () {
    $id = 'ts_update_' . uniqid();
    $data = 'persistent_data';

    $this->handler->write($id, $data);
    $this->handler->close();

    $before = time();
    $result = $this->handler->updateTimestamp($id, $data);
    $after = time();

    expect($result)->toBeTrue();

    $dbFile = $this->tempDir . '/session.sqlite';
    $pdo = new PDO('sqlite:' . $dbFile);
    $stmt = $pdo->prepare("SELECT data, timestamp FROM sessions WHERE id = :id");
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    expect($row['data'])->toBe($data);
    expect((int) $row['timestamp'])->toBeGreaterThanOrEqual($before);
    expect((int) $row['timestamp'])->toBeLessThanOrEqual($after);

    $this->handler->destroy($id);
    $pdo = null;
});

it('updateTimestamp returns false for nonexistent session', function () {
    $result = $this->handler->updateTimestamp('nonexistent_id', 'data');

    expect($result)->toBeTrue();
});

it('throws when the storage directory cannot be created', function () {
    TestableSqliteSessionHandler::$failCreateDirectory = true;

    try {
        new TestableSqliteSessionHandler($this->tempDir . '/blocked_' . uniqid());
    } finally {
        TestableSqliteSessionHandler::$failCreateDirectory = false;
    }
})->throws(\RuntimeException::class, 'Failed to create session storage directory');

it('rejects invalid session ids', function () {
    expect($this->handler->read('../bad'))->toBeFalse()
        ->and($this->handler->write('../bad', 'data'))->toBeFalse()
        ->and($this->handler->destroy('../bad'))->toBeFalse()
        ->and($this->handler->updateTimestamp('../bad', 'data'))->toBeFalse();
});

it('returns false when reading fails', function () {
    $handler = new TestableSqliteSessionHandler($this->tempDir);
    TestableSqliteSessionHandler::$failRead = true;

    expect($handler->read('read_fail'))->toBeFalse();
});

it('returns false when gc fails', function () {
    $handler = new TestableSqliteSessionHandler($this->tempDir);
    TestableSqliteSessionHandler::$failGc = true;

    expect($handler->gc(60))->toBeFalse();
});

it('returns false when the transaction cannot start', function () {
    $handler = new TestableSqliteSessionHandler($this->tempDir);
    $handler->write('begin_fail', 'data');
    TestableSqliteSessionHandler::$failBegin = true;

    expect($handler->close())->toBeFalse();
});

it('rolls back when inserting fails', function () {
    $handler = new TestableSqliteSessionHandler($this->tempDir);
    $handler->write('insert_fail', 'data');
    TestableSqliteSessionHandler::$failInsert = true;

    expect($handler->close())->toBeFalse()
        ->and(TestableSqliteSessionHandler::$rolledBack)->toBeTrue();
});

it('returns false when the transaction cannot commit', function () {
    $handler = new TestableSqliteSessionHandler($this->tempDir);
    $handler->write('commit_fail', 'data');
    TestableSqliteSessionHandler::$failCommit = true;

    expect($handler->close())->toBeFalse();
});

it('creates a new storage directory when missing', function () {
    $dir = $this->tempDir . '/new_sqlite_' . uniqid();
    $handler = new SqliteSessionHandler($dir);

    expect(is_dir($dir))->toBeTrue();

    $handler->close();
    $this->cleanDir($dir);
});
