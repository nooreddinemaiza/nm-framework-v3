<?php

declare(strict_types=1);

namespace App\Services\Providers;

use Core\Container\AbstractServiceProvider;
use Core\Http\Session\Handler\RedisSessionHandler;
use Core\Http\Session\RememberMeStoreInterface;
use Core\Http\Session\Session;
use Core\Http\SessionInterface;
use Core\Support\Str;
use App\Support\Auth\UserSessionRememberMeStore;

final class SessionServiceProvider extends AbstractServiceProvider
{
    protected bool $defer = false;

    /** @var string[] */
    protected array $provides = [
        SessionInterface::class,
        Session::class,
        RememberMeStoreInterface::class,
    ];

    public function register(): void
    {
        $this->registerSessionInterface();
    }

    public function boot(): void {}

    private function registerSessionInterface(): void
    {
        $this->container->singleton(RememberMeStoreInterface::class, function () {
            return new UserSessionRememberMeStore();
        });

        $this->container->singleton(SessionInterface::class, function () {
            $env = $this->get('env');

            $name = Str::toSessionName((string) $env->get('APP_NAME', 'APP'));
            $appUrl = trim((string) $env->get('APP_URL', ''));
            $scheme = parse_url($appUrl, PHP_URL_SCHEME);
            $secureCookie = is_string($scheme) && strtolower($scheme) === 'https';
            $idleTimeout = (int) $env->get('SESSION_IDLE_TIMEOUT', 1800);

            // --- Durcissement PHP : doit être posé AVANT session_start() ---
            if (PHP_SAPI !== 'cli') {
                ini_set('session.use_strict_mode', '1');   // refuse les IDs inconnus (fixation)
                ini_set('session.use_only_cookies', '1');  // pas d'ID dans l'URL
                ini_set('session.use_trans_sid', '0');
                ini_set('session.cookie_httponly', '1');
                ini_set('session.gc_maxlifetime', (string) $idleTimeout);
            }

            // --- Backend de stockage ---
            if (strtolower((string) $env->get('SESSION_DRIVER', 'files')) === 'redis' && PHP_SAPI !== 'cli') {
                $this->useRedisHandler($env, $name, $idleTimeout);
            }

            $session = new Session;
            $session->setName($name . '_SESSION');
            $session->setConfig([
                'lifetime' => (int) $env->get('SESSION_LIFETIME', 3600),
                'idle_timeout' => $idleTimeout,
                'domain' => $env->get('SESSION_DOMAIN', ''),
                'secure' => (bool) $env->get('SESSION_SECURE_COOKIE', $secureCookie),
                'samesite' => $env->get('SESSION_SAME_SITE', 'Lax'),
            ]);

            // $session->setRememberMeStore($this->container->get(RememberMeStoreInterface::class));

            if (PHP_SAPI !== 'cli') {
                $session->start();
            }

            return $session;
        });

        $this->container->alias(Session::class, SessionInterface::class);
        $this->container->alias('session', SessionInterface::class);
    }

    /**
     * Branche RedisSessionHandler. Variables .env :
     *   SESSION_DRIVER=redis
     *   REDIS_HOST=127.0.0.1   (préfixer par "tls://" pour du TLS)
     *   REDIS_PORT=6379
     *   REDIS_PASSWORD=
     *   REDIS_SESSION_DB=1     (base dédiée : un FLUSHDB du cache ne tue pas les sessions)
     */
    private function useRedisHandler(object $env, string $appName, int $idleTimeout): void
    {
        if (!extension_loaded('redis')) {
            throw new \RuntimeException('SESSION_DRIVER=redis requiert l\'extension PHP "redis".');
        }

        $redis = new \Redis();
        $redis->connect(
            (string) $env->get('REDIS_HOST', '127.0.0.1'),
            (int) $env->get('REDIS_PORT', 6379),
            2.0 // timeout de connexion (s) : on échoue vite plutôt que de bloquer le worker
        );

        $password = (string) $env->get('REDIS_PASSWORD', '');
        if ($password !== '') {
            $redis->auth($password);
        }

        $redis->select((int) $env->get('REDIS_SESSION_DB', 1));
        $redis->setOption(\Redis::OPT_READ_TIMEOUT, 3.0);

        session_set_save_handler(
            new RedisSessionHandler(
                $redis,
                ttl: $idleTimeout,
                prefix: strtolower($appName) . ':sess:',
            ),
            true // register_shutdown : écriture/fermeture garanties
        );
    }
}
