<?php

namespace App\Services;

use App\Models\BillingCycle;
use App\Models\Client;
use App\Models\Invoice;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

class InvoiceService
{
    public function __construct(
        private readonly BillingSettingsService $settingsService,
        private readonly BillingCycleService $cycleService,
        private readonly BillingCycleCatalogService $catalog,
    ) {}

    public function stats(): array
    {
        $rows = Invoice::query()
            ->selectRaw('estado, COUNT(*) as total, COALESCE(SUM(total), 0) as monto')
            ->groupBy('estado')
            ->get()
            ->keyBy('estado');

        $pendientes = (int) ($rows['pendiente']->total ?? 0);
        $vencidas = $this->vencidasCount();
        $pagadas = (int) ($rows['pagada']->total ?? 0);
        $anuladas = (int) ($rows['anulada']->total ?? 0);
        $cortadas = (int) ($rows['cortada']->total ?? 0);

        $totalPendiente = (float) Invoice::query()
            ->where('estado', 'pendiente')
            ->sum('total');

        return [
            'total'            => Invoice::count(),
            'pendientes'       => $pendientes,
            'pagadas'          => $pagadas,
            'vencidas'         => $vencidas,
            'anuladas'         => $anuladas,
            'cortadas'         => $cortadas,
            'total_pendiente'  => (float) $totalPendiente,
        ];
    }

    public function index(array $filters = []): array
    {
        $query = Invoice::query()
            ->with(['client.pppoePlan:id,nombre', 'client.billingCycle:id,nombre,codigo', 'billingCycle:id,nombre,codigo'])
            ->orderByDesc('fecha_emision')
            ->orderByDesc('id');

        if (! empty($filters['estado'])) {
            if ($filters['estado'] === 'vencida') {
                $query->where('estado', 'pendiente')
                    ->whereDate('fecha_limite_pago', '<', Carbon::today());
            } else {
                $query->where('estado', $filters['estado']);
            }
        }

        if (! empty($filters['search'])) {
            $q = '%' . trim($filters['search']) . '%';
            $query->where(function (Builder $sub) use ($q) {
                $sub->where('numero', 'ilike', $q)
                    ->orWhereHas('client', function (Builder $c) use ($q) {
                        $c->where('nombres', 'ilike', $q)
                            ->orWhere('apellidos', 'ilike', $q)
                            ->orWhere('dni', 'ilike', $q);
                    });
            });
        }

        if (! empty($filters['client_id'])) {
            $query->where('client_id', (int) $filters['client_id']);
        }

        return $query->get()->map(fn (Invoice $i) => $this->format($i))->values()->all();
    }

    public function show(Invoice $invoice): array
    {
        $invoice->load([
            'client.pppoePlan:id,nombre,precio_total',
            'client.billingCycle:id,nombre,codigo,igv_porcentaje',
            'client.router:id,name',
            'billingCycle:id,nombre,codigo,igv_porcentaje,moneda',
        ]);

        return $this->formatDetail($invoice);
    }

    /**
     * @param  string|null  $cycleCode  CICLO_15, CICLO_30, all o null (= all)
     */
    public function generatePeriod(?int $year = null, ?int $month = null, ?string $cycleCode = 'all'): array
    {
        $settings = $this->settingsService->get();

        if ($settings->estado !== 'activo') {
            throw new RuntimeException('La facturación interna está inactiva. Active la configuración primero.');
        }

        $now = Carbon::now();
        $year = $year ?? $now->year;
        $month = $month ?? $now->month;

        $cycles = $this->resolveCyclesToGenerate($cycleCode);
        $totalCreated = 0;
        $totalSkipped = 0;
        $errors = [];
        $cycleResults = [];

        foreach ($cycles as $cycle) {
            if ($cycle->estado !== 'activo') {
                continue;
            }

            $period = $this->cycleService->calculateForCycle($cycle, $year, $month);
            $clients = $this->billableClientsQuery($cycle)->get();
            $created = 0;
            $skipped = 0;

            foreach ($clients as $client) {
                try {
                    $result = $this->createMonthlyInvoiceForClient($client, $cycle, $period);
                    if ($result === 'created') {
                        $created++;
                    } else {
                        $skipped++;
                    }
                } catch (\Throwable $e) {
                    $errors[] = [
                        'cliente_id'   => $client->id,
                        'nombre'       => $client->nombre_completo,
                        'ciclo'        => $cycle->codigo,
                        'message'      => $e->getMessage(),
                    ];
                }
            }

            $totalCreated += $created;
            $totalSkipped += $skipped;
            $cycleResults[] = [
                'ciclo'    => $cycle->codigo,
                'nombre'   => $cycle->nombre,
                'periodo'  => $period,
                'creadas'  => $created,
                'omitidas' => $skipped,
            ];
        }

        return [
            'ciclos'    => $cycleResults,
            'creadas'   => $totalCreated,
            'omitidas'  => $totalSkipped,
            'errores'   => $errors,
            'message'   => "Facturas creadas: {$totalCreated}. Omitidas (duplicadas/sin precio): {$totalSkipped}.",
        ];
    }

