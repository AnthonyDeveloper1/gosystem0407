<?php

namespace App\Console\Commands;

use App\Services\CleanClientsService;
use Illuminate\Console\Command;

class CleanClientsCommand extends Command
{
    protected $signature = 'gosystems:clean-clients
                            {--preview : Solo muestra conteos y tablas afectadas, sin borrar nada}';

    protected $description = 'Elimina todos los clientes operativos y datos relacionados, preservando prospectos, usuarios y configuración';

    private const CONFIRM_PHRASE = 'ELIMINAR CLIENTES';

    public function handle(CleanClientsService $service): int
    {
        $this->newLine();
        $this->warn('╔══════════════════════════════════════════════════════════════════╗');
        $this->warn('║  GO Systems — Limpieza de clientes operativos                    ║');
        $this->warn('╚══════════════════════════════════════════════════════════════════╝');
        $this->newLine();

        $this->line('Este comando elimina TODOS los clientes y sus datos relacionados:');
        $this->line('instalaciones, facturas, pagos, evidencias, IPs asignadas y logs ligados.');
        $this->newLine();
        $this->line('NO borra prospectos de vendedoras (solo los desvincula si tenían client_id).');
        $this->line('NO toca usuarios, planes, pools, routers, zonas, facturación configurada ni plantillas.');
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
        $this->line('Conteo actual de registros a eliminar, liberar o desvincular:');
        $preview = $service->previewCounts();
        $rows = [];
        foreach ($preview as $table => $count) {
            $rows[] = [$table, $count];
        }
        $this->table(['Tabla', 'Registros'], $rows);
        $this->line('Total operativo a limpiar: ' . array_sum($preview));

        if ($this->option('preview')) {
            $this->newLine();
            $this->info('Modo vista previa: no se borró nada.');
            $this->line('Para ejecutar la limpieza, corre el comando sin --preview y confirma la frase exacta.');

            return self::SUCCESS;
        }

        $this->newLine();
        $this->warn('RECOMENDACIÓN: haz un backup de la base de datos antes de continuar.');
        $this->line('  • Panel admin: Ajustes → Base de datos → Ejecutar backup');
        $this->line('  • O manual PostgreSQL:');
        $this->line('    pg_dump -h HOST -U USUARIO -d NOMBRE_BD -F c -f backup_antes_limpieza_clientes.dump');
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
        $this->table(['Tabla', 'Registros eliminados / liberados / desvinculados'], $summaryRows);
        $this->line('Total: ' . array_sum($summary));

        $this->newLine();
        $this->info('Verificación post-limpieza (debe ser 0 en todo):');
        $verifyRows = [];
        foreach ($service->verificationCounts() as $table => $info) {
            $verifyRows[] = [$info['label'], $table, $info['count']];
        }
        $this->table(['Pantalla / concepto', 'Tabla', 'Registros'], $verifyRows);

        $this->newLine();
        $this->comment('Nota: los archivos de evidencia en storage pueden quedar huérfanos.');
        $this->comment('Los prospectos de vendedoras se conservan; solo se desvinculó client_id donde aplicaba.');

        return self::SUCCESS;
    }
}
