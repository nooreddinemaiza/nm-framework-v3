<?php

declare(strict_types=1);

namespace Core\Application;

use Core\Cache\CacheInterface;
use Core\Cache\CacheManager;
use Core\Cache\FileCache;
use Core\Config\Bridge\EnvironmentConfigBridge;
use Core\Config\Config;
use Core\Config\Contracts\EnvironmentInterface;
use Core\Container\{Container, ContainerInterface, ServiceProviderInterface};
use Core\Exceptions\ExceptionHandlerInterface;
use Core\Filesystem\{FileInterface, FileReaderInterface, FileWriterInterface};
use Core\Http\{HttpKernel, Request, Response, SessionInterface, RequestHandlerInterface};
use Core\Logging\{LoggerInterface, LogLevel, LogManager};
use Core\Maintenance\MaintenanceMode;
use Core\Middleware\MaintenanceModeMiddleware;
use Core\Routing\Router;
use Core\Autoload\Psr4Autoloader;
use Core\Services\IndependentServiceDefinition;
use Core\Services\IndependentServiceDependencyResolver;
use Core\Services\IndependentServiceDiscovery;
use Core\Services\IndependentServiceProvider;
use Core\Services\IndependentServiceRegistry;
use Core\Translation\TranslatorInterface;
use Core\Debug\{Debugger, ErrorPageRenderer};
use Core\Exceptions\ExceptionHandler;
use Core\View\ViewFactory;
use Exception;
use Throwable;

/**
 * Classe principale de l'application.
 */
abstract class Application implements ApplicationInterface
{
    public const VERSION = '3.0.1';

    /**
     * Types de chemins gérés nativement par le framework.
     * Réservés : ne peuvent pas être redéfinis via setPath() par un provider tiers.
     */
    protected const CORE_PATH_TYPES = [
        'config' => 'config',
        'storage' => 'storage',
        'public' => 'public',
        'logs' => 'storage/logs',
        'backup' => 'storage/backup',
        'cache' => 'storage/cache',
        'templates' => 'storage/templates',
    ];

    protected ContainerInterface $container;
    protected Router $router;
    protected HttpKernel $kernel;
    protected Request $request;
    protected ?Response $response = null;
    protected Config $config;
    protected string $basePath = '';
    protected bool $booted = false;
    protected ?EnvironmentInterface $environment = null;
    protected ExceptionHandlerInterface $exceptionHandler;
    /**
     * Providers dont la suppression casserait le framework.
     * removeProvider() les refuse sauf si $force = true.
     */
    protected const PROTECTED_PROVIDERS = [
        \Core\Providers\CoreServiceProvider::class,
        \Core\Providers\FilesystemServiceProvider::class,
        \Core\Providers\EnvironmentServiceProvider::class,
        \Core\Providers\HttpServiceProvider::class,
    ];

    /** @var list<ServiceProviderInterface> */
    protected array $loadedProviders = [];
    /**
     * Passe à true une fois la phase d'enregistrement initiale terminée.
     * Avant : on ne fait que modifier la liste (enregistrée plus tard).
     * Après : on enregistre (et boote si besoin) immédiatement.
     */
    protected bool $providersRegistered = false;
    /** @var list<class-string<ServiceProviderInterface>> */

    protected array $serviceProviders = [
        \Core\Providers\CoreServiceProvider::class,
        \Core\Providers\FilesystemServiceProvider::class,
        \Core\Providers\EnvironmentServiceProvider::class,
        \Core\Providers\HttpServiceProvider::class,
        \Core\Providers\MaintenanceModeServiceProvider::class,
        \Core\Providers\CacheManagerServiceProvider::class,
        \Core\Providers\HasherServiceProvider::class,
        \Core\Providers\TokenGeneratorServiceProvider::class,
        \Core\Providers\SignerServiceProvider::class,
        \Core\Providers\ViewServiceProvider::class,
        \Core\Providers\TranslationServiceProvider::class,
        // \Core\Providers\SessionServiceProvider::class,
        \Core\Providers\SecureFileManagerServiceProvider::class,
        \Core\Providers\UserProviderServiceProvider::class,
        \Core\Providers\MiddlewareServiceProvider::class,
        \Core\Providers\AuthGuardServiceProvider::class,
    ];
    protected ?IndependentServiceRegistry $independentServiceRegistry = null;
    /**
     * @var array<string, callable>
     */
    protected array $bootstrappers = [];

