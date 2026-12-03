<?php

declare(strict_types=1);

namespace Core\Validation;

interface RuleInterface
{
    /**
     * @param array<string, mixed> $data L'ensemble des données soumises (utile aux règles
     *        qui comparent plusieurs champs entre eux, ex: confirmation de mot de passe).
     */
    public function passes(string $field, mixed $value, array $data): bool;

    public function message(string $field): string;
}
