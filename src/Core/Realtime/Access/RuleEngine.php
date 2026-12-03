<?php

declare(strict_types=1);

namespace Core\Realtime\Access;

use Closure;
use Core\Logging\LoggerInterface;
use Core\Realtime\ChannelName;
use Throwable;

/**
 * Évalue les règles d'accès aux canaux. Principes :
 *
 *  - REFUS PAR DÉFAUT : sans règle "allow" applicable, l'accès est refusé.
 *  - UN "deny" L'EMPORTE : si une règle "deny" s'applique, l'accès est refusé.
 *  - ÉCHEC FERMÉ : un résolveur inconnu ou qui lève une exception fait ne pas appliquer
 *    un "allow" et appliquer un "deny".
 *  - RECHARGEMENT À CHAUD : refresh() relit la table sans redémarrer le processus.
 *  - AUTO-ABONNEMENT : les règles auto_subscribe sont développées avec les groupes/rôles de
 *    l'utilisateur ({user}, {group_id}, {role_id}) puis filtrées par can(). Il n'y a plus
 *    de queues : seules les règles des organisations actives existent (cf. le dépôt).
 */
final class RuleEngine implements ChannelAuthorizerInterface
{
    /** Plafond de canaux générés par une règle auto_subscribe (utilisateur dans énormément de groupes). */
    private const MAX_EXPANSION = 200;
    private const PROFILE_TTL = 5.0;

    /** @var list<ChannelRule> */
    private array $rules = [];

    /** @var array<string, Closure(string|int, string, string): bool> */
    private array $resolvers = [];

    /** @var array<string, true> */
    private array $warned = [];

    private bool $loaded = false;
    private float $lastCheck = 0.0;
    private float $lastLoad = 0.0;
    private string $fingerprint = '';
    private string $contentHash = '';

    /** @var array<string, array{at: float, groups: array<int, true>, roles: array<string, true>, role_ids: list<string>}> */
    private array $profiles = [];

    public function __construct(
        private readonly RuleRepositoryInterface $repository,
        private readonly TicketProviderInterface $ticket,
        private readonly ?LoggerInterface $logger = null,
        private readonly float $checkInterval = 2.0,
        private readonly float $maxAge = 60.0,
    ) {
    }

    /** @param AccessResolverInterface|callable(string|int, string, string): bool $resolver */
    public function registerResolver(string $name, AccessResolverInterface|callable $resolver): void
    {
        $this->resolvers[$name] = $resolver instanceof AccessResolverInterface
            ? $resolver->check(...)
            : Closure::fromCallable($resolver);
    }

    /**
     * @return bool true si l'ensemble de règles a changé (les abonnements existants doivent
     *              alors être revérifiés)
     */
    public function refresh(?float $now = null, bool $force = false): bool
    {
        $now ??= microtime(true);

        if (!$force && $this->loaded && $now - $this->lastCheck < $this->checkInterval) {
            return false;
        }

        $this->lastCheck = $now;

        try {
            $fingerprint = $this->repository->fingerprint();

            if (!$force && $this->loaded && $fingerprint === $this->fingerprint && $now - $this->lastLoad < $this->maxAge) {
                return false;
            }

            $rules = $this->repository->all();
        } catch (Throwable $e) {
            $this->logger?->error('Rechargement des règles d\'accès impossible : ' . $e->getMessage(), ['exception' => $e::class]);

            if (!$this->loaded) {
                throw $e;   // au démarrage : mieux vaut ne pas démarrer sans règles
            }

            return false;   // en marche : on garde les dernières règles valides
        }

        foreach ($this->repository->lastErrors() as $error) {
            $this->logger?->error($error, ['source' => 'realtime_rules']);
        }

        $hash = md5((string) json_encode(array_map(static fn(ChannelRule $r): array => $r->toArray(), $rules)));
        $changed = !$this->loaded || $hash !== $this->contentHash;

        $this->rules = $rules;
        $this->fingerprint = $fingerprint;
        $this->contentHash = $hash;
        $this->lastLoad = $now;
        $this->loaded = true;

        return $changed;
    }

    public function can(string|int $userId, string $action, string $channel): bool
    {
        return $this->evaluate($userId, $action, $channel, false)['allowed'];
    }

    /**
     * Détail d'une décision (pour le diagnostic).
     *
     * @return array{allowed: bool, matches: list<array{rule_id: int, name: string, effect: string, subject: string, subject_matched: bool|null}>}
     */
    public function explain(string|int $userId, string $action, string $channel): array
    {
        return $this->evaluate($userId, $action, $channel, true);
    }

    public function flushProfiles(): void
    {
        $this->profiles = [];
    }

    /**
     * Canaux à abonner à la connexion : règles auto_subscribe développées avec l'identité
     * de l'utilisateur, chaque canal étant quand même soumis à can() (deny, résolveurs).
     *
     * @return list<string>
     */
    public function autoChannels(string|int $userId): array
    {
        $profile = $this->profile($userId);
        $values = [
            'user' => [(string) $userId],
            'group_id' => array_map('strval', array_keys($profile['groups'])),
            'role_id' => $profile['role_ids'],
        ];

        $channels = [];

        foreach ($this->rules as $rule) {
            if (!$rule->autoSubscribe) {
                continue;
            }

            foreach ($this->expand($rule->pattern, $values) as $channel) {
                if (!isset($channels[$channel]) && $this->can($userId, 'subscribe', $channel)) {
                    $channels[$channel] = true;
                }
            }
        }

        return array_map('strval', array_keys($channels));
    }

