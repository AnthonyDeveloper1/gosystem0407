<?php

namespace App\Services;

use App\Models\BillingCycle;
use Carbon\Carbon;

class BillingCycleScheduleService
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function preview(array $input, ?Carbon $reference = null): array
    {
        $ref = ($reference ?? Carbon::now())->copy()->startOfDay();
        $diaPago = max(1, min(31, (int) ($input['dia_pago'] ?? 15)));
        $usarUltimo = (bool) ($input['usar_ultimo_dia_si_no_existe'] ?? false);
        $diasGracia = max(0, (int) ($input['dias_gracia'] ?? 0));
        $diasAntes = $this->resolveDiasAntes($input);
        $aplicarCorte = (string) ($input['aplicar_corte'] ?? 'despues_gracia');

        $fechaPago = $this->resolvePaymentDate($ref, $diaPago, $usarUltimo);
        $fechaCrearFactura = $fechaPago->copy()->subDays($diasAntes);
        $periodoInicio = $fechaPago->copy();
        $periodoFin = $this->nextPaymentDate($fechaPago, $diaPago, $usarUltimo)->subDay();

        $graciaInicio = $fechaPago->copy()->addDay();
        $graciaFin = $diasGracia > 0
            ? $graciaInicio->copy()->addDays($diasGracia - 1)
            : null;

        $corte = $this->resolveCutDate($fechaPago, $graciaFin, $aplicarCorte, $diaPago, $usarUltimo);

        return [
            'fecha_pago'           => $fechaPago->toDateString(),
            'fecha_pago_label'     => $fechaPago->format('d/m/Y'),
            'fecha_crear_factura'  => $fechaCrearFactura->toDateString(),
            'fecha_crear_label'    => $fechaCrearFactura->format('d/m/Y'),
            'periodo_inicio'       => $periodoInicio->toDateString(),
            'periodo_fin'          => $periodoFin->toDateString(),
            'periodo_label'        => $periodoInicio->format('d/m/Y') . ' al ' . $periodoFin->format('d/m/Y'),
            'gracia_inicio'        => $graciaFin ? $graciaInicio->toDateString() : null,
            'gracia_fin'           => $graciaFin?->toDateString(),
            'gracia_label'         => $graciaFin
                ? $graciaInicio->format('d/m/Y') . ' al ' . $graciaFin->format('d/m/Y')
                : 'Sin días de gracia',
            'fecha_corte'          => $corte['date'],
            'fecha_corte_label'    => $corte['label'],
            'aplicar_corte'        => $aplicarCorte,
            'crear_factura_dias'   => $diasAntes,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function syncLegacyFields(array $data): array
    {
        $diaPago = max(1, min(31, (int) ($data['dia_pago'] ?? $data['dia_limite_pago'] ?? 15)));
        $diasAntes = $this->resolveDiasAntes($data);
        $diasGracia = max(0, (int) ($data['dias_gracia'] ?? 5));
        $aplicarCorte = (string) ($data['aplicar_corte'] ?? 'despues_gracia');

        $diaGen = max(1, $diaPago - $diasAntes);
        $preview = $this->preview(array_merge($data, ['dia_pago' => $diaPago]));

        $data['dia_pago'] = $diaPago;
        $data['dia_generacion_factura'] = $diaGen;
        $data['dia_limite_pago'] = $diaPago;
        $data['dia_corte'] = $this->legacyCutDay($preview, $aplicarCorte, $diaPago, $diasGracia);
        $data['tipo_periodo'] = $data['tipo_periodo'] ?? $this->inferTipoPeriodo($diaPago);

        return $data;
    }

    public function previewForCycle(BillingCycle $cycle, ?Carbon $reference = null): array
    {
        return $this->preview($this->cycleToInput($cycle), $reference);
    }

    /**
     * @return array<string, mixed>
     */
    public function cycleToInput(BillingCycle $cycle): array
    {
        return [
            'dia_pago'                       => $cycle->dia_pago ?? $cycle->dia_limite_pago ?? $cycle->dia_generacion_factura,
            'usar_ultimo_dia_si_no_existe'   => $cycle->usar_ultimo_dia_si_no_existe,
            'crear_factura_modo'             => $cycle->crear_factura_modo ?? 'dias_antes',
            'crear_factura_dias_antes'       => $cycle->crear_factura_dias_antes ?? 5,
            'crear_factura_dias_personalizado'=> $cycle->crear_factura_dias_personalizado,
            'dias_gracia'                    => $cycle->dias_gracia,
            'aplicar_corte'                  => $cycle->aplicar_corte ?? 'despues_gracia',
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function resolveDiasAntes(array $input): int
    {
        $modo = (string) ($input['crear_factura_modo'] ?? 'dias_antes');

        return match ($modo) {
            'mismo_dia' => 0,
            '1_dia'     => 1,
            '3_dias'    => 3,
            '5_dias'    => 5,
            '7_dias'    => 7,
            'personalizado' => max(0, (int) ($input['crear_factura_dias_personalizado'] ?? $input['crear_factura_dias_antes'] ?? 5)),
            default => max(0, (int) ($input['crear_factura_dias_antes'] ?? 5)),
        };
    }

    private function inferTipoPeriodo(int $diaPago): string
    {
        if ($diaPago === 15) {
            return 'ciclo_15';
        }

        if ($diaPago >= 28) {
            return 'ciclo_30';
        }

        return 'dia_pago';
    }

    private function resolvePaymentDate(Carbon $ref, int $diaPago, bool $usarUltimo): Carbon
    {
        $candidate = $this->dayInMonth($ref->copy()->startOfMonth(), $diaPago, $usarUltimo);

        if ($ref->lte($candidate)) {
            return $candidate;
        }

        return $this->dayInMonth($ref->copy()->addMonth()->startOfMonth(), $diaPago, $usarUltimo);
    }

    private function nextPaymentDate(Carbon $currentPayment, int $diaPago, bool $usarUltimo): Carbon
    {
        return $this->dayInMonth(
            $currentPayment->copy()->addMonth()->startOfMonth(),
            $diaPago,
            $usarUltimo,
        );
    }

    private function dayInMonth(Carbon $month, int $diaPago, bool $usarUltimo): Carbon
    {
        $last = $month->daysInMonth;
        if ($diaPago > $last && $usarUltimo) {
            return $month->copy()->day($last);
        }

        return $month->copy()->day(min($diaPago, $last));
    }

    /**
     * @return array{date: ?string, label: string}
     */
    private function resolveCutDate(
        Carbon $fechaPago,
        ?Carbon $graciaFin,
        string $aplicarCorte,
        int $diaPago,
        bool $usarUltimo,
    ): array {
        return match ($aplicarCorte) {
            'al_vencer' => [
                'date'  => $fechaPago->toDateString(),
                'label' => $fechaPago->format('d/m/Y'),
            ],
            'despues_gracia' => $graciaFin
                ? [
                    'date'  => $graciaFin->copy()->addDay()->toDateString(),
                    'label' => $graciaFin->copy()->addDay()->format('d/m/Y'),
                ]
                : [
                    'date'  => $fechaPago->toDateString(),
                    'label' => $fechaPago->format('d/m/Y'),
                ],
            'un_mes_vencido' => [
                'date'  => $this->nextPaymentDate($fechaPago, $diaPago, $usarUltimo)->toDateString(),
                'label' => $this->nextPaymentDate($fechaPago, $diaPago, $usarUltimo)->format('d/m/Y'),
            ],
            'manual' => ['date' => null, 'label' => 'Corte manual'],
            'no_aplicar' => ['date' => null, 'label' => 'Sin corte automático'],
            default => ['date' => null, 'label' => '—'],
        };
    }

    /**
     * @param  array<string, mixed>  $preview
     */
    private function legacyCutDay(array $preview, string $aplicarCorte, int $diaPago, int $diasGracia): int
    {
        if (in_array($aplicarCorte, ['manual', 'no_aplicar'], true)) {
            return min(31, $diaPago + $diasGracia + 1);
        }

        if (! $preview['fecha_corte']) {
            return min(31, $diaPago + $diasGracia + 1);
        }

        return (int) Carbon::parse($preview['fecha_corte'])->day;
    }
}
