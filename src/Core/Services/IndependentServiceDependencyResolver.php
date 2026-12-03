<?php

declare(strict_types=1);

namespace Core\Services;

final class IndependentServiceDependencyResolver
{
    /**
     * @param array<string, IndependentServiceDefinition> $services
     * @param list<string> $enabledIds
     * @return array{order: list<string>, errors: array<string, string>}
     */
    public function resolve(array $services, array $enabledIds): array
    {
        $enabled = array_fill_keys($enabledIds, true);
        $state = [];
        $order = [];
        $errors = [];

        $visit = function (string $id, array $stack = []) use (&$visit, &$state, &$order, &$errors, $services, $enabled): bool {
            if (($state[$id] ?? null) === 'done') {
                return true;
            }
            if (($state[$id] ?? null) === 'failed') {
                return false;
            }
            if (($state[$id] ?? null) === 'visiting') {
                $errors[$id] = 'Une dépendance circulaire a été détectée.';
                $state[$id] = 'failed';
                return false;
            }
            if (!isset($services[$id])) {
                $errors[$id] = 'Le service activé est introuvable ou son manifeste est invalide.';
                $state[$id] = 'failed';
                return false;
            }

            $state[$id] = 'visiting';
            $stack[] = $id;
            foreach ($services[$id]->dependencies as $dependency) {
                if (!isset($services[$dependency])) {
                    $errors[$id] = "La dépendance [{$dependency}] est absente ou invalide.";
                    $state[$id] = 'failed';
                    return false;
                }
                if (!isset($enabled[$dependency])) {
                    $errors[$id] = "La dépendance [{$dependency}] n’est pas activée.";
                    $state[$id] = 'failed';
                    return false;
                }
                if (!$visit($dependency, $stack)) {
                    $errors[$id] = $errors[$id] ?? "La dépendance [{$dependency}] n’a pas pu être chargée.";
                    $state[$id] = 'failed';
                    return false;
                }
            }

            $state[$id] = 'done';
            $order[] = $id;
            return true;
        };

        foreach ($enabledIds as $id) {
            $visit($id);
        }

        return ['order' => array_values(array_unique($order)), 'errors' => $errors];
    }
}
