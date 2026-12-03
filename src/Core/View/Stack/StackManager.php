<?php

declare(strict_types=1);

namespace Core\View\Stack;

use Core\View\ViewException;

/**
 * Piles nommées de contenu, remplies au fil du rendu (typiquement via
 * @push('nom') ... @endpush depuis une vue, un partial ou un composant) et
 * affichées une seule fois ailleurs (typiquement via @stack('nom') dans le
 * layout). Sert de mécanisme générique pour tout ce qui doit "remonter"
 * d'une vue enfant vers un emplacement fixe du layout — pas seulement les
 * styles/scripts (couverts par AssetManager), mais aussi des blocs HTML
 * arbitraires (modales, balises <link rel="preload">, snippets JSON-LD...).
 *
 * Plusieurs @push('nom') sur le même nom s'accumulent dans l'ordre
 * d'exécution ; @stack('nom') les concatène.
 */
final class StackManager
{
    /** @var array<string, list<string>> */
    private array $stacks = [];

    /** @var list<string> pile des noms en cours de capture, pour supporter des push imbriqués */
    private array $capturing = [];

    /**
     * Démarre la capture du contenu qui sera empilé sous $name, jusqu'au
     * prochain stop().
     */
    public function start(string $name): void
    {
        $this->capturing[] = $name;
        ob_start();
    }

    /**
     * Termine la capture démarrée par le start() le plus récent et empile
     * son contenu.
     */
    public function stop(): void
    {
        if ($this->capturing === []) {
            throw new ViewException('@endpush rencontré sans @push correspondant.');
        }

        $name = array_pop($this->capturing);
        $content = ob_get_clean();
        $this->stacks[$name][] = $content ?? '';
    }

    /**
     * Empile directement du contenu déjà connu (sans passer par start/stop).
     */
    public function push(string $name, string $content): void
    {
        $this->stacks[$name][] = $content;
    }

    public function has(string $name): bool
    {
        return !empty($this->stacks[$name]);
    }

    /**
     * Rend et VIDE la pile $name : un stack ne doit être affiché qu'une
     * seule fois (dans le layout). Le vider évite un double affichage si
     * @stack('nom') est appelé deux fois par erreur.
     */
    public function render(string $name): string
    {
        $content = implode('', $this->stacks[$name] ?? []);
        unset($this->stacks[$name]);

        return $content;
    }
}