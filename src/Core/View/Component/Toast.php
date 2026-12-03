<?php

declare(strict_types=1);

namespace Core\View\Component;

/**
 * Toasts (notifications éphémères), pilotés par le store Alpine `toasts`.
 *
 * Utilisation dans un template :
 *
 * 1) Slot par défaut = un toast (contenu HTML libre) :
 *    <x-toast variant="success">Profil enregistré.</x-toast>
 *
 * 2) Slots répétés = un toast par slot (comme Tabs) :
 *    <x-toast position="bottom-right" :max="4">
 *        <x-slot:components variant="success" title="Enregistré" key="save">Vos changements sont sauvegardés.</x-slot:components>
 *        <x-slot:components variant="danger" duration="0" dismissible>Erreur réseau.</x-slot:components>
 *    </x-toast>
 *
 * 3) Tableau de messages (texte brut, échappé par x-text) :
 *    <x-toast :messages="[['message' => 'Salut', 'variant' => 'info'], 'Autre message']" />
 *
 * Paramètres du composant :
 * - id           : identifiant du conteneur dans le store (défaut 'default')
 * - variant      : 'info' (défaut) | 'success' | 'warning' | 'danger'
 * - position     : 'top-left' | 'top-center' | 'top-right' (défaut) | 'bottom-left' | 'bottom-center' | 'bottom-right'
 * - size         : 'xs' | 'sm' | 'md' (défaut) | 'lg' | 'xl' → largeur, espacements, textes et icônes
 *                  (modifiable à chaud : Alpine.store('toasts').configure(id, { size: 'lg' }))
 * - duration     : durée en ms (défaut 5000, 0 = persistant)
 * - max          : nombre maximum de toasts visibles (défaut 5)
 * - dismissible  : bouton de fermeture (défaut true)
 * - pauseOnHover : met en pause le minuteur au survol (défaut true)
 * - progress     : barre de progression (défaut true)
 * - newestOnTop  : true | false | null (null = selon la position)
 *
 * Paramètres par slot / message : variant, title, duration, dismissible, key.
 * Un toast avec une `key` déjà affichée remplace l'ancien.
 *
 * Store Alpine `toasts` (depuis n'importe où) :
 *   Alpine.store('toasts').show({ message, title, variant, duration, dismissible, key, html }, id?)
 *   Alpine.store('toasts').success('Fait !', { title: 'OK', container: 'default' })
 *   Alpine.store('toasts').info|warning|danger(...)
 *   Alpine.store('toasts').dismiss(id, toastId) / clear(id)
 *   Alpine.store('toasts').update(id, toastId, { message, title, variant, html })
 *   Alpine.store('toasts').configure(id, { position, duration, max, ... })
 *   window.dispatchEvent(new CustomEvent('toast', { detail: { message: '...', variant: 'success' } }))
 * Évènements émis : 'toast:shown' et 'toast:dismissed'.
 */
class Toast extends Component
{
    private const VARIANTS = ['info', 'success', 'warning', 'danger'];

    private const POSITIONS = [
        'top-left', 'top-center', 'top-right',
        'bottom-left', 'bottom-center', 'bottom-right',
    ];

    private const SIZES = ['xs', 'sm', 'md', 'lg', 'xl'];

    /** Clés d'options à ne pas recopier comme attributs HTML. */
    private const OPTION_KEYS = [
        'id', 'variant', 'position', 'size', 'duration', 'max', 'dismissible',
        'pauseOnHover', 'progress', 'newestOnTop', 'messages',
    ];

    /** Le <script> du store n'est émis qu'une fois (premier Toast rendu). */
    private static bool $storeEmitted = false;

    protected function getViewName(): string
    {
        return 'components.toast';
    }

    protected function getViewData(): array
    {
        $attrs = $this->data['attributes'] ?? [];
        $opt = fn(string $key, mixed $default) => $attrs[$key] ?? ($this->data[$key] ?? $default);

        $variant = $this->variant($opt('variant', 'info'));
        $position = (string) $opt('position', 'top-right');
        $position = in_array($position, self::POSITIONS, true) ? $position : 'top-right';
        $size = (string) $opt('size', 'md');
        $size = in_array($size, self::SIZES, true) ? $size : 'md';
        $duration = max(0, (int) $opt('duration', 5000));
        $dismissible = $this->bool($opt('dismissible', true), true);

        $newestOnTop = $opt('newestOnTop', null);
        $newestOnTop = $newestOnTop === null ? null : $this->bool($newestOnTop, true);

        $config = [
            'position' => $position,
            'size' => $size,
            'duration' => $duration,
            'max' => max(1, (int) $opt('max', 5)),
            'dismissible' => $dismissible,
            'variant' => $variant,
            'pauseOnHover' => $this->bool($opt('pauseOnHover', true), true),
            'progress' => $this->bool($opt('progress', true), true),
            'newestOnTop' => $newestOnTop,
        ];

        return array_merge($this->data, [
            'id' => (string) $opt('id', 'default'),
            'config' => $config,
            'toasts' => $this->collectToasts((array) $opt('messages', [])),
            'attributes' => array_diff_key($attrs, array_flip(self::OPTION_KEYS)),
            'storeScript' => $this->consumeStoreScript(),
        ]);
    }

