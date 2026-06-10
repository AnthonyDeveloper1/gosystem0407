<?php

namespace App\Console\Commands;

use App\Services\CleanTestDataService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CleanAllOperationalDataCommand extends Command
{
    protected $signature = 'gosystems:clean-all-operational-data
                            {--preview : Solo muestra conteos y tablas afectadas, sin borrar nada}';

    protected $description = 'Limpia TODOS los datos operativos (clientes, prospectos, instalaciones, facturas, pagos) preservando usuarios y configuración';

    private const CONFIRM_PHRASE = 'LIMPIAR TODO';

    public function handle(CleanTestDataService $service): int
    {
        $database = (string) config('database.connections.' . config('database.default') . '.database');

        $this->newLine();
        $this->warn('╔══════════════════════════════════════════════════════════════════╗');
        $this->warn('║  GO Systems — Limpieza TOTAL de datos operativos                 ║');
        $this->warn('╚══════════════════════════════════════════════════════════════════╝');
        $this->newLine();

        $this->error('ADVERTENCIA: esta operación elimina TODOS los datos operativos de prueba.');
        $this->line("Base de datos objetivo: {$database}");
        $this->line('Tabla principal de clientes/servicios: clients (campo dni)');
        $this->line('Se eliminan TODOS los DNI registrados, incluidos múltiples servicios por abonado.');
        $this->newLine();

        $this->line('Después de limpiar debe quedar en 0:');
        $this->line('  • Listado de clientes, activos, suspendidos, en proceso, pendientes');
        $this->line('  • Lista de instalaciones');
        $this->line('  • Portal vendedora (Mis ventas / Mis prospectos)');
        $this->line('  • Búsqueda por DNI en registrar prospecto y lookup-by-documento');
        $this->newLine();

        $this->line('NO se toca: usuarios, roles, planes, routers, pools, zonas, billing_settings ni plantillas.');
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
        $this->line('Conteo actual de registros a eliminar o liberar:');
        $preview = $service->previewCounts();
        $rows = [];
        foreach ($preview as $table => $count) {
            $rows[] = [$table, $count];
        }
        $this->table(['Tabla', 'Registros'], $rows);
        $this->line('Total operativo a limpiar: ' . array_sum($preview));

        $this->newLine();
        $this->line('Verificación previa (deben quedar en 0 tras ejecutar):');
        foreach (['clients', 'prospects', 'installations', 'invoices', 'pagos'] as $table) {
            $count = DB::table($table)->count();
            $this->line(sprintf('  SELECT COUNT(*) FROM %s; → %d', $table, $count));
        }

        if ($this->option('preview')) {
            $this->newLine();
            $this->info('Modo vista previa: no se borró nada.');
            $this->line('Para ejecutar: php artisan gosystems:clean-all-operational-data');
            $this->line('Confirmación requerida: ' . self::CONFIRM_PHRASE);

            return self::SUCCESS;
        }

        $this->newLine();
        $this->warn('RECOMENDACIÓN: haz backup de gosystems antes de continuar.');
        $this->line('  pg_dump -h 127.0.0.1 -U postgres -d gosystems -F c -f backup_gosystems.dump');
        $this->newLine();

        if (! $this->confirm('¿Ya realizaste un backup o deseas continuar bajo tu responsabilidad?', false)) {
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
        $this->table(['Tabla', 'Registros eliminados / liberados'], $summaryRows);
        $this->line('Total: ' . array_sum($summary));

        $this->newLine();
        $this->info('Verificación post-limpieza (debe ser 0 en todo):');
        $verifyRows = [];
        foreach ($service->verificationCounts() as $table => $info) {
            $verifyRows[] = [$info['label'], $table, $info['count']];
        }
        $this->table(['Pantalla / concepto', 'Tabla', 'Registros'], $verifyRows);

        $this->newLine();
        $this->info('Conteos SQL finales:');
        foreach (['clients', 'prospects', 'installations', 'invoices', 'pagos'] as $table) {
            $count = (int) DB::table($table)->count();
            $status = $count === 0 ? 'OK' : 'FALLO';
            $this->line(sprintf('  %s  SELECT COUNT(*) FROM %s; → %d', $status, $table, $count));
        }

        $this->newLine();
        $this->comment('lookup-by-documento ya no debe devolver abonados (clients vacío).');
        $this->comment('Los archivos de evidencia en storage pueden quedar huérfanos.');

        return self::SUCCESS;
    }
}
