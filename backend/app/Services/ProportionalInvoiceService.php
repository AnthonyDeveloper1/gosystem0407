<?php

namespace App\Services;

use App\Models\BillingCycle;
use App\Models\BillingSetting;
use App\Models\Client;
use App\Models\Installation;
use App\Models\Invoice;
use Carbon\Carbon;
use RuntimeException;

class ProportionalInvoiceService
{
    public function __construct(
        private readonly ClientBillingCycleService $cycleService,
        private readonly BillingCycleCatalogService $catalog,
        private readonly BillingSettingsService $settingsService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function createOnInstallationComplete(
        Client $client,
        Installation $installation,
        Carbon $fechaInstalacion,
    ): array {
        if ($client->primera_factura_generada) {
            return $this->formatBillingSummary($client);
        }

        $existing = Invoice::query()
            ->where('client_id', $client->id)
            ->where('tipo_factura', 'proporcional')
            ->where('installation_id', $installation->id)
            ->first();

        if ($existing) {
            return $this->formatInvoiceSummary($existing, $client);
        }

        $monthlyPrice = $this->resolveMonthlyPrice($client);
        if ($monthlyPrice <= 0) {
            throw new RuntimeException('No se puede generar factura proporcional: el cliente no tiene precio mensual.');
        }

        $settings = $this->settingsService->get();
        if ($settings->estado !== 'activo') {
            throw new RuntimeException('La facturación interna está inactiva.');
        }

        $cycle = $this->cycleService->resolveCycleForInstallDate($fechaInstalacion);
        $preview = $this->cycleService->buildProportionalPreview($fechaInstalacion, $monthlyPrice);
        $igvRate = $this->resolveIgvRate($cycle, $settings);
        $subtotal = (float) $preview['subtotal_proporcional'];
        $igv = round($subtotal * $igvRate, 2);
        $total = round($subtotal + $igv, 2);

        $invoice = Invoice::create([
            'client_id'         => $client->id,
            'billing_cycle_id'  => $cycle->id,
            'installation_id'   => $installation->id,
            'tipo_factura'      => 'proporcional',
            'numero'            => $this->nextProportionalNumber($fechaInstalacion),
            'periodo_inicio'    => $preview['periodo_inicio'],
            'periodo_fin'       => $preview['periodo_fin'],
            'fecha_emision'     => $fechaInstalacion->toDateString(),
            'fecha_limite_pago' => $fechaInstalacion->toDateString(),
            'fecha_corte'       => null,
            'subtotal'          => $subtotal,
            'igv'               => $igv,
            'total'             => $total,
            'moneda'            => $cycle->moneda,
            'estado'            => 'pendiente',
            'observacion'       => 'Primera factura proporcional por instalación',
        ]);

        $client->update([
            'ciclo_facturacion_id'      => $cycle->id,
            'fecha_instalacion'         => $fechaInstalacion->toDateString(),
            'facturacion_activa'        => true,
            'primer_periodo_inicio'     => $preview['periodo_inicio'],
            'primer_periodo_fin'        => $preview['periodo_fin'],
            'primer_monto_proporcional' => $subtotal,
            'primera_factura_generada'  => true,
        ]);

        return $this->formatInvoiceSummary($invoice, $client->fresh(['billingCycle']));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function formatBillingSummary(?Client $client): ?array
    {
        if (! $client || ! $client->primera_factura_generada) {
            return null;
        }

        $invoice = Invoice::query()
            ->where('client_id', $client->id)
            ->where('tipo_factura', 'proporcional')
            ->orderByDesc('id')
            ->first();

        if ($invoice) {
            return $this->formatInvoiceSummary($invoice, $client);
        }

        $client->loadMissing('billingCycle');

        return [
            'ciclo_label'        => $client->billingCycle?->nombre,
            'periodo_label'      => $client->primer_periodo_inicio && $client->primer_periodo_fin
                ? $client->primer_periodo_inicio->format('d/m/Y') . ' - ' . $client->primer_periodo_fin->format('d/m/Y')
                : null,
            'total'              => $client->primer_monto_proporcional ? (float) $client->primer_monto_proporcional : null,
            'estado'             => 'pendiente',
            'tipo_factura'       => 'proporcional',
            'fecha_instalacion'  => $client->fecha_instalacion?->toDateString(),
            'facturacion_activa' => (bool) $client->facturacion_activa,
        ];
    }

    private function formatInvoiceSummary(Invoice $invoice, Client $client): array
    {
        $client->loadMissing('billingCycle');

        return [
            'factura_id'         => $invoice->id,
            'numero'             => $invoice->numero,
            'tipo_factura'       => $invoice->tipo_factura,
            'ciclo_label'        => $client->billingCycle?->nombre ?? $client->billingCycle?->nombre,
            'ciclo_facturacion'  => $client->billingCycle?->codigo,
            'periodo_inicio'     => $invoice->periodo_inicio->toDateString(),
            'periodo_fin'        => $invoice->periodo_fin->toDateString(),
            'periodo_label'      => $invoice->periodo_inicio->format('d/m/Y') . ' - ' . $invoice->periodo_fin->format('d/m/Y'),
            'subtotal'           => (float) $invoice->subtotal,
            'igv'                => (float) $invoice->igv,
            'total'              => (float) $invoice->total,
            'estado'             => $invoice->estado,
            'fecha_instalacion'  => $client->fecha_instalacion?->toDateString(),
            'facturacion_activa' => (bool) $client->facturacion_activa,
        ];
    }

    private function nextProportionalNumber(Carbon $fechaInstalacion): string
    {
        $prefix = 'PROP-' . $fechaInstalacion->format('Ym') . '-';
        $last = Invoice::query()
            ->where('numero', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->value('numero');

        $seq = 1;
        if ($last && preg_match('/-(\d+)$/', $last, $matches)) {
            $seq = (int) $matches[1] + 1;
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

    private function resolveIgvRate(BillingCycle $cycle, BillingSetting $settings): float
    {
        if ($cycle->igv_porcentaje !== null && (float) $cycle->igv_porcentaje > 0) {
            return (float) $cycle->igv_porcentaje / 100;
        }

        return (float) $settings->igv_porcentaje / 100;
    }
}
