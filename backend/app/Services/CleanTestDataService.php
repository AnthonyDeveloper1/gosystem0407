<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class CleanTestDataService
{
    /**
     * Tablas de configuración y catálogo que nunca se tocan.
     *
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
            'settings (configuración de empresa)',
            'migrations',
            'password_reset_tokens',
        ];
    }

    /**
     * Tablas operativas con evidencias de clientes (client_evidence es la tabla real).
     *
     * @return string[]
     */
    public function clientEvidenceTables(): array
    {
        return array_values(array_filter([
            Schema::hasTable('client_evidence') ? 'client_evidence' : null,
            Schema::hasTable('client_evidences') ? 'client_evidences' : null,
        ]));
    }

    /**
     * Pasos de limpieza en orden seguro de llaves foráneas.
     *
     * @return array<int, array{table: string, description: string}>
     */
    public function cleanupSteps(): array
    {
        $steps = [
            ['table' => 'supervision_photos', 'description' => 'Fotos de supervisiones de instalaciones'],
            ['table' => 'prospect_evidence', 'description' => 'Evidencias de prospectos (solo registros BD)'],
        ];

        foreach ($this->clientEvidenceTables() as $table) {
            $steps[] = ['table' => $table, 'description' => 'Evidencias de clientes e instalaciones (solo registros BD)'];
        }

        return array_merge($steps, [
            ['table' => 'client_photos', 'description' => 'Fotos legacy de clientes'],
            ['table' => 'message_logs', 'description' => 'Logs de mensajes operativos (cliente/prospecto/instalación)'],
            ['table' => 'client_action_logs', 'description' => 'Historial de acciones sobre clientes'],
            ['table' => 'client_ip_history', 'description' => 'Historial de IPs asignadas a clientes'],
            ['table' => 'suspicious_sales', 'description' => 'Registros de ventas sospechosas'],
            ['table' => 'pagos', 'description' => 'Pagos de clientes'],
            ['table' => 'invoices', 'description' => 'Facturas de clientes'],
            ['table' => 'supervisions', 'description' => 'Supervisiones de instalaciones'],
            ['table' => 'installations', 'description' => 'Instalaciones (todos los estados)'],
            ['table' => 'ip_pool_addresses', 'description' => 'Liberar IPs asignadas (cliente_id → null, estado disponible)'],
            ['table' => 'clients_ip_links', 'description' => 'Desvincular ip_pool_address_id en clientes'],
            ['table' => 'prospects', 'description' => 'Prospectos / portal vendedora (Mis ventas, Mis prospectos)'],
            ['table' => 'internal_notifications', 'description' => 'Notificaciones internas operativas'],
            ['table' => 'clients', 'description' => 'Clientes y servicios (todos los DNI, incl. múltiples por abonado)'],
        ]);
    }

    /**
     * Conteos clave para validar que las pantallas queden vacías.
     *
     * @return array<string, int>
     */
    public function verificationCounts(): array
    {
        $tables = [
            'clients'       => 'Listado de clientes / servicios (clients.dni)',
            'prospects'     => 'Portal vendedora (Mis ventas / Mis prospectos)',
            'installations' => 'Lista de instalaciones',
            'invoices'      => 'Facturas operativas',
            'pagos'         => 'Pagos operativos',
        ];

        $counts = [];
        foreach ($tables as $table => $label) {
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
            $table = $step['table'];
            $counts[$table] = $this->countForStep($table);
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
            $summary['prospect_evidence'] = $this->deleteAll('prospect_evidence');

            foreach ($this->clientEvidenceTables() as $table) {
                $summary[$table] = ($summary[$table] ?? 0) + $this->deleteAll($table);
            }

            $summary['client_photos'] = $this->deleteAll('client_photos');
            $summary['message_logs'] = $this->deleteAll('message_logs');
            $summary['client_action_logs'] = $this->deleteAll('client_action_logs');
            $summary['client_ip_history'] = $this->deleteAll('client_ip_history');
            $summary['suspicious_sales'] = $this->deleteAll('suspicious_sales');
            $summary['pagos'] = $this->deleteAll('pagos');
            $summary['invoices'] = $this->deleteAll('invoices');

            $summary['supervisions'] = $this->deleteAll('supervisions');
            $summary['installations'] = $this->deleteAll('installations');

            $summary['ip_pool_addresses'] = $this->releasePoolAddresses();
            $summary['clients_ip_links'] = $this->clearClientsIpPoolLinks();

            $summary['prospects'] = $this->deleteAll('prospects');
            $summary['internal_notifications'] = $this->deleteAll('internal_notifications');
            $summary['clients'] = $this->deleteAll('clients', mustEmpty: true);

            $this->assertOperationalTablesEmpty();

            return $summary;
        });
    }

    private function countForStep(string $table): int
    {
        return match ($table) {
            'ip_pool_addresses' => $this->countOccupiedPoolAddresses(),
            'clients_ip_links'  => $this->countClientsWithIpPoolLink(),
            'client_evidence', 'client_evidences' => $this->countAll($table),
            default             => $this->countAll($table),
        };
    }

    private function countAll(string $table): int
    {
        if (! Schema::hasTable($table)) {
            return 0;
        }

        return (int) DB::table($table)->count();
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

        $parent = match ($parentTable) {
            'clients'       => 'clients',
            'prospects'     => 'prospects',
            'installations' => 'installations',
            default         => null,
        };

        if ($parent === null) {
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
              AND ccu.table_name = ?
              AND tc.table_name <> ?
            SQL,
            [$parent, $parent],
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

    private function assertOperationalTablesEmpty(): void
    {
        $remaining = [];

        foreach ($this->verificationCounts() as $table => $info) {
            if ($info['count'] > 0) {
                $remaining[] = "{$info['label']} ({$table}): {$info['count']}";
            }
        }

        if ($remaining !== []) {
            throw new RuntimeException(
                'La limpieza no dejó el sistema operativo vacío. Registros restantes: '
                . implode('; ', $remaining)
            );
        }
    }
}
