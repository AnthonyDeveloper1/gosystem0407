<?php

namespace App\Console\Commands;

use App\Models\Installation;
use App\Services\InstallationSmartoltService;
use Illuminate\Console\Command;

class TestSmartoltWifiCommand extends Command
{
    protected $signature = 'smartolt:test-wifi
                            {sn : Serial de la ONU (ej. ZTEGDC5D7B36)}
                            {--no-bootstrap : Solo leer puertos, sin intentar set_wifi_port_access}
                            {--json : Salida JSON}';

    protected $description = 'Prueba manual de puertos WiFi OMCI en SmartOLT para una ONU';

    public function handle(InstallationSmartoltService $service): int
    {
        $sn = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $this->argument('sn')) ?? '');

        if ($sn === '') {
            $this->error('Serial inválido.');

            return self::FAILURE;
        }

        $installation = Installation::query()
            ->whereRaw('UPPER(REPLACE(smartolt_sn, \'-\', \'\')) = ?', [$sn])
            ->orWhereRaw('UPPER(REPLACE(smartolt_onu_external_id, \'-\', \'\')) = ?', [$sn])
            ->orderByDesc('id')
            ->first();

        if ($installation === null) {
            $this->error("No hay instalación con SN/external_id {$sn}.");

            return self::FAILURE;
        }

        try {
            $result = $service->probeWifiForInstallation($installation, ! $this->option('no-bootstrap'));
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($this->option('json')) {
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $this->info("Instalación #{$result['installation_id']} | Cliente #{$result['client_id']}");
        $this->line("External ID: {$result['external_id']}");
        $this->line('ONU type: '.($result['onu_type'] ?? '-'));
        $this->line('WiFi VLAN: '.($result['wifi_vlan'] ?? '-'));

        $sync = $result['sync_context'] ?? [];
        $this->newLine();
        $this->comment('Sync OLT');
        $this->line('  Match state: '.($sync['match_state'] ?? '-'));
        $this->line('  Run state: '.($sync['run_state'] ?? '-'));
        $this->line('  WiFi blocked: '.(($sync['wifi_blocked'] ?? false) ? 'sí' : 'no'));

        $this->newLine();
        $this->comment('Puertos antes: '.count($result['ports_before'] ?? []));
        foreach ($result['ports_before'] ?? [] as $port) {
            $this->line('  • '.($port['port'] ?? '?').' SSID='.($port['ssid'] ?? '-'));
        }

        if ($result['bootstrap'] ?? []) {
            $this->newLine();
            $this->comment('Bootstrap set_wifi_port_access');
            foreach ($result['bootstrap'] as $portId => $response) {
                if (isset($response['error'])) {
                    $this->warn("  {$portId}: {$response['error']}");
                } else {
                    $this->info("  {$portId}: OK");
                }
            }
        }

        $this->newLine();
        $discovered = ($result['discovered'] ?? false) ? 'sí' : 'no';
        $this->comment("Puertos después (discovered={$discovered}): ".count($result['ports_after'] ?? []));
        foreach ($result['ports_after'] ?? [] as $port) {
            $this->line('  • '.($port['port'] ?? '?').' SSID='.($port['ssid'] ?? '-'));
        }

        return self::SUCCESS;
    }
}