    public function generateForCycle(BillingCycle $cycle, ?int $year = null, ?int $month = null): array
    {
        $this->catalog->assertCycleActive($cycle);

        return $this->generatePeriod($year, $month, $cycle->codigo);
    }

    public function markPaid(Invoice $invoice, ?string $observacion = null): array
    {
        if ($invoice->estado === 'anulada') {
            throw new RuntimeException('No se puede marcar como pagada una factura anulada.');
        }

        if ($invoice->estado === 'pagada') {
            throw new RuntimeException('La factura ya está marcada como pagada.');
        }

        $invoice->update([
            'estado'      => 'pagada',
            'fecha_pago'  => Carbon::today(),
            'observacion' => $observacion ?? $invoice->observacion,
        ]);

        return $this->formatDetail($invoice->fresh(['client.pppoePlan', 'billingCycle']));
    }

    public function annul(Invoice $invoice, ?string $observacion = null): array
    {
        if ($invoice->estado === 'anulada') {
            throw new RuntimeException('La factura ya está anulada.');
        }

        if ($invoice->estado === 'pagada') {
            throw new RuntimeException('No se puede anular una factura pagada.');
        }

        $invoice->update([
            'estado'      => 'anulada',
            'observacion' => $observacion ?? $invoice->observacion,
        ]);

        return $this->formatDetail($invoice->fresh(['client.pppoePlan', 'billingCycle']));
    }

    private function createMonthlyInvoiceForClient(Client $client, BillingCycle $cycle, array $period): string
    {
        $exists = Invoice::query()
            ->where('client_id', $client->id)
            ->where('tipo_factura', 'mensual')
            ->whereDate('periodo_inicio', $period['periodo_inicio'])
            ->whereDate('periodo_fin', $period['periodo_fin'])
            ->whereNotIn('estado', ['anulada'])
            ->exists();

        if ($exists) {
            return 'skipped';
        }

        $subtotal = $this->resolveMonthlyPrice($client);
        if ($subtotal <= 0) {
            return 'skipped';
        }

        $igvRate = $this->resolveIgvRate($cycle);
        $igv = round($subtotal * $igvRate, 2);
        $total = round($subtotal + $igv, 2);

        Invoice::create([
            'client_id'         => $client->id,
            'billing_cycle_id'  => $cycle->id,
            'tipo_factura'      => 'mensual',
            'numero'            => $this->nextInvoiceNumber($period['periodo_inicio'], $cycle->codigo),
            'periodo_inicio'    => $period['periodo_inicio'],
            'periodo_fin'       => $period['periodo_fin'],
            'fecha_emision'     => $period['fecha_generacion'],
            'fecha_limite_pago' => $period['fecha_limite_pago'],
            'fecha_corte'       => $period['fecha_corte'],
            'subtotal'          => $subtotal,
            'igv'               => $igv,
            'total'             => $total,
            'moneda'            => $cycle->moneda,
            'estado'            => 'pendiente',
        ]);

        return 'created';
    }

    /**
     * @return array<int, BillingCycle>
     */
    private function resolveCyclesToGenerate(?string $cycleCode): array
    {
        if ($cycleCode === null || $cycleCode === 'all') {
            return $this->catalog->listActive()->all();
        }

        return [$this->catalog->findActiveByCode($cycleCode)];
    }

