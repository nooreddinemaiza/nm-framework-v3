<?php

declare(strict_types=1);

namespace Core\Events;

use Core\Container\ContainerInterface;

final class EventDispatcher
{
    /**
     * @var array<class-string, list<array{listener: callable|class-string, priority: int}>>
     */
    private array $listeners = [];

    public function __construct(private readonly ?ContainerInterface $container = null)
    {
    }

    /**
     * @param class-string $eventClass
     * @param callable|class-string<ListenerInterface> $listener Priorité plus haute = exécuté en premier.
     */
    public function listen(string $eventClass, callable|string $listener, int $priority = 0): void
    {
        $this->listeners[$eventClass][] = ['listener' => $listener, 'priority' => $priority];
    }

    /**
     * Enregistre tous les listeners déclarés par un subscriber en une fois.
     */
    public function subscribe(EventSubscriberInterface $subscriber): void
    {
        foreach ($subscriber::subscribedEvents() as $eventClass => $methods) {
            foreach ((array) $methods as $method) {
                $this->listen($eventClass, [$subscriber, $method]);
            }
        }
    }

    /**
     * Exécute les listeners de l'événement dans l'ordre de priorité (le plus haut
     * d'abord), en s'arrêtant si l'événement (s'il étend Event) demande l'arrêt
     * de la propagation. Retourne l'événement, pour un usage en une expression.
     *
     * @template T of object
     * @param T $event
     * @return T
     */
    public function dispatch(object $event): object
    {
        $listeners = $this->listeners[$event::class] ?? [];

        usort($listeners, static fn (array $a, array $b): int => $b['priority'] <=> $a['priority']);

        foreach ($listeners as $entry) {
            if ($event instanceof Event && $event->isPropagationStopped()) {
                break;
            }

            $this->call($entry['listener'], $event);
        }

        return $event;
    }

    public function hasListeners(string $eventClass): bool
    {
        return !empty($this->listeners[$eventClass]);
    }

    public function forget(string $eventClass): void
    {
        unset($this->listeners[$eventClass]);
    }

    /**
     * @param callable|class-string<ListenerInterface> $listener
     */
    private function call(callable|string $listener, object $event): void
    {
        if (is_string($listener)) {
            $instance = $this->container?->make($listener) ?? new $listener();
            $instance->handle($event);

            return;
        }

        $listener($event);
    }
}
