<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class CleanSalesPortalService
{
    /**
     * @return string[]
     */
    public function protectedTables(): array
    {
        return [
            'users',
            'clients',
            'installations',
            'invoices',
            'pagos',
            'settings',
            'plans',
            'pppoe_plans',
            'ip_pools',
            'ip_pool_addresses',
            'mikrotik_routers',
            'zones',
            'billing_settings',
            'billing_cycles',
            'cut_settings',
            'sales_goal_settings',
            'message_templates',
            'crm_whatsapp_settings',
            'client_evidence',
            'client_action_logs',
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
            ['table' => 'message_logs', 'description' => 'Logs de mensajes ligados a prospectos'],
            ['table' => 'prospect_evidence', 'description' => 'Evidencias de prospectos (solo registros BD)'],
            ['table' => 'prospects', 'description' => 'Prospectos del portal vendedora (Mis ventas / Mis prospectos)'],
        ];
    }

    /**
     * @return array<string, array{label: string, count: int}>
     */
    public function verificationCounts(): array
    {
        return [
            'prospects' => [
                'label' => 'Mis ventas / Mis prospectos',
                'count' => $this->countAll('prospects'),
            ],
            'prospect_evidence' => [
                'label' => 'Evidencias de prospectos',
                'count' => $this->countAll('prospect_evidence'),
            ],
            'message_logs' => [
                'label' => 'Logs ligados a prospectos',
                'count' => $this->countProspectMessageLogs(),
            ],
        ];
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

            $summary['message_logs'] = $this->deleteProspectMessageLogs();
            $summary['prospect_evidence'] = $this->deleteAll('prospect_evidence');
            $summary['prospects'] = $this->deleteAll('prospects', mustEmpty: true);

            $this->assertPortalEmpty();

            return $summary;
        });
    }

    private function countForStep(string $table): int
    {
        return match ($table) {
            'message_logs' => $this->countProspectMessageLogs(),
            default        => $this->countAll($table),
        };
    }

    private function countAll(string $table): int
    {
        if (! Schema::hasTable($table)) {
            return 0;
        }

        return (int) DB::table($table)->count();
    }

    private function countProspectMessageLogs(): int
    {
        if (! Schema::hasTable('message_logs') || ! Schema::hasColumn('message_logs', 'prospect_id')) {
            return 0;
        }

        return (int) DB::table('message_logs')->whereNotNull('prospect_id')->count();
    }

    private function deleteProspectMessageLogs(): int
    {
        if (! Schema::hasTable('message_logs') || ! Schema::hasColumn('message_logs', 'prospect_id')) {
            return 0;
        }

        return DB::table('message_logs')->whereNotNull('prospect_id')->delete();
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
                throw new RuntimeException(
                    "Quedaron {$remaining} registros en «{$table}» tras intentar borrarlos ({$deleted} eliminados)."
                );
            }
        }

        return $deleted;
    }

    private function assertPortalEmpty(): void
    {
        $remaining = [];

        foreach ($this->verificationCounts() as $table => $info) {
            if ($info['count'] > 0) {
                $remaining[] = "{$info['label']} ({$table}): {$info['count']}";
            }
        }

        if ($remaining !== []) {
            throw new RuntimeException(
                'El portal de vendedora no quedó vacío. Registros restantes: '
                . implode('; ', $remaining)
            );
        }
    }
}
