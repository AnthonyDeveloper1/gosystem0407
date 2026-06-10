<?php

namespace App\Services;

use App\Models\Prospect;
use App\Models\SalesGoalSetting;
use App\Models\User;
use Carbon\Carbon;
use InvalidArgumentException;

class SalesGoalSettingsService
{
    public function get(): SalesGoalSetting
    {
        $setting = SalesGoalSetting::query()
            ->where('active', true)
            ->orderByDesc('id')
            ->first();

        if (! $setting) {
            $setting = SalesGoalSetting::create(SalesGoalSetting::defaults());
        }

        return $this->normalizeStoredPeriod($setting);
    }

    public function update(array $data): SalesGoalSetting
    {
        $minima = (int) ($data['meta_minima_clientes'] ?? 0);
        $bono = (int) ($data['meta_bono_clientes'] ?? 0);

        if ($minima < 1) {
            throw new InvalidArgumentException('La meta mínima de clientes debe ser mayor a 0.');
        }

        if ($bono < $minima) {
            throw new InvalidArgumentException('La meta bono debe ser mayor o igual a la meta mínima.');
        }

        $inicio = $data['fecha_inicio_periodo'] ?? null;
        $fin = $data['fecha_fin_periodo'] ?? null;

        if ($inicio && $fin && Carbon::parse($fin)->lt(Carbon::parse($inicio))) {
            throw new InvalidArgumentException('La fecha fin del periodo no puede ser anterior a la fecha inicio.');
        }

        $setting = $this->get();
        $setting->update([
            'meta_minima_clientes'   => $minima,
            'pago_meta_minima'       => $data['pago_meta_minima'],
            'meta_bono_clientes'     => $bono,
            'pago_meta_bono'         => $data['pago_meta_bono'],
            'fecha_inicio_periodo'   => $inicio ?: null,
            'fecha_fin_periodo'      => $fin ?: null,
            'active'                 => true,
        ]);

        return $setting->fresh();
    }

    public function format(SalesGoalSetting $setting): array
    {
        [$inicio, $fin] = $this->resolvePeriod($setting);

        return [
            'meta_minima_clientes'   => (int) $setting->meta_minima_clientes,
            'pago_meta_minima'       => (float) $setting->pago_meta_minima,
            'meta_bono_clientes'     => (int) $setting->meta_bono_clientes,
            'pago_meta_bono'         => (float) $setting->pago_meta_bono,
            'fecha_inicio_periodo'   => $setting->fecha_inicio_periodo?->toDateString(),
            'fecha_fin_periodo'      => $setting->fecha_fin_periodo?->toDateString(),
            'periodo_inicio_efectivo' => $inicio->toDateString(),
            'periodo_fin_efectivo'    => $fin->toDateString(),
            'usa_mes_actual'          => ! $setting->fecha_inicio_periodo && ! $setting->fecha_fin_periodo,
            'active'                  => (bool) $setting->active,
        ];
    }

    public function progressForUser(User $user): array
    {
        $setting = $this->get();
        [$inicio, $fin] = $this->resolvePeriod($setting);

        $query = Prospect::query()
            ->whereIn('estado', ['finalizado', 'instalado'])
            ->whereNotNull('client_id')
            ->whereRaw('COALESCE(converted_at, updated_at) >= ?', [$inicio->copy()->startOfDay()])
            ->whereRaw('COALESCE(converted_at, updated_at) <= ?', [$fin->copy()->endOfDay()]);

        if ($user->isVendedora()) {
            $query->where('registered_by_id', $user->id);
        }

        $finalizados = (int) $query->count();
        $metaMinima = (int) $setting->meta_minima_clientes;
        $metaBono = (int) $setting->meta_bono_clientes;
        $pagoMinima = (float) $setting->pago_meta_minima;
        $pagoBono = (float) $setting->pago_meta_bono;

        $nivelMeta = 'ninguno';
        $pagoEstimado = 0.0;
        $pagoLabel = 'Meta aún no alcanzada';

        if ($finalizados >= $metaBono) {
            $nivelMeta = 'bono';
            $pagoEstimado = $pagoBono;
            $pagoLabel = 'S/ ' . number_format($pagoBono, 2, '.', ',');
        } elseif ($finalizados >= $metaMinima) {
            $nivelMeta = 'minima';
            $pagoEstimado = $pagoMinima;
            $pagoLabel = 'S/ ' . number_format($pagoMinima, 2, '.', ',');
        }

        $progresoMinimaPct = $metaMinima > 0
            ? min(100, round(($finalizados / $metaMinima) * 100, 1))
            : 0;

        $progresoBonoPct = $metaBono > 0
            ? min(100, round(($finalizados / $metaBono) * 100, 1))
            : 0;

        $configurado = $setting->active && $metaMinima > 0 && $metaBono > 0;

        return [
            'configurado'             => $configurado,
            'finalizados_periodo'     => $finalizados,
            'meta_minima_clientes'    => $metaMinima,
            'meta_bono_clientes'      => $metaBono,
            'pago_meta_minima'        => $pagoMinima,
            'pago_meta_bono'          => $pagoBono,
            'fecha_inicio_periodo'    => $inicio->toDateString(),
            'fecha_fin_periodo'       => $fin->toDateString(),
            'usa_mes_actual'          => ! $setting->fecha_inicio_periodo && ! $setting->fecha_fin_periodo,
            'pago_estimado'           => $pagoEstimado,
            'pago_estimado_label'     => $pagoLabel,
            'nivel_meta'              => $nivelMeta,
            'progreso_minima_pct'     => $progresoMinimaPct,
            'progreso_bono_pct'       => $progresoBonoPct,
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resolvePeriod(SalesGoalSetting $setting): array
    {
        $inicio = $setting->fecha_inicio_periodo
            ? Carbon::parse($setting->fecha_inicio_periodo)->startOfDay()
            : Carbon::now()->startOfMonth();

        $fin = $setting->fecha_fin_periodo
            ? Carbon::parse($setting->fecha_fin_periodo)->endOfDay()
            : Carbon::now()->endOfMonth();

        return [$inicio, $fin];
    }

    private function normalizeStoredPeriod(SalesGoalSetting $setting): SalesGoalSetting
    {
        if (
            $setting->fecha_inicio_periodo
            && $setting->fecha_fin_periodo
            && $setting->fecha_inicio_periodo->toDateString() === $setting->fecha_fin_periodo->toDateString()
        ) {
            $setting->update([
                'fecha_inicio_periodo' => null,
                'fecha_fin_periodo'    => null,
            ]);

            return $setting->fresh();
        }

        return $setting;
    }
}
