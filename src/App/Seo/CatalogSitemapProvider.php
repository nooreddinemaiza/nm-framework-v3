<?php

declare(strict_types=1);

namespace App\Seo;

use Core\Services\Registry\IndependentServiceManager;
use NM\Services\InventoryService\Catalog\CatalogService;

final class CatalogSitemapProvider implements SitemapProviderInterface
{
    public function __construct(
        private readonly ?CatalogService $catalog,
        private readonly ?IndependentServiceManager $serviceManager = null,
    ) {
    }

    public function entries(): iterable
    {
        if ($this->catalog === null) {
            return [];
        }

        if ($this->serviceManager !== null) {
            if (!$this->serviceManager->isEnabled('inventory-service')) {
                return [];
            }
        }

        return $this->catalog->publicSitemapEntries();
    }
}
