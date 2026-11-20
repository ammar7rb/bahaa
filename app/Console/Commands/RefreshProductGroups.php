<?php

namespace App\Console\Commands;

use App\Services\ProductGroupService;
use Illuminate\Console\Command;

/** Package changes and publication changes can move the public leader of a product group. */
class RefreshProductGroups extends Command
{
    protected $signature = 'product-groups:refresh';
    protected $description = 'Recompute the public leader of every product group.';

    public function handle(ProductGroupService $groups): int
    {
        $count = $groups->refresh();
        $this->info("Refreshed {$count} product groups.");
        return self::SUCCESS;
    }
}
