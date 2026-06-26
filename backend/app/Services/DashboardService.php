<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Installation;
use App\Models\MikrotikRouter;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\InstallationCode;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class DashboardService
{
    public function resumen(): array
    {
        return [
            'total_clientes'                  => Client::count(),
            'clientes_activos'                => $this->clientesActivosQuery()->count(),
            'clientes_pendientes_instalacion' => $this->clientesPendientesQuery()->count(),
            'instalaciones_programadas'       => $this->instalacionesProgramadasQuery()->count(),
            'instalaciones_completadas'      => Installation::where('estado', 'completado')->count(),
            'total_staff'                     => User::count(),
            'staff_activo'                    => User::where('active', true)->count(),
            'total_routers'                   => MikrotikRouter::count(),
            'routers_activos'                 => MikrotikRouter::where('is_active', true)->count(),
            'clientes_con_coordenadas'        => $this->clientesActivosQuery()
                ->whereNotNull('latitud')
                ->whereNotNull('longitud')
                ->count(),
            'resumen_operativo'               => $this->resumenOperativo(),
            'modulos'                         => $this->modulosEstado(),
            'actividad_7_dias'                => $this->actividad7Dias(),
            'ultimos_clientes'                => $this->ultimosClientes(),
            'ultimas_instalaciones'           => $this->ultimasInstalaciones(),
            'tickets'                         => $this->ticketsResumen(),
        ];
    }

    private function ticketsResumen(): array
    {
        $abiertos = SupportTicket::whereIn('estado', [
            'abierto', 'en_proceso', 'pendiente_cliente', 'reprogramado',
            'no_responde', 'visita_manana', 'esperando_materiales', 'resuelto',
        ])->count();

        return [
            'total_abiertos' => $abiertos,
            'abiertos'       => SupportTicket::where('estado', 'abierto')->count(),
            'en_proceso'     => SupportTicket::where('estado', 'en_proceso')->count(),
        ];
    }

    private function clientesActivosQuery(): Builder
    {
        return Client::query()
            ->whereHas('installations', fn ($q) => $q->whereIn('estado', Installation::ESTADOS_ALTA_CLIENTE_ACTIVO))
            ->whereIn('estado', ['activo', 'suspendido', 'moroso', 'instalada'])
            ->whereNotIn('estado', ['pendiente_instalacion', 'programada', 'en_proceso', 'rechazada', 'cancelada', 'baja']);
    }

    private function clientesPendientesQuery(): Builder
    {
        return Client::query()->whereIn('estado', [
            'pendiente_instalacion',
            'programada',
            'en_proceso',
        ]);
    }

    private function instalacionesProgramadasQuery(): Builder
    {
        return Installation::query()->whereIn('estado', ['pendiente', 'en_proceso']);
    }

    private function resumenOperativo(): array
    {
        return [
            ['key' => 'clientes_activos', 'label' => 'Clientes activos', 'value' => $this->clientesActivosQuery()->count(), 'tone' => 'green'],
            ['key' => 'pendientes', 'label' => 'Pendientes de instalación', 'value' => $this->clientesPendientesQuery()->count(), 'tone' => 'amber'],
            ['key' => 'programadas', 'label' => 'Instalaciones programadas', 'value' => $this->instalacionesProgramadasQuery()->count(), 'tone' => 'primary'],
            ['key' => 'completadas', 'label' => 'Instalaciones completadas', 'value' => Installation::where('estado', 'completado')->count(), 'tone' => 'violet'],
            ['key' => 'routers', 'label' => 'Routers registrados', 'value' => MikrotikRouter::count(), 'tone' => 'blue'],
            ['key' => 'staff', 'label' => 'Staff activo', 'value' => User::where('active', true)->count(), 'tone' => 'gray'],
            ['key' => 'gps', 'label' => 'Clientes con coordenadas GPS', 'value' => $this->clientesActivosQuery()->whereNotNull('latitud')->whereNotNull('longitud')->count(), 'tone' => 'teal'],
        ];
    }

    private function modulosEstado(): array
    {
        $routersActivos = MikrotikRouter::where('is_active', true)->count();

        return [
            ['modulo' => 'Clientes', 'estado' => 'operativo', 'tone' => 'green'],
            ['modulo' => 'Instalaciones', 'estado' => 'operativo', 'tone' => 'green'],
            ['modulo' => 'MikroTik', 'estado' => $routersActivos > 0 ? 'routers activos' : 'sin routers', 'tone' => $routersActivos > 0 ? 'green' : 'amber'],
            ['modulo' => 'Mapas', 'estado' => 'operativo', 'tone' => 'green'],
            ['modulo' => 'Facturación', 'estado' => 'pendiente de desarrollo', 'tone' => 'gray'],
        ];
    }

    private function actividad7Dias(): array
    {
        $items = [];

        for ($i = 6; $i >= 0; $i--) {
            $day = Carbon::today()->subDays($i);
            $items[] = [
                'fecha'                      => $day->toDateString(),
                'label'                      => $day->format('D d/m'),
                'clientes_registrados'       => Client::whereDate('created_at', $day)->count(),
                'instalaciones_completadas'  => Installation::where('estado', 'completado')
                    ->whereDate('instalado_at', $day)
                    ->count(),
            ];
        }

        return $items;
    }

    private function ultimosClientes(): array
    {
        return Client::query()
            ->with('pppoePlan:id,nombre')
            ->orderByDesc('created_at')
            ->limit(8)
            ->get()
            ->map(fn (Client $c) => [
                'id'                  => $c->id,
                'nombre'              => $c->nombre_completo,
                'documento'           => $c->dni,
                'tipo_documento'      => $c->tipo_documento,
                'telefono'            => $c->telefono_1,
                'plan'                => $c->pppoePlan?->nombre,
                'estado'              => $c->estado,
                'fecha'               => $c->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    private function ultimasInstalaciones(): array
    {
        return Installation::query()
            ->with([
                'client:id,nombres,apellidos,dni,estado',
                'user:id,name',
            ])
            ->orderByDesc('updated_at')
            ->limit(8)
            ->get()
            ->map(function (Installation $inst) {
                $client = $inst->client;
                $codes = InstallationCode::resolveForInstallation($inst);

                return [
                    'id'          => $inst->id,
                    'codigo'      => $codes['codigo'],
                    'ot_code'     => $codes['ot_code'],
                    'cliente'     => $client?->nombre_completo,
                    'estado'      => $inst->estado,
                    'tecnico'     => $inst->user?->name,
                    'fecha'       => ($inst->instalado_at ?? $inst->fecha)?->toIso8601String(),
                    'programada'  => $inst->fecha?->toDateString(),
                ];
            })
            ->values()
            ->all();
    }
}