    /**
     * Toasts initiaux : tableau `messages`, puis un toast par slot
     * `components`, puis le slot par défaut.
     *
     * @return list<array<string, mixed>>
     */
    private function collectToasts(array $messages): array
    {
        $toasts = [];

        foreach ($messages as $message) {
            $toast = $this->normalizeToast(is_array($message) ? $message : ['message' => (string) $message]);
            if ($toast['message'] !== '') {
                $toasts[] = $toast;
            }
        }

        foreach ($this->getSlots('components') as $slot) {
            $toasts[] = $this->normalizeToast([
                'variant' => $slot->attr('variant'),
                'title' => $slot->attr('title', ''),
                'duration' => $slot->attr('duration'),
                'dismissible' => $slot->attr('dismissible'),
                'key' => $slot->attr('key'),
                'html' => $slot->content,
            ]);
        }

        if ($this->hasSlot()) {
            $toasts[] = $this->normalizeToast([
                'variant' => $this->data['variant'] ?? null,
                'html' => $this->getSlot(),
            ]);
        }

        return $toasts;
    }

    /**
     * Normalise un toast. `null` pour variant/duration/dismissible signifie
     * "hériter de la configuration du conteneur" (résolu côté store).
     *
     * @return array<string, mixed>
     */
    private function normalizeToast(array $raw): array
    {
        $duration = $raw['duration'] ?? null;
        $dismissible = $raw['dismissible'] ?? null;
        $variant = $raw['variant'] ?? ($raw['type'] ?? null);

        return [
            'message' => (string) ($raw['message'] ?? ''),
            'html' => (string) ($raw['html'] ?? ''),
            'title' => (string) ($raw['title'] ?? ''),
            'variant' => in_array($variant, self::VARIANTS, true) ? $variant : null,
            'duration' => $duration === null || $duration === '' ? null : max(0, (int) $duration),
            'dismissible' => $dismissible === null ? null : $this->bool($dismissible, true),
            'key' => isset($raw['key']) && $raw['key'] !== '' ? (string) $raw['key'] : null,
        ];
    }

    private function variant(mixed $variant): string
    {
        return in_array($variant, self::VARIANTS, true) ? (string) $variant : 'info';
    }

    /** Attribut bare (`dismissible`) = true ; "false"/"0"/"no" = false. */
    private function bool(mixed $value, bool $default): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if ($value === '' || $value === null) {
            return $default === false ? true : $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? (bool) $value;
    }

    private function consumeStoreScript(): string
    {
        if (self::$storeEmitted) {
            return '';
        }
        self::$storeEmitted = true;

        return self::storeScript();
    }

