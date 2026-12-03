<?php

declare(strict_types=1);

namespace Core\Bridge;

final class BridgeManager
{
    /** @var list<AdapterInterface> */
    private array $adapters = [];

    public function register(AdapterInterface $adapter): void
    {
        $this->adapters[] = $adapter;
    }

    /**
     * Active tous les adapters dont la dépendance sous-jacente est installée.
     * Aucune erreur n'est levée pour un adapter dont le package est absent : il
     * est simplement ignoré, conformément au principe "fonctionne sans Composer".
     *
     * @return list<class-string> Noms des classes d'adapters effectivement activés.
     */
    public function boot(): array
    {
        $activated = [];

        foreach ($this->adapters as $adapter) {
            if (!$adapter->isAvailable()) {
                continue;
            }

            $adapter->register();
            $activated[] = $adapter::class;
        }

        return $activated;
    }

    /**
     * @return list<AdapterInterface>
     */
    public function getAdapters(): array
    {
        return $this->adapters;
    }
}
