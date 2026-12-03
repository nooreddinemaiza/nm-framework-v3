<?php

declare(strict_types=1);

namespace Core\Console\Commands;

use Core\Console\Command;
use Core\Console\Input;
use Core\Console\Output;
use Core\Services\Registry\CatalogManager;

final class ServiceCatalogSyncCommand extends Command
{
    public function __construct(private readonly CatalogManager $catalog)
    {
    }

    public function getName(): string
    {
        return 'service:sync';
    }

    public function getDescription(): string
    {
        return 'Synchroniser le registre distant des services.';
    }

    public function handle(Input $input, Output $output): int
    {
        $snapshot = $this->catalog->synchronize();
        $output->info(sprintf(
            'Catalogue %d synchronisé : %d service(s).',
            $snapshot['index']['catalog_version'],
            count($snapshot['index']['services'])
        ));

        return 0;
    }
}
