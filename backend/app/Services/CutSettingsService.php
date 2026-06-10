<?php

namespace App\Services;

use App\Models\CutSetting;
use App\Models\Setting;

class CutSettingsService
{
    public function get(?int $empresaId = null): CutSetting
    {
        $query = CutSetting::query()->orderBy('id');

        if ($empresaId !== null) {
            $setting = (clone $query)->where('empresa_id', $empresaId)->first();
            if ($setting) {
                return $setting;
            }
        }

        $setting = (clone $query)->whereNull('empresa_id')->first();

        if (! $setting) {
            $defaults = CutSetting::defaults();
            $legacyList = Setting::get('mikrotik_corte_address_list');
            if ($legacyList) {
                $defaults['address_list_morosos'] = $legacyList;
            }

            $setting = CutSetting::create($defaults);
        }

        return $setting;
    }

    public function addressListName(?int $empresaId = null): string
    {
        return $this->get($empresaId)->address_list_morosos
            ?: CutSetting::DEFAULT_ADDRESS_LIST;
    }

    public function update(array $data, ?int $empresaId = null): CutSetting
    {
        $setting = $this->get($empresaId);
        $setting->update($data);

        Setting::set('mikrotik_corte_address_list', $setting->address_list_morosos);

        return $setting->fresh();
    }

    public function format(CutSetting $setting): array
    {
        return [
            'id'                     => $setting->id,
            'empresa_id'             => $setting->empresa_id,
            'nombre_empresa'         => $setting->nombre_empresa,
            'codigo_empresa'         => $setting->codigo_empresa,
            'address_list_morosos'   => $setting->address_list_morosos,
            'modo_corte'             => $setting->modo_corte,
            'interfaz_lan'           => $setting->interfaz_lan,
            'comentario_script'      => $setting->comentario_script,
            'corte_automatico'       => $setting->corte_automatico,
            'cantidad_por_lote'      => $setting->cantidad_por_lote,
            'minutos_entre_lotes'    => $setting->minutos_entre_lotes,
            'updated_at'             => $setting->updated_at?->toIso8601String(),
        ];
    }
}
