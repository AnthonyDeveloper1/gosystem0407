<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupportTicket extends Model
{
    public const TIPOS = [
        'sin_internet',
        'lentitud',
        'intermitencia',
        'router_onu',
        'facturacion_pago',
        'cambio_plan',
        'mudanza_traslado',
        'otro',
    ];

    public const PRIORIDADES = ['normal', 'alta', 'urgente'];

    public const ESTADOS = [
        'abierto',
        'en_proceso',
        'pendiente_cliente',
        'reprogramado',
        'no_responde',
        'visita_manana',
        'esperando_materiales',
        'resuelto',
        'cerrado',
        'cancelado',
    ];

    /** Estados del modal Comentario (franja con motivo). */
    public const COMENTARIO_ESTADOS = [
        'pendiente_cliente',
        'reprogramado',
        'no_responde',
        'visita_manana',
        'esperando_materiales',
    ];

    /** Estados operativos que el técnico puede asignar desde la bandeja. */
    public const SEGUIMIENTO_ESTADOS = [
        'pendiente_cliente',
        'reprogramado',
        'no_responde',
        'visita_manana',
        'en_proceso',
        'esperando_materiales',
    ];

    /** Estados que muestran franja visual en la bandeja. */
    public const BANDA_ESTADOS = [
        'en_proceso',
        'pendiente_cliente',
        'no_responde',
        'reprogramado',
        'visita_manana',
        'esperando_materiales',
    ];

    public const CANALES = ['telefono', 'whatsapp', 'presencial', 'web', 'otro'];

    protected $fillable = [
        'client_id',
        'created_by_id',
        'assigned_to_id',
        'tipo',
        'prioridad',
        'estado',
        'asunto',
        'descripcion',
        'canal_origen',
        'telefono_contacto',
        'fecha_atencion',
        'hora_atencion',
        'contacto_nombre',
        'contacto_documento',
        'contacto_direccion',
        'latitud',
        'longitud',
        'seguimiento_motivo',
        'seguimiento_at',
        'cerrado_at',
        'cerrado_por_id',
        'resolucion',
    ];

    protected function casts(): array
    {
        return [
            'cerrado_at'      => 'datetime',
            'seguimiento_at'  => 'datetime',
            'fecha_atencion'  => 'date',
            'latitud'        => 'decimal:7',
            'longitud'       => 'decimal:7',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cerrado_por_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(SupportTicketEvent::class, 'ticket_id')->orderBy('created_at');
    }

    public function getNumeroAttribute(): string
    {
        return 'T-' . $this->id;
    }

    public static function tipoLabel(string $tipo): string
    {
        return match ($tipo) {
            'sin_internet'      => 'Sin internet',
            'lentitud'          => 'Lentitud',
            'intermitencia'     => 'Intermitencia',
            'router_onu'        => 'Router / ONU',
            'facturacion_pago'  => 'Facturación / pago',
            'cambio_plan'       => 'Cambio de plan',
            'mudanza_traslado'  => 'Mudanza / traslado',
            default             => 'Otro',
        };
    }

    public static function estadoLabel(string $estado): string
    {
        return match ($estado) {
            'abierto'            => 'Abierto',
            'en_proceso'         => 'En proceso',
            'pendiente_cliente'   => 'Pendiente cliente',
            'reprogramado'        => 'Reprogramado',
            'no_responde'         => 'No responde',
            'visita_manana'       => 'Visita mañana',
            'esperando_materiales'=> 'Esperando materiales',
            'resuelto'            => 'Resuelto',
            'cerrado'            => 'Cerrado',
            'cancelado'          => 'Cancelado',
            default              => ucfirst(str_replace('_', ' ', $estado)),
        };
    }

    public static function prioridadLabel(string $prioridad): string
    {
        return match ($prioridad) {
            'alta'    => 'Alta',
            'urgente' => 'Urgente',
            default   => 'Normal',
        };
    }
}
