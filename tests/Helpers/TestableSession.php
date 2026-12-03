<?php declare(strict_types=1);

namespace Tests\Helpers;

use STDW\Contract\Session\SessionConfigInterface;
use STDW\Session\Session;

class TestableSession extends Session
{
    public static ?int $initialStatus = null;

    public static int $status = PHP_SESSION_NONE;

    public static int $regenerations = 0;

    public static int $destroys = 0;

    public static bool $handlerRegistered = false;

    public static bool $cookieSent = false;

    /** @var array<string, string|int> */
    public static array $ini = [];

    public static ?string $cacheLimiter = null;

    /** @var array<string, mixed> */
    public static array $cookieParams = [];

    public function __construct(SessionConfigInterface $config)
    {
        self::$status = self::$initialStatus ?? PHP_SESSION_NONE;
        self::$regenerations = 0;
        self::$destroys = 0;
        self::$handlerRegistered = false;
        self::$cookieSent = false;
        self::$ini = [];
        self::$cacheLimiter = null;
        self::$cookieParams = [];

        parent::__construct($config);
    }

    protected static function currentSessionStatus(): int
    {
        return self::$status;
    }

    protected static function currentSessionId(): string|false
    {
        return 'test_session_id';
    }

    protected static function registerSessionHandler(\SessionHandlerInterface $handler, bool $registerShutdown): bool
    {
        self::$handlerRegistered = true;

        return true;
    }

    protected static function setIni(string $name, string|int $value): string|false
    {
        self::$ini[$name] = $value;

        return (string) $value;
    }

    protected static function setCacheLimiter(?string $value): string|false
    {
        self::$cacheLimiter = $value;

        return $value ?? '';
    }

    protected static function setSessionCookieParams(array $params): bool
    {
        self::$cookieParams = $params;

        return true;
    }

    protected static function startSession(): bool
    {
        if ( ! isset($_SESSION) || ! is_array($_SESSION)) {
            $_SESSION = [];
        }

        self::$status = PHP_SESSION_ACTIVE;

        return true;
    }

    protected static function regenerateSessionId(bool $deleteOldSession): bool
    {
        self::$regenerations++;

        return true;
    }

    protected static function destroySession(): bool
    {
        self::$status = PHP_SESSION_NONE;
        self::$destroys++;
        $_SESSION = [];

        return true;
    }

    /**
     * @return array{path: string, domain: string, secure: bool, httponly: bool}
     */
    protected static function getSessionCookieParams(): array
    {
        return [
            'path' => '/',
            'domain' => '',
            'secure' => false,
            'httponly' => true,
        ];
    }

    protected static function sendCookie(
        string $name,
        string $value,
        int $expires,
        string $path,
        string $domain,
        bool $secure,
        bool $httponly
    ): bool {
        self::$cookieSent = true;

        return true;
    }

    public function publicGetLastActivity(): int
    {
        return $this->getLastActivity();
    }

    public function publicSetLastActivity(int $time): void
    {
        $this->setLastActivity($time);
    }

    public function publicGetLastRegeneration(): int
    {
        return $this->getLastRegeneration();
    }

    public function publicSetLastRegeneration(int $time): void
    {
        $this->setLastRegeneration($time);
    }
}
