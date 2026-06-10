<?php

namespace App\Services;

use App\Models\Installation;
use App\Models\Invoice;
use App\Models\Prospect;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class SalesRiskClientService
{
    public function forVendedora(User $user): array
    {
        if (! $user->isVendedora()) {
            return [
                'total'              => 0,
                'total_risk_clients' => 0,
                'items'              => [],
            ];
        }

        $cutoff = Carbon::now()->subMonths(3)->startOfDay();
        $today = Carbon::today();

        $prospects = Prospect::query()
            ->where('registered_by_id', $user->id)
            ->whereNotNull('client_id')
            ->with([
                'plan:id,nombre',
                'client.pppoePlan:id,nombre',
                'client.invoices' => fn ($q) => $q
                    ->whereIn('estado', ['pendiente', 'cortada'])
                    ->orderBy('fecha_limite_pago'),
                'client.installations' => fn ($q) => $q
                    ->whereIn('estado', Installation::ESTADOS_ALTA_CLIENTE_ACTIVO)
                    ->orderByDesc('finalized_at')
                    ->orderByDesc('instalado_at'),
            ])
            ->orderByDesc('updated_at')
            ->get();

        $items = $prospects
            ->filter(fn (Prospect $prospect) => $this->isInstalled($prospect))
            ->map(function (Prospect $prospect) use ($cutoff, $today) {
                $fechaInstalacion = $this->resolveInstallationDate($prospect);
                if (! $fechaInstalacion || $fechaInstalacion->lt($cutoff)) {
                    return null;
                }

                $invoice = $this->pickRiskInvoice($prospect->client?->invoices ?? collect());
                if (! $invoice) {
                    return null;
                }

                return $this->formatItem($prospect, $fechaInstalacion, $invoice, $today);
            })
            ->filter()
            ->sortByDesc('dias_vencido')
            ->values()
            ->all();

        $total = count($items);

        return [
            'total'              => $total,
            'total_risk_clients' => $total,
            'items'              => $items,
        ];
    }

    private function isInstalled(Prospect $prospect): bool
    {
        if (in_array($prospect->estado, ['instalado', 'finalizado'], true)) {
            return true;
        }

        $client = $prospect->client;
        if (! $client) {
            return false;
        }

        if ($client->fecha_instalacion) {
            return true;
        }

        return ($prospect->client->installations ?? collect())->isNotEmpty();
    }

    private function resolveInstallationDate(Prospect $prospect): ?Carbon
    {
        $client = $prospect->client;
        if (! $client) {
            return null;
        }

        if ($client->fecha_instalacion) {
            return Carbon::parse($client->fecha_instalacion)->startOfDay();
        }

        $installation = ($client->installations ?? collect())->first();
        if (! $installation) {
            return null;
        }

        $raw = $installation->finalized_at ?? $installation->instalado_at;

        return $raw ? Carbon::parse($raw)->startOfDay() : null;
    }

    private function pickRiskInvoice(Collection $invoices): ?Invoice
    {
        return $invoices
            ->filter(fn (Invoice $invoice) => in_array($invoice->estado, ['pendiente', 'cortada'], true))
            ->sortBy('fecha_limite_pago')
            ->first();
    }

    private function formatItem(
        Prospect $prospect,
        Carbon $fechaInstalacion,
        Invoice $invoice,
        Carbon $today,
    ): array {
        $client = $prospect->client;
        $displayEstado = $this->resolveInvoiceDisplayEstado($invoice, $today);
        $diasVencido = 0;

        if ($invoice->estado === 'pendiente' && $invoice->fecha_limite_pago->lt($today)) {
            $diasVencido = (int) $invoice->fecha_limite_pago->diffInDays($today);
        }

        $mesPermanencia = min(3, $fechaInstalacion->diffInMonths($today) + 1);

        $clientName = trim($client->nombres . ' ' . ($client->apellidos ?? ''));

        return [
            'client_id'           => $client->id,
            'prospect_id'         => $prospect->id,
            'client_name'         => $clientName,
            'cliente'             => $clientName,
            'telefono'            => $client->telefono_1 ?? $prospect->celular,
            'zona'                => $prospect->zona,
            'plan'                => $client->pppoePlan?->nombre ?? $prospect->plan?->nombre,
            'fecha_instalacion'   => $fechaInstalacion->toDateString(),
            'mes_permanencia'     => $mesPermanencia,
            'invoice_status'      => $displayEstado,
            'estado_factura'      => $displayEstado,
            'pending_amount'      => (float) $invoice->total,
            'monto_pendiente'     => (float) $invoice->total,
            'overdue_days'        => $diasVencido,
            'dias_vencido'        => $diasVencido,
        ];
    }

    private function resolveInvoiceDisplayEstado(Invoice $invoice, Carbon $today): string
    {
        if ($invoice->estado === 'pendiente' && $invoice->fecha_limite_pago->lt($today)) {
            return 'Vencida';
        }

        return match ($invoice->estado) {
            'pendiente' => 'Pendiente',
            'cortada'   => 'Cortada',
            default     => ucfirst($invoice->estado),
        };
    }
}
