<?php

namespace App\Services;

use App\Models\BillingCycle;
use App\Models\Client;
use App\Models\Invoice;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use RuntimeException;

class BillingCycleCatalogService
{
    public function __construct(
        private readonly BillingCycleScheduleService $schedule,
    ) {}

    public function listWithStats(): array
    {
        return BillingCycle::query()
            ->orderBy('id')
            ->get()
            ->map(fn (BillingCycle $cycle) => $this->format($cycle))
            ->values()
            ->all();
    }

    public function findByCode(string $code): BillingCycle
    {
        $cycle = BillingCycle::query()->where('codigo', $code)->first();
        if (! $cycle) {
            throw new RuntimeException("Ciclo de facturación '{$code}' no encontrado.");
        }

        return $cycle;
    }

    public function activeCount(): int
    {
        return BillingCycle::query()->where('estado', 'activo')->count();
    }

    /**
     * @return Collection<int, BillingCycle>
     */
    public function listActive(): Collection
    {
        return BillingCycle::query()->where('estado', 'activo')->orderBy('id')->get();
    }

    public function resolveForInstallDate(Carbon $fechaInstalacion): BillingCycle
    {
        $active = $this->listActive();

        if ($active->isEmpty()) {
            throw new RuntimeException('No hay ciclo de facturación activo para asignar al cliente.');
        }

        if ($active->count() === 1) {
            return $active->first();
        }

        $preferredCode = $fechaInstalacion->day <= 15 ? BillingCycle::CODE_15 : BillingCycle::CODE_30;
        $preferred = $active->firstWhere('codigo', $preferredCode);

        if ($preferred) {
            return $preferred;
        }

        $matched = $active->first(fn (BillingCycle $cycle) => $this->installDayMatchesCycle($fechaInstalacion, $cycle));

        return $matched ?? $active->first();
    }

    public function fallbackCycle(): BillingCycle
    {
        $cycle = BillingCycle::query()->where('estado', 'activo')->orderBy('id')->first();

        if (! $cycle) {
            throw new RuntimeException('No hay ciclos de facturación activos.');
        }

        return $cycle;
    }

    public function findActiveByCode(string $code): BillingCycle
    {
        $cycle = BillingCycle::query()->where('codigo', $code)->first();

        if (! $cycle) {
            throw new RuntimeException("Ciclo de facturación '{$code}' no encontrado.");
        }

        $this->assertCycleActive($cycle);

        return $cycle;
    }

    public function assertCycleActive(BillingCycle $cycle): void
    {
        if ($cycle->estado !== 'activo') {
            throw new RuntimeException("El ciclo «{$cycle->nombre}» está inactivo y no puede usarse para facturación.");
        }
    }

    public function resolveForClient(Client $client): BillingCycle
    {
        if ($client->ciclo_facturacion_id) {
            $cycle = BillingCycle::find($client->ciclo_facturacion_id);
            if ($cycle && $cycle->isActive()) {
                return $cycle;
            }
        }

        return $this->fallbackCycle();
    }

    /**
     * @return array{clientes_asignados: int, facturas_count: int}
     */
    public function usageStats(BillingCycle $cycle): array
    {
        return [
            'clientes_asignados' => Client::query()->where('ciclo_facturacion_id', $cycle->id)->count(),
            'facturas_count'     => Invoice::query()->where('billing_cycle_id', $cycle->id)->count(),
        ];
    }

    public function canDelete(BillingCycle $cycle): bool
    {
        $stats = $this->usageStats($cycle);

        return $stats['clientes_asignados'] === 0 && $stats['facturas_count'] === 0;
    }