    /**
     * <script> du store Alpine `toasts` + keyframes de la barre de progression
     * (idempotent côté navigateur). Public pour pouvoir l'inclure dans un
     * layout si on préfère le charger une fois pour toutes.
     */
    public static function storeScript(): string
    {
        return '<style>@keyframes toast-progress{from{transform:scaleX(1)}to{transform:scaleX(0)}}</style>'
            . '<script>' . <<<'JS'
(function () {
    function define() {
        if (window.Alpine.store('toasts')) return;

        const VARIANTS = ['info', 'success', 'warning', 'danger'];
        const DEFAULTS = {
            position: 'top-right',
            size: 'md',
            duration: 5000,
            max: 5,
            dismissible: true,
            variant: 'info',
            pauseOnHover: true,
            progress: true,
            newestOnTop: null, // null = selon la position
        };
        const LEAVE_MS = 300;

        // Minuteurs hors état réactif : 'container:toast' -> { handle, started, remaining }
        const timers = {};
        let seq = 0;

        const tkey = (gid, tid) => gid + ':' + tid;
        const disarm = (k) => {
            if (timers[k]) {
                clearTimeout(timers[k].handle);
                delete timers[k];
            }
        };
        const emit = (name, detail) => window.dispatchEvent(new CustomEvent(name, { detail: detail }));
        const isTop = (c) => c.newestOnTop === null || c.newestOnTop === undefined
            ? String(c.position).indexOf('top') === 0
            : !!c.newestOnTop;

        const store = {
            groups: {},

            // Appelé par le x-data de chaque composant toast.
            register(id, boot) {
                const g = this.ensure(id);
                Object.assign(g.config, (boot && boot.config) || {});
                if (g.registered) return;
                g.registered = true;
                ((boot && boot.toasts) || []).forEach((t) => this.show(t, id));
            },

            ensure(id) {
                id = id || 'default';
                if (!this.groups[id]) {
                    this.groups[id] = { config: Object.assign({}, DEFAULTS), items: [], registered: false };
                }
                return this.groups[id];
            },

            // Lectures sûres pour les bindings (ne créent rien).
            config(id) { return this.groups[id] ? this.groups[id].config : DEFAULTS; },
            items(id) { return this.groups[id] ? this.groups[id].items : []; },
            get(id, tid) {
                const g = this.groups[id];
                return g ? (g.items.find((t) => t.id === tid) || null) : null;
            },

            configure(id, props) {
                Object.assign(this.ensure(id).config, props || {});
                return this;
            },

            show(input, id) {
                if (typeof input === 'string') input = { message: input };
                input = input || {};
                id = id || input.container || 'default';

                const g = this.ensure(id);
                const c = g.config;
                const variant = input.variant || input.type;

                const toast = {
                    id: 't' + (++seq) + '-' + Date.now(),
                    key: input.key == null ? null : String(input.key),
                    variant: VARIANTS.indexOf(variant) >= 0 ? variant : c.variant,
                    title: input.title || '',
                    message: input.message || '',
                    html: input.html || '',
                    duration: input.duration == null ? c.duration : (Number(input.duration) || 0),
                    dismissible: input.dismissible == null ? !!c.dismissible : !!input.dismissible,
                    visible: false,   // passe à true au frame suivant → transition d'entrée
                    paused: false,
                    leaving: false,
                };

                // Même clé déjà affichée : on remplace.
                if (toast.key !== null) {
                    const existing = g.items.find((t) => t.key === toast.key);
                    if (existing) this.dismiss(id, existing.id, true);
                }

                const top = isTop(c);
                if (top) g.items.unshift(toast); else g.items.push(toast);

                // Limite : on retire les plus anciens.
                const excess = g.items.length - Math.max(1, c.max | 0);
                if (excess > 0) {
                    const stale = (top ? g.items.slice().reverse() : g.items.slice()).slice(0, excess);
                    stale.forEach((t) => this.dismiss(id, t.id, true));
                }

                requestAnimationFrame(() => requestAnimationFrame(() => {
                    const t = this.get(id, toast.id);
                    if (t) t.visible = true;
                }));
                this._arm(id, toast.id, toast.duration);

                emit('toast:shown', { container: id, id: toast.id, key: toast.key });
                return toast.id;
            },

            _arm(id, tid, ms) {
                const k = tkey(id, tid);
                disarm(k);
                if (!(ms > 0)) return;
                timers[k] = {
                    handle: setTimeout(() => this.dismiss(id, tid), ms),
                    started: Date.now(),
                    remaining: ms,
                };
            },

            dismiss(id, tid, immediate) {
                const t = this.get(id, tid);
                if (!t || t.leaving) return;
                t.leaving = true;
                disarm(tkey(id, tid));

                const remove = () => {
                    const g = this.groups[id];
                    if (!g) return;
                    const i = g.items.findIndex((x) => x.id === tid);
                    if (i >= 0) g.items.splice(i, 1);
                };

                if (immediate) {
                    remove();
                } else {
                    t.visible = false;
                    setTimeout(remove, LEAVE_MS);
                }
                emit('toast:dismissed', { container: id, id: tid, key: t.key });
            },

            clear(id) {
                (this.items(id || 'default').slice()).forEach((t) => this.dismiss(id || 'default', t.id));
                return this;
            },

            // props : { message, title, variant, html } (toutes optionnelles)
            update(id, tid, props) {
                const t = this.get(id, tid);
                if (!t) { console.warn('[toasts] toast introuvable :', id, tid); return this; }
                props = props || {};
                if ('message' in props) t.message = String(props.message ?? '');
                if ('title' in props) t.title = String(props.title ?? '');
                if ('html' in props) t.html = String(props.html ?? '');
                if ('variant' in props && VARIANTS.indexOf(props.variant) >= 0) t.variant = props.variant;
                return this;
            },

            // Pause / reprise du minuteur (survol).
            pause(id, tid) {
                const t = this.get(id, tid);
                const k = tkey(id, tid);
                if (!t || !this.config(id).pauseOnHover || !timers[k] || t.paused) return;
                clearTimeout(timers[k].handle);
                timers[k].remaining = Math.max(0, timers[k].remaining - (Date.now() - timers[k].started));
                t.paused = true;
            },
            resume(id, tid) {
                const t = this.get(id, tid);
                const k = tkey(id, tid);
                if (!t || !t.paused || !timers[k]) return;
                t.paused = false;
                this._arm(id, tid, timers[k].remaining);
            },
        };

        // Raccourcis : success('msg', opts), info(...), warning(...), danger(...)
        VARIANTS.forEach((v) => {
            store[v] = function (message, opts) {
                const base = typeof message === 'string' ? { message: message } : (message || {});
                const merged = Object.assign({}, base, opts || {}, { variant: v });
                return this.show(merged, merged.container);
            };
        });

        window.Alpine.store('toasts', store);

        // Déclenchement depuis n'importe où, y compris du JS sans Alpine :
        // window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Salut' } }))
        window.addEventListener('toast', (e) => {
            const d = e.detail || {};
            window.Alpine.store('toasts').show(d, d.container);
        });
    }

    if (window.Alpine && window.Alpine.store) define();
    else document.addEventListener('alpine:init', define);
})();
JS . '</script>';
    }
}