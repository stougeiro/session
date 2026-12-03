<?php declare(strict_types=1);

namespace STDW\Session;

use STDW\Contract\Session\SessionInterface;
use STDW\Contract\Session\SessionConfigInterface;
use STDW\Contract\Session\Type\SameSite;
use STDW\Session\Handler\FileSessionHandler;
use STDW\Session\Handler\SqliteSessionHandler;

use SessionHandlerInterface;
use RuntimeException;


class Session implements SessionInterface
{
    private const RESERVED_KEYS = [
        '_last_activity_' => true,
        '_last_regeneration_' => true,
    ];


    /**
     * @param SessionConfigInterface $config
     * @throws RuntimeException
     */
    public function __construct(
        protected SessionConfigInterface $config
    ) {
        if ($this->isSessionStatusDisabled()) {
            throw new RuntimeException('Session is disabled in the current PHP configuration');
        }
    }


    /** @return void
     */
    public function start(): void
    {
        if ($this->isSessionStatusNone()) {
            $this->doSessionStart();
        }

        $this->handleActivity();
        $this->handleRegeneration();
    }

    /** @return string
     */
    public function id(): string
    {
        return $this->getSessionId();
    }

    /**  void
     */
    public function regenerate(): void
    {
        if ( ! $this->isSessionStatusActive()) {
            return;
        }

        $this->doSessionRegenerateId();
        $this->setLastRegeneration(time());
    }

    /**
     * @param string $key
     * @return bool
     */
    public function has(string $key): bool
    {
        return array_key_exists($key, $_SESSION);
    }

    /**
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public function get(string $key, mixed $default = null): mixed
    {
        if (isset(self::RESERVED_KEYS[$key])) {
            return $default;
        }

        return $_SESSION[$key] ?? $default;
    }

    /**
     * @param string $key
     * @param mixed $value
     * @return void
     * @throws RuntimeException
     */
    public function set(string $key, mixed $value): void
    {
        if (isset(self::RESERVED_KEYS[$key])) {
            throw new RuntimeException("Cannot write to reserved session key '{$key}'");
        }

        $_SESSION[$key] = $value;
    }

    /**
     * @param string $key
     * @return void
     * @throws RuntimeException
     */
    public function remove(string $key): void
    {
        if (isset(self::RESERVED_KEYS[$key])) {
            throw new RuntimeException("Cannot remove reserved session key '{$key}'");
        }

        unset($_SESSION[$key]);
    }

    /** @return void
     */
    public function clear(): void
    {
        foreach ($_SESSION as $key => $_) {
            if ( ! isset(self::RESERVED_KEYS[$key])) {
                unset($_SESSION[$key]);
            }
        }

        $this->setLastActivity(time());
    }

    /** @return void
     */
    public function destroy(): void
    {
        if ($this->isSessionStatusActive()) {
            $this->doSessionDestroy();
        }
    }


    protected static function currentSessionStatus(): int
    {
        return session_status();
    }

    protected static function currentSessionId(): string|false
    {
        return session_id();
    }

    protected static function registerSessionHandler(SessionHandlerInterface $handler, bool $registerShutdown): bool
    {
        return session_set_save_handler($handler, $registerShutdown);
    }

    protected static function setIni(string $name, string|int $value): string|false
    {
        return ini_set($name, (string) $value);
    }

    protected static function setCacheLimiter(?string $value): string|false
    {
        return session_cache_limiter($value);
    }

    /**
     * @param array{lifetime: int, path: string, domain: string, secure: bool, httponly: bool, samesite: 'Lax'|'None'|'Strict'} $params
     */
    protected static function setSessionCookieParams(array $params): bool
    {
        return session_set_cookie_params($params);
    }

    protected static function startSession(): bool
    {
        return session_start();
    }

    protected static function regenerateSessionId(bool $deleteOldSession): bool
    {
        return session_regenerate_id($deleteOldSession);
    }

    protected static function destroySession(): bool
    {
        return session_destroy();
    }

    /**
     * @return array{lifetime: int<0, max>, path: non-falsy-string, domain: string, secure: bool, httponly: bool, samesite: 'Lax'|'lax'|'None'|'none'|'Strict'|'strict'}
     */
    protected static function getSessionCookieParams(): array
    {
        /** @var array{lifetime: int<0, max>, path: non-falsy-string, domain: string, secure: bool, httponly: bool, samesite: 'Lax'|'lax'|'None'|'none'|'Strict'|'strict'} $params */
        $params = session_get_cookie_params();

        return $params;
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
        return setcookie($name, $value, $expires, $path, $domain, $secure, $httponly);
    }

    /** @return bool
     */
    protected function isSessionStatusDisabled(): bool
    {
        return static::currentSessionStatus() === PHP_SESSION_DISABLED;
    }

    /** @return bool
     */
    protected function isSessionStatusNone(): bool
    {
        return static::currentSessionStatus() === PHP_SESSION_NONE;
    }

