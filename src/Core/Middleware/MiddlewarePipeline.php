<?php

declare(strict_types=1);

namespace Core\Middleware;

use Closure;
use Core\Container\Container;
use Core\Http\Request;
use Core\Http\Response;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use RuntimeException;

final class MiddlewarePipeline
{
    private Request $request;

    /** @var list<MiddlewareInterface|Closure|string> */
    private array $middleware = [];

    public function __construct(private readonly ?Container $container = null)
    {
    }

    public function send(Request $request): static
    {
        $this->request = $request;

        return $this;
    }

    /**
     * @param list<MiddlewareInterface|Closure|string> $middleware
     */
    public function through(array $middleware): static
    {
        $this->middleware = $middleware;

        return $this;
    }

    /**
     * @param Closure(Request): Response $destination
     */
    public function then(Closure $destination): Response
    {
        $pipeline = array_reduce(
            array_reverse($this->middleware),
            fn(Closure $next, MiddlewareInterface|Closure|string $middleware): Closure
            => fn(Request $request): Response => $this->resolve($middleware)->handle($request, $next),
            $destination,
        );

        return $pipeline($this->request);
    }

    private function resolve(MiddlewareInterface|Closure|string $middleware): MiddlewareInterface
    {
        if ($middleware instanceof MiddlewareInterface) {
            return $middleware;
        }

        if ($middleware instanceof Closure) {
            return new ClosureMiddleware($middleware);
        }

        [$class, $parameters] = $this->parseMiddlewareString($middleware);

        return $this->instantiate($class, $parameters);
    }

    /**
     * @return array{0: class-string<MiddlewareInterface>, 1: list<string>}
     */
    private function parseMiddlewareString(string $middleware): array
    {
        if (!str_contains($middleware, ':')) {
            return [$middleware, []];
        }

        [$class, $parameterString] = explode(':', $middleware, 2);

        return [$class, explode(',', $parameterString)];
    }

    /**
     * @param class-string<MiddlewareInterface> $class
     * @param list<string> $parameters Valeurs brutes issues de "classe:val1,val2".
     */
    private function instantiate(string $class, array $parameters): MiddlewareInterface
    {
        if ($parameters === []) {
            return $this->container !== null
                ? $this->container->make($class)
                : new $class();
        }

        $constructor = (new ReflectionClass($class))->getConstructor();

        if ($constructor === null) {
            throw new RuntimeException(
                "Le middleware [{$class}] reçoit des paramètres mais ne déclare aucun constructeur."
            );
        }

        $arguments = [];
        $index = 0;

        foreach ($constructor->getParameters() as $reflectionParameter) {
            $type = $reflectionParameter->getType();

            // Autowiring uniquement pour les vraies dépendances de service.
            // Closure est exclu : ce n'est pas une classe que le container peut
            // fabriquer, c'est un paramètre de configuration comme les scalaires.
            $isAutowirable = $type instanceof ReflectionNamedType
                && !$type->isBuiltin()
                && $type->getName() !== Closure::class;

            if ($isAutowirable && $this->container !== null) {
                $arguments[] = $this->container->make($type->getName());
                continue;
            }

            if ($index < count($parameters)) {
                $arguments[] = $this->castParameter($parameters[$index], $type);
                $index++;
                continue;
            }

            if ($reflectionParameter->isDefaultValueAvailable()) {
                $arguments[] = $reflectionParameter->getDefaultValue();
                continue;
            }

            throw new RuntimeException(
                "Impossible de résoudre le paramètre [{$reflectionParameter->getName()}] "
                . "du middleware [{$class}] : aucune valeur fournie et pas de valeur par défaut."
            );
        }

        return new $class(...$arguments);
    }
    private function castParameter(string $value, ?ReflectionNamedType $type): int|float|bool|string
    {
        if ($type === null) {
            return $value;
        }

        return match ($type->getName()) {
            'int' => (int) $value,
            'float' => (float) $value,
            'bool' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            default => $value,
        };
    }
}