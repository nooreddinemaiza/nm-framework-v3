<?php

declare(strict_types=1);

namespace Core\Config\Defaults;

use Core\Config\Contracts\DefaultVariablesProviderInterface;
use Core\Security\Encrypter;
use Core\Security\TokenGeneratorInterface;
use Core\Support\Data\Data;

/**
 * Bloc de variables par défaut "standard". Pour ajouter/retirer des blocs
 * (ex : Redis, Queue, S3...) sans toucher au reste du module, créer une
 * autre implémentation de DefaultVariablesProviderInterface, ou composer
 * plusieurs providers via CompositeDefaultVariablesProvider.
 */
final class DefaultVariablesProvider implements DefaultVariablesProviderInterface
{
    private TokenGeneratorInterface $tokenGenerator;
    public function __construct(TokenGeneratorInterface $tokenGenerator, private ?string $configFIle = '')
    {
        $this->tokenGenerator = $tokenGenerator;
    }
    public function defaults(?array $keys = []): array
    {
        $from_file = [];
        if ($this->configFIle) {
            $from_file = require $this->configFIle;
        }
        $defaults = Data::create(array_merge($from_file, [
            // Application
            'APP' => [
                'APP_KEY' => $this->generateAppKey()
            ],
            // Session
            'SESSION' => [
                'ENCRYPTION_KEY' => $this->generateEncryptionKey()
            ],
            // Maintenance
            'MAINTENANCE' => [
                'MAINTENANCE_ON' => false,
                'MAINTENANCE_MESSAGE' => 'Application en maintenance, merci de revenir plus tard.',
                'MAINTENANCE_RETRY' => 60,
                'MAINTENANCE_SECRET' => Encrypter::generateKey(),
                'MAINTENANCE_ALLOWED' => [],
                'MAINTENANCE_EXCEPT' => [],
            ]
        ]));
        if ($keys) {
            $defaults = $defaults->only($keys);
        }
        return $this->flattenDefaults($defaults->toArray());
    }
    private function flattenDefaults(array $data): array
    {
        $result = [];
        array_walk_recursive($data, function ($value, $key) use (&$result) {
            $result[$key] = $value;
        });

        return $result;
    }
    private function generateAppKey(): string
    {
        return $this->tokenGenerator->generate();
    }

    private function generateEncryptionKey(): string
    {
        return $this->tokenGenerator->generate();
    }
}
