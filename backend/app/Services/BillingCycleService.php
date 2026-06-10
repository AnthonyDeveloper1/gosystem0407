<?php

namespace App\Services;

use App\Models\BillingCycle;
use App\Models\BillingSetting;
use Carbon\Carbon;

class BillingCycleService
{
    public function calculateForCycle(BillingCycle $cycle, int $year, int $month): array
    {
        $billingMonth = Carbon::create($year, $month, 1);
        $fechaGeneracion = $this->generationDate($cycle, $billingMonth);

        if ($cycle->tipo_periodo === 'ciclo_15') {
            $periodoInicio = $billingMonth->copy()->day(16);
            $periodoFin = $billingMonth->copy()->addMonth()->day(15);
            $fechaLimite = $this->dayInMonth($billingMonth, (int) $cycle->dia_limite_pago);
            $fechaCorte = $this->dayInMonth($billingMonth, (int) $cycle->dia_corte);
        } else {
            $serviceMonth = $billingMonth->copy()->addMonth();
            $periodoInicio = $serviceMonth->copy()->day(1);
            $periodoFin = $serviceMonth->copy()->endOfMonth();
            $fechaLimite = $this->dayInMonth($serviceMonth, (int) $cycle->dia_limite_pago);
            $fechaCorte = $this->dayInMonth($serviceMonth, (int) $cycle->dia_corte);
        }

        $graciaInicio = $periodoInicio->copy();
        $graciaFin = $fechaLimite->copy();

        return [
            'billing_cycle_id'     => $cycle->id,
            'ciclo_codigo'         => $cycle->codigo,
            'ciclo_nombre'         => $cycle->nombre,
            'mes_facturacion'      => $this->monthLabel($billingMonth),
            'mes_facturacion_key'  => $billingMonth->format('Y-m') . '-' . $cycle->codigo,
            'anio'                 => $year,
            'mes'                  => $month,
            'fecha_generacion'     => $fechaGeneracion->toDateString(),
            'periodo_inicio'       => $periodoInicio->toDateString(),
            'periodo_fin'          => $periodoFin->toDateString(),
            'periodo_label'        => $periodoInicio->format('d/m/Y') . ' - ' . $periodoFin->format('d/m/Y'),
            'fecha_limite_pago'    => $fechaLimite->toDateString(),
            'fecha_corte'          => $fechaCorte->toDateString(),
            'dias_gracia_inicio'   => $graciaInicio->toDateString(),
            'dias_gracia_fin'      => $graciaFin->toDateString(),
            'dias_gracia_label'    => $graciaInicio->format('d/m/Y') . ' al ' . $graciaFin->format('d/m/Y'),
            'hora_generacion'      => $cycle->hora_generacion,
            'hora_corte'           => $cycle->hora_corte,
            'estado'               => $this->cycleEstado($fechaGeneracion, $fechaCorte),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function upcomingForCycle(BillingCycle $cycle, int $count = 6): array
    {
        $start = Carbon::now()->startOfMonth();
        $cycles = [];

        for ($i = 0; $i < $count; $i++) {
            $month = $start->copy()->addMonths($i);
            $cycles[] = $this->calculateForCycle($cycle, $month->year, $month->month);
        }

        return $cycles;
    }

    /** @deprecated Mantener compatibilidad con configuración global legacy */
    public function calculateCycle(int $year, int $month, ?BillingSetting $settings = null): array
    {
        $cycle = app(BillingCycleCatalogService::class)->fallbackCycle();

        return $this->calculateForCycle($cycle, $year, $month);
    }

    public function upcomingCycles(int $count = 6, ?BillingSetting $settings = null): array
    {
        return $this->upcomingForCycle(app(BillingCycleCatalogService::class)->fallbackCycle(), $count);
    }

    public function currentBillingCycle(?BillingSetting $settings = null): array
    {
        $now = Carbon::now();
        $cycle = app(BillingCycleCatalogService::class)->fallbackCycle();

        return $this->calculateForCycle($cycle, $now->year, $now->month);
    }

    public function isGenerationDayToday(BillingCycle $cycle, Carbon $today): bool
    {
        $targetDay = (int) $cycle->dia_generacion_factura;
        $lastDay = $today->daysInMonth;

        if ($targetDay > $lastDay) {
            return $cycle->usar_ultimo_dia_si_no_existe && $today->day === $lastDay;
        }

        return $today->day === $targetDay;
    }

    public function generationDate(BillingCycle $cycle, Carbon $billingMonth): Carbon
    {
        $targetDay = (int) $cycle->dia_generacion_factura;
        $lastDay = $billingMonth->daysInMonth;

        if ($targetDay > $lastDay && $cycle->usar_ultimo_dia_si_no_existe) {
            return $billingMonth->copy()->day($lastDay);
        }

        return $billingMonth->copy()->day(min($targetDay, $lastDay));
    }

    public function periodKey(BillingCycle $cycle, Carbon $reference): string
    {
        return $reference->format('Y-m') . '-' . $cycle->codigo;
    }

    private function dayInMonth(Carbon $month, int $day): Carbon
    {
        return $month->copy()->day(min($day, $month->daysInMonth));
    }

    private function cycleEstado(Carbon $generacion, Carbon $corte): string
    {
        $today = Carbon::today();

        if ($today->lt($generacion)) {
            return 'programado';
        }

        if ($today->lte($corte)) {
            return 'en_curso';
        }

        return 'cerrado';
    }

    private function monthLabel(Carbon $date): string
    {
        $months = [
            1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
            5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
            9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
        ];

        return ($months[$date->month] ?? '') . ' ' . $date->year;
    }
}