    public function __construct(
        private bool $debug = false,
        ?string $basePath = null,
        array $config = []
    ) {
        $GLOBALS['application'] = $this;

        $this->exceptionHandler = new ExceptionHandler(
            logger: null,
            views: null,
            debug: $this->debug,
            debugger: new Debugger($this->debug, new ErrorPageRenderer())
        );
        $this->basePath = rtrim($basePath ?? dirname(__DIR__), '/\\');

        $this->config =
            //  Config::fromFile($this->basePath . '/config/config.php');
            new Config(
                array_merge($this->getDefaultConfig(), $config)
            );
        $this->container = new Container();
        $this->container->instance(ContainerInterface::class, $this->container);
        $this->container->instance(ApplicationInterface::class, $this);
        $this->container->instance(Application::class, $this);
        $this->container->instance(ExceptionHandlerInterface::class, $this->exceptionHandler);

        $this->registerDefaultProviders();
        $this->debug = $this->environment()->getBool('APP_DEBUG', false);
        $this->registerCache();
        //insértion des variables env dans la config.
        $config = (new EnvironmentConfigBridge())->importInto($this->config, $this->environment());
        $this->config->merge($config->all());

        $this->autoSetDebug();
    }
    public function getProvidersCount()
    {
        return count($this->loadedProviders);
    }
    public function setDebug(bool $debug): void
    {
        $this->debug = $debug;
        $this->exceptionHandler->setDebug($debug);
    }
    public function getDebug(): bool
    {
        return $this->debug;
    }
    public function autoSetDebug(): void
    {
        if (!$this->environment()->getBool('APP_INSTALLED', false)) {
            $debug = true;
        } elseif ($this->config('app.env') === 'production') {
            $debug = false;
        } else {
            $debug = $this->getConfig()->getBool('app.debug', false);
        }

        $this->setDebug($debug);
    }
    public function loggerPath(): string
    {
        $config = $this->config;
        $default = $config->get('LOG.default');
        $path = $config->get("LOG.channels.{$default}.path", $this->basePath . '/storage/logs/app.log');
        return $path;
    }
    // ==================== PROVIDERS ====================

    /**
     * Ajoute un provider.
     * - Avant l'enregistrement initial : ajouté à la liste, enregistré avec les autres.
     * - Après : enregistré immédiatement, et booté si l'application l'est déjà.
     *
     * @param class-string<ServiceProviderInterface> $provider
     */
    public function addProvider(string $provider): self
    {
        $provider = ltrim($provider, '\\');
        $this->assertValidProvider($provider);

        if (!in_array($provider, $this->serviceProviders, true)) {
            $this->serviceProviders[] = $provider;
        }

        if (!$this->providersRegistered || $this->isProviderLoaded($provider)) {
            return $this;
        }

        $instance = $this->registerProvider($provider);
        if ($instance !== null && $this->booted && method_exists($instance, 'boot')) {
            $instance->boot();
        }

        return $this;
    }

    /**
     * Ajoute plusieurs providers.
     *
     * @param list<class-string<ServiceProviderInterface>> $providers
     */
    public function addProviders(array $providers): self
    {
        foreach ($providers as $provider) {
            $this->addProvider($provider);
        }

        return $this;
    }

    /**
     * Ajoute un provider seulement si la condition est vraie.
     * La condition peut être un booléen ou un callable recevant l'application.
     */
    public function addProviderIf(bool|callable $condition, string $provider): self
    {
        $result = is_callable($condition) ? (bool) $condition($this) : $condition;

        return $result ? $this->addProvider($provider) : $this;
    }

