<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Installation extends Model
{
    public const TURNOS = ['manana', 'tarde', 'todo_el_dia', 'coordinar'];

    public const PRIORIDADES = ['normal', 'alta', 'urgente'];

    public const DURACIONES_ESTIMADAS = ['1_hora', '2_horas', '3_horas', 'dificil_sin_estimar'];

    /** Instalación terminada en campo (técnico) o activada en central (MikroTik). */
    public const ESTADOS_ALTA_CLIENTE_ACTIVO = ['finalizado', 'completado'];

    protected $fillable = [
        'ot_code',
        'client_id',
        'user_id',
        'tecnico_id',
        'fecha',
        'fecha_programada_instalacion',
        'turno_instalacion',
        'prioridad_instalacion',
        'duracion_estimada_instalacion',
        'referencia_instalacion',
        'observacion_instalacion',
        'hora_inicio',
        'hora_fin',
        'duracion',
        'estado',
        'notas',
        'wizard_data',
        'comentario_final',
        'latitud_instalacion',
        'longitud_instalacion',
        'evidencias_campo_at',
        'rx_onu_dbm',
        'rx_olt_dbm',
        'codigo_informado',
        'instalado_at',
        'finalized_at',
        'finalized_by_id',
        'error_mikrotik',
        'smartolt_sn',
        'smartolt_olt_id',
        'smartolt_olt_name',
        'smartolt_board',
        'smartolt_port',
        'smartolt_pon_type',
        'smartolt_onu_type',
        'smartolt_status',
        'smartolt_authorized_at',
        'smartolt_authorization_response',
        'smartolt_onu_external_id',
        'smartolt_tr069_status',
        'smartolt_tr069_provisioned_at',
        'smartolt_wan_pppoe_status',
        'smartolt_provisioning_response',
        'ssid_wifi',
        'clave_wifi',
        'wifi_status',
        'wifi_applied_at',
    ];

    protected function casts(): array
    {
        return [
            'fecha'                        => 'date',
            'fecha_programada_instalacion' => 'date',
            'wizard_data'                  => 'array',
            'instalado_at'                 => 'datetime',
            'finalized_at'                    => 'datetime',
            'smartolt_authorized_at'          => 'datetime',
            'smartolt_authorization_response' => 'array',
            'smartolt_tr069_provisioned_at'   => 'datetime',
            'smartolt_provisioning_response'  => 'array',
            'wifi_applied_at'                 => 'datetime',
            'evidencias_campo_at'             => 'datetime',
            'rx_onu_dbm'                      => 'decimal:2',
            'rx_olt_dbm'                      => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (Installation $installation) {
            if (filled($installation->ot_code)) {
                return;
            }

            $installation->forceFill([
                'ot_code' => sprintf(
                    'OT-%d-%s',
                    ($installation->created_at ?? now())->year,
                    str_pad((string) $installation->id, 6, '0', STR_PAD_LEFT),
                ),
            ])->saveQuietly();
        });
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tecnico(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tecnico_id');
    }

    public function finalizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by_id');
    }

    public function technicianRequests(): HasMany
    {
        return $this->hasMany(InstallationTechnicianRequest::class);
    }

    public function pendingTechnicianRequest(): HasOne
    {
        return $this->hasOne(InstallationTechnicianRequest::class)
            ->where('status', InstallationTechnicianRequest::STATUS_PENDING);
    }

    public static function estadoOperativoLabel(?string $estado): string
    {
        return match ($estado) {
            'pendiente'   => 'Pendiente',
            'en_camino'   => 'En camino',
            'en_proceso'  => 'En proceso',
            'observado'   => 'Observado',
            'finalizado'  => 'Finalizado',
            'completado'  => 'Completada',
            default       => ucfirst(str_replace('_', ' ', (string) $estado)),
        };
    }

    public function fechaProgramada(): ?\Illuminate\Support\Carbon
    {
        return $this->fecha_programada_instalacion ?? $this->fecha;
    }

    public static function turnoLabel(?string $turno): string
    {
        return match ($turno) {
            'manana'       => 'Mañana',
            'tarde'        => 'Tarde',
            'todo_el_dia'  => 'Todo el día',
            'coordinar'    => 'Coordinar con cliente',
            default        => 'Coordinar con cliente',
        };
    }

    public static function prioridadLabel(?string $prioridad): string
    {
        return match ($prioridad) {
            'alta'    => 'Alta',
            'urgente' => 'Urgente',
            default   => 'Normal',
        };
    }

    public static function duracionEstimadaLabel(?string $duracion): string
    {
        return match ($duracion) {
            '1_hora'              => '1 hora',
            '2_horas'             => '2 horas',
            '3_horas'             => '3 horas',
            'dificil_sin_estimar' => 'Difícil / sin estimar',
            default               => '—',
        };
    }
}
