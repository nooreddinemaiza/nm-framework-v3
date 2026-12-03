<?php

declare(strict_types=1);

namespace Core\Console\Commands;

use Core\Console\Command;
use Core\Console\Input;
use Core\Console\Output;
use Core\Services\Registry\CatalogManager;
use Core\Services\Registry\IndependentServiceManager;

final class ServiceCatalogListCommand extends Command
{
    public function __construct(
        private readonly CatalogManager $catalog,
        private readonly IndependentServiceManager $services,
    ) {
    }

    public function getName(): string
    {
        return 'service:list';
    }

    public function getDescription(): string
    {
        return 'Afficher les services installés et le catalogue local.';
    }

    public function handle(Input $input, Output $output): int
    {
        $enabled = array_fill_keys($this->services->enabledIds(), true);
        $output->line('Services installés :');
        $installed = $this->services->installed();
        if ($installed === []) {
            $output->line('  Aucun service installé.');
        }
        foreach ($installed as $service) {
            $status = isset($enabled[$service->id]) ? 'activé' : 'désactivé';
            $output->line("  {$service->id} {$service->version} ({$status})");
        }

        $snapshot = $this->catalog->current();
        $output->line('Catalogue local :');
        if ($snapshot === null) {
            $output->line('  Aucun catalogue en cache. Exécutez service:sync.');
            return 0;
        }
        foreach ($snapshot['index']['services'] as $entry) {
            $version = $snapshot['manifests'][$entry['id']]['version'] ?? 'inconnue';
            $output->line("  {$entry['id']} {$version}");
        }
        if ($snapshot['index']['services'] === []) {
            $output->line('  Aucun service publié.');
        }

        return 0;
    }
}