    /** @return bool
     */
    protected function isSessionStatusActive(): bool
    {
        return static::currentSessionStatus() === PHP_SESSION_ACTIVE;
    }

    /** @return string
     */
    protected function getSessionId(): string
    {
        $id = static::currentSessionId();

        return $id === false ? '' : $id;
    }

    /** @return void
     */
    protected function applyHandlerSettings(): void
    {
        $handler = $this->createHandler(
            $this->config->handler(),
            $this->config->storage()
        );

        static::registerSessionHandler($handler, true);
    }

    /** @return void
     */
    protected function applyIniSettings(): void
    {
        $name = $this->config->name();
        $storage = $this->config->storage();

        static::setIni('session.name', $name);

        static::setIni('session.save_path', $storage);

        static::setIni('session.gc_maxlifetime', $this->config->gcMaxLifetime());
        static::setIni('session.gc_probability', $this->config->gcProbability());
        static::setIni('session.gc_divisor', $this->config->gcDivisor());

        static::setIni('session.use_strict_mode', '1');
        static::setIni('session.use_cookies', '1');
        static::setIni('session.use_only_cookies', '1');
        static::setIni('session.use_trans_sid', '0');

        static::setCacheLimiter('nocache');
    }

    /** @return void
     */
    protected function applyCookieSettings(): void
    {
        $sameSite = $this->config->cookieSameSite();

        static::setSessionCookieParams([
            'lifetime' => $this->config->cookieLifetime(),
            'path'     => '/',
            'domain'   => '',
            'secure'   => $this->isHttps(),
            'httponly' => true,
            'samesite' => $this->resolveSameSite($sameSite)->value,
        ]);
    }

    /** @return void
     */
    protected function doSessionStart(): void
    {
        $this->applyHandlerSettings();
        $this->applyIniSettings();
        $this->applyCookieSettings();

        static::startSession();

        if ( ! isset($_SESSION['_last_activity_'])) {
            $this->setLastActivity(time());
        }

        if ( ! isset($_SESSION['_last_regeneration_'])) {
            $this->setLastRegeneration(time());
        }
    }

    /**
     * @param string $type
     * @param string $path
     * @return SessionHandlerInterface
     */
    protected function createHandler(string $type, string $path): SessionHandlerInterface
    {
        return match ($type) {
            'sqlite' => new SqliteSessionHandler($path),
            default  => new FileSessionHandler($path),
        };
    }

    /** @return void
     */
    protected function handleActivity(): void
    {
        $now = time();
        $last = $this->getLastActivity();
        $timeout = $this->config->gcMaxLifetime();

        if (($now - $last) > $timeout) {
            $this->doSessionDestroy();
            $this->doSessionStart();
        }

        $this->setLastActivity($now);
    }

    /** @return void
     */
    protected function handleRegeneration(): void
    {
        $now = time();
        $last = $this->getLastRegeneration();

        if (($now - $last) > $this->config->guardRegeneration()) {
            $this->regenerate();
        }
    }

    /** @return void
     */
    protected function doSessionRegenerateId(): void
    {
        static::regenerateSessionId(true);
    }

    /** @return void
     */
    protected function doSessionDestroy(): void
    {
        static::destroySession();

        $params = static::getSessionCookieParams();

        static::sendCookie(
            $this->config->name(),
            '',
            time() - 3600,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly'],
        );
    }

    /** @return bool
     */
    protected function isHttps(): bool
    {
        $https = $_SERVER['HTTPS'] ?? null;
        $port = $_SERVER['SERVER_PORT'] ?? null;

        $isHttp = ($https !== null && (empty($https) || $https === 'off'))
            || ($port !== null && $port !== 443);

        return ! $isHttp;
    }

    /**
     * @param SameSite $sameSite
     * @return SameSite
     */
    protected function resolveSameSite(SameSite $sameSite): SameSite
    {
        if ($sameSite === SameSite::None && ! $this->isHttps()) {
            return SameSite::Lax;
        }

        return $sameSite;
    }

    /** @return int
     */
    protected function getLastActivity(): int
    {
        $last = $_SESSION['_last_activity_'] ?? 0;

        if (is_int($last)) {
            return $last;
        }

        if (is_numeric($last)) {
            return (int) $last;
        }

        return 0;
    }

    /**
     * @param int $time
     * @return void
     */
    protected function setLastActivity(int $time): void
    {
        $_SESSION['_last_activity_'] = $time;
    }

    /** @return int
     */
    protected function getLastRegeneration(): int
    {
        $last = $_SESSION['_last_regeneration_'] ?? 0;

        if (is_int($last)) {
            return $last;
        }

        if (is_numeric($last)) {
            return (int) $last;
        }

        return 0;
    }

    /**
     * @param int $time
     * @return void
     */
    protected function setLastRegeneration(int $time): void
    {
        $_SESSION['_last_regeneration_'] = $time;
    }
}
