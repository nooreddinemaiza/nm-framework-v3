<?php

declare(strict_types=1);

namespace App\Services\Settings;

use App\Models\Group;
use Core\Config\Contracts\EnvironmentInterface;
use Core\Exceptions\Http\FailedProcessingException;
use Core\Exceptions\InputErrorException;

final class PublicRegistrationGroupSettingsService
{
    public function __construct(private readonly EnvironmentInterface $environment) {}

    /**
     * @return array{group_id: int, enabled: bool, groups: list<array{id: int, name: string}>}
     */
    public function viewData(): array
    {
        return [
            'group_id' => (int) $this->environment->get('PUBLIC_REGISTRATION_GROUP_ID', 0),
            'enabled' => $this->environment->getBool('PUBLIC_REGISTRATION_ENABLED', false),
            'groups' => array_map(
                static fn(Group $group): array => [
                    'id' => (int) $group->getKey(),
                    'name' => (string) $group->getName(),
                ],
                Group::allForSystem(),
            ),
        ];
    }

    public function save(int $groupId): void
    {
        $this->saveConfiguration(
            $groupId,
            $this->environment->getBool('PUBLIC_REGISTRATION_ENABLED', false),
        );
    }

    public function saveConfiguration(int $groupId, bool $enabled): void
    {
        $errors = [];
        $group = $groupId > 0 ? Group::find($groupId) : null;

        if ($groupId < 0 || ($groupId > 0 && $group === null)) {
            $errors['group_id'] = 'Sélectionnez un groupe valide.';
        } elseif ($enabled && $groupId === 0) {
            $errors['group_id'] = 'L’inscription publique est activée : un groupe doit être sélectionné.';
        }

        if ($errors !== []) {
            throw new InputErrorException(errors: $errors);
        }

        $saved = $this->environment->merge([
            'PUBLIC_REGISTRATION_GROUP_ID' => (string) $groupId,
            'PUBLIC_REGISTRATION_ENABLED' => $enabled ? 'true' : 'false',
        ])->save();

        if (!$saved) {
            throw new FailedProcessingException('Impossible d’enregistrer les paramètres d’inscription publique.');
        }
    }

    public function setEnabled(bool $enabled): void
    {
        if ($enabled) {
            $groupId = (int) $this->environment->get('PUBLIC_REGISTRATION_GROUP_ID', 0);
            if ($groupId <= 0 || Group::find($groupId) === null) {
                throw new InputErrorException(errors: [
                    'enabled' => 'Choisissez d’abord un groupe valide dans la gestion des groupes.',
                ]);
            }
        }

        $saved = $this->environment->merge([
            'PUBLIC_REGISTRATION_ENABLED' => $enabled ? 'true' : 'false',
        ])->save();

        if (!$saved) {
            throw new FailedProcessingException('Impossible d’enregistrer le réglage de l’inscription publique.');
        }
    }

    public function isActiveRegistrationGroup(int $groupId): bool
    {
        return $this->environment->getBool('PUBLIC_REGISTRATION_ENABLED', false)
            && (int) $this->environment->get('PUBLIC_REGISTRATION_GROUP_ID', 0) === $groupId;
    }
}
