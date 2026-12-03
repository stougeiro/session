<?php declare(strict_types=1);

use STDW\Session\Session;
use STDW\Session\SessionConfig;

beforeEach(function () {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $this->tempDir = sys_get_temp_dir() . '/stougeiro_session_lifecycle_' . uniqid();

    if ( ! is_dir($this->tempDir)) {
        mkdir($this->tempDir, 0777, true);
    }
});

afterEach(function () {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $files = glob($this->tempDir . '/*');

    foreach ($files === false ? [] : $files as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }

    if (is_dir($this->tempDir)) {
        rmdir($this->tempDir);
    }
});

it('starts, regenerates and destroys a real session', function () {
    $session = new Session(new SessionConfig([
        'name' => 'COVERAGE_SESSID',
        'storage' => $this->tempDir,
    ]));

    $session->start();

    expect($session->id())->toBeString();

    $session->regenerate();
    $session->destroy();
});