    /**
     * Retire un provider.
     * Les providers du noyau sont protégés sauf si $force = true.
     *
     * Limite : les bindings déjà posés dans le container ne sont pas annulés.
     * Le retrait est donc 100 % propre avant l'enregistrement initial
     * (ex. dans le constructeur d'une classe fille, avant parent::__construct()).
     * Après, le provider est retiré de la liste et des providers chargés,
     * et sa méthode unregister() est appelée si elle existe.
     */
    public function removeProvider(string $provider, bool $force = false): self
    {
        $provider = ltrim($provider, '\\');

        if (!$force && in_array($provider, self::PROTECTED_PROVIDERS, true)) {
            throw new \LogicException(sprintf(
                'Le provider "%s" est protégé et ne peut pas être retiré (utilisez $force = true).',
                $provider
            ));
        }

        $this->serviceProviders = array_values(array_filter(
            $this->serviceProviders,
            static fn(string $p): bool => $p !== $provider
        ));

        $configured = $this->config->get('providers', []);
        if (is_array($configured) && in_array($provider, $configured, true)) {
            $this->config->set('providers', array_values(array_diff($configured, [$provider])));
        }

        foreach ($this->loadedProviders as $index => $instance) {
            if ($instance::class !== $provider) {
                continue;
            }
            if (method_exists($instance, 'unregister')) {
                $instance->unregister();
            }
            unset($this->loadedProviders[$index]);
        }
        $this->loadedProviders = array_values($this->loadedProviders);

        return $this;
    }

    /**
     * Retire plusieurs providers.
     *
     * @param list<class-string> $providers
     */
    public function removeProviders(array $providers, bool $force = false): self
    {
        foreach ($providers as $provider) {
            $this->removeProvider($provider, $force);
        }

        return $this;
    }

    /**
     * Remplace un provider par un autre (ex. surcharger le CacheManagerServiceProvider).
     */
    public function replaceProvider(string $old, string $new, bool $force = false): self
    {
        $this->assertValidProvider(ltrim($new, '\\'));

        return $this->removeProvider($old, $force)->addProvider($new);
    }

    /**
     * Le provider est-il déclaré (dans la liste) ?
     */
    public function hasProvider(string $provider): bool
    {
        return in_array(ltrim($provider, '\\'), $this->serviceProviders, true);
    }

    /**
     * Le provider est-il effectivement enregistré (is_provided() = true) ?
     */
    public function isProviderLoaded(string $provider): bool
    {
        return $this->getProvider($provider) !== null;
    }

    /**
     * Retourne l'instance d'un provider chargé, ou null.
     *
     * @template T of ServiceProviderInterface
     * @param class-string<T> $provider
     * @return T|null
     */
    public function getProvider(string $provider): ?ServiceProviderInterface
    {
        $provider = ltrim($provider, '\\');

        foreach ($this->loadedProviders as $instance) {
            if ($instance::class === $provider) {
                return $instance;
            }
        }

        return null;
    }

    /**
     * Liste des providers déclarés (noms de classes).
     *
     * @return list<class-string>
     */
    public function getProviders(): array
    {
        return $this->serviceProviders;
    }

    /**
     * Instances des providers chargés.
     *
     * @return list<ServiceProviderInterface>
     */
    public function getLoadedProviders(): array
    {
        return $this->loadedProviders;
    }

    /**
     * Noms de classes des providers chargés (utile pour le debug).
     *
     * @return list<class-string>
     */
    public function getLoadedProviderNames(): array
    {
        return array_map(static fn($p): string => $p::class, $this->loadedProviders);
    }

    /**
     * Providers déclarés mais non chargés (is_provided() = false ou échec).
     *
     * @return list<class-string>
     */
    public function getSkippedProviders(): array
    {
        return array_values(array_diff($this->serviceProviders, $this->getLoadedProviderNames()));
    }
    protected function registerCache(): void
    {
        $this->container->singleton(CacheInterface::class, function () {

            return new CacheManager(
                FileCache::class
            );
        });
    }

    /**
     * Enregistre les providers par défaut
     */
    protected function registerDefaultProviders(): void
    {
        $providers = array_unique(array_merge(
            $this->config->get('providers', []),
            $this->serviceProviders
        ));

        foreach ($providers as $provider) {
            $this->registerProvider($provider);
        }

        $this->providersRegistered = true;

        $this->registerIndependentServiceProviders();
    }

    /**
     * Instancie, vérifie et enregistre un provider.
     * Retourne null si le provider se désactive via is_provided().
     *
     * @param class-string $provider
     */
    protected function registerProvider(string $provider): ?ServiceProviderInterface
    {
        $this->assertValidProvider($provider);

        /** @var ServiceProviderInterface $instance */
        $instance = new $provider($this->container);
        if (!$instance->is_provided()) {
            return null;
        }

        $instance->register();
        $this->loadedProviders[] = $instance;

        return $instance;
    }

