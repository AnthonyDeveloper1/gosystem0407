<?php

namespace App\Services;

use App\Models\BillingCycle;
use Carbon\Carbon;

class ClientBillingCycleService
{
    public const DAYS_BASE = 30;

    public function __construct(
        private readonly BillingCycleCatalogService $catalog,
    ) {}

    public function resolveCycleForInstallDate(Carbon $fechaInstalacion): BillingCycle
    {
        return $this->catalog->resolveForInstallDate($fechaInstalacion);
    }

    public function proportionalPeriodEnd(Carbon $fechaInstalacion, BillingCycle $cycle): Carbon
    {
        if ($cycle->tipo_periodo === 'ciclo_15') {
            return $fechaInstalacion->copy()->day(min(15, $fechaInstalacion->daysInMonth));
        }

        return $fechaInstalacion->copy()->day(min(30, $fechaInstalacion->daysInMonth));
    }

    public function inclusiveDays(Carbon $inicio, Carbon $fin): int
    {
        return $inicio->copy()->startOfDay()->diffInDays($fin->copy()->startOfDay()) + 1;
    }

    public function calculateProportionalSubtotal(float $monthlyPrice, Carbon $inicio, Carbon $fin): float
    {
        if ($monthlyPrice <= 0) {
            return 0.0;
        }

        $days = $this->inclusiveDays($inicio, $fin);

        return round(($monthlyPrice / self::DAYS_BASE) * $days, 2);
    }

    /**
     * @return array<string, mixed>
     */
    public function buildProportionalPreview(Carbon $fechaInstalacion, float $monthlyPrice): array
    {
        $cycle = $this->resolveCycleForInstallDate($fechaInstalacion);
        $periodoFin = $this->proportionalPeriodEnd($fechaInstalacion, $cycle);
        $subtotal = $this->calculateProportionalSubtotal($monthlyPrice, $fechaInstalacion, $periodoFin);

        return [
            'billing_cycle_id'      => $cycle->id,
            'ciclo_facturacion'     => $cycle->codigo,
            'ciclo_label'           => $cycle->nombre,
            'periodo_inicio'        => $fechaInstalacion->toDateString(),
            'periodo_fin'           => $periodoFin->toDateString(),
            'periodo_label'         => $fechaInstalacion->format('d/m/Y') . ' - ' . $periodoFin->format('d/m/Y'),
            'dias_proporcionales'   => $this->inclusiveDays($fechaInstalacion, $periodoFin),
            'subtotal_proporcional' => $subtotal,
        ];
    }
}
