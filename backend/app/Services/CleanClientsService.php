<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class CleanClientsService
{
    /**
     * @return string[]
     */
    public function protectedTables(): array
    {
        return [
            'users',
            'personal_access_tokens',
            'settings',
            'plans',
            'pppoe_plans',
            'ip_pools',
            'ip_pool_addresses (solo se liberan IPs, no se borran filas)',
            'mikrotik_routers',
            'zones',
            'billing_settings',
            'billing_cycles',
            'cut_settings',
            'sales_goal_settings',
            'message_templates',
            'crm_whatsapp_settings',
            'prospects (solo se desvinculan de clientes, no se borran)',
            'prospect_evidence',
            'migrations',
            'password_reset_tokens',
        ];
    }

    /**
     * @return array<int, array{table: string, description: string}>
     */
    public function cleanupSteps(): array
    {
        return [
            ['table' => 'supervision_photos', 'description' => 'Fotos de supervisiones de instalaciones de clientes'],
            ['table' => 'client_evidence', 'description' => 'Evidencias de clientes e instalaciones (solo registros BD)'],
            ['table' => 'client_photos', 'description' => 'Fotos legacy de clientes'],
            ['table' => 'message_logs', 'description' => 'Logs de mensajes ligados a clientes o instalaciones'],
            ['table' => 'pagos', 'description' => 'Pagos de clientes'],
            ['table' => 'invoices', 'description' => 'Facturas de clientes'],
            ['table' => 'client_action_logs', 'description' => 'Historial de acciones sobre clientes'],
            ['table' => 'client_ip_history', 'description' => 'Historial de IPs asignadas a clientes'],
            ['table' => 'suspicious_sales', 'description' => 'Registros de ventas sospechosas de clientes'],
            ['table' => 'supervisions', 'description' => 'Supervisiones de instalaciones de clientes'],
            ['table' => 'installations', 'description' => 'Instalaciones de clientes (todos los estados)'],
            ['table' => 'ip_pool_addresses', 'description' => 'Liberar IPs ocupadas por clientes (cliente_id → null)'],
            ['table' => 'clients_ip_links', 'description' => 'Desvincular ip_pool_address_id en clientes'],
            ['table' => 'prospects_unlink', 'description' => 'Desvincular prospectos convertidos (client_id → null)'],
            ['table' => 'clients', 'description' => 'Todos los clientes operativos (servicio incluido en la fila)'],
        ];
    }

    /**
     * @return array<string, array{label: string, count: int}>
     */
    public function verificationCounts(): array
    {
        $checks = [
            'clients'       => 'Listado de Clientes',
            'installations' => 'Instalaciones de clientes',
            'invoices'      => 'Facturas de clientes',
            'pagos'         => 'Pagos de clientes',
        ];

        $counts = [];
        foreach ($checks as $table => $label) {
            $counts[$table] = [
                'label' => $label,
                'count' => $this->countAll($table),
            ];
        }

        return $counts;
    }

    /**
     * @return array<string, int>
     */
    public function previewCounts(): array
    {
        $counts = [];

        foreach ($this->cleanupSteps() as $step) {
            $counts[$step['table']] = $this->countForStep($step['table']);
        }

        return $counts;
    }

    /**
     * @return array<string, int>
     */
    public function clean(): array
    {
        return DB::transaction(function () {
            $summary = [];

            $summary['supervision_photos'] = $this->deleteAll('supervision_photos');
            $summary['client_evidence'] = $this->deleteAll('client_evidence');
            $summary['client_photos'] = $this->deleteAll('client_photos');
            $summary['message_logs'] = $this->deleteClientMessageLogs();
            $summary['pagos'] = $this->deleteAll('pagos');
            $summary['invoices'] = $this->deleteAll('invoices');
            $summary['client_action_logs'] = $this->deleteAll('client_action_logs');
            $summary['client_ip_history'] = $this->deleteAll('client_ip_history');
            $summary['suspicious_sales'] = $this->deleteAll('suspicious_sales');
            $summary['supervisions'] = $this->deleteAll('supervisions');
            $summary['installations'] = $this->deleteAll('installations');
            $summary['ip_pool_addresses'] = $this->releasePoolAddresses();
            $summary['clients_ip_links'] = $this->clearClientsIpPoolLinks();
            $summary['prospects_unlink'] = $this->unlinkProspectsFromClients();
            $summary['clients'] = $this->deleteAll('clients', mustEmpty: true);

            $this->assertClientsEmpty();

            return $summary;
        });
    }

    private function countForStep(string $table): int
    {
        return match ($table) {
            'message_logs'       => $this->countClientMessageLogs(),
            'ip_pool_addresses'  => $this->countOccupiedPoolAddresses(),
            'clients_ip_links'   => $this->countClientsWithIpPoolLink(),
            'prospects_unlink'  => $this->countLinkedProspects(),
            default              => $this->countAll($table),
        };
    }

    private function countAll(string $table): int
    {
        if (! Schema::hasTable($table)) {
            return 0;
        }

        return (int) DB::table($table)->count();
    }

    private function clientMessageLogColumns(): array
    {
        if (! Schema::hasTable('message_logs')) {
            return [];
        }

        return array_values(array_filter([
            Schema::hasColumn('message_logs', 'client_id') ? 'client_id' : null,
            Schema::hasColumn('message_logs', 'installation_id') ? 'installation_id' : null,
        ]));
    }

    private function countClientMessageLogs(): int
    {
        $columns = $this->clientMessageLogColumns();
        if ($columns === []) {
            return 0;
        }

        return (int) DB::table('message_logs')
            ->where(function ($query) use ($columns) {
                foreach ($columns as $index => $column) {
                    $index === 0
                        ? $query->whereNotNull($column)
                        : $query->orWhereNotNull($column);
                }
            })
            ->count();
    }

    private function deleteClientMessageLogs(): int
    {
        $columns = $this->clientMessageLogColumns();
        if ($columns === []) {
            return 0;
        }

        return DB::table('message_logs')
            ->where(function ($query) use ($columns) {
                foreach ($columns as $index => $column) {
                    $index === 0
                        ? $query->whereNotNull($column)
                        : $query->orWhereNotNull($column);
                }
            })
            ->delete();
    }

    private function countOccupiedPoolAddresses(): int
    {
        if (! Schema::hasTable('ip_pool_addresses')) {
            return 0;
        }

        return (int) DB::table('ip_pool_addresses')
            ->where(function ($query) {
                $query->whereNotNull('cliente_id');

                if (Schema::hasColumn('ip_pool_addresses', 'estado')) {
                    $query->orWhereIn('estado', ['ocupado', 'reservado']);
                }
            })
            ->count();
    }

    private function countClientsWithIpPoolLink(): int
    {
        if (! Schema::hasTable('clients') || ! Schema::hasColumn('clients', 'ip_pool_address_id')) {
            return 0;
        }

        return (int) DB::table('clients')->whereNotNull('ip_pool_address_id')->count();
    }

    private function countLinkedProspects(): int
    {
        if (! Schema::hasTable('prospects') || ! Schema::hasColumn('prospects', 'client_id')) {
            return 0;
        }

        return (int) DB::table('prospects')->whereNotNull('client_id')->count();
    }

    private function unlinkProspectsFromClients(): int
    {
        if (! Schema::hasTable('prospects') || ! Schema::hasColumn('prospects', 'client_id')) {
            return 0;
        }

        $updates = ['client_id' => null];
        if (Schema::hasColumn('prospects', 'updated_at')) {
            $updates['updated_at'] = now();
        }

        return DB::table('prospects')
            ->whereNotNull('client_id')
            ->update($updates);
    }

    private function releasePoolAddresses(): int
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
            ->where(function ($query) {
                $query->whereNotNull('cliente_id');

                if (Schema::hasColumn('ip_pool_addresses', 'estado')) {
                    $query->orWhereIn('estado', ['ocupado', 'reservado']);
                }
            })
            ->update($filtered);
    }

    private function clearClientsIpPoolLinks(): int
    {
        if (! Schema::hasTable('clients') || ! Schema::hasColumn('clients', 'ip_pool_address_id')) {
            return 0;
        }

        $updates = ['ip_pool_address_id' => null];
        if (Schema::hasColumn('clients', 'updated_at')) {
            $updates['updated_at'] = now();
        }

        return DB::table('clients')
            ->whereNotNull('ip_pool_address_id')
            ->update($updates);
    }

    private function deleteAll(string $table, bool $mustEmpty = false): int
    {
        if (! Schema::hasTable($table)) {
            return 0;
        }

        $before = (int) DB::table($table)->count();
        if ($before === 0) {
            return 0;
        }

        $deleted = DB::table($table)->delete();

        if ($mustEmpty || $deleted > 0) {
            $remaining = (int) DB::table($table)->count();
            if ($remaining > 0) {
                $blockers = $this->describeBlockingChildren($table);
                $detail = $blockers !== '' ? " Bloqueado por: {$blockers}." : '';

                throw new RuntimeException(
                    "Quedaron {$remaining} registros en «{$table}» tras intentar borrarlos ({$deleted} eliminados).{$detail}"
                );
            }
        }

        return $deleted;
    }

    private function describeBlockingChildren(string $parentTable): string
    {
        if (DB::getDriverName() !== 'pgsql') {
            return '';
        }

        if ($parentTable !== 'clients') {
            return '';
        }

        $rows = DB::select(
            <<<'SQL'
            SELECT DISTINCT tc.table_name AS child_table, kcu.column_name AS child_column
            FROM information_schema.table_constraints AS tc
            JOIN information_schema.key_column_usage AS kcu
              ON tc.constraint_name = kcu.constraint_name
             AND tc.table_schema = kcu.table_schema
            JOIN information_schema.constraint_column_usage AS ccu
              ON ccu.constraint_name = tc.constraint_name
             AND ccu.table_schema = tc.table_schema
            WHERE tc.constraint_type = 'FOREIGN KEY'
              AND tc.table_schema = 'public'
              AND ccu.table_name = 'clients'
              AND tc.table_name <> 'clients'
            SQL,
        );

        $parts = [];
        foreach ($rows as $row) {
            if (! Schema::hasTable($row->child_table)) {
                continue;
            }

            $count = (int) DB::table($row->child_table)->count();
            if ($count > 0) {
                $parts[] = "{$row->child_table}.{$row->child_column} ({$count})";
            }
        }

        return implode(', ', $parts);
    }

    private function assertClientsEmpty(): void
    {
        $remaining = [];

        foreach ($this->verificationCounts() as $table => $info) {
            if ($info['count'] > 0) {
                $remaining[] = "{$info['label']} ({$table}): {$info['count']}";
            }
        }

        if ($remaining !== []) {
            throw new RuntimeException(
                'La limpieza no dejó el módulo de clientes vacío. Registros restantes: '
                . implode('; ', $remaining)
            );
        }
    }
}