    private function nextInvoiceNumber(string $periodoInicio, string $cycleCode): string
    {
        $suffix = str_replace('CICLO_', '', $cycleCode);
        $prefix = 'FAC-' . Carbon::parse($periodoInicio)->format('Ym') . '-' . $suffix . '-';
        $last = Invoice::query()
            ->where('numero', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->value('numero');

        $seq = 1;
        if ($last && preg_match('/-(\d+)$/', $last, $m)) {
            $seq = (int) $m[1] + 1;
        }

        return $prefix . str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
    }

    private function resolveMonthlyPrice(Client $client): float
    {
        if ($client->precio_referencia && (float) $client->precio_referencia > 0) {
            return (float) $client->precio_referencia;
        }

        $client->loadMissing('pppoePlan:id,precio_total');
        if ($client->pppoePlan && (float) $client->pppoePlan->precio_total > 0) {
            return (float) $client->pppoePlan->precio_total;
        }

        return 0.0;
    }

    private function billableClientsQuery(BillingCycle $cycle): Builder
    {
        $fallback = $this->catalog->fallbackCycle()->id;

        return Client::query()
            ->with('pppoePlan:id,nombre,precio_total')
            ->where('estado', 'activo')
            ->where('facturacion_activa', true)
            ->whereHas('installations', fn ($q) => $q->where('estado', 'completado'))
            ->where(function (Builder $q) use ($cycle, $fallback) {
                $q->where('ciclo_facturacion_id', $cycle->id);
                if ($cycle->id === $fallback) {
                    $q->orWhereNull('ciclo_facturacion_id');
                }
            })
            ->where(function (Builder $q) {
                $q->where('precio_referencia', '>', 0)
                    ->orWhereHas('pppoePlan', fn ($p) => $p->where('precio_total', '>', 0));
            });
    }

    private function vencidasCount(): int
    {
        return Invoice::query()
            ->where('estado', 'pendiente')
            ->whereDate('fecha_limite_pago', '<', Carbon::today())
            ->count();
    }

    private function resolveDisplayEstado(Invoice $invoice): string
    {
        if ($invoice->estado === 'pendiente' && $invoice->fecha_limite_pago->lt(Carbon::today())) {
            return 'vencida';
        }

        return $invoice->estado;
    }

    private function format(Invoice $invoice): array
    {
        $client = $invoice->client;
        $cycle = $invoice->billingCycle ?? $client?->billingCycle;

        return [
            'id'                  => $invoice->id,
            'numero'              => $invoice->numero,
            'tipo_factura'        => $invoice->tipo_factura ?? 'mensual',
            'tipo_label'          => ($invoice->tipo_factura ?? 'mensual') === 'proporcional' ? 'Proporcional' : 'Mensual',
            'ciclo'               => $cycle?->nombre,
            'ciclo_codigo'        => $cycle?->codigo,
            'cliente_id'          => $invoice->client_id,
            'cliente'             => $client?->nombre_completo,
            'documento'           => $client?->dni,
            'tipo_documento'      => $client?->tipo_documento,
            'plan'                => $client?->pppoePlan?->nombre,
            'periodo_inicio'      => $invoice->periodo_inicio->toDateString(),
            'periodo_fin'         => $invoice->periodo_fin->toDateString(),
            'periodo_label'       => $invoice->periodo_inicio->format('d/m/Y') . ' - ' . $invoice->periodo_fin->format('d/m/Y'),
            'fecha_emision'       => $invoice->fecha_emision->toDateString(),
            'fecha_limite_pago'   => $invoice->fecha_limite_pago->toDateString(),
            'fecha_corte'         => $invoice->fecha_corte?->toDateString(),
            'subtotal'            => (float) $invoice->subtotal,
            'igv'                 => (float) $invoice->igv,
            'total'               => (float) $invoice->total,
            'moneda'              => $invoice->moneda,
            'estado'              => $this->resolveDisplayEstado($invoice),
            'estado_db'           => $invoice->estado,
            'fecha_pago'          => $invoice->fecha_pago?->toDateString(),
            'observacion'         => $invoice->observacion,
        ];
    }

    private function formatDetail(Invoice $invoice): array
    {
        $item = $this->format($invoice);
        $client = $invoice->client;
        $cycle = $invoice->billingCycle ?? $client?->billingCycle;
        $estado = $item['estado'];
        $tipo = $invoice->tipo_factura ?? 'mensual';
        $subtotal = (float) $invoice->subtotal;
        $igv = (float) $invoice->igv;
        $igvPct = $subtotal > 0 ? round(($igv / $subtotal) * 100, 2) : ($cycle ? (float) $cycle->igv_porcentaje : 18);

        $planNombre = $client?->pppoePlan?->nombre ?? 'Servicio de Internet';
        $descripcion = $tipo === 'proporcional'
            ? "Primer cobro proporcional por instalación — {$planNombre}"
            : "Servicio mensual de Internet — {$planNombre}";

        $item['empresa'] = [
            'nombre'    => 'GO Systems',
            'subtitulo' => 'Sistema ERP ISP',
            'ruc'       => null,
            'direccion' => null,
            'telefono'  => null,
        ];
        $item['cliente_detalle'] = [
            'id'              => $client?->id,
            'nombre'          => $client?->nombre_completo,
            'documento'       => $client?->dni,
            'tipo_documento'  => $client?->tipo_documento ?? 'DNI',
            'codigo_cliente'  => $client ? 'CLI-' . str_pad((string) $client->id, 5, '0', STR_PAD_LEFT) : null,
            'codigo_pago'     => $client?->mikrotik_user,
            'telefono'        => $client?->telefono_1,
            'direccion'       => $client?->direccion,
            'ip_address'      => $client?->ip_address,
            'plan'            => $planNombre,
            'servicio_pppoe'  => $client?->mikrotik_user,
        ];
        $item['ciclo_detalle'] = $cycle ? [
            'nombre' => $cycle->nombre,
            'codigo' => $cycle->codigo,
        ] : null;
        $item['tipo_descripcion'] = $tipo === 'proporcional'
            ? 'Factura proporcional — periodo inicial por instalación del servicio.'
            : 'Factura mensual — cobro del periodo de servicio contratado.';
        $item['descripcion_servicio'] = $descripcion;
        $item['igv_porcentaje'] = $igvPct;
        $item['estado_banner'] = match ($estado) {
            'pagada'  => ['texto' => 'PAGADO', 'tono' => 'pagado'],
            'vencida' => ['texto' => 'VENCIDO', 'tono' => 'vencida'],
            'anulada' => ['texto' => 'ANULADO', 'tono' => 'anulada'],
            'cortada' => ['texto' => 'CORTADO', 'tono' => 'cortada'],
            default   => ['texto' => 'NO PAGADO', 'tono' => 'pendiente'],
        };
        $item['lineas'] = [[
            'descripcion' => $descripcion,
            'periodo'     => $item['periodo_label'],
            'precio'      => $subtotal,
            'impuesto'    => $igv,
            'cantidad'    => 1,
            'total'       => (float) $invoice->total,
        ]];
        $item['resumen'] = [
            'subtotal'  => $subtotal,
            'igv'       => $igv,
            'descuento' => 0,
            'otros'     => 0,
            'total'     => (float) $invoice->total,
            'moneda'    => $invoice->moneda ?? 'PEN',
        ];
        $item['deuda_resumen'] = [[
            'numero'      => $invoice->numero,
            'emitido'     => $item['fecha_emision'],
            'vencimiento' => $item['fecha_limite_pago'],
            'total'       => (float) $invoice->total,
            'estado'      => $estado,
        ]];
        $item['router'] = $client?->router ? [
            'id'   => $client->router->id,
            'name' => $client->router->name,
        ] : null;
        $item['puede_pagar'] = $invoice->estado === 'pendiente';
        $item['puede_anular'] = ! in_array($invoice->estado, ['anulada', 'pagada'], true);

        return $item;
    }

    private function resolveIgvRate(BillingCycle $cycle): float
    {
        if ($cycle->igv_porcentaje !== null && (float) $cycle->igv_porcentaje > 0) {
            return (float) $cycle->igv_porcentaje / 100;
        }

        return (float) $this->settingsService->get()->igv_porcentaje / 100;
    }
}
