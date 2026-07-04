<?php

namespace App\Console\Commands;

use App\Services\SmartoltPortalService;
use Illuminate\Console\Command;

class SmartoltClearCacheCommand extends Command
{
    protected $signature = 'smartolt:clear-cache';

    protected $description = 'Limpia la caché de listas y metadatos del portal SmartOLT';

    public function handle(SmartoltPortalService $portal): int
    {
        $portal->clearCache();
        $this->info('Caché SmartOLT eliminada.');

        return self::SUCCESS;
    }
}
