<?php

namespace App\Console\Commands;

use App\Services\CleanSalesPortalService;
use Illuminate\Console\Command;

class CleanSalesPortalCommand extends Command
{
    protected $signature = 'gosystems:clean-sales-portal
                            {--preview : Solo muestra conteos y tablas afectadas, sin borrar nada}';

    protected $description = 'Elimina prospectos del portal vendedora (Mis ventas / Mis prospectos) sin tocar clientes ni instalaciones del administrador';

    private const CONFIRM_PHRASE = 'LIMPIAR PORTAL VENDEDORA';

    public function handle(CleanSalesPortalService $service): int
    {
        $this->newLine();
        $this->warn('╔══════════════════════════════════════════════════════════════════╗');
        $this->warn('║  GO Systems — Limpieza del portal de vendedora                   ║');
        $this->warn('╚══════════════════════════════════════════════════════════════════╝');
        $this->newLine();

        $this->line('Este comando elimina los prospectos que alimentan:');
        $this->line('  • Portal vendedora → Mis ventas');
        $this->line('  • Portal vendedora → Mis prospectos');
        $this->line('  • Dashboard ventas (resumen y recientes)');
        $this->newLine();
        $this->line('NO borra clientes, instalaciones, facturas, pagos ni configuración.');
        $this->line('Si un prospecto estaba convertido (client_id), el cliente administrativo se conserva.');
        $this->newLine();

        $this->info('Tablas que SÍ se limpiarán (en este orden):');
        foreach ($service->cleanupSteps() as $index => $step) {
            $this->line(sprintf('  %d. %s — %s', $index + 1, $step['table'], $step['description']));
        }

        $this->newLine();
        $this->info('Tablas protegidas (NO se tocan):');
        foreach ($service->protectedTables() as $table) {
            $this->line("  • {$table}");
        }

        $this->newLine();
        $this->line('Conteo actual de registros a eliminar:');
        $preview = $service->previewCounts();
        $rows = [];
        foreach ($preview as $table => $count) {
            $rows[] = [$table, $count];
        }
        $this->table(['Tabla', 'Registros'], $rows);
        $this->line('Total a limpiar: ' . array_sum($preview));

        if ($this->option('preview')) {
            $this->newLine();
            $this->info('Modo vista previa: no se borró nada.');
            $this->line('Para ejecutar la limpieza, corre el comando sin --preview y confirma la frase exacta.');

            return self::SUCCESS;
        }

        $this->newLine();
        $this->warn('RECOMENDACIÓN: haz un backup de la base de datos antes de continuar.');
        $this->newLine();

        if (! $this->confirm('¿Deseas continuar bajo tu responsabilidad?', false)) {
            $this->warn('Operación cancelada. No se modificó la base de datos.');

            return self::FAILURE;
        }

        $this->newLine();
        $this->warn('Para confirmar, escribe exactamente (sin comillas):');
        $this->line('  ' . self::CONFIRM_PHRASE);
        $typed = $this->ask('Confirmación');

        if (trim((string) $typed) !== self::CONFIRM_PHRASE) {
            $this->error('Frase incorrecta. Operación cancelada. No se modificó la base de datos.');

            return self::FAILURE;
        }

        $this->newLine();
        $this->warn('Iniciando limpieza en transacción...');

        try {
            $summary = $service->clean();
        } catch (\Throwable $e) {
            $this->error('Error durante la limpieza. Se hizo rollback de todos los cambios.');
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Limpieza completada. Resumen:');
        $summaryRows = [];
        foreach ($summary as $table => $count) {
            $summaryRows[] = [$table, $count];
        }
        $this->table(['Tabla', 'Registros eliminados'], $summaryRows);
        $this->line('Total: ' . array_sum($summary));

        $this->newLine();
        $this->info('Verificación post-limpieza (debe ser 0 en todo):');
        $verifyRows = [];
        foreach ($service->verificationCounts() as $table => $info) {
            $verifyRows[] = [$info['label'], $table, $info['count']];
        }
        $this->table(['Pantalla / concepto', 'Tabla', 'Registros'], $verifyRows);

        $this->newLine();
        $this->comment('Los clientes e instalaciones del administrador no fueron modificados.');
        $this->comment('Los archivos de evidencia en storage pueden quedar huérfanos.');

        return self::SUCCESS;
    }
}
