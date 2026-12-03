<?php

declare(strict_types=1);

namespace Core\Console\Commands;

use Core\Console\Input;
use Core\Services\Registry\CatalogManager;
use Core\Services\Registry\RegistryException;

final class ServicePackageCommandSupport
{
    public static function serviceId(Input $input, string $command): string
    {
        $id = $input->argument(0);
        if ($id === null || strlen($id) > 64 || preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $id) !== 1) {
            throw new RegistryException("Usage : {$command} <identifiant>.");
        }

        return $id;
    }

    public static function assertActivationFlagsAreExclusive(Input $input): void
    {
        if ($input->flag('enable') && $input->flag('disable')) {
            throw new RegistryException('Les options --enable et --disable ne peuvent pas être utilisées ensemble.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function manifest(
        CatalogManager $catalog,
        Input $input,
        string $id,
        bool $checkNewer = true,
    ): array
    {
        if ($checkNewer && $input->flag('check-newer')) {
            $catalog->synchronize();
        }
        $snapshot = $catalog->current();
        if ($snapshot === null) {
            throw new RegistryException('Aucun catalogue local; exécutez d’abord service:sync.');
        }
        $manifest = $snapshot['manifests'][$id] ?? null;
        if (!is_array($manifest)) {
            throw new RegistryException("Le service [{$id}] n’existe pas dans le catalogue local.");
        }

        $version = $input->option('version');
        if ($version !== null) {
            if (!is_string($version)
                || preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/', $version) !== 1) {
                throw new RegistryException('La version demandée doit respecter le format x.y.z.');
            }
            if ($version !== $manifest['version']) {
                throw new RegistryException(
                    "La version [{$version}] n’est pas publiée dans le catalogue local; "
                    . "la version disponible est [{$manifest['version']}]."
                );
            }
        }

        return $manifest;
    }

    private function __construct()
    {
    }
}
