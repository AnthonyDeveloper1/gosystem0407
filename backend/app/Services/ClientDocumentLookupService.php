<?php

namespace App\Services;

use App\Models\Client;
use Illuminate\Support\Collection;

class ClientDocumentLookupService
{
    public function __construct(
        private readonly BillingSettingsService $billingSettings,
    ) {}

    public function lookup(string $tipoDocumento, string $documento): array
    {
        $documento = $this->normalizeDocumento($tipoDocumento, $documento);

        $clients = Client::query()
            ->where('tipo_documento', $tipoDocumento)
            ->where('dni', $documento)
            ->with([
                'router:id,name',
                'pppoePlan:id,nombre',
                'installations' => fn ($q) => $q->latest('id')->limit(1),
            ])
            ->orderByDesc('created_at')
            ->get();

        if ($clients->isEmpty()) {
            return ['found' => false];
        }

        /** @var Client $primary */
        $primary = $clients->first();

        $total = $clients->count();

        return [
            'found'            => true,
            'abonado'          => $this->formatAbonado($primary, $clients),
            'servicios'        => $clients->map(fn (Client $c) => $this->formatServicio($c))->values()->all(),
            'total_servicios'  => $total,
            'limite_servicios' => $this->buildLimiteServicios($total),
        ];
    }

    public function lookupForApi(string $tipoDocumento, string $documento): array
    {
        $result = $this->lookup($tipoDocumento, $documento);

        if (! ($result['found'] ?? false)) {
            return [
                'exists'  => false,
                'cliente' => null,
                'limite_servicios' => $this->buildLimiteServicios(0),
                'servicios' => [],
            ];
        }

        $abonado = $result['abonado'];

        return [
            'exists'  => true,
            'cliente' => [
                'id'        => $abonado['client_id'],
                'nombre'    => $abonado['nombre_razon_social'],
                'documento' => $abonado['documento'],
                'codigo'    => $abonado['codigo'],
            ],
            'limite_servicios' => $result['limite_servicios'],
            'servicios'        => $result['servicios'],
        ];
    }

    public function assertCanAddService(string $tipoDocumento, string $documento): void
    {
        $documento = $this->normalizeDocumento($tipoDocumento, $documento);

        $total = Client::query()
            ->where('tipo_documento', $tipoDocumento)
            ->where('dni', $documento)
            ->count();

        if ($total === 0) {
            return;
        }

        $limite = $this->buildLimiteServicios($total);

        if (! $limite['puede_agregar_servicio']) {
            throw new \RuntimeException(
                'No se puede registrar otro servicio. El abonado ya alcanzó el máximo permitido.'
            );
        }
    }

    private function buildLimiteServicios(int $totalServicios): array
    {
        $max = $this->billingSettings->maxServiciosPorAbonado();
        $puede = $totalServicios < $max;

        return [
            'total_servicios'        => $totalServicios,
            'max_servicios'          => $max,
            'puede_agregar_servicio' => $puede,
            'motivo'                 => $puede
                ? 'Puede agregar nuevo servicio.'
                : 'Este abonado ya tiene el máximo de servicios permitidos por la política comercial.',
        ];
    }

    private function normalizeDocumento(string $tipo, string $documento): string
    {
        $digits = preg_replace('/\D/', '', $documento) ?? '';

        return match ($tipo) {
            'dni' => substr($digits, 0, 8),
            'ruc' => substr($digits, 0, 11),
            default => trim($documento),
        };
    }

    private function formatAbonado(Client $primary, Collection $all): array
    {
        $activos = $all->filter(fn (Client $c) => ! in_array($c->estado, ['baja', 'cancelada'], true))->count();

        return [
            'client_id'          => $primary->id,
            'nombre_razon_social' => $primary->nombre_completo,
            'tipo_documento'     => $primary->tipo_documento,
            'documento'          => $primary->dni,
            'codigo'             => 'CLI-' . str_pad((string) $primary->id, 5, '0', STR_PAD_LEFT),
            'email'              => $primary->email,
            'telefono_1'         => $primary->telefono_1,
            'total_servicios'    => $all->count(),
            'servicios_activos'  => $activos,
            'estado_general'     => $this->estadoGeneralLabel($all),
        ];
    }

    private function formatServicio(Client $client): array
    {
        $installation = $client->installations->first();

        return [
            'id'                => $client->id,
            'codigo'            => 'CLI-' . str_pad((string) $client->id, 5, '0', STR_PAD_LEFT),
            'direccion'         => $client->direccion,
            'plan'              => $client->pppoePlan?->nombre,
            'estado'            => $client->estado,
            'estado_label'      => $this->estadoServicioLabel($client),
            'service_status'    => $client->service_status,
            'conexion_label'    => $this->conexionLabel($client),
            'ip_address'        => $client->ip_address,
            'router'            => $client->router?->name,
            'instalado_at'      => $installation?->instalado_at?->toIso8601String(),
            'fecha_instalacion' => $client->fecha_instalacion?->toDateString(),
        ];
    }

    private function estadoGeneralLabel(Collection $clients): string
    {
        if ($clients->contains(fn (Client $c) => $c->estado === 'activo' && $c->service_status === 'activo')) {
            return 'Con servicios activos';
        }
        if ($clients->contains(fn (Client $c) => $c->estado === 'pendiente_instalacion')) {
            return 'Con pre-alta / instalación pendiente';
        }
        if ($clients->every(fn (Client $c) => in_array($c->estado, ['baja', 'cancelada'], true))) {
            return 'Sin servicios activos';
        }

        return 'Registrado en el sistema';
    }

    private function estadoServicioLabel(Client $client): string
    {
        return match ($client->estado) {
            'pendiente_instalacion' => 'Pendiente instalación',
            'activo'                => 'Activo',
            'suspendido'            => 'Suspendido',
            'moroso'                => 'Moroso',
            'instalada'             => 'Instalada',
            'cancelada'             => 'Cancelada',
            'baja'                  => 'Baja',
            default                 => ucfirst(str_replace('_', ' ', (string) $client->estado)),
        };
    }

    private function conexionLabel(Client $client): string
    {
        if ($client->estado === 'pendiente_instalacion') {
            return '—';
        }
        if ($client->service_status === 'suspendido' || $client->service_status === 'cortado') {
            return 'Offline';
        }
        if ($client->service_status === 'activo' && $client->estado === 'activo') {
            return 'Online';
        }

        return 'Offline';
    }
}