    public function delete(BillingCycle $cycle): void
    {
        if (! $this->canDelete($cycle)) {
            throw new RuntimeException(
                'No se puede eliminar este ciclo porque tiene clientes o facturas asociadas. Puedes inactivarlo.',
            );
        }

        $cycle->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): BillingCycle
    {
        $data = $this->preparePayload($data, isCreate: true);
        $cycle = BillingCycle::create($data);

        return $cycle->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(BillingCycle $cycle, array $data): BillingCycle
    {
        if ($cycle->es_principal && isset($data['codigo']) && $data['codigo'] !== $cycle->codigo) {
            throw new RuntimeException('No se puede cambiar el código de un ciclo principal.');
        }

        if (isset($data['hora_generacion'])) {
            $data['hora_generacion'] = $this->normalizeTime($data['hora_generacion']);
        }

        if (isset($data['hora_corte'])) {
            $data['hora_corte'] = $this->normalizeTime($data['hora_corte']);
        }

        $data = $this->preparePayload(array_merge($this->cycleToArray($cycle), $data), isCreate: false);
        $allowed = $this->fillableKeys();
        $payload = array_intersect_key($data, array_flip($allowed));

        if ($payload === []) {
            throw new RuntimeException('No hay campos válidos para actualizar.');
        }

        $cycle->update($payload);

        return $cycle->fresh();
    }

    public function format(BillingCycle $cycle): array
    {
        $preview = app(BillingCycleService::class)->calculateForCycle(
            $cycle,
            Carbon::now()->year,
            Carbon::now()->month,
        );

        $resumen = $this->schedule->previewForCycle($cycle);

        return [
            'id'                           => $cycle->id,
            'nombre'                       => $cycle->nombre,
            'codigo'                       => $cycle->codigo,
            'tipo_facturacion'             => $cycle->tipo_facturacion ?? 'prepago',
            'dia_pago'                     => (int) ($cycle->dia_pago ?? $cycle->dia_limite_pago ?? $cycle->dia_generacion_factura),
            'usar_ultimo_dia_si_no_existe' => $cycle->usar_ultimo_dia_si_no_existe,
            'crear_factura_modo'           => $cycle->crear_factura_modo ?? 'dias_antes',
            'crear_factura_dias_antes'     => (int) ($cycle->crear_factura_dias_antes ?? 5),
            'crear_factura_dias_personalizado' => $cycle->crear_factura_dias_personalizado,
            'aplicar_corte'                => $cycle->aplicar_corte ?? 'despues_gracia',
            'bajar_velocidad'              => (bool) $cycle->bajar_velocidad,
            'tipo_impuesto'                => $cycle->tipo_impuesto ?? 'incluido',
            'impuesto_1'                   => $cycle->impuesto_1 !== null ? (float) $cycle->impuesto_1 : null,
            'impuesto_2'                   => $cycle->impuesto_2 !== null ? (float) $cycle->impuesto_2 : null,
            'impuesto_3'                   => $cycle->impuesto_3 !== null ? (float) $cycle->impuesto_3 : null,
            'dia_generacion_factura'       => $cycle->dia_generacion_factura,
            'tipo_periodo'                 => $cycle->tipo_periodo,
            'regla_periodo'                => $this->periodRuleLabel($cycle),
            'dia_limite_pago'              => $cycle->dia_limite_pago,
            'dia_corte'                    => $cycle->dia_corte,
            'dias_gracia'                  => $cycle->dias_gracia,
            'hora_generacion'              => $this->normalizeTime($cycle->hora_generacion),
            'hora_corte'                   => $this->normalizeTime($cycle->hora_corte),
            'moneda'                       => $cycle->moneda,
            'igv_porcentaje'               => (float) $cycle->igv_porcentaje,
            'estado'                       => $cycle->estado,
            'es_principal'                 => $cycle->es_principal,
            'clientes_asignados'           => Client::query()->where('ciclo_facturacion_id', $cycle->id)->count(),
            'facturas_count'               => Invoice::query()->where('billing_cycle_id', $cycle->id)->count(),
            'puede_eliminarse'             => $this->canDelete($cycle),
            'proximo_periodo'              => $preview,
            'resumen_preview'              => $resumen,
            'ultima_generacion_automatica' => $cycle->ultima_generacion_automatica?->toIso8601String(),
            'ultima_generacion_periodo'    => $cycle->ultima_generacion_periodo,
        ];
    }

    public function periodRuleLabel(BillingCycle $cycle): string
    {
        $dia = (int) ($cycle->dia_pago ?? $cycle->dia_generacion_factura);

        return match ($cycle->tipo_periodo) {
            'ciclo_15' => '16 del mes al 15 del mes siguiente',
            'ciclo_30' => '1 al último día del mes siguiente',
            'dia_pago' => "Del día {$dia} al día anterior del mes siguiente",
            default    => $cycle->tipo_periodo,
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function preparePayload(array $data, bool $isCreate): array
    {
        if ($isCreate) {
            $data['codigo'] = $this->normalizeCodigo((string) ($data['codigo'] ?? $data['nombre'] ?? 'CICLO'));
            if (BillingCycle::query()->where('codigo', $data['codigo'])->exists()) {
                throw new RuntimeException("El código {$data['codigo']} ya existe.");
            }
            $data['es_principal'] = false;
            $data['hora_generacion'] = $data['hora_generacion'] ?? '09:00';
            $data['hora_corte'] = $data['hora_corte'] ?? '13:00';
            $data['moneda'] = $data['moneda'] ?? 'PEN';
        }

        return $this->schedule->syncLegacyFields($data);
    }

    private function normalizeCodigo(string $value): string
    {
        $code = Str::upper(Str::slug($value, '_'));
        $code = preg_replace('/[^A-Z0-9_]/', '', $code) ?: 'CICLO';

        return Str::limit($code, 30, '');
    }

    /**
     * @return array<string, mixed>
     */
    private function cycleToArray(BillingCycle $cycle): array
    {
        return $cycle->only($this->fillableKeys());
    }

    /**
     * @return list<string>
     */
    private function fillableKeys(): array
    {
        return [
            'nombre', 'codigo', 'tipo_facturacion', 'dia_pago', 'crear_factura_modo',
            'crear_factura_dias_antes', 'crear_factura_dias_personalizado',
            'dia_generacion_factura', 'usar_ultimo_dia_si_no_existe', 'tipo_periodo',
            'dia_limite_pago', 'dia_corte', 'dias_gracia', 'aplicar_corte', 'bajar_velocidad',
            'tipo_impuesto', 'hora_generacion', 'hora_corte', 'moneda', 'igv_porcentaje',
            'impuesto_1', 'impuesto_2', 'impuesto_3', 'estado', 'es_principal',
        ];
    }

    private function normalizeTime(?string $time): ?string
    {
        if ($time === null || $time === '') {
            return $time;
        }

        if (preg_match('/^(\d{1,2}:\d{2})/', $time, $matches)) {
            return $matches[1];
        }

        return $time;
    }

    private function installDayMatchesCycle(Carbon $fechaInstalacion, BillingCycle $cycle): bool
    {
        $diaPago = (int) ($cycle->dia_pago ?? $cycle->dia_generacion_factura ?? 15);

        if ($diaPago <= 15) {
            return $fechaInstalacion->day <= 15;
        }

        return $fechaInstalacion->day >= 16;
    }
}
