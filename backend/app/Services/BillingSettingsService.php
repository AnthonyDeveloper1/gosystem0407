<?php

namespace App\Services;

use App\Models\BillingSetting;

class BillingSettingsService
{
    public function get(): BillingSetting
    {
        $setting = BillingSetting::query()->first();

        if (! $setting) {
            $setting = BillingSetting::create(BillingSetting::defaults());
        }

        return $setting;
    }

    public function update(array $data): BillingSetting
    {
        $setting = $this->get();
        $setting->update($data);

        return $setting->fresh();
    }

    public function restoreDefaults(): BillingSetting
    {
        $setting = $this->get();
        $setting->update(BillingSetting::defaults());

        return $setting->fresh();
    }

    public function maxServiciosPorAbonado(): int
    {
        $value = (int) ($this->get()->max_servicios_por_abonado ?? 2);

        return max(1, min(10, $value));
    }

    public function format(BillingSetting $setting): array
    {
        return [
            'id'                           => $setting->id,
            'modo_facturacion'             => $setting->modo_facturacion,
            'dia_generacion_factura'       => $setting->dia_generacion_factura,
            'usar_ultimo_dia_si_no_existe' => $setting->usar_ultimo_dia_si_no_existe,
            'dia_inicio_periodo'           => $setting->dia_inicio_periodo,
            'dia_limite_pago'              => $setting->dia_limite_pago,
            'dia_corte'                    => $setting->dia_corte,
            'dias_gracia'                  => $setting->dias_gracia,
            'hora_generacion'              => $setting->hora_generacion,
            'hora_corte'                   => $setting->hora_corte,
            'moneda'                       => $setting->moneda,
            'igv_porcentaje'               => (float) $setting->igv_porcentaje,
            'facturacion_automatica'       => $setting->facturacion_automatica,
            'corte_automatico'             => $setting->corte_automatico,
            'estado'                       => $setting->estado,
            'max_servicios_por_abonado'    => (int) ($setting->max_servicios_por_abonado ?? 2),
            'ultima_generacion_automatica' => $setting->ultima_generacion_automatica?->toIso8601String(),
            'ultima_generacion_ciclo'      => $setting->ultima_generacion_ciclo,
            'updated_at'                   => $setting->updated_at?->toIso8601String(),
        ];
    }
}
