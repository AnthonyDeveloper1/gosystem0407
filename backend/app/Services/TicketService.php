<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Installation;
use App\Models\SupportTicket;
use App\Models\SupportTicketEvent;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TicketService
{
    /** @var list<string> */
    private const OPEN_ESTADOS = [
        'abierto',
        'en_proceso',
        'pendiente_cliente',
        'reprogramado',
        'no_responde',
        'visita_manana',
        'esperando_materiales',
        'resuelto',
    ];

    /** @var array<string, list<string>> */
    private const TRANSITIONS = [
        'abierto'               => ['en_proceso', 'cancelado'],
        'en_proceso'            => ['pendiente_cliente', 'resuelto', 'cancelado'],
        'pendiente_cliente'     => ['en_proceso', 'cancelado'],
        'reprogramado'          => ['en_proceso', 'cancelado'],
        'no_responde'           => ['en_proceso', 'pendiente_cliente', 'cancelado'],
        'visita_manana'         => ['en_proceso', 'cancelado'],
        'esperando_materiales'  => ['en_proceso', 'cancelado'],
        'resuelto'              => ['cerrado', 'en_proceso'],
        'cerrado'               => ['abierto'],
        'cancelado'             => [],
    ];

    public function __construct(
        private readonly WhatsappEventService $whatsappEvents,
    ) {}

    public function summary(): array
    {
        $today = Carbon::today(config('app.timezone', 'America/Lima'));

        return [
            'abiertos'           => SupportTicket::where('estado', 'abierto')->count(),
            'en_proceso'         => SupportTicket::where('estado', 'en_proceso')->count(),
            'pendiente_cliente'  => SupportTicket::where('estado', 'pendiente_cliente')->count(),
            'resueltos'          => SupportTicket::where('estado', 'resuelto')->count(),
            'cerrados_hoy'       => SupportTicket::where('estado', 'cerrado')
                ->whereDate('cerrado_at', $today)->count(),
            'total_abiertos'     => SupportTicket::whereIn('estado', self::OPEN_ESTADOS)->count(),
            'cerrados_mes'       => SupportTicket::where('estado', 'cerrado')
                ->where('cerrado_at', '>=', $today->copy()->startOfMonth())->count(),
            'abiertos_por_dia'   => $this->openByDay(),
            'abiertos_por_tipo'  => $this->openByTipo(),
        ];
    }

    public function openByTipo(): array
    {
        $counts = SupportTicket::query()
            ->whereIn('estado', self::OPEN_ESTADOS)
            ->selectRaw('tipo, COUNT(*) as total')
            ->groupBy('tipo')
            ->pluck('total', 'tipo');

        return collect(SupportTicket::TIPOS)
            ->map(fn (string $tipo) => [
                'tipo'  => $tipo,
                'label' => SupportTicket::tipoLabel($tipo),
                'count' => (int) ($counts[$tipo] ?? 0),
            ])
            ->filter(fn (array $row) => $row['count'] > 0)
            ->values()
            ->all();
    }

    public function searchClients(string $query, int $limit = 15): array
    {
        $q = trim($query);
        if (mb_strlen($q) < 2) {
            return [];
        }

        $like = '%' . $q . '%';
        $digits = preg_replace('/\D/', '', $q);

        return Client::query()
            ->select(['id', 'dni', 'nombres', 'apellidos', 'telefono_1', 'telefono_2', 'direccion', 'latitud', 'longitud', 'estado', 'service_status', 'ip_address'])
            ->with(['pppoePlan:id,nombre'])
            ->where(function (Builder $sub) use ($like, $digits, $q) {
                $sub->where('dni', 'ilike', $like)
                    ->orWhere('nombres', 'ilike', $like)
                    ->orWhere('apellidos', 'ilike', $like)
                    ->orWhereRaw("CONCAT(nombres, ' ', COALESCE(apellidos, '')) ILIKE ?", [$like]);

                if ($digits !== '') {
                    $sub->orWhere('dni', 'ilike', '%' . $digits . '%');
                }

                if (ctype_digit($q)) {
                    $sub->orWhere('id', (int) $q);
                }
            })
            ->orderByRaw('CASE WHEN dni ILIKE ? THEN 0 WHEN nombres ILIKE ? THEN 1 ELSE 2 END', [$like, $like])
            ->orderBy('nombres')
            ->limit($limit)
            ->get()
            ->map(fn (Client $c) => [
                'id'             => $c->id,
                'nombre'         => $c->nombre_completo,
                'nombre_completo'=> $c->nombre_completo,
                'documento'      => $c->dni,
                'dni'            => $c->dni,
                'telefono_1'     => $c->telefono_1,
                'telefono_2'     => $c->telefono_2,
                'direccion'      => $c->direccion,
                'latitud'        => $c->latitud,
                'longitud'       => $c->longitud,
                'estado'         => $c->estado,
                'service_status' => $c->service_status,
                'ip_address'     => $c->ip_address,
                'plan'           => $c->pppoePlan?->nombre,
                'es_activo'      => $this->isEligibleClient($c),
            ])
            ->all();
    }

    public function openByDay(): array
    {
        $today = Carbon::today(config('app.timezone', 'America/Lima'));

        $tickets = SupportTicket::query()
            ->with([
                'client:id,dni,nombres,apellidos,telefono_1,telefono_2,direccion,latitud,longitud,estado,service_status',
                'createdBy:id,name',
            ])
            ->whereIn('estado', self::OPEN_ESTADOS)
            ->orderBy('fecha_atencion')
            ->orderByRaw("CASE prioridad WHEN 'urgente' THEN 0 WHEN 'alta' THEN 1 ELSE 2 END")
            ->orderByDesc('created_at')
            ->get();

        return $tickets
            ->groupBy(function (SupportTicket $t) use ($today) {
                $fecha = $t->fecha_atencion
                    ? Carbon::parse($t->fecha_atencion)->toDateString()
                    : ($t->created_at?->timezone(config('app.timezone', 'America/Lima'))->toDateString() ?? $today->toDateString());

                return $fecha;
            })
            ->sortKeys()
            ->map(function ($items, string $fecha) use ($today) {
                $date = Carbon::parse($fecha, config('app.timezone', 'America/Lima'))->startOfDay();

                return [
                    'fecha'         => $fecha,
                    'fecha_display' => $date->format('d/m'),
                    'label'         => $this->fechaAtencionLabel($date, $today),
                    'es_hoy'      => $date->isSameDay($today),
                    'es_manana'   => $date->isSameDay($today->copy()->addDay()),
                    'es_futuro'   => $date->isAfter($today),
                    'es_atrasado' => $date->isBefore($today),
                    'count'       => $items->count(),
                    'tickets'     => $items->map(fn (SupportTicket $t) => $this->formatListItem($t))->values()->all(),
                ];
            })
            ->filter(fn (array $group) => $group['count'] > 0 && count($group['tickets']) > 0)
            ->values()
            ->all();
    }

    public function list(array $filters = []): array
    {
        $query = $this->listQuery($filters);

        return $query->get()->map(fn (SupportTicket $t) => $this->formatListItem($t))->all();
    }

    public function forClient(Client $client): array
    {
        $this->assertTicketEligibleClient($client);

        return SupportTicket::query()
            ->with(['createdBy:id,name', 'closedBy:id,name'])
            ->where('client_id', $client->id)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (SupportTicket $t) => $this->formatListItem($t))
            ->all();
    }

    public function show(SupportTicket $ticket): array
    {
        $ticket->load([
            'client.router:id,name',
            'client.pppoePlan:id,nombre',
            'client.ipPoolAddress:id,ip',
            'createdBy:id,name,email',
            'assignedTo:id,name',
            'closedBy:id,name',
            'events.user:id,name',
        ]);

        return $this->formatDetail($ticket);
    }

    public function create(array $data, User $user): array
    {
        $client = null;
        if (! empty($data['client_id'])) {
            $client = Client::query()->findOrFail($data['client_id']);
            $clientDni = preg_replace('/\D/', '', (string) ($client->dni ?? ''));
            $payloadDni = preg_replace('/\D/', '', (string) ($data['contacto_documento'] ?? ''));
            if ($clientDni !== '' && $payloadDni !== '' && $clientDni !== $payloadDni) {
                throw new RuntimeException('El DNI no coincide con el cliente seleccionado.');
            }
            if ($clientDni === '' && strlen($payloadDni) < 8) {
                throw new RuntimeException('El cliente no tiene DNI registrado. Indique el DNI.');
            }
        } elseif (empty($data['contacto_nombre'])) {
            throw new RuntimeException('Indique un cliente existente o complete los datos de contacto manualmente.');
        }

        if (empty($data['hora_atencion'])) {
            throw new RuntimeException('La hora de atención es obligatoria.');
        }

        if (empty($data['telefono_contacto'])) {
            throw new RuntimeException('El teléfono de contacto es obligatorio.');
        }

        $fechaAtencion = ! empty($data['fecha_atencion'])
            ? Carbon::parse($data['fecha_atencion'], config('app.timezone', 'America/Lima'))->toDateString()
            : Carbon::today(config('app.timezone', 'America/Lima'))->toDateString();

        return DB::transaction(function () use ($data, $user, $client, $fechaAtencion) {
            $coords = $this->resolveTicketCoordinates($data, $client);

            if ($coords['latitud'] === null || $coords['longitud'] === null) {
                throw new RuntimeException('La ubicación GPS es obligatoria.');
            }

            $ticket = SupportTicket::create([
                'client_id'          => $client?->id,
                'created_by_id'      => $user->id,
                'tipo'               => $data['tipo'],
                'prioridad'          => $data['prioridad'] ?? 'normal',
                'estado'             => 'abierto',
                'asunto'             => $data['asunto'],
                'descripcion'        => $data['descripcion'] ?? '',
                'canal_origen'       => $data['canal_origen'] ?? 'telefono',
                'telefono_contacto'  => $data['telefono_contacto'] ?? $client?->telefono_1,
                'fecha_atencion'     => $fechaAtencion,
                'hora_atencion'      => $data['hora_atencion'] ?? null,
                'contacto_nombre'    => $client ? null : ($data['contacto_nombre'] ?? null),
                'contacto_documento' => $client ? null : ($data['contacto_documento'] ?? null),
                'contacto_direccion' => $client ? null : ($data['contacto_direccion'] ?? null),
                'latitud'            => $coords['latitud'],
                'longitud'           => $coords['longitud'],
            ]);

            $this->recordEvent($ticket, $user, 'creado', null, 'abierto', 'Ticket creado.');

            $whatsapp = $client
                ? $this->whatsappEvents->dispatchTicketCreated($ticket->fresh(['client']))
                : ['sent' => false, 'status' => 'skipped', 'reason' => 'sin cliente'];

            return [
                'ticket'   => $this->show($ticket->fresh()),
                'whatsapp' => $whatsapp,
            ];
        });
    }

    public function update(SupportTicket $ticket, array $data): array
    {
        $this->assertEditable($ticket);

        $ticket->update(array_filter([
            'asunto'             => $data['asunto'] ?? null,
            'descripcion'        => $data['descripcion'] ?? null,
            'tipo'               => $data['tipo'] ?? null,
            'prioridad'          => $data['prioridad'] ?? null,
            'canal_origen'       => $data['canal_origen'] ?? null,
            'telefono_contacto'  => array_key_exists('telefono_contacto', $data) ? $data['telefono_contacto'] : null,
            'fecha_atencion'     => ! empty($data['fecha_atencion'])
                ? Carbon::parse($data['fecha_atencion'], config('app.timezone', 'America/Lima'))->toDateString()
                : null,
            'hora_atencion'      => array_key_exists('hora_atencion', $data) ? $data['hora_atencion'] : null,
            'contacto_nombre'    => array_key_exists('contacto_nombre', $data) ? $data['contacto_nombre'] : null,
            'contacto_documento' => array_key_exists('contacto_documento', $data) ? $data['contacto_documento'] : null,
            'contacto_direccion' => array_key_exists('contacto_direccion', $data) ? $data['contacto_direccion'] : null,
            'latitud'            => array_key_exists('latitud', $data) ? $data['latitud'] : null,
            'longitud'           => array_key_exists('longitud', $data) ? $data['longitud'] : null,
        ], fn ($v) => $v !== null));

        return $this->show($ticket->fresh());
    }

    public function clearSeguimiento(SupportTicket $ticket, User $user, ?string $nota = null): array
    {
        if (in_array($ticket->estado, ['cerrado', 'cancelado'], true)) {
            throw new RuntimeException('No se puede quitar el seguimiento de un ticket cerrado o cancelado.');
        }

        return DB::transaction(function () use ($ticket, $user, $nota) {
            $anterior = $ticket->estado;
            $notaLimpia = $nota !== null ? trim($nota) : null;

            $ticket->update([
                'estado'             => 'abierto',
                'seguimiento_motivo' => null,
                'seguimiento_at'     => null,
            ]);

            $msg = 'Seguimiento quitado.';
            if ($notaLimpia) {
                $msg .= ' ' . $notaLimpia;
            }

            $this->recordEvent($ticket, $user, 'seguimiento_quitado', $anterior, 'abierto', $msg);

            return $this->show($ticket->fresh());
        });
    }

    public function changeSeguimiento(SupportTicket $ticket, string $nuevoEstado, User $user, ?string $motivo = null): array
    {
        if (! in_array($nuevoEstado, SupportTicket::SEGUIMIENTO_ESTADOS, true)) {
            throw new RuntimeException('Estado de seguimiento no válido.');
        }

        if (in_array($ticket->estado, ['cerrado', 'cancelado'], true)) {
            throw new RuntimeException('No se puede cambiar el seguimiento de un ticket cerrado o cancelado.');
        }

        return DB::transaction(function () use ($ticket, $nuevoEstado, $user, $motivo) {
            $anterior = $ticket->estado;
            $motivoLimpio = $motivo !== null ? trim($motivo) : null;

            $ticket->update([
                'estado'              => $nuevoEstado,
                'seguimiento_motivo'  => $motivoLimpio ?: null,
                'seguimiento_at'      => now(),
            ]);

            $msg = 'Seguimiento: ' . SupportTicket::estadoLabel($nuevoEstado);
            if ($motivoLimpio) {
                $msg .= ' — ' . $motivoLimpio;
            }

            $this->recordEvent($ticket, $user, 'seguimiento', $anterior, $nuevoEstado, $msg, [
                'motivo' => $motivoLimpio,
            ]);

            return $this->show($ticket->fresh());
        });
    }

    public function changeEstado(SupportTicket $ticket, string $nuevoEstado, User $user, ?string $mensaje = null): array
    {
        $this->assertTransition($ticket->estado, $nuevoEstado);

        return DB::transaction(function () use ($ticket, $nuevoEstado, $user, $mensaje) {
            $anterior = $ticket->estado;
            $updates = ['estado' => $nuevoEstado];

            if ($nuevoEstado === 'cerrado') {
                throw new RuntimeException('Use el endpoint de cierre con resolución.');
            }

            if (in_array($anterior, ['cerrado', 'cancelado'], true)) {
                $updates['cerrado_at'] = null;
                $updates['cerrado_por_id'] = null;
                $updates['resolucion'] = null;
            }

            $ticket->update($updates);

            $msg = $mensaje ?: 'Estado cambiado a ' . SupportTicket::estadoLabel($nuevoEstado) . '.';
            $this->recordEvent($ticket, $user, 'estado_cambiado', $anterior, $nuevoEstado, $msg);

            return $this->show($ticket->fresh());
        });
    }

    public function addComentario(SupportTicket $ticket, User $user, string $mensaje): array
    {
        if (in_array($ticket->estado, ['cerrado', 'cancelado'], true)) {
            throw new RuntimeException('No se pueden agregar comentarios a un ticket cerrado o cancelado.');
        }

        $this->recordEvent($ticket, $user, 'comentario', null, null, $mensaje);

        return $this->show($ticket->fresh());
    }

    public function cerrar(SupportTicket $ticket, User $user, string $resolucion): array
    {
        if (! in_array($ticket->estado, self::OPEN_ESTADOS, true)) {
            throw new RuntimeException('Este ticket no puede cerrarse desde su estado actual.');
        }

        return DB::transaction(function () use ($ticket, $user, $resolucion) {
            $anterior = $ticket->estado;

            $ticket->update([
                'estado'         => 'cerrado',
                'resolucion'     => $resolucion,
                'cerrado_at'     => now(),
                'cerrado_por_id' => $user->id,
            ]);

            $this->recordEvent($ticket, $user, 'cerrado', $anterior, 'cerrado', $resolucion);

            $whatsapp = $this->whatsappEvents->dispatchTicketClosed($ticket->fresh(['client']));

            return [
                'ticket'   => $this->show($ticket->fresh()),
                'whatsapp' => $whatsapp,
            ];
        });
    }

    public function reabrir(SupportTicket $ticket, User $user, ?string $mensaje = null): array
    {
        if ($ticket->estado !== 'cerrado') {
            throw new RuntimeException('Solo se pueden reabrir tickets cerrados.');
        }

        return DB::transaction(function () use ($ticket, $user, $mensaje) {
            $ticket->update([
                'estado'         => 'abierto',
                'resolucion'     => null,
                'cerrado_at'     => null,
                'cerrado_por_id' => null,
            ]);

            $msg = $mensaje ?: 'Ticket reabierto.';
            $this->recordEvent($ticket, $user, 'reabierto', 'cerrado', 'abierto', $msg);

            return $this->show($ticket->fresh());
        });
    }

    public function summaryForTechnician(User $technician): array
    {
        $today = Carbon::today(config('app.timezone', 'America/Lima'));
        $monthStart = $today->copy()->startOfMonth();

        $activos = SupportTicket::query()
            ->where('assigned_to_id', $technician->id)
            ->whereIn('estado', self::OPEN_ESTADOS)
            ->count();

        $disponibles = SupportTicket::query()
            ->whereNull('assigned_to_id')
            ->whereIn('estado', ['abierto', 'en_proceso'])
            ->count();

        $cerradosMes = SupportTicket::query()
            ->where('assigned_to_id', $technician->id)
            ->where('estado', 'cerrado')
            ->where('cerrado_at', '>=', $monthStart)
            ->count();

        $avgHours = SupportTicket::query()
            ->where('assigned_to_id', $technician->id)
            ->where('estado', 'cerrado')
            ->where('cerrado_at', '>=', $monthStart)
            ->whereNotNull('created_at')
            ->selectRaw('AVG(EXTRACT(EPOCH FROM (cerrado_at - created_at)) / 3600) as avg_hours')
            ->value('avg_hours');

        return [
            'activos'        => $activos,
            'disponibles'    => $disponibles,
            'resueltos_mes'  => $cerradosMes,
            'promedio_horas' => $avgHours !== null ? round((float) $avgHours, 1) : null,
        ];
    }

    public function listAvailableForTechnician(array $filters = []): array
    {
        $query = SupportTicket::query()
            ->with([
                'client:id,dni,nombres,apellidos,telefono_1,telefono_2,direccion,latitud,longitud,estado,service_status',
                'createdBy:id,name',
                'assignedTo:id,name',
            ])
            ->whereNull('assigned_to_id')
            ->whereIn('estado', ['abierto', 'en_proceso'])
            ->orderByRaw("CASE prioridad WHEN 'urgente' THEN 0 WHEN 'alta' THEN 1 ELSE 2 END")
            ->orderBy('fecha_atencion')
            ->orderByDesc('created_at');

        if (! empty($filters['search'])) {
            $this->applySearchFilter($query, $filters['search']);
        }

        return $query->get()->map(fn (SupportTicket $t) => $this->formatListItem($t))->all();
    }

    public function listActiveForTechnician(User $technician, array $filters = []): array
    {
        $query = SupportTicket::query()
            ->with([
                'client:id,dni,nombres,apellidos,telefono_1,telefono_2,direccion,latitud,longitud,estado,service_status',
                'createdBy:id,name',
                'assignedTo:id,name',
            ])
            ->where('assigned_to_id', $technician->id)
            ->whereIn('estado', self::OPEN_ESTADOS)
            ->orderByRaw("CASE prioridad WHEN 'urgente' THEN 0 WHEN 'alta' THEN 1 ELSE 2 END")
            ->orderBy('fecha_atencion')
            ->orderByDesc('created_at');

        if (! empty($filters['search'])) {
            $this->applySearchFilter($query, $filters['search']);
        }

        return $query->get()->map(fn (SupportTicket $t) => $this->formatListItem($t))->all();
    }

    public function listHistoryForTechnician(User $technician, array $filters = []): array
    {
        $query = SupportTicket::query()
            ->with([
                'client:id,dni,nombres,apellidos,telefono_1,telefono_2,direccion,latitud,longitud,estado,service_status',
                'createdBy:id,name',
                'assignedTo:id,name',
                'closedBy:id,name',
            ])
            ->where('assigned_to_id', $technician->id)
            ->whereIn('estado', ['cerrado', 'cancelado', 'resuelto'])
            ->orderByDesc('cerrado_at')
            ->orderByDesc('updated_at')
            ->limit(50);

        if (! empty($filters['search'])) {
            $this->applySearchFilter($query, $filters['search']);
        }

        return $query->get()->map(fn (SupportTicket $t) => $this->formatListItem($t))->all();
    }

    public function showForTechnician(SupportTicket $ticket, User $technician): array
    {
        $this->assertTechnicianCanView($ticket, $technician);

        return $this->show($ticket);
    }

    public function acceptForTechnician(SupportTicket $ticket, User $technician): array
    {
        if ($ticket->assigned_to_id !== null) {
            throw new RuntimeException('Este ticket ya fue asignado a otro técnico.');
        }

        if (! in_array($ticket->estado, ['abierto', 'en_proceso'], true)) {
            throw new RuntimeException('Este ticket no está disponible para aceptar.');
        }

        return DB::transaction(function () use ($ticket, $technician) {
            $anterior = $ticket->estado;
            $ticket->update([
                'assigned_to_id' => $technician->id,
                'estado'         => 'en_proceso',
            ]);

            $this->recordEvent(
                $ticket,
                $technician,
                'aceptado',
                $anterior,
                'en_proceso',
                'Ticket aceptado por ' . $technician->name . '.',
            );

            return $this->show($ticket->fresh());
        });
    }

    public function enCaminoForTechnician(SupportTicket $ticket, User $technician): array
    {
        $this->assertTechnicianOwnsTicket($ticket, $technician);

        if (in_array($ticket->estado, ['cerrado', 'cancelado'], true)) {
            throw new RuntimeException('No se puede iniciar el desplazamiento en un ticket cerrado.');
        }

        return DB::transaction(function () use ($ticket, $technician) {
            if ($ticket->estado === 'abierto') {
                $ticket->update(['estado' => 'en_proceso']);
            }

            $this->recordEvent(
                $ticket,
                $technician,
                'en_camino',
                $ticket->estado,
                $ticket->estado,
                'Técnico en camino hacia el cliente.',
            );

            return $this->show($ticket->fresh());
        });
    }

    public function enSitioForTechnician(SupportTicket $ticket, User $technician): array
    {
        $this->assertTechnicianOwnsTicket($ticket, $technician);

        if (in_array($ticket->estado, ['cerrado', 'cancelado'], true)) {
            throw new RuntimeException('No se puede registrar llegada en un ticket cerrado.');
        }

        return DB::transaction(function () use ($ticket, $technician) {
            $this->recordEvent(
                $ticket,
                $technician,
                'en_sitio',
                $ticket->estado,
                $ticket->estado,
                'Técnico llegó al domicilio del cliente.',
            );

            return $this->show($ticket->fresh());
        });
    }

    /**
     * @return array{ticket: array<string, mixed>, whatsapp: mixed}
     */
    public function finalizarForTechnician(SupportTicket $ticket, User $technician, string $resolucion): array
    {
        $this->assertTechnicianOwnsTicket($ticket, $technician);

        $result = $this->cerrar($ticket, $technician, $resolucion);

        $this->recordEvent(
            $ticket->fresh(),
            $technician,
            'finalizado_campo',
            'cerrado',
            'cerrado',
            'Atención finalizada en campo.',
        );

        return $result;
    }

    public function assignTechnician(SupportTicket $ticket, ?int $technicianId, User $actor): array
    {
        $this->assertEditable($ticket);

        $technician = null;
        if ($technicianId !== null) {
            $technician = User::query()->findOrFail($technicianId);
            if (! $technician->isTecnico() || ! $technician->active) {
                throw new RuntimeException('El técnico seleccionado no es válido.');
            }
        }

        return DB::transaction(function () use ($ticket, $technicianId, $technician, $actor) {
            $anterior = $ticket->assigned_to_id;
            $updates = ['assigned_to_id' => $technicianId];

            if ($technicianId !== null && $ticket->estado === 'abierto') {
                $updates['estado'] = 'en_proceso';
            }

            $ticket->update($updates);

            $msg = $technicianId === null
                ? 'Asignación de técnico removida.'
                : 'Asignado a ' . ($technician?->name ?? 'técnico') . '.';

            $this->recordEvent(
                $ticket,
                $actor,
                'asignado',
                null,
                null,
                $msg,
                ['assigned_to_id' => $technicianId, 'anterior' => $anterior],
            );

            return $this->show($ticket->fresh());
        });
    }

    public function assertTicketEligibleClient(Client $client): void
    {
        if (! $this->isEligibleClient($client)) {
            throw new RuntimeException('El cliente no está activo o no tiene instalación completada para abrir tickets.');
        }
    }

    private function isEligibleClient(Client $client): bool
    {
        return Client::query()
            ->where('id', $client->id)
            ->whereHas('installations', fn ($q) => $q->whereIn('estado', Installation::ESTADOS_ALTA_CLIENTE_ACTIVO))
            ->whereIn('estado', ['activo', 'suspendido', 'moroso', 'instalada'])
            ->whereNotIn('estado', ['pendiente_instalacion', 'programada', 'en_proceso', 'rechazada', 'cancelada', 'baja'])
            ->exists();
    }

    /** @return array{latitud: float|string|null, longitud: float|string|null} */
    private function resolveTicketCoordinates(array $data, ?Client $client): array
    {
        $lat = array_key_exists('latitud', $data) ? $data['latitud'] : null;
        $lng = array_key_exists('longitud', $data) ? $data['longitud'] : null;

        if (($lat === null || $lat === '') && ($lng === null || $lng === '') && $client) {
            $lat = $client->latitud;
            $lng = $client->longitud;
        }

        return [
            'latitud'  => ($lat !== null && $lat !== '') ? $lat : null,
            'longitud' => ($lng !== null && $lng !== '') ? $lng : null,
        ];
    }

    private function fechaAtencionLabel(Carbon $date, Carbon $today): string
    {
        $fechaCorta = $date->format('d/m');

        if ($date->isSameDay($today)) {
            return 'Hoy';
        }

        $nombre = ucfirst($date->locale('es')->translatedFormat('l'));

        return $nombre . ' ' . $fechaCorta;
    }

    private function ultimaActividadSql(): string
    {
        return 'COALESCE(
            (SELECT MAX(created_at) FROM support_ticket_events WHERE ticket_id = support_tickets.id),
            support_tickets.seguimiento_at,
            support_tickets.cerrado_at,
            support_tickets.updated_at,
            support_tickets.created_at
        )';
    }

    private function resolveUltimaActividad(SupportTicket $ticket): ?Carbon
    {
        $candidates = array_filter([
            $ticket->ultima_evento_at ?? null,
            $ticket->seguimiento_at,
            $ticket->cerrado_at,
            $ticket->updated_at,
            $ticket->created_at,
        ], fn ($value) => $value !== null && $value !== '');

        if ($candidates === []) {
            return null;
        }

        return collect($candidates)
            ->map(fn ($value) => Carbon::parse($value))
            ->max();
    }

    private function listQuery(array $filters): Builder
    {
        $query = SupportTicket::query()
            ->with([
                'client:id,dni,nombres,apellidos,telefono_1,telefono_2,direccion,latitud,longitud,estado,service_status',
                'createdBy:id,name',
            ])
            ->withMax('events as ultima_evento_at', 'created_at')
            ->orderByDesc(DB::raw($this->ultimaActividadSql()));

        if (! empty($filters['estado'])) {
            $query->where('estado', $filters['estado']);
        }

        if (! empty($filters['tipo'])) {
            $query->where('tipo', $filters['tipo']);
        }

        if (! empty($filters['prioridad'])) {
            $query->where('prioridad', $filters['prioridad']);
        }

        if (! empty($filters['client_id'])) {
            $query->where('client_id', (int) $filters['client_id']);
        }

        if (! empty($filters['fecha_atencion'])) {
            $query->whereDate('fecha_atencion', $filters['fecha_atencion']);
        }

        if (! empty($filters['solo_abiertos'])) {
            $query->whereIn('estado', self::OPEN_ESTADOS);
        }

        if (! empty($filters['fecha_desde'])) {
            $query->whereDate('created_at', '>=', $filters['fecha_desde']);
        }

        if (! empty($filters['fecha_hasta'])) {
            $query->whereDate('created_at', '<=', $filters['fecha_hasta']);
        }

        if (! empty($filters['q'])) {
            $q = trim($filters['q']);
            $query->where(function (Builder $sub) use ($q) {
                if (preg_match('/^T-(\d+)$/i', $q, $m)) {
                    $sub->where('id', (int) $m[1]);
                    return;
                }
                if (ctype_digit($q)) {
                    $sub->where('id', (int) $q);
                }
                $like = '%' . $q . '%';
                $sub->orWhere('asunto', 'ilike', $like)
                    ->orWhereHas('client', function (Builder $c) use ($like) {
                        $c->where('dni', 'ilike', $like)
                            ->orWhere('nombres', 'ilike', $like)
                            ->orWhere('apellidos', 'ilike', $like);
                    });
            });
        }

        return $query;
    }

    private function assertTransition(string $actual, string $nuevo): void
    {
        $allowed = self::TRANSITIONS[$actual] ?? [];
        if (! in_array($nuevo, $allowed, true)) {
            throw new RuntimeException(
                'Transición no permitida: ' . SupportTicket::estadoLabel($actual)
                . ' → ' . SupportTicket::estadoLabel($nuevo) . '.'
            );
        }
    }

    private function assertEditable(SupportTicket $ticket): void
    {
        if (in_array($ticket->estado, ['cerrado', 'cancelado'], true)) {
            throw new RuntimeException('No se puede editar un ticket cerrado o cancelado.');
        }
    }

    private function recordEvent(
        SupportTicket $ticket,
        ?User $user,
        string $tipo,
        ?string $estadoAnterior,
        ?string $estadoNuevo,
        string $mensaje,
        ?array $metadata = null,
    ): SupportTicketEvent {
        return SupportTicketEvent::create([
            'ticket_id'       => $ticket->id,
            'user_id'         => $user?->id,
            'tipo_evento'     => $tipo,
            'estado_anterior' => $estadoAnterior,
            'estado_nuevo'    => $estadoNuevo,
            'mensaje'         => $mensaje,
            'metadata'        => $metadata,
        ]);
    }

    private function formatListItem(SupportTicket $ticket): array
    {
        $client = $ticket->client;

        return [
            'id'                  => $ticket->id,
            'numero'              => $ticket->numero,
            'client_id'           => $ticket->client_id,
            'es_invitado'         => $ticket->client_id === null,
            'cliente'             => $client
                ? trim($client->nombres . ' ' . ($client->apellidos ?? ''))
                : $ticket->contacto_nombre,
            'documento'           => $client?->dni ?? $ticket->contacto_documento,
            'telefono'            => $ticket->telefono_contacto ?? $client?->telefono_1,
            'direccion'           => $client?->direccion ?? $ticket->contacto_direccion,
            'contacto_direccion'  => $ticket->contacto_direccion,
            'latitud'             => $ticket->latitud ?? $client?->latitud,
            'longitud'            => $ticket->longitud ?? $client?->longitud,
            'tipo'                => $ticket->tipo,
            'tipo_label'          => SupportTicket::tipoLabel($ticket->tipo),
            'prioridad'           => $ticket->prioridad,
            'prioridad_label'     => SupportTicket::prioridadLabel($ticket->prioridad),
            'estado'              => $ticket->estado,
            'estado_label'        => SupportTicket::estadoLabel($ticket->estado),
            'asunto'              => $ticket->asunto,
            'canal_origen'        => $ticket->canal_origen,
            'fecha_atencion'      => $ticket->fecha_atencion?->toDateString(),
            'hora_atencion'       => $ticket->hora_atencion,
            'fecha_atencion_label'=> $ticket->fecha_atencion
                ? $this->fechaAtencionLabel(
                    Carbon::parse($ticket->fecha_atencion, config('app.timezone', 'America/Lima')),
                    Carbon::today(config('app.timezone', 'America/Lima')),
                )
                : null,
            'created_by'          => $ticket->createdBy?->name,
            'assigned_to_id'      => $ticket->assigned_to_id,
            'assigned_to'         => $ticket->assignedTo?->name,
            'campo_fase'          => $this->resolveCampoFase($ticket),
            'campo_fase_label'    => $this->campoFaseLabel($this->resolveCampoFase($ticket)),
            'created_at'          => $ticket->created_at?->toIso8601String(),
            'ultima_actividad_at' => $this->resolveUltimaActividad($ticket)?->toIso8601String(),
            'cerrado_at'          => $ticket->cerrado_at?->toIso8601String(),
            'antiguedad_horas'    => $ticket->created_at ? (int) $ticket->created_at->diffInHours(now()) : 0,
            'client_estado'       => $client?->estado,
            'client_service_status' => $client?->service_status,
            'descripcion'         => $ticket->descripcion,
            'seguimiento_motivo'  => $ticket->seguimiento_motivo,
            'seguimiento_at'      => $ticket->seguimiento_at?->toIso8601String(),
            'muestra_banda'       => in_array($ticket->estado, SupportTicket::BANDA_ESTADOS, true),
            'transiciones_permitidas' => self::TRANSITIONS[$ticket->estado] ?? [],
        ];
    }

    private function formatDetail(SupportTicket $ticket): array
    {
        $client = $ticket->client;
        $item = $this->formatListItem($ticket);

        return array_merge($item, [
            'descripcion'   => $ticket->descripcion,
            'resolucion'    => $ticket->resolucion,
            'cerrado_por'   => $ticket->closedBy?->name,
            'cliente_detalle' => $client ? [
                'id'              => $client->id,
                'nombre'          => $client->nombre_completo,
                'documento'       => $client->dni,
                'telefono_1'      => $client->telefono_1,
                'direccion'       => $client->direccion,
                'latitud'         => $client->latitud,
                'longitud'        => $client->longitud,
                'estado'          => $client->estado,
                'service_status'  => $client->service_status,
                'ip_address'      => $client->ip_address,
                'plan'            => $client->pppoePlan?->nombre,
                'router'          => $client->router?->name,
            ] : [
                'id'              => null,
                'nombre'          => $ticket->contacto_nombre,
                'documento'       => $ticket->contacto_documento,
                'telefono_1'      => $ticket->telefono_contacto,
                'direccion'       => $ticket->contacto_direccion,
                'latitud'         => $ticket->latitud,
                'longitud'        => $ticket->longitud,
                'estado'          => null,
                'service_status'  => null,
                'ip_address'      => null,
                'plan'            => null,
                'router'          => null,
            ],
            'timeline' => $ticket->events->map(fn (SupportTicketEvent $e) => [
                'id'               => $e->id,
                'tipo_evento'      => $e->tipo_evento,
                'estado_anterior'  => $e->estado_anterior,
                'estado_nuevo'     => $e->estado_nuevo,
                'estado_anterior_label' => $e->estado_anterior ? SupportTicket::estadoLabel($e->estado_anterior) : null,
                'estado_nuevo_label'    => $e->estado_nuevo ? SupportTicket::estadoLabel($e->estado_nuevo) : null,
                'mensaje'          => $e->mensaje,
                'user'             => $e->user?->name ?? 'Sistema',
                'created_at'       => $e->created_at?->toIso8601String(),
            ])->values()->all(),
            'transiciones_permitidas' => self::TRANSITIONS[$ticket->estado] ?? [],
        ]);
    }

    private function applySearchFilter(Builder $query, string $search): void
    {
        $q = trim($search);
        if ($q === '') {
            return;
        }

        $query->where(function (Builder $sub) use ($q) {
            if (preg_match('/^T-(\d+)$/i', $q, $m)) {
                $sub->where('id', (int) $m[1]);

                return;
            }
            if (ctype_digit($q)) {
                $sub->where('id', (int) $q);
            }
            $like = '%' . $q . '%';
            $sub->orWhere('asunto', 'ilike', $like)
                ->orWhereHas('client', function (Builder $c) use ($like) {
                    $c->where('dni', 'ilike', $like)
                        ->orWhere('nombres', 'ilike', $like)
                        ->orWhere('apellidos', 'ilike', $like);
                });
        });
    }

    private function assertTechnicianOwnsTicket(SupportTicket $ticket, User $technician): void
    {
        if ((int) $ticket->assigned_to_id !== (int) $technician->id) {
            throw new RuntimeException('Este ticket no está asignado a usted.');
        }
    }

    private function assertTechnicianCanView(SupportTicket $ticket, User $technician): void
    {
        if ($ticket->assigned_to_id === null) {
            return;
        }

        $this->assertTechnicianOwnsTicket($ticket, $technician);
    }

    private function resolveCampoFase(SupportTicket $ticket): ?string
    {
        $tipo = SupportTicketEvent::query()
            ->where('ticket_id', $ticket->id)
            ->whereIn('tipo_evento', ['en_sitio', 'en_camino', 'aceptado'])
            ->orderByDesc('id')
            ->value('tipo_evento');

        return match ($tipo) {
            'en_sitio'  => 'en_sitio',
            'en_camino' => 'en_camino',
            'aceptado'  => 'asignado',
            default     => $ticket->assigned_to_id ? 'asignado' : null,
        };
    }

    private function campoFaseLabel(?string $fase): ?string
    {
        return match ($fase) {
            'asignado'  => 'Asignado',
            'en_camino' => 'En camino',
            'en_sitio'  => 'En sitio',
            default     => null,
        };
    }
}