    public function ruleCount(): int
    {
        return count($this->rules);
    }

    /**
     * Produit cartésien des valeurs possibles de chaque paramètre du motif.
     *
     * @param array<string, list<string>> $values
     * @return list<string>
     */
    private function expand(ChannelPattern $pattern, array $values): array
    {
        $combos = [[]];

        foreach ($pattern->placeholders() as $name) {
            $next = [];

            foreach ($combos as $combo) {
                foreach ($values[$name] ?? [] as $value) {
                    $next[] = $combo + [$name => $value];

                    if (count($next) >= self::MAX_EXPANSION) {
                        break 2;
                    }
                }
            }

            $combos = $next;
        }

        $out = [];

        foreach ($combos as $combo) {
            $channel = $pattern->fill($combo);

            if ($channel !== null && ChannelName::isValid($channel)) {
                $out[] = $channel;
            }
        }

        return $out;
    }

    /** @return array{at: float, groups: array<int, true>, roles: array<string, true>, role_ids: list<string>} */
    private function profile(string|int $userId): array
    {
        $key = (string) $userId;
        $now = microtime(true);
        $p = $this->profiles[$key] ?? null;

        if ($p === null || $now - $p['at'] > self::PROFILE_TTL) {
            $m = $this->ticket->memberships((int) $userId);
            $roleIds = array_values(array_unique(array_map('strval', $m['role_ids'] ?? [])));
            $slugs = array_map('strval', $m['roles'] ?? []);

            $p = $this->profiles[$key] = [
                'at' => $now,
                'groups' => array_fill_keys(array_map('intval', $m['groups'] ?? []), true),
                // le sujet "role" accepte un slug OU un id
                'roles' => array_fill_keys([...$slugs, ...$roleIds], true),
                'role_ids' => $roleIds,
            ];
        }

        return $p;
    }

    /**
     * @return array{allowed: bool, matches: list<array{rule_id: int, name: string, effect: string, subject: string, subject_matched: bool|null}>}
     */
    private function evaluate(string|int $userId, string $action, string $channel, bool $trace): array
    {
        $matches = [];

        if (!ChannelName::isValid($channel) || $userId === '' || !in_array($action, ChannelRule::ACTIONS, true)) {
            return ['allowed' => false, 'matches' => $matches];
        }

        $allowed = false;

        foreach ($this->rules as $rule) {
            if ($rule->action !== $action) {
                continue;
            }

            $params = $rule->pattern->match($channel);

            if ($params === null) {
                continue;
            }

            $subject = $this->subjectMatches($rule, $userId, $params, $channel);

            if ($trace) {
                $matches[] = [
                    'rule_id' => $rule->id,
                    'name' => $rule->name,
                    'effect' => $rule->effect,
                    'subject' => $rule->subjectType . ($rule->subjectValue !== null ? ':' . $rule->subjectValue : ''),
                    'subject_matched' => $subject,
                ];
            }

            if ($rule->effect === 'deny') {
                if ($subject !== false) {            // true ou indéterminé (échec fermé)
                    return ['allowed' => false, 'matches' => $matches];
                }
            } elseif ($subject === true) {
                $allowed = true;
            }
        }

        return ['allowed' => $allowed, 'matches' => $matches];
    }

    /**
     * @param array<string, string> $params
     * @return bool|null null = indéterminé (erreur)
     */
    private function subjectMatches(ChannelRule $rule, string|int $userId, array $params, string $channel): ?bool
    {
        try {
            switch ($rule->subjectType) {
                case 'any':
                    return true;
                case 'user':
                    return (string) $userId === (string) $rule->subjectValue;
                case 'role':
                    return isset($this->profile($userId)['roles'][(string) $rule->subjectValue]);
                case 'group':
                    return isset($this->profile($userId)['groups'][(int) $rule->subjectValue]);
                case 'param_user':
                    return (string) $userId === ($params[(string) $rule->subjectParam] ?? null);
                case 'resolver':
                    $resolver = $this->resolvers[(string) $rule->subjectValue] ?? null;
                    if ($resolver === null) {
                        $this->warnOnce('resolver:' . $rule->subjectValue, "Résolveur « {$rule->subjectValue} » non enregistré (règle #{$rule->id}).");
                        return null;
                    }
                    $resource = ($rule->subjectParam !== null && $rule->subjectParam !== '')
                        ? ($params[$rule->subjectParam] ?? null)
                        : $channel;
                    return $resource === null ? null : (bool) $resolver($userId, $resource, $channel);
            }
        } catch (Throwable $e) {
            $this->logger?->error("Erreur d'évaluation de la règle #{$rule->id} : " . $e->getMessage(), ['exception' => $e::class]);
        }

        return null;
    }

    private function warnOnce(string $key, string $message): void
    {
        if (!isset($this->warned[$key])) {
            $this->warned[$key] = true;
            $this->logger?->error($message, ['source' => 'realtime_rules']);
        }
    }
}