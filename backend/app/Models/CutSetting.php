<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CutSetting extends Model
{
    public const DEFAULT_ADDRESS_LIST = 'MOROSOS_GO_SYSTEMS_V3';

    protected $fillable = [
        'empresa_id',
        'nombre_empresa',
        'codigo_empresa',
        'address_list_morosos',
        'modo_corte',
        'interfaz_lan',
        'comentario_script',
        'corte_automatico',
        'cantidad_por_lote',
        'minutos_entre_lotes',
    ];

    protected function casts(): array
    {
        return [
            'corte_automatico' => 'boolean',
        ];
    }

    public static function defaults(): array
    {
        return [
            'empresa_id'            => null,
            'nombre_empresa'        => 'GO Systems',
            'codigo_empresa'        => 'tenant_default',
            'address_list_morosos'  => self::DEFAULT_ADDRESS_LIST,
            'modo_corte'            => 'bloquear_navegacion',
            'interfaz_lan'          => null,
            'comentario_script'     => null,
            'corte_automatico'      => false,
            'cantidad_por_lote'     => 50,
            'minutos_entre_lotes'   => 5,
        ];
    }
}
