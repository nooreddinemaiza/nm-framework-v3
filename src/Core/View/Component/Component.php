<?php
declare(strict_types=1);

namespace Core\View\Component;

use Core\View\ViewFactory;

abstract class Component
{
    protected ViewFactory $factory;
    protected array $data = [];
    protected ?string $view = null;

    /**
     * Capture impérative optionnelle (startSlot()/endSlot()), pour un
     * composant qui construit lui-même un bout de contenu en PHP plutôt que
     * de le recevoir via <x-slot:nom> depuis le template appelant. Reste
     * disponible pour cet usage-là, mais n'est PLUS le canal utilisé par les
     * <x-slot:...> compilés : ceux-ci arrivent directement dans $this->data
     * (voir hasSlot()/getSlot() ci-dessous), exactement comme un attribut
     * classique.
     */
    protected SlotManager $slots;

    public function __construct(ViewFactory $factory, array $data = [])
    {
        $this->factory = $factory;
        $this->data = $this->stripPassedSlots($this->normalizeAttributeKeys($data));
        $this->data['passed'] ??= false; // Indique si le composant sera affiché ou non
        $this->data['components'] ??= []; // stock les slots insérés
        $this->data['parent_class'] ??= '';
        $this->data['class'] ??= '';

        $this->slots = new SlotManager();
    }

    /**
     * Convertit toute clé kebab-case (telle qu'elle arrive potentiellement
     * du template : <x-nav show-first-last="..."> → 'show-first-last') en
     * camelCase ('showFirstLast'), pour que les propriétés du composant
     * fonctionnent que le compilateur de tags fasse déjà cette conversion
     * ou non. Volontairement défensif : on ne sait pas garantir, depuis
     * cette classe, ce que produit le compilateur en amont.
     *
     * - N'écrase JAMAIS une clé camelCase déjà présente : si l'appelant a
     *   fourni les deux formes (cas très improbable, mais possible avec des
     *   attributs dynamiques construits à la main), la forme camelCase gagne.
     * - Ne touche qu'aux clés de PREMIER NIVEAU (les attributs du tag
     *   lui-même). Le contenu de tableaux PHP fournis via :prop="[...]"
     *   (ex: 'items', 'children') vient du code PHP appelant, pas du
     *   template HTML, et n'a donc pas ce problème : on ne le modifie pas.
     */
    private function normalizeAttributeKeys(array $data): array
    {
        $normalized = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && str_contains($key, '-')) {
                $camel = lcfirst(str_replace(' ', '', ucwords(str_replace('-', ' ', $key))));

                if (!array_key_exists($camel, $data)) {
                    $key = $camel;
                }
            }

