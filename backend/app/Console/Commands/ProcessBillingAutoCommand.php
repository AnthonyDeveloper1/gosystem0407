<?php

namespace App\Console\Commands;

use App\Services\BillingAutoProcessService;
use Illuminate\Console\Command;

class ProcessBillingAutoCommand extends Command
{
    protected $signature = 'billing:process-auto';

    protected $description = 'Evalúa la configuración y genera facturas internas automáticamente si corresponde';

    public function handle(BillingAutoProcessService $service): int
    {
        $result = $service->process(force: false);

        if (! $result['ejecutado']) {
            $this->line($result['motivo']);

            return self::SUCCESS;
        }

        $this->info($result['message'] ?? 'Facturas generadas.');
        $this->line("Creadas: {$result['creadas']} | Omitidas: {$result['omitidas']}");

        if (! empty($result['errores'])) {
            $this->warn('Errores: ' . count($result['errores']));
        }

        return self::SUCCESS;
    }
}