    protected function assertValidProvider(string $provider): void
    {
        if (!is_subclass_of($provider, ServiceProviderInterface::class)) {
            throw new \Core\Providers\SPNotImplementedException(sprintf(
                'Le service provider "%s" doit implémenter %s.',
                $provider,
                ServiceProviderInterface::class
            ));
        }
    }
    /**
     * Discovers trusted local services and adds their providers to the existing
     * provider lifecycle. Services stay disabled unless explicitly enabled.
     */
    protected function registerIndependentServiceProviders(): void
    {
        $settings = $this->config->get('independent_services', []);
        if (!is_array($settings)) {
            $this->logger()->error('La configuration des services indépendants doit être un tableau.');
            return;
        }

        try {
            $directory = $this->resolveServicePath($settings['directory'] ?? 'services');
        } catch (\InvalidArgumentException $exception) {
            $this->logger()->error('Le répertoire des services indépendants est invalide.', [
                'error' => $exception->getMessage(),
            ]);
            return;
        }
        $frameworkVersion = $settings['framework_version'] ?? self::VERSION;
        if (
            !is_string($frameworkVersion)
            || preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/', $frameworkVersion) !== 1
        ) {
            $this->logger()->error('La version du framework configurée pour les services indépendants est invalide.');
            return;
        }

        $serviceRoot = realpath($directory);
        $publicRoot = realpath($this->basePath('public'));
        if (
            $serviceRoot !== false && $publicRoot !== false
            && $this->pathIsWithin($publicRoot, $serviceRoot)
        ) {
            $this->logger()->error('Le répertoire des services indépendants ne peut pas se trouver dans le répertoire public.', [
                'path' => $serviceRoot,
            ]);
            return;
        }

        $discovery = (new IndependentServiceDiscovery($directory, $frameworkVersion))->discover();
        foreach ($discovery['errors'] as $error) {
            $this->logger()->error('Échec de découverte d’un service indépendant.', $error);
        }

        $registry = new IndependentServiceRegistry($discovery['services']);
        $this->independentServiceRegistry = $registry;
        $this->container->instance(IndependentServiceRegistry::class, $registry);

        $enabledIds = $this->enabledIndependentServiceIds($settings);
        foreach ($discovery['services'] as $id => $_service) {
            if (!in_array($id, $enabledIds, true)) {
                $registry->setStatus($id, 'disabled');
            }
        }

        $resolution = (new IndependentServiceDependencyResolver())->resolve(
            $discovery['services'],
            $enabledIds
        );
        foreach ($resolution['errors'] as $id => $message) {
            $registry->setStatus($id, 'failed');
            $this->logger()->error('Un service indépendant ne peut pas être activé.', [
                'service_id' => $id,
                'error' => $message,
            ]);
        }

        $ordered = $resolution['order'];
        $namespaceFailures = [];
        $registeredNamespaces = [];
        foreach ($ordered as $id) {
            $service = $discovery['services'][$id];
            if ($this->hasFailedServiceDependency($service, $namespaceFailures)) {
                $namespaceFailures[$id] = true;
                $registry->setStatus($id, 'failed');
                continue;
            }

            $prefix = $service->namespace . '\\';
            foreach ($registeredNamespaces as $existingPrefix => $existingId) {
                $normalizedPrefix = strtolower($prefix);
                $normalizedExistingPrefix = strtolower($existingPrefix);
                if (
                    str_starts_with($normalizedPrefix, $normalizedExistingPrefix)
                    || str_starts_with($normalizedExistingPrefix, $normalizedPrefix)
                ) {
                    $namespaceFailures[$id] = true;
                    $registry->setStatus($id, 'failed');
                    $this->logger()->error('Collision de namespaces entre services indépendants.', [
                        'service_id' => $id,
                        'conflicting_service_id' => $existingId,
                    ]);
                    break;
                }
            }
            if (!isset($namespaceFailures[$id])) {
                $registeredNamespaces[$prefix] = $id;
            }
        }

        $configurationFailures = [];
        foreach ($ordered as $id) {
            $service = $discovery['services'][$id];
            if (isset($namespaceFailures[$id])) {
                continue;
            }
            if ($this->hasFailedServiceDependency($service, $namespaceFailures + $configurationFailures)) {
                $configurationFailures[$id] = true;
                $registry->setStatus($id, 'failed');
                $this->logger()->error('Le service indépendant dépend d’un service qui a échoué.', [
                    'service_id' => $id,
                    'stage' => 'configuration',
                ]);
                continue;
            }

            try {
                if ($service->components['config']) {
                    $defaults = require $service->componentPath('config');
                    if (!is_array($defaults)) {
                        throw new \RuntimeException('Le fichier de configuration du service doit retourner un tableau.');
                    }
                    $existing = $this->config->get('services.' . $id, []);
                    if (!is_array($existing)) {
                        throw new \RuntimeException("La configuration locale du service [{$id}] doit être un tableau.");
                    }
                    $this->config->set(
                        'services.' . $id,
                        array_replace_recursive($defaults, $existing)
                    );
                }
            } catch (Throwable $exception) {
                $configurationFailures[$id] = true;
                $registry->setStatus($id, 'failed');
                $this->logIndependentServiceFailure($id, 'configuration', $exception);
            }
        }

        $autoloader = new Psr4Autoloader();
        $autoloadRegistered = false;
        foreach ($ordered as $id) {
            $service = $discovery['services'][$id];
            if (
                isset($namespaceFailures[$id])
                || isset($configurationFailures[$id])
                || $this->hasFailedServiceDependency($service, $namespaceFailures + $configurationFailures)
            ) {
                $configurationFailures[$id] = true;
                $registry->setStatus($id, 'failed');
                continue;
            }

            try {
                if (class_exists($service->provider, false)) {
                    throw new \RuntimeException("La classe provider [{$service->provider}] est déjà déclarée.");
                }
                $autoloader->addNamespace($service->namespace . '\\', $service->sourcePath);
                if (!$autoloadRegistered) {
                    if (!$autoloader->register()) {
                        throw new \RuntimeException('L’autoloader des services indépendants n’a pas pu être enregistré.');
                    }
                    $autoloadRegistered = true;
                }
                if (
                    !class_exists($service->provider)
                    || !is_subclass_of($service->provider, ServiceProviderInterface::class)
                ) {
                    throw new \RuntimeException('Le provider du service doit implémenter ServiceProviderInterface.');
                }

                $provider = new $service->provider($this->container);
                if (!$provider instanceof ServiceProviderInterface) {
                    throw new \RuntimeException('Le provider du service est invalide.');
                }

                $adapter = new IndependentServiceProvider(
                    $this->container,
                    $this,
                    $service,
                    $provider
                );
                if (!$adapter->is_provided()) {
                    $registry->setStatus($id, 'inactive');
                    $configurationFailures[$id] = true;
                    continue;
                }

                $adapter->register();
                $this->loadedProviders[] = $adapter;
                $registry->setStatus($id, 'registered');
            } catch (Throwable $exception) {
                $configurationFailures[$id] = true;
                $registry->setStatus($id, 'failed');
                $this->logIndependentServiceFailure($id, 'registration', $exception);
            }
        }
    }

    /**
     * @param array<string, mixed> $settings
     * @return list<string>
     */
    private function enabledIndependentServiceIds(array $settings): array
    {
        if (array_key_exists('enabled', $settings)) {
            $enabled = $settings['enabled'];
            if (!is_array($enabled) || !array_is_list($enabled)) {
                $this->logger()->error('La liste des services indépendants activés est invalide.');
                return [];
            }
            foreach ($enabled as $id) {
                if (!is_string($id) || preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $id) !== 1) {
                    $this->logger()->error('La liste des services indépendants contient un identifiant invalide.');
                    return [];
                }
            }

            return array_values(array_unique($enabled));
        }

        try {
            $stateFile = $this->resolveServicePath(
                $settings['state_file'] ?? 'storage/framework/services.json'
            );
        } catch (\InvalidArgumentException $exception) {
            $this->logger()->error('Le chemin du fichier d’état des services indépendants est invalide.', [
                'error' => $exception->getMessage(),
            ]);
            return [];
        }
        if (!is_file($stateFile)) {
            return [];
        }
        if (is_link($stateFile) || !is_readable($stateFile)) {
            $this->logger()->error('Le fichier d’état des services indépendants est invalide ou illisible.', [
                'path' => $stateFile,
            ]);
            return [];
        }
        $stateSize = filesize($stateFile);
        if ($stateSize === false || $stateSize > 65536) {
            $this->logger()->error('Le fichier d’état des services indépendants dépasse la taille maximale autorisée.', [
                'path' => $stateFile,
            ]);
            return [];
        }

        try {
            $state = json_decode((string) file_get_contents($stateFile), true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            $this->logger()->error('Le fichier d’état des services indépendants contient un JSON invalide.', [
                'path' => $stateFile,
                'error' => $exception->getMessage(),
            ]);
            return [];
        }

        $enabled = is_array($state) ? ($state['enabled'] ?? null) : null;
        if (!is_array($enabled) || !array_is_list($enabled)) {
            $this->logger()->error('Le fichier d’état des services doit contenir une liste « enabled ».', [
                'path' => $stateFile,
            ]);
            return [];
        }

        foreach ($enabled as $id) {
            if (!is_string($id) || preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $id) !== 1) {
                $this->logger()->error('Le fichier d’état contient un identifiant de service invalide.', [
                    'path' => $stateFile,
                ]);
                return [];
            }
        }

        return array_values(array_unique($enabled));
    }

    private function resolveServicePath(mixed $path): string
    {
        if (!is_string($path) || trim($path) === '') {
            throw new \InvalidArgumentException('Un chemin de services indépendants est invalide.');
        }

        $path = trim($path);
        $isAbsolute = str_starts_with($path, DIRECTORY_SEPARATOR)
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1;

        return $isAbsolute ? $path : $this->basePath($path);
    }

    private function pathIsWithin(string $parent, string $path): bool
    {
        $parent = rtrim($parent, '/\\') . DIRECTORY_SEPARATOR;
        $path = rtrim($path, '/\\') . DIRECTORY_SEPARATOR;

        if (DIRECTORY_SEPARATOR === '\\') {
            $parent = strtolower($parent);
            $path = strtolower($path);
        }

        return str_starts_with($path, $parent);
    }

    /**
     * @param array<string, bool> $failedServices
     */
    private function hasFailedServiceDependency(IndependentServiceDefinition $service, array $failedServices): bool
    {
        foreach ($service->dependencies as $dependency) {
            if (isset($failedServices[$dependency])) {
                return true;
            }
        }

        return false;
    }

    private function logIndependentServiceFailure(string $serviceId, string $stage, Throwable $exception): void
    {
        $this->logger()->error('Échec du chargement d’un service indépendant.', [
            'service_id' => $serviceId,
            'stage' => $stage,
            'exception' => $exception::class,
            'error' => $exception->getMessage(),
        ]);
    }

    /**
     * Configuration par défaut
     */
    protected function getDefaultConfig(): array
    {
        $defaults = [
            'providers' => [],
            'independent_services' => [
                'directory' => 'services',
                'state_file' => 'storage/framework/services.json',
                'framework_version' => self::VERSION,
            ],
            'service' => [
                'registry' => [
                    'enabled' => false,
                    'url' => null,
                    'trusted_keys' => [],
                    'revoked_key_ids' => [],
                    'revoked_package_hashes' => [],
                    'cache' => [
                        'path' => 'storage/cache/service-registry',
                    ],
                    'http' => [
                        'timeout' => 10,
                        'maxbytes' => 1048576,
                    ],
                ],
            ],
            'translation' => [
                'default_locale' => 'fr-FR',
            ],
            'filesystem' => [
                'cache_enabled' => true,
                'chunk_size' => 8192,
                'reserved_types' => [
                    'config',
                    'storage',
                    'public',
                    'logs',
                    'cache',
                    'templates',
                ],
                'paths' => [
                    'token' => 'config/token',
                    'secret' => 'config/secret',
                    'key' => 'config/key',
                ],
            ],
        ];
        return $defaults;
    }

    // ==================== MÉTHODES DE SERVICE ====================

    /**
     * Récupère un service du container
     */
    public function get(string $id): mixed
    {
        return $this->make($id);
    }

    /**
     * Vérifie si un service existe
     */
    public function has(string $id): bool
    {
        return $this->container->has($id);
    }

    /**
     * Résout un type avec injection de dépendances
     */
    public function make(string $abstract, array $parameters = []): mixed
    {
        return $this->container->make($abstract, $parameters);
    }

    /**
     * Appelle un callback avec injection de dépendances
     */
    public function call(callable|array|string $callback, array $parameters = []): mixed
    {
        return $this->container->call($callback, $parameters);
    }
    /**
     * Enregistre un bootstrapper
     */
    public function bootstrapper(string $name, callable $callback): self
    {
        $this->bootstrappers[$name] = $callback;
        return $this;
    }

    /**
     * Boot l'application
     */
    public function boot(): void
    {
        if ($this->booted) {
            return;
        }

        if (isset($this->bootstrappers['database'])) {
            $this->call($this->bootstrappers['database']);
        }

        // Boot des providers
        foreach ($this->loadedProviders as $provider) {
            if (method_exists($provider, 'boot')) {
                if (!$provider instanceof IndependentServiceProvider) {
                    $provider->boot();
                    continue;
                }

                $serviceId = $provider->serviceId();
                $failedDependency = null;
                foreach ($provider->dependencies() as $dependency) {
                    if ($this->independentServiceRegistry?->status($dependency) !== 'active') {
                        $failedDependency = $dependency;
                        break;
                    }
                }
                if ($failedDependency !== null) {
                    $this->independentServiceRegistry?->setStatus($serviceId, 'failed');
                    $this->logger()->error('Le service indépendant dépend d’un service qui n’a pas démarré.', [
                        'service_id' => $serviceId,
                        'dependency' => $failedDependency,
                    ]);
                    continue;
                }

                try {
                    $provider->boot();
                    $this->independentServiceRegistry?->setStatus($serviceId, 'active');
                } catch (Throwable $exception) {
                    $this->independentServiceRegistry?->setStatus($serviceId, 'failed');
                    $this->logIndependentServiceFailure($serviceId, 'boot', $exception);
                }
            }
        }

        // Exécution des bootstrappers
        foreach ($this->bootstrappers as $name => $callback) {
            if ($name === 'database') {
                continue;
            }
            $this->call($callback);
        }

        $this->booted = true;

    }

    // ==================== ACCÈS RAPIDE AUX SERVICES ====================

    /**
     * Raccourci pour le logger
     */
    public function log(string|LogLevel $level, string $message, array $context = []): void
    {
        $this->logger()->log($level, $message, $context);
    }

    /**
     * Raccourci pour le debug
     */
    public function debug(string $message, array $context = []): void
    {
        $this->log('debug', $message, $context);
    }

    /**
     * Raccourci pour l'info
     */
    public function info(string $message, array $context = []): void
    {
        $this->log('info', $message, $context);
    }

    /**
     * Raccourci pour l'erreur
     */
    public function error(string $message, array $context = []): void
    {
        $this->log('error', $message, $context);
    }

    /**
     * Raccourci pour la configuration
     */
    public function config(string $key, mixed $default = null): mixed
    {
        return $this->config->get($key, $default);
    }

    /**
     * Définit une valeur de configuration
     */
    public function setConfig(array|string $key, mixed $value = null): self
    {
        if (is_array($key)) {
            $this->config->merge($key);
        } else {
            $this->config->set($key, $value);
        }
        return $this;
    }

    // ==================== ROUTES ====================

    /**
     * Définit les routes
     */
    public function routes(callable $routes): self
    {
        $routes($this->router());
        return $this;
    }

    // ==================== GETTERS ====================

    /**
     * Récupère le container
     */
    public function getContainer(): ContainerInterface
    {
        return $this->container;
    }
    /**
     * Récupère le routeur
     */
    public function router(): Router
    {
        if (!isset($this->router)) {
            $this->router = $this->make(RequestHandlerInterface::class);
        }

        return $this->router;
    }
    /**
     * Récupère le logger
     */
    public function logger(): LoggerInterface
    {
        return $this->make(LoggerInterface::class);
    }

    /**
     * Récupère le LogManager
     */
    public function logManager(): LogManager
    {
        return $this->make(LogManager::class);
    }

    /**
     * Récupère le gestionnaire de fichiers
     */
    public function files(): FileInterface
    {
        return $this->make(FileInterface::class);
    }

    /**
     * Récupère le lecteur de fichiers
     */
    public function fileReader(): FileReaderInterface
    {
        return $this->make(FileReaderInterface::class);
    }

    /**
     * Récupère l'écrivain de fichiers
     */
    public function fileWriter(): FileWriterInterface
    {
        return $this->make(FileWriterInterface::class);
    }

    /**
     * Récupère la requête courante
     */
    public function request(): Request
    {
        if (!isset($this->request)) {
            $this->request = $this->make(Request::class);
        }

        return $this->request;
    }
    /**
     * Récupère la réponse
     */
    public function response(): ?Response
    {
        return $this->response;
    }

    /**
     * Récupère la configuration
     */
    public function getConfig(): Config
    {
        return $this->config;
    }

    /**
     * Récupère le chemin de base
     */
    public function getBasePath(): string
    {
        return $this->basePath;
    }

    /**
     * Récupère l'environnement
     */
    public function session(): SessionInterface
    {
        return $this->make(SessionInterface::class);
    }

    /**
     * Récupère l'environnement
     */
    public function environment(): EnvironmentInterface
    {
        if ($this->environment === null) {
            $this->environment = $this->make(EnvironmentInterface::class);
        }
        return $this->environment;
    }

    /**
     * Récupère une variable d'environnement.
     */
    public function env(string $key, mixed $default = null): mixed
    {
        try {
            return $this->environment()->get($key, $default);
        } catch (Throwable) {
            return $default;
        }
    }

    /**
     * Récupère le mode maintenance
     */
    public function maintenance(): MaintenanceMode
    {
        return $this->get(MaintenanceMode::class);
    }

    /**
     * Récupère le gestionnaire d'exceptions
     */
    public function exceptionHandler(): ExceptionHandlerInterface
    {
        return $this->exceptionHandler;
    }

    // ==================== PATHS ====================

    public function basePath(string $path = ''): string
    {
        return $path === '' ? $this->basePath : $this->joinPath($this->basePath, $path);
    }

    public function configPath(string $path = ''): string
    {
        return $this->resolveTypedPath('config', $path);
    }

    public function storagePath(string $path = ''): string
    {
        return $this->resolveTypedPath('storage', $path);
    }

    public function publicPath(string $path = ''): string
    {
        return $this->resolveTypedPath('public', $path);
    }

    public function logsPath(string $path = ''): string
    {
        return $this->resolveTypedPath('logs', $path);
    }

    public function cachePath(string $path = ''): string
    {
        return $this->resolveTypedPath('cache', $path);
    }

    public function templatesPath(string $path = ''): string
    {
        return $this->resolveTypedPath('templates', $path);
    }
    public function cache(): CacheInterface
    {
        return $this->make(CacheInterface::class);
    }
    /**
     * Résout un chemin typé via le File
     */
    protected function resolveTypedPath(string $type, string $path): string
    {
        if (!$this->files()->hasPath($type)) {
            return $this->joinPath($this->basePath . '/' . (self::CORE_PATH_TYPES[$type] ?? $type), $path);
        }

        return $path === ''
            ? rtrim($this->files()->getDirectoryPath($type), '/\\')
            : $this->files()->getPath($type, $path);
    }

    protected function joinPath(string $base, string $path): string
    {
        return $path === '' ? $base : rtrim($base, '/') . '/' . ltrim($path, '/');
    }

    // ==================== CYCLE DE VIE ====================
    protected function httpKernel(): HttpKernel
    {
        $this->kernel = new HttpKernel($this->router(), $this->exceptionHandler());

        return $this->kernel;
    }
    /**
     * Traite la requête
     */
    public function handle(?Request $request = null): Response
    {
        try {
            $this->boot();

            $this->request = $request ?? $this->request();

            $this->container->instance(Request::class, $this->request);
            $this->response = $this->httpKernel()->handle($this->request);
            return $this->response;
        } catch (Throwable $e) {
            return $this->exceptionHandler->render($request ?? Request::fromGlobals(), $e);
        }
    }
    /**
     * Envoie la réponse
     */
    public function send(): self
    {
        if ($this->response) {
            $this->response->send();
        }
        return $this;
    }

    /**
     * Exécute l'application
     */
    public function run(?Request $request = null): void
    {
        $this->handle($request)->send();
    }

    public function viewFactory(): ViewFactory
    {
        return $this->get(ViewFactory::class);
    }

    public function translator(): TranslatorInterface
    {
        return $this->get(TranslatorInterface::class);
    }

    /**
     * Vérifie si l'application est bootée
     */
    public function isBooted(): bool
    {
        return $this->booted;
    }
}