            $normalized[$key] = $value;
        }

        return $normalized;
    }

    /**
     * Retire dès la construction tout Slot (unique ou dans une liste de
     * Slot) portant :passed="true", pour TOUTE clé de $data — pas seulement
     * 'components'. Fait ici, en amont, plutôt que dans getSlots(), pour
     * garantir la règle même si un composant lit $this->data[...] à la main
     * au lieu de passer par getSlots()/getSlot() : aucun composant, actuel ou
     * futur, ne peut accidentellement contourner l'exclusion.
     *
     * Ne touche QUE les tableaux contenant réellement des Slot (les groupes
     * de slots répétés) : un tableau associatif ordinaire comme 'attributes'
     * => ['class' => '...'] est laissé intact (array_filter+array_values sur
     * un tel tableau casserait ses clés nommées).
     */
    private function stripPassedSlots(array $data): array
    {
        foreach ($data as $key => $value) {
            if ($value instanceof Slot) {
                if ($value->isPassed()) {
                    unset($data[$key]);
                }
                continue;
            }

            if (!is_array($value)) {
                continue;
            }

            $containsSlot = false;
            foreach ($value as $item) {
                if ($item instanceof Slot) {
                    $containsSlot = true;
                    break;
                }
            }

            if (!$containsSlot) {
                continue;
            }

            $data[$key] = array_values(array_filter(
                $value,
                static fn(mixed $item): bool => !($item instanceof Slot && $item->isPassed())
            ));
        }

        return $data;
    }

    /**
     * Démarre la capture impérative d'un slot (voir $slots ci-dessus).
     */
    protected function startSlot(string $name, array $attributes = []): void
    {
        $this->slots->start($name, $attributes);
    }

    /**
     * Termine la capture impérative du slot courant.
     */
    protected function endSlot(): void
    {
        $this->slots->end();
    }

    /**
     * Regroupe TOUTES les occurrences d'un slot nommé $name — qu'elles
     * viennent d'un <x-slot:$name> compilé (une ou plusieurs fois, stocké
     * sous $this->data['components'][$name]) ou d'un appel impératif
     * startSlot("$name:N")/endSlot() (stocké dans $this->slots sous une clé
     * préfixée) — sous une liste homogène et ordonnée de Slot.
     *
     * Point d'entrée générique unique : un composant à enfants répétables
     * (onglets, accordéon, étapes...) l'utilise directement, sans préfixe
     * propre ni extraction à réécrire (voir Tabs::extractTabsFromSlots()).
     *
     * Chaque Slot renvoyé porte son propre ->content ET son propre
     * ->attributes (class, attributs HTML bruts, propriétés custom...) —
     * voir renderAttributes()/mergeClasses() plus bas pour les exploiter
     * sans avoir à réécrire un foreach d'échappement à chaque composant.
     *
     * @return list<Slot>
     */
    protected function getSlots(string $name): array
    {
        $value = $this->data[$name] ?? null;

        $compiled = match (true) {
            $value instanceof Slot => [$value],
            is_array($value) => array_values(array_filter(
                $value,
                static fn(mixed $item): bool => $item instanceof Slot
            )),
            default => [],
        };

        if ($compiled === []) {
            // Repli sur les slots impératifs préfixés "$name:0", "$name:1", ...
            $imperative = [];
            foreach ($this->slots->all() as $slotName => $slotData) {
                if (!str_starts_with($slotName, $name . ':')) {
                    continue;
                }
                $index = (int) substr($slotName, strlen($name) + 1);
                $imperative[$index] = new Slot($slotData['content'], $slotData['attributes']);
            }
            ksort($imperative);
            $compiled = array_values($imperative);
        }

        // Un slot marqué :passed="true" ne doit jamais apparaître pour
        // l'appelant — que ce soit un onglet désactivé conditionnellement, une
        // ligne de liste, un item de select, etc. Filtre unique et générique :
        // tout composant qui consomme getSlots() en bénéficie automatiquement,
        // sans avoir à vérifier 'passed' lui-même.
        return array_values(array_filter(
            $compiled,
            static fn(Slot $slot): bool => !$slot->isPassed()
        ));
    }

    protected function hasSlot(string $name = 'slot'): bool
    {
        if ($this->slots->has($name)) {
            return true;
        }

        if ($name === 'slot') {
            return $this->defaultSlotContent() !== null;
        }

        return $this->getSlots($name) !== [];
    }

    protected function getSlot(string $name = 'slot', string $default = ''): string
    {
        if ($this->slots->has($name)) {
            return $this->slots->get($name, $default);
        }

        if ($name === 'slot') {
            return $this->defaultSlotContent() ?? $default;
        }

        $slots = $this->getSlots($name);
        if ($slots === [] || $slots[0]->isEmpty()) {
            return $default;
        }

        return $slots[0]->content;
    }

    protected function renderSlot(string $name = 'slot', string $default = ''): string
    {
        return $this->getSlot($name, $default);
    }

    protected function getSlotAttributes(string $name): array
    {
        $slots = $this->getSlots($name);
        return $slots[0]->attributes ?? [];
    }

    /**
     * Transforme un tableau d'attributs (class, id, data-*, aria-*, ou tout
     * attribut HTML arbitraire) en chaîne prête à être injectée dans une
     * balise HTML. C'est LE point d'entrée générique pour exploiter
     * $slot->attributes ou l'attribut $attributes d'un composant classique,
     * partagé par tous les composants — plus besoin de réécrire un
     * @foreach ($attributes as $k => $v) ... @endforeach dans chaque vue.
     *
     * Le tableau d'attributs peut mélanger deux origines, fusionnées ici de
     * la même façon :
     * - des clés "nommées" directement au premier niveau
     *   (ex: ['id' => 'x', 'disabled' => true])
     * - un sac imbriqué sous la clé 'attributes' (le pendant du
     *   ComponentAttributeBag attendu par l'appelant :
     *   <x-slot:item :attributes="['data-id' => 5, 'aria-label' => 'x']">)
     *
     * 'class' et 'passed' sont exclues par défaut : 'class' se gère via
     * mergeClasses() (elle doit pouvoir se combiner à une classe par défaut
     * du composant, pas juste s'ajouter telle quelle), 'passed' est un
     * indicateur interne au moteur de slots, jamais un attribut HTML.
     *
     * @param array $attributes Le tableau brut (ex: $slot->attributes, ou $component->attributes)
     * @param list<string> $except Clés supplémentaires à exclure du rendu
     */
    protected function renderAttributes(array $attributes, array $except = []): string
    {
        $except = array_merge(['class', 'passed', 'attributes'], $except);

        $bag = $attributes['attributes'] ?? [];
        $merged = array_merge(
            array_diff_key($attributes, array_flip($except)),
            is_array($bag) ? $bag : []
        );

        $html = [];
        foreach ($merged as $name => $value) {
            if ($value === null || $value === false) {
                continue;
            }
            if (!is_string($name) || $name === '') {
                continue;
            }
            if ($value === true) {
                $html[] = htmlspecialchars($name, ENT_QUOTES);
                continue;
            }
            $html[] = htmlspecialchars($name, ENT_QUOTES) . '="' . htmlspecialchars((string) $value, ENT_QUOTES) . '"';
        }

        return implode(' ', $html);
    }

    /**
     * Combine une ou plusieurs classes par défaut définies par le composant
     * avec la classe fournie par l'appelant sur le slot/attribut ('class'
     * dans $attributes). Sert de pendant à renderAttributes() pour le cas
     * particulier de 'class', volontairement exclue de celui-ci.
     *
     * Exemple : mergeClasses($component->attributes, 'tab-panel', 'p-4')
     * => "tab-panel p-4 {classe éventuellement passée par l'appelant}"
     */
    protected function mergeClasses(array $attributes, string ...$defaults): string
    {
        $classes = array_filter([...$defaults, trim((string) ($attributes['class'] ?? ''))]);
        return implode(' ', $classes);
    }

    /**
     * Lit une propriété "logique" (non destinée à être imprimée comme
     * attribut HTML) portée par un slot/composant — ex: icon, variant,
     * title passés sur <x-slot:item icon="star">. Simple sucre pour éviter
     * le ?? répété quand on veut piloter du PHP plutôt que spreader du HTML.
     */
    protected function attr(array $attributes, string $name, mixed $default = null): mixed
    {
        return $attributes[$name] ?? $attributes['attributes'][$name] ?? $default;
    }

    /**
     * Contenu du slot par défaut (entre les balises du composant), reçu tel
     * quel depuis renderComponentWithContent() sous $this->data['slot'] —
     * distinct des slots nommés, qui vivent sous $this->data['components'].
     */
    private function defaultSlotContent(): ?string
    {
        $value = $this->data['slot'] ?? null;

        if ($value instanceof Slot) {
            if ($value->isPassed()) {
                return null;
            }
            return $value->isEmpty() ? null : $value->content;
        }

        if (is_string($value) && trim($value) !== '') {
            return $value;
        }

        return null;
    }
    /**
     * Rend le composant
     */
    public function render(): string
    {
        if ($this->data['passed']) {
            return '';
        }
        $viewName = $this->getViewName();
        $viewData = $this->getViewData();

        // Synchroniser la PREMIÈRE occurrence de chaque slot compilé avec le
        // SlotManager, pour que $slots->get('nom') fonctionne uniformément
        // avec les slots impératifs. Les occurrences suivantes restent
        // accessibles via getSlots($nom) / $viewData['getSlots']('nom').
        foreach ($this->data as $name => $value) {
            if ($name === 'slot' || $this->slots->has($name)) {
                continue;
            }
            $occurrences = match (true) {
                $value instanceof Slot => [$value],
                is_array($value) => array_values(array_filter($value, static fn($v) => $v instanceof Slot)),
                default => [],
            };
            if ($occurrences !== []) {
                $this->slots->set($name, $occurrences[0]->content, $occurrences[0]->attributes);
            }
        }

        // Le slot par défaut peut arriver en Slot ou en chaîne brute.
        if (($viewData['slot'] ?? null) instanceof Slot) {
            $slotObj = $viewData['slot'];
            if (!$this->slots->has('slot')) {
                $this->slots->set('slot', $slotObj->content, $slotObj->attributes);
            }
            $viewData['slot'] = $slotObj->content;
        }

        // Aides (ne jamais écraser si déjà présentes)
        $viewData['slots'] ??= $this->slots;
        $viewData['hasSlot'] ??= fn(string $name = 'slot'): bool => $this->hasSlot($name);
        $viewData['getSlot'] ??= fn(string $name = 'slot', string $default = ''): string => $this->getSlot($name, $default);
        $viewData['getSlots'] ??= fn(string $name): array => $this->getSlots($name);
        $viewData['renderAttributes'] ??= fn(array $attributes, array $except = []): string => $this->renderAttributes($attributes, $except);
        $viewData['mergeClasses'] ??= fn(array $attributes, string ...$defaults): string => $this->mergeClasses($attributes, ...$defaults);
        $viewData['attr'] ??= fn(array $attributes, string $name, mixed $default = null): mixed => $this->attr($attributes, $name, $default);
        $viewData['slot'] ??= $this->getSlot();

        return $this->factory->render($viewName, $viewData);
    }
    /**
     * Nom de la vue utilisée par le composant
     */
    protected function getViewName(): string
    {
        if ($this->view !== null) {
            return $this->view;
        }

        // Nom par défaut basé sur le nom de la classe
        $class = static::class;
        $parts = explode('\\', $class);
        $name = end($parts);
        return 'components.' . strtolower($name);
    }

    /**
     * Données passées à la vue
     */
    protected function getViewData(): array
    {
        return $this->data;
    }

    /**
     * Définit une propriété du composant
     */
    public function with(string $key, mixed $value): static
    {
        $this->data[$key] = $value;
        return $this;
    }

    /**
     * Définit plusieurs propriétés
     */
    public function withData(array $data): static
    {
        $this->data = array_merge($this->data, $data);
        return $this;
    }

    public function __toString(): string
    {
        return $this->render();
    }
}