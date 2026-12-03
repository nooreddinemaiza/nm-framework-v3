<?php
declare(strict_types=1);

namespace Core\View\Component;

/**
 * Gestionnaire de slots pour les composants
 * 
 * Permet de définir, capturer et rendre des slots nommés dans les composants.
 * Utilise le buffer de sortie pour capturer le contenu des slots.
 */
final class SlotManager
{
    /** @var array<string, array{content: string, attributes: array<string, mixed>}> */
    private array $slots = [];

    /** @var array<string, bool> */
    private array $activeSlots = [];

    /** @var array<string, string> */
    private array $slotBuffers = [];

    /** @var string|null */
    private ?string $currentSlot = null;

    /** @var int */
    private int $depth = 0;

    /**
     * Démarre la capture d'un slot
     */
    public function start(string $name, array $attributes = []): bool
    {
        // Empêcher l'imbrication des slots (un slot ne peut pas en contenir un autre)
        if ($this->currentSlot !== null) {
            throw new \RuntimeException(
                "Impossible de démarrer le slot '{$name}' : le slot '{$this->currentSlot}' est déjà en cours. " .
                "Les slots ne peuvent pas être imbriqués."
            );
        }

        $this->currentSlot = $name;
        $this->activeSlots[$name] = true;
        $this->slotBuffers[$name] = '';
        
        // Stocker les attributs pour une utilisation ultérieure
        $this->slots[$name] = [
            'content' => '',
            'attributes' => $attributes,
        ];

        ob_start();
        return true;
    }

    /**
     * Termine la capture du slot courant
     */
    public function end(): bool
    {
        if ($this->currentSlot === null) {
            throw new \RuntimeException('Aucun slot en cours de capture.');
        }

        $content = ob_get_clean();
        $this->slots[$this->currentSlot]['content'] = $content ?? '';
        $this->activeSlots[$this->currentSlot] = false;
        $this->currentSlot = null;

        return true;
    }

    /**
     * Définit directement le contenu (et les attributs) d'un slot déjà
     * connu, sans passer par start()/end() et son ob_start() interne.
     *
     * Sert de pont entre les <x-slot:nom> compilés (qui arrivent tout faits
     * dans Component::$data sous forme d'objets Slot — voir
     * Component::render()) et ce SlotManager, pour que $slots->nom /
     * $slots->has('nom') / $slots->get('nom') fonctionnent de façon uniforme
     * dans une vue de composant, quelle que soit l'origine du slot
     * (<x-slot:...> compilé ou startSlot()/endSlot() impératif).
     */
    public function set(string $name, string $content, array $attributes = []): void
    {
        $this->slots[$name] = [
            'content' => $content,
            'attributes' => $attributes,
        ];
    }

    /**
     * Vérifie si un slot a été défini
     */
    public function has(string $name): bool
    {
        return isset($this->slots[$name]) && $this->slots[$name]['content'] !== '';
    }

    /**
     * Récupère le contenu d'un slot
     */
    public function get(string $name, string $default = ''): string
    {
        return $this->slots[$name]['content'] ?? $default;
    }

    /**
     * Récupère les attributs d'un slot
     *
     * @return array<string, mixed>
     */
    public function getAttributes(string $name): array
    {
        return $this->slots[$name]['attributes'] ?? [];
    }

    /**
     * Récupère un attribut spécifique d'un slot
     */
    public function getAttribute(string $name, string $key, mixed $default = null): mixed
    {
        return $this->slots[$name]['attributes'][$key] ?? $default;
    }

    /**
     * Rend un slot tel quel, SANS échappement (le contenu d'un slot est
     * généralement du HTML compilé). Voir renderEscaped() pour une version
     * échappée.
     */
    public function render(string $name, string $default = ''): string
    {
        return $this->has($name) ? $this->get($name) : $default;
    }

    /**
     * Rend un slot sans échappement (pour du HTML)
     */
    public function renderUnescaped(string $name, string $default = ''): string
    {
        return $this->render($name, $default);
    }

    /**
     * Rend un slot avec échappement HTML
     */
    public function renderEscaped(string $name, string $default = ''): string
    {
        $content = $this->get($name, $default);
        return htmlspecialchars($content, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Récupère tous les slots
     *
     * @return array<string, array{content: string, attributes: array<string, mixed>}>
     */
    public function all(): array
    {
        return $this->slots;
    }

    /**
     * Vérifie si un slot est actuellement en cours de capture
     */
    public function isActive(string $name): bool
    {
        return $this->currentSlot === $name;
    }

    /**
     * Récupère le nom du slot en cours
     */
    public function getCurrentSlot(): ?string
    {
        return $this->currentSlot;
    }

    /**
     * Réinitialise tous les slots
     */
    public function reset(): void
    {
        // Si un slot est en cours, le terminer proprement
        if ($this->currentSlot !== null) {
            $this->end();
        }

        $this->slots = [];
        $this->activeSlots = [];
        $this->slotBuffers = [];
        $this->currentSlot = null;
    }

    /**
     * Méthode magique pour un accès facile aux slots
     */
    public function __get(string $name): ?string
    {
        return $this->get($name);
    }
}