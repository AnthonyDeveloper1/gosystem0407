<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Installation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class ClientOperationalCleanupService
{
    /**
     * Elimina un cliente y todos sus datos operativos relacionados.
     *
     * @return array<string, int>
     */
    public function purgeClient(int $clientId): array
    {
        $client = Client::query()->find($clientId);
        if (! $client) {
            throw new RuntimeException('Cliente no encontrado.');
        }

        return $this->purgeClientIds(collect([$clientId]));
    }

    /**
     * Elimina un cliente a partir de una instalación.
     *
     * @return array<string, int>
     */
    public function purgeFromInstallation(Installation $installation): array
    {
        if (! $installation->client_id) {
            throw new RuntimeException('La instalación no tiene cliente asociado.');
        }

        return $this->purgeClientIds(collect([$installation->client_id]));
    }

    /**
     * Elimina todos los clientes que tienen instalaciones en el sistema.
     *
     * @return array<string, int>
     */
    public function purgeAllInstallationClients(): array
    {
        $clientIds = $this->resolveInstallationListClientIds();

        if ($clientIds->isEmpty()) {
            return $this->emptySummary();
        }

        return $this->purgeClientIds($clientIds);
    }

    /**
     * @return array<string, int>
     */
    public function previewForClient(int $clientId): array
    {
        return $this->countRelatedData(collect([$clientId]));
    }

    /**
     * @return array<string, int>
     */
    public function previewAll(): array
    {
        $clientIds = $this->resolveAllClientIds();

        return $this->countRelatedData($clientIds);
    }

    /**
     * @param  Collection<int, int>  $clientIds
     * @return array<string, int>
     */
    private function purgeClientIds(Collection $clientIds): array
    {
        $clientIds = $clientIds->unique()->values();

        if ($clientIds->isEmpty()) {
            return $this->emptySummary();
        }

        return DB::transaction(function () use ($clientIds) {
            $summary = $this->emptySummary();
            $installationIds = $this->installationIdsForClients($clientIds);
            $prospectIds = $this->prospectIdsForClients($clientIds);

            $summary['supervision_photos'] += $this->deleteSupervisionPhotos($installationIds);
            $summary['supervisions'] += $this->deleteSupervisions($installationIds);
            $summary['client_action_logs'] += $this->deleteWhereIn('client_action_logs', 'client_id', $clientIds);
            $summary['client_evidence'] += $this->deleteClientEvidence($clientIds);
            $summary['client_photos'] += $this->deleteWhereIn('client_photos', 'client_id', $clientIds);
            $summary['message_logs'] += $this->deleteRelatedMessageLogs($clientIds, $installationIds, $prospectIds);
            $summary['pagos'] += $this->deleteWhereIn('pagos', 'client_id', $clientIds);
            $summary['invoices'] += $this->deleteWhereIn('invoices', 'client_id', $clientIds);
            $summary['client_ip_history'] += $this->deleteWhereIn('client_ip_history', 'client_id', $clientIds);
            $summary['suspicious_sales'] += $this->deleteWhereIn('suspicious_sales', 'client_id', $clientIds);
            $summary['installations'] += $this->deleteWhereIn('installations', 'client_id', $clientIds);
            $summary['ip_pool_addresses'] += $this->releasePoolAddresses($clientIds);
            $summary['clients_ip_links'] += $this->clearClientsIpPoolLinks($clientIds);
            $summary['prospect_evidence'] += $this->deleteWhereIn('prospect_evidence', 'prospect_id', $prospectIds);
            $summary['prospects'] += $this->deleteWhereIn('prospects', 'id', $prospectIds);
            $summary['clients'] += $this->deleteWhereIn('clients', 'id', $clientIds);

            $remaining = (int) DB::table('clients')->whereIn('id', $clientIds)->count();
            if ($remaining > 0) {
                throw new RuntimeException("No se pudo eliminar {$remaining} cliente(s) por restricciones de datos relacionados.");
            }

            return $summary;
        });
    }

    /**
     * @param  Collection<int, int>  $clientIds
     * @return array<string, int>
     */
    private function countRelatedData(Collection $clientIds): array
    {
        $clientIds = $clientIds->unique()->values();
        if ($clientIds->isEmpty()) {
            return $this->emptySummary();
        }

        $installationIds = $this->installationIdsForClients($clientIds);
        $prospectIds = $this->prospectIdsForClients($clientIds);

        return [
            'supervision_photos' => $this->countSupervisionPhotos($installationIds),
            'supervisions'       => $this->countSupervisions($installationIds),
            'client_evidence'    => $this->countClientEvidence($clientIds),
            'client_photos'      => $this->countWhereIn('client_photos', 'client_id', $clientIds),
            'message_logs'       => $this->countRelatedMessageLogs($clientIds, $installationIds, $prospectIds),
            'pagos'              => $this->countWhereIn('pagos', 'client_id', $clientIds),
            'invoices'           => $this->countWhereIn('invoices', 'client_id', $clientIds),
            'client_action_logs' => $this->countWhereIn('client_action_logs', 'client_id', $clientIds),
            'client_ip_history'  => $this->countWhereIn('client_ip_history', 'client_id', $clientIds),
            'suspicious_sales'   => $this->countWhereIn('suspicious_sales', 'client_id', $clientIds),
            'installations'      => $this->countWhereIn('installations', 'client_id', $clientIds),
            'ip_pool_addresses'  => $this->countOccupiedPoolAddresses($clientIds),
            'clients_ip_links'   => $this->countClientsWithIpPoolLink($clientIds),
            'prospect_evidence'  => $this->countWhereIn('prospect_evidence', 'prospect_id', $prospectIds),
            'prospects'          => $prospectIds->count(),
            'clients'            => $clientIds->count(),
        ];
    }

    /**
     * Clientes visibles en Lista de instalaciones + cualquier cliente con fila en installations.
     *
     * @return Collection<int, int>
     */
    private function resolveInstallationListClientIds(): Collection
    {
        $fromList = Client::query()
            ->where(function ($q) {
                $q->whereIn('estado', [
                    'pendiente_instalacion',
                    'programada',
                    'en_proceso',
                    'instalada',
                ])->orWhereHas('installations', function ($install) {
                    $install->whereNotIn('estado', ['completado']);
                });
            })
            ->pluck('id');

        $fromInstallations = Installation::query()
            ->whereNotNull('client_id')
            ->distinct()
            ->pluck('client_id');

        return $fromList->merge($fromInstallations)->unique()->values();
    }

    /**
     * @return Collection<int, int>
     */
    private function resolveAllClientIds(): Collection
    {
        return $this->resolveInstallationListClientIds();
    }

    /**
     * @param  Collection<int, int>  $clientIds
     * @return Collection<int, int>
     */
    private function installationIdsForClients(Collection $clientIds): Collection
    {
        if (! Schema::hasTable('installations')) {
            return collect();
        }

        return Installation::query()
            ->whereIn('client_id', $clientIds)
            ->pluck('id');
    }

    /**
     * @param  Collection<int, int>  $clientIds
     * @return Collection<int, int>
     */
    private function prospectIdsForClients(Collection $clientIds): Collection
    {
        if (! Schema::hasTable('prospects') || ! Schema::hasColumn('prospects', 'client_id')) {
            return collect();
        }

        return DB::table('prospects')
            ->whereIn('client_id', $clientIds)
            ->pluck('id');
    }

    /**
     * @param  Collection<int, int>  $installationIds
     */
    private function deleteSupervisionPhotos(Collection $installationIds): int
    {
        if ($installationIds->isEmpty() || ! Schema::hasTable('supervision_photos') || ! Schema::hasTable('supervisions')) {
            return 0;
        }

        $supervisionIds = DB::table('supervisions')
            ->whereIn('installation_id', $installationIds)
            ->pluck('id');

        if ($supervisionIds->isEmpty()) {
            return 0;
        }

        return DB::table('supervision_photos')->whereIn('supervision_id', $supervisionIds)->delete();
    }

    /**
     * @param  Collection<int, int>  $installationIds
     */
    private function countSupervisionPhotos(Collection $installationIds): int
    {
        if ($installationIds->isEmpty() || ! Schema::hasTable('supervision_photos') || ! Schema::hasTable('supervisions')) {
            return 0;
        }

        $supervisionIds = DB::table('supervisions')
            ->whereIn('installation_id', $installationIds)
            ->pluck('id');

        if ($supervisionIds->isEmpty()) {
            return 0;
        }

        return (int) DB::table('supervision_photos')->whereIn('supervision_id', $supervisionIds)->count();
    }

    /**
     * @param  Collection<int, int>  $installationIds
     */
    private function deleteSupervisions(Collection $installationIds): int
    {
        if ($installationIds->isEmpty() || ! Schema::hasTable('supervisions')) {
            return 0;
        }

        return DB::table('supervisions')->whereIn('installation_id', $installationIds)->delete();
    }

    /**
     * @param  Collection<int, int>  $installationIds
     */
    private function countSupervisions(Collection $installationIds): int
    {
        if ($installationIds->isEmpty() || ! Schema::hasTable('supervisions')) {
            return 0;
        }

        return (int) DB::table('supervisions')->whereIn('installation_id', $installationIds)->count();
    }

    /**
     * @param  Collection<int, int>  $clientIds
     * @param  Collection<int, int>  $installationIds
     * @param  Collection<int, int>  $prospectIds
     */
    private function deleteRelatedMessageLogs(Collection $clientIds, Collection $installationIds, Collection $prospectIds): int
    {
        if (! Schema::hasTable('message_logs')) {
            return 0;
        }

        if ($clientIds->isEmpty() && $installationIds->isEmpty() && $prospectIds->isEmpty()) {
            return 0;
        }

        return DB::table('message_logs')
            ->where(function ($query) use ($clientIds, $installationIds, $prospectIds) {
                $added = false;

                if (Schema::hasColumn('message_logs', 'client_id') && $clientIds->isNotEmpty()) {
                    $query->whereIn('client_id', $clientIds);
                    $added = true;
                }

                if (Schema::hasColumn('message_logs', 'installation_id') && $installationIds->isNotEmpty()) {
                    $added ? $query->orWhereIn('installation_id', $installationIds) : $query->whereIn('installation_id', $installationIds);
                    $added = true;
                }

                if (Schema::hasColumn('message_logs', 'prospect_id') && $prospectIds->isNotEmpty()) {
                    $added ? $query->orWhereIn('prospect_id', $prospectIds) : $query->whereIn('prospect_id', $prospectIds);
                }
            })
            ->delete();
    }

    /**
     * @param  Collection<int, int>  $clientIds
     * @param  Collection<int, int>  $installationIds
     * @param  Collection<int, int>  $prospectIds
     */
    private function countRelatedMessageLogs(Collection $clientIds, Collection $installationIds, Collection $prospectIds): int
    {
        if (! Schema::hasTable('message_logs')) {
            return 0;
        }

        if ($clientIds->isEmpty() && $installationIds->isEmpty() && $prospectIds->isEmpty()) {
            return 0;
        }

        return (int) DB::table('message_logs')
            ->where(function ($query) use ($clientIds, $installationIds, $prospectIds) {
                $added = false;

                if (Schema::hasColumn('message_logs', 'client_id') && $clientIds->isNotEmpty()) {
                    $query->whereIn('client_id', $clientIds);
                    $added = true;
                }

                if (Schema::hasColumn('message_logs', 'installation_id') && $installationIds->isNotEmpty()) {
                    $added ? $query->orWhereIn('installation_id', $installationIds) : $query->whereIn('installation_id', $installationIds);
                    $added = true;
                }

                if (Schema::hasColumn('message_logs', 'prospect_id') && $prospectIds->isNotEmpty()) {
                    $added ? $query->orWhereIn('prospect_id', $prospectIds) : $query->whereIn('prospect_id', $prospectIds);
                }
            })
            ->count();
    }

    /**
     * @param  Collection<int, int>  $clientIds
     */
    private function deleteClientEvidence(Collection $clientIds): int
    {
        $deleted = $this->deleteWhereIn('client_evidence', 'client_id', $clientIds);

        if (Schema::hasTable('client_evidences')) {
            $deleted += $this->deleteWhereIn('client_evidences', 'client_id', $clientIds);
        }

        return $deleted;
    }

    /**
     * @param  Collection<int, int>  $clientIds
     */
    private function countClientEvidence(Collection $clientIds): int
    {
        $count = $this->countWhereIn('client_evidence', 'client_id', $clientIds);

        if (Schema::hasTable('client_evidences')) {
            $count += $this->countWhereIn('client_evidences', 'client_id', $clientIds);
        }

        return $count;
    }

    /**
     * @param  Collection<int, int>  $clientIds
     */
    private function releasePoolAddresses(Collection $clientIds): int
    {
        if (! Schema::hasTable('ip_pool_addresses')) {
            return 0;
        }

        $updates = [
            'cliente_id'    => null,
            'estado'        => 'disponible',
            'ocupado_por'   => null,
            'usuario_pppoe' => null,
            'updated_at'    => now(),
        ];

        $filtered = array_filter(
            $updates,
            fn ($value, $column) => Schema::hasColumn('ip_pool_addresses', $column),
            ARRAY_FILTER_USE_BOTH,
        );

        return DB::table('ip_pool_addresses')
            ->whereIn('cliente_id', $clientIds)
            ->update($filtered);
    }

    /**
     * @param  Collection<int, int>  $clientIds
     */
    private function countOccupiedPoolAddresses(Collection $clientIds): int
    {
        if (! Schema::hasTable('ip_pool_addresses')) {
            return 0;
        }

        return (int) DB::table('ip_pool_addresses')->whereIn('cliente_id', $clientIds)->count();
    }

    /**
     * @param  Collection<int, int>  $clientIds
     */
    private function clearClientsIpPoolLinks(Collection $clientIds): int
    {
        if (! Schema::hasTable('clients') || ! Schema::hasColumn('clients', 'ip_pool_address_id')) {
            return 0;
        }

        $updates = ['ip_pool_address_id' => null];
        if (Schema::hasColumn('clients', 'updated_at')) {
            $updates['updated_at'] = now();
        }

        return DB::table('clients')
            ->whereIn('id', $clientIds)
            ->whereNotNull('ip_pool_address_id')
            ->update($updates);
    }

    /**
     * @param  Collection<int, int>  $clientIds
     */
    private function countClientsWithIpPoolLink(Collection $clientIds): int
    {
        if (! Schema::hasTable('clients') || ! Schema::hasColumn('clients', 'ip_pool_address_id')) {
            return 0;
        }

        return (int) DB::table('clients')
            ->whereIn('id', $clientIds)
            ->whereNotNull('ip_pool_address_id')
            ->count();
    }

    /**
     * @param  Collection<int, int|string>  $values
     */
    private function deleteWhereIn(string $table, string $column, Collection $values): int
    {
        if ($values->isEmpty() || ! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return 0;
        }

        return DB::table($table)->whereIn($column, $values)->delete();
    }

    /**
     * @param  Collection<int, int|string>  $values
     */
    private function countWhereIn(string $table, string $column, Collection $values): int
    {
        if ($values->isEmpty() || ! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return 0;
        }

        return (int) DB::table($table)->whereIn($column, $values)->count();
    }

    /**
     * @return array<string, int>
     */
    private function emptySummary(): array
    {
        return [
            'supervision_photos' => 0,
            'supervisions'       => 0,
            'client_evidence'    => 0,
            'client_photos'      => 0,
            'message_logs'       => 0,
            'pagos'              => 0,
            'invoices'           => 0,
            'client_action_logs' => 0,
            'client_ip_history'  => 0,
            'suspicious_sales'   => 0,
            'installations'      => 0,
            'ip_pool_addresses'  => 0,
            'clients_ip_links'   => 0,
            'prospect_evidence'  => 0,
            'prospects'          => 0,
            'clients'            => 0,
        ];
    }
}
