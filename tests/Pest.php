<?php declare(strict_types=1);

use Tests\Helpers\SessionTestHelper;

pest()->extend(Tests\TestCase::class)->in('Feature', 'Unit', 'Performance');

uses(SessionTestHelper::class);

function createTestSession(array $overrides = []): \STDW\Session\Session
{
    return (new class {
        use SessionTestHelper;
    })->createSession($overrides);
}

function createTestableSession(array $overrides = []): \Tests\Helpers\TestableSession
{
    return (new class {
        use SessionTestHelper;
    })->createTestableSession($overrides);
}

function createTestFlash(array $overrides = []): \STDW\Session\Flash
{
    return (new class {
        use SessionTestHelper;
    })->createFlash($overrides);
}

function createTestableFlash(array $overrides = []): \STDW\Session\Flash
{
    return (new class {
        use SessionTestHelper;
    })->createTestableFlash($overrides);
}

function tempDir(): string
{
    return (new class {
        use SessionTestHelper;
    })->getTempDir();
}

function cleanDir(string $dir): void
{
    (new class {
        use SessionTestHelper;
    })->cleanDir($dir);
}
