<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Models\Installation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReconcileActiveClientsCommand extends Command
{
    protected $signature = 'clients:reconcile-active {--dry-run : Solo mostrar cambios sin aplicarlos}';

    protected $description = 'Reconcilia clientes con instalación completada pero estado inconsistente';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $fixed = 0;

        $query = Client::query()
            ->whereHas('installations', function ($q) {
                $q->whereIn('estado', Installation::ESTADOS_ALTA_CLIENTE_ACTIVO);
            })
            ->whereNotIn('estado', ['activo', 'suspendido', 'moroso', 'instalada']);

        $count = (clone $query)->count();
        $this->info("Clientes candidatos: {$count}");

        $query->chunkById(50, function ($clients) use (&$fixed, $dryRun) {
            foreach ($clients as $client) {
                $installation = $client->installations()->latest('id')->first();
                if (! $installation || ! in_array($installation->estado, Installation::ESTADOS_ALTA_CLIENTE_ACTIVO, true)) {
                    continue;
                }

                $this->line("Cliente #{$client->id} ({$client->dni}): {$client->estado} → activo");

                if (! $dryRun) {
                    DB::transaction(function () use ($client, $installation) {
                        if ($installation->estado === 'finalizado') {
                            $installation->update([
                                'estado'       => 'completado',
                                'instalado_at' => $installation->instalado_at ?? now(),
                            ]);
                        }

                        $client->update([
                            'estado'         => 'activo',
                            'service_status' => 'activo',
                        ]);
                    });
                }

                $fixed++;
            }
        });

        $this->info($dryRun
            ? "Dry-run: {$fixed} cliente(s) serían reconciliados."
            : "Reconciliados: {$fixed} cliente(s).");

        return self::SUCCESS;
    }
}
