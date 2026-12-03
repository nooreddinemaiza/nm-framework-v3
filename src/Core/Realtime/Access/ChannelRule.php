<?php

declare(strict_types=1);

namespace Core\Realtime\Access;

use InvalidArgumentException;

/**
 * Une règle d'accès : "pour <action> sur les canaux <motif>, <allow|deny> si <sujet>".
 *
 * Sujets :
 *   any         tout utilisateur authentifié (ticket valide)
 *   user        l'utilisateur dont l'id vaut subject_value
 *   role        un utilisateur ayant le rôle subject_value (via RoleProviderInterface)
 *   param_user  l'utilisateur dont l'id est égal au paramètre {subject_param} du canal
 *   resolver    le résolveur nommé subject_value (enregistré dans le code) autorise
 *               la ressource {subject_param} (ou le canal entier si subject_param est vide)
 */
final class ChannelRule
{
    public const ACTIONS = ['subscribe', 'publish'];
    public const EFFECTS = ['allow', 'deny'];
    public const SUBJECTS = ['any', 'user', 'group', 'role', 'param_user', 'resolver'];

    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly ChannelPattern $pattern,
        public readonly string $action,
        public readonly string $effect,
        public readonly string $subjectType,
        public readonly ?string $subjectValue = null,
        public readonly ?string $subjectParam = null,
        public readonly bool $autoSubscribe = false,
    ) {
        if (!in_array($action, self::ACTIONS, true)) {
            throw new InvalidArgumentException("Action inconnue : {$action}.");
        }

        if (!in_array($effect, self::EFFECTS, true)) {
            throw new InvalidArgumentException("Effet inconnu : {$effect}.");
        }

        if (!in_array($subjectType, self::SUBJECTS, true)) {
            throw new InvalidArgumentException("Sujet inconnu : {$subjectType}.");
        }

        $needsValue = in_array($subjectType, ['user', 'group', 'role', 'resolver'], true);

        if ($needsValue && ($subjectValue === null || $subjectValue === '')) {
            throw new InvalidArgumentException("Le sujet {$subjectType} exige subject_value.");
        }

        if ($subjectType === 'resolver' && preg_match('/^[a-z0-9_]{1,64}$/D', (string) $subjectValue) !== 1) {
            throw new InvalidArgumentException('Nom de résolveur invalide (a-z, 0-9, _).');
        }

        if ($subjectType === 'param_user' && ($subjectParam === null || !$pattern->hasPlaceholder($subjectParam))) {
            throw new InvalidArgumentException('param_user exige un subject_param présent dans le motif.');
        }

        if ($subjectType === 'resolver' && $subjectParam !== null && $subjectParam !== '' && !$pattern->hasPlaceholder($subjectParam)) {
            throw new InvalidArgumentException('subject_param absent du motif.');
        }
        if ($autoSubscribe && ($effect !== 'allow' || $action !== 'subscribe' || !$pattern->isAutoExpandable())) {
            throw new InvalidArgumentException(
                'auto_subscribe exige une règle "subscribe/allow" dont le motif ne contient que des littéraux '
                . 'et les paramètres {user}, {group_id}, {role_id}.'
            );
        }
        $bound = ['group_id' => 'group_resolver', 'role_id' => 'role_resolver'];
        foreach ($bound as $ph => $resolver) {
            if (
                $autoSubscribe && $pattern->hasPlaceholder($ph)
                && !($subjectType === 'resolver' && $subjectValue === $resolver && $subjectParam === $ph)
            ) {
                throw new InvalidArgumentException("auto_subscribe avec {{$ph}} exige le résolveur {$resolver} sur {$ph}.");
            }
        }
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        $value = static fn(string $k): ?string => isset($row[$k]) && $row[$k] !== '' ? (string) $row[$k] : null;

        return new self(
            (int) ($row['id'] ?? 0),
            (string) ($row['name'] ?? ''),
            new ChannelPattern((string) ($row['pattern'] ?? '')),
            (string) ($row['action'] ?? ''),
            (string) ($row['effect'] ?? ''),
            (string) ($row['subject_type'] ?? ''),
            $value('subject_value'),
            $value('subject_param'),
            (int) ($row['auto_subscribe'] ?? 0) === 1,
        );
    }

    /** @return array<string, scalar|null> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'pattern' => $this->pattern->source,
            'action' => $this->action,
            'effect' => $this->effect,
            'subject_type' => $this->subjectType,
            'subject_value' => $this->subjectValue,
            'subject_param' => $this->subjectParam,
            'auto_subscribe' => $this->autoSubscribe ? 1 : 0,
        ];
    }
}