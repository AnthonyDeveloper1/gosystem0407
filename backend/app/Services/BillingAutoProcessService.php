<?php

namespace App\Services;

use App\Models\BillingCycle;
use App\Models\BillingSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class BillingAutoProcessService
{
    public function __construct(
        private readonly BillingSettingsService $settingsService,
        private readonly BillingCycleService $cycleService,
        private readonly InvoiceService $invoiceService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function process(bool $force = false, string $cicloFilter = 'all'): array
    {
        $settings = $this->settingsService->get();

        if ($settings->estado !== 'activo') {
            throw new RuntimeException('La facturación interna está inactiva.');
        }

        if (! $force && ! $settings->facturacion_automatica) {
            return [
                'ejecutado' => false,
                'modo'      => 'automatico',
                'motivo'    => 'Facturación automática desactivada.',
                'ciclos'    => [],
                'creadas'   => 0,
                'omitidas'  => 0,
                'errores'   => [],
            ];
        }

        $now = Carbon::now();
        $cyclesQuery = BillingCycle::query()->orderBy('id');

        $cyclesQuery->where('estado', 'activo');

        if ($cicloFilter !== 'all') {
            $cyclesQuery->where('codigo', $cicloFilter);
        }

        $cycles = $cyclesQuery->get();
        $cycleResults = [];
        $totalCreated = 0;
        $totalSkipped = 0;
        $errors = [];
        $executed = false;

        foreach ($cycles as $cycle) {
            if (! $force && ! $this->shouldRunForCycle($cycle, $now)) {
                continue;
            }

            $result = $this->invoiceService->generateForCycle($cycle, $now->year, $now->month);
            $executed = true;
            $totalCreated += $result['creadas'];
            $totalSkipped += $result['omitidas'];
            $errors = array_merge($errors, $result['errores']);
            $cycleResults = array_merge($cycleResults, $result['ciclos']);

            if (! $force) {
                $cycle->update([
                    'ultima_generacion_automatica' => $now,
                    'ultima_generacion_periodo'    => $this->cycleService->periodKey($cycle, $now),
                ]);
            }

            Log::info('Facturación automática por ciclo', [
                'ciclo'    => $cycle->codigo,
                'creadas'  => $result['creadas'],
                'omitidas' => $result['omitidas'],
            ]);
        }

        if (! $executed) {
            $motivoManual = $cicloFilter === 'all'
                ? 'Ningún ciclo activo para procesar.'
                : "El ciclo {$cicloFilter} no está activo o no existe.";

            return [
                'ejecutado' => false,
                'modo'      => $force ? 'manual' : 'automatico',
                'motivo'    => $force
                    ? $motivoManual
                    : 'Ningún ciclo coincide con día y hora de generación.',
                'ciclos'    => [],
                'creadas'   => 0,
                'omitidas'  => 0,
                'errores'   => [],
            ];
        }

        return [
            'ejecutado' => true,
            'modo'      => $force ? 'manual' : 'automatico',
            'motivo'    => $force ? 'Ejecución manual de ciclos activos.' : 'Generación automática por ciclo.',
            'ciclos'    => $cycleResults,
            'creadas'   => $totalCreated,
            'omitidas'  => $totalSkipped,
            'errores'   => $errors,
            'message'   => "Facturas creadas: {$totalCreated}. Omitidas: {$totalSkipped}.",
        ];
    }

    private function shouldRunForCycle(BillingCycle $cycle, Carbon $now): bool
    {
        if (! $this->cycleService->isGenerationDayToday($cycle, $now)) {
            return false;
        }

        if ($now->lt($this->scheduledDateTime($cycle, $now))) {
            return false;
        }

        $periodKey = $this->cycleService->periodKey($cycle, $now);

        return $cycle->ultima_generacion_periodo !== $periodKey;
    }

    private function scheduledDateTime(BillingCycle $cycle, Carbon $reference): Carbon
    {
        [$hour, $minute] = $this->parseTime($cycle->hora_generacion);

        return $reference->copy()->startOfDay()->setTime($hour, $minute, 0);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function parseTime(?string $time): array
    {
        if (! $time || ! preg_match('/^(\d{1,2}):(\d{2})$/', $time, $matches)) {
            return [9, 0];
        }

        return [(int) $matches[1], (int) $matches[2]];
    }
}
