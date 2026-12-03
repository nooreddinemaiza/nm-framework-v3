<?php

declare(strict_types=1);

namespace Core\Security\Authorization;

use Closure;
use Core\Exceptions\Http\ForbiddenHttpException;
use Core\Security\Auth\AuthenticatableInterface;
use InvalidArgumentException;

final class Gate
{
    /** @var array<string, Closure> */
    private array $abilities = [];

    /**
     * @param Closure(): (AuthenticatableInterface|null) $userResolver Résolu à chaque
     *        appel (pas mis en cache), pour toujours refléter l'utilisateur courant
     *        même si le Gate a été construit avant un login().
     */
    public function __construct(private readonly Closure $userResolver)
    {
    }

    /**
     * Retourne un nouveau Gate qui utilise $user comme acteur, au lieu de
     * l'utilisateur courant résolu par userResolver. Utile pour vérifier
     * une permission "au nom de" quelqu'un d'autre que l'utilisateur connecté
     * (script, admin agissant sur un compte, test).
     *
     * Ne modifie pas les abilities déjà définies : elles sont partagées par
     * référence, donc pas besoin de tout redéfinir.
     */
    public function forUser(?AuthenticatableInterface $user): self
    {
        $gate = new self(static fn(): ?AuthenticatableInterface => $user);
        $gate->abilities = $this->abilities;

        return $gate;
    }

    /**
     * @param Closure(AuthenticatableInterface|null, mixed...): bool $callback
     */
    public function define(string $ability, Closure $callback): void
    {
        if (isset($this->abilities[$ability])) {
            return;
        }

        $this->abilities[$ability] = $callback;
    }

    public function has(string $ability): bool
    {
        return isset($this->abilities[$ability]);
    }

    public function allows(string $ability, mixed ...$arguments): bool
    {
        return $this->check($ability, ...$arguments);
    }

    public function denies(string $ability, mixed ...$arguments): bool
    {
        return !$this->check($ability, ...$arguments);
    }

    public function check(string $ability, mixed ...$arguments): bool
    {
        if (!$this->has($ability)) {
            throw new InvalidArgumentException("Aucune règle d'autorisation nommée [{$ability}] n'est définie.");
        }

        $user = ($this->userResolver)();

        return (bool) ($this->abilities[$ability])($user, ...$arguments);
    }

    /**
     * Comme check(), mais lève une ForbiddenHttpException (403) en cas de refus —
     * pratique dans un contrôleur pour arrêter net le traitement sur un accès refusé.
     */
    public function authorize(string $ability, mixed ...$arguments): void
    {
        if (!$this->check($ability, ...$arguments)) {
            throw new ForbiddenHttpException("Action non autorisée : [{$ability}].");
        }
    }
}