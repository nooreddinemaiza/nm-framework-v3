<?php

declare(strict_types=1);

namespace Core\Container;

use Closure;
use ReflectionClass;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;

class Container implements ContainerInterface
{
    /**
     * @var array<string, array{concrete: Closure|string, shared: bool}>
     */
    protected array $bindings = [];

    /**
     * @var array<string, object> Instances partagées (singletons) déjà construites.
     */
    protected array $instances = [];

    /**
     * @var array<string, string> alias => abstract réel
     */
    protected array $aliases = [];

    public function bind(string $abstract, Closure|string|null $concrete = null, bool $shared = false): void
    {
        $concrete ??= $abstract;

        $this->bindings[$abstract] = [
            'concrete' => $concrete,
            'shared'   => $shared,
        ];

        // Une nouvelle liaison invalide toute instance singleton précédemment mise en cache.
        unset($this->instances[$abstract]);
    }

    public function singleton(string $abstract, Closure|string|null $concrete = null): void
    {
        $this->bind($abstract, $concrete, shared: true);
    }

    public function instance(string $abstract, mixed $instance): void
    {
        $this->instances[$abstract] = $instance;
    }

    public function alias(string $alias, string $abstract): void
    {
        if ($alias === $abstract) {
            throw new BindingResolutionException("L'alias [{$alias}] ne peut pas pointer vers lui-même.");
        }

        $this->aliases[$alias] = $abstract;
    }

    public function make(string $abstract, array $parameters = []): mixed
    {
        $abstract = $this->resolveAlias($abstract);

        if (isset($this->instances[$abstract])) {
            return $this->instances[$abstract];
        }

        $binding  = $this->bindings[$abstract] ?? null;
        $concrete = $binding['concrete'] ?? $abstract;

        $object = $this->build($concrete, $parameters);

        if (($binding['shared'] ?? false) === true) {
            $this->instances[$abstract] = $object;
        }

        return $object;
    }

    public function get(string $id): mixed
    {
        if (!$this->has($id)) {
            throw new EntryNotFoundException("Aucune entrée trouvée pour l'identifiant [{$id}].");
        }

        return $this->make($id);
    }

    public function has(string $id): bool
    {
        $id = $this->resolveAlias($id);

        return isset($this->bindings[$id])
            || isset($this->instances[$id])
            || class_exists($id);
    }

    public function call(callable|array|string $callback, array $parameters = []): mixed
    {
        if (is_string($callback) && str_contains($callback, '@')) {
            [$class, $method] = explode('@', $callback, 2);
            $callback = [$this->make($class), $method];
        }

        if (is_array($callback)) {
            [$target, $method] = $callback;
            $instance = is_string($target) ? $this->make($target) : $target;

            $reflector    = new ReflectionMethod($instance, $method);
            $dependencies = $this->resolveDependencies($reflector->getParameters(), $parameters);

            return $reflector->invokeArgs($instance, $dependencies);
        }

        $closure      = $callback instanceof Closure ? $callback : Closure::fromCallable($callback);
        $reflector    = new ReflectionFunction($closure);
        $dependencies = $this->resolveDependencies($reflector->getParameters(), $parameters);

        return $reflector->invokeArgs($dependencies);
    }

    /**
     * Construit une instance à partir d'une closure factory ou d'un nom de classe.
     *
     * @param array<string, mixed> $parameters
     */
    protected function build(Closure|string $concrete, array $parameters = []): mixed
    {
        if ($concrete instanceof Closure) {
            return $concrete($this, $parameters);
        }

        if (!class_exists($concrete) && !interface_exists($concrete) && !trait_exists($concrete)) {
            throw new EntryNotFoundException("La classe [{$concrete}] n'existe pas.");
        }

        $reflector = new ReflectionClass($concrete);

        if (!$reflector->isInstantiable()) {
            throw new BindingResolutionException(
                "La cible [{$concrete}] n'est pas instantiable (interface, classe abstraite, ou trait)."
            );
        }

        $constructor = $reflector->getConstructor();

        if ($constructor === null) {
            return new $concrete();
        }

        $dependencies = $this->resolveDependencies($constructor->getParameters(), $parameters);

        return $reflector->newInstanceArgs($dependencies);
    }

    /**
     * Résout la liste des paramètres d'un constructeur ou d'une méthode.
     *
     * @param ReflectionParameter[] $dependencies
     * @param array<string, mixed> $primitives Valeurs forcées, indexées par nom de paramètre.
     * @return array<int, mixed>
     */
    protected function resolveDependencies(array $dependencies, array $primitives = []): array
    {
        $results = [];

        foreach ($dependencies as $dependency) {
            $name = $dependency->getName();

            // 1. Valeur explicitement fournie par l'appelant (make(..., ['id' => 5])).
            if (array_key_exists($name, $primitives)) {
                $results[] = $primitives[$name];
                continue;
            }

            $type = $dependency->getType();

            // 2. Paramètre non typé ou type scalaire (string, int, array...) : impossible à autowirer.
            if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
                if ($dependency->isDefaultValueAvailable()) {
                    $results[] = $dependency->getDefaultValue();
                    continue;
                }

                if ($dependency->allowsNull()) {
                    $results[] = null;
                    continue;
                }

                $declaringClass = $dependency->getDeclaringClass()?->getName() ?? 'inconnue';
                throw new BindingResolutionException(
                    "Impossible de résoudre le paramètre \${$name} dans la classe [{$declaringClass}]."
                );
            }

            // 3. Type objet : on tente de le résoudre récursivement via le container.
            $className = $type->getName();

            try {
                $results[] = $this->make($className);
            } catch (ContainerExceptionInterface $e) {
                if ($dependency->isDefaultValueAvailable()) {
                    $results[] = $dependency->getDefaultValue();
                    continue;
                }

                if ($dependency->allowsNull()) {
                    $results[] = null;
                    continue;
                }

                throw $e;
            }
        }

        return $results;
    }

    protected function resolveAlias(string $abstract): string
    {
        return $this->aliases[$abstract] ?? $abstract;
    }
}
