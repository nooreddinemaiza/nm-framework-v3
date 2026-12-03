<?php

declare(strict_types=1);

namespace App\Seo;

use NM\Services\PageManagement\Models\ManagedPage;
use NM\Services\PageManagement\Pages\PageManagementService;
use NM\Services\PageManagement\Services\PageManagementState;

final class PageManagementSitemapProvider implements SitemapProviderInterface
{
    public function __construct(
        private readonly PageManagementService $pages,
        private readonly PageManagementState $state,
    ) {
    }

    public function entries(): iterable
    {
        if (!$this->state->isEnabled()) {
            return [];
        }

        return $this->pages->publicSitemapEntries();
    }
}
