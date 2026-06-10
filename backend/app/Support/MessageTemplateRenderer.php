<?php

namespace App\Support;

use Carbon\Carbon;

class MessageTemplateRenderer
{
    public static function sampleVariables(): array
    {
        $today = Carbon::now('America/Lima');
        $dueDate = $today->copy()->addDays(5);

        return [
            '{CLIENTE_NOMBRE}'        => 'Juan Pérez',
            '{CLIENTE_DNI}'           => '12345678',
            '{CLIENTE_CELULAR}'       => '963958116',
            '{DIRECCION}'             => 'Av. Principal 123, Lima',
            '{EMPRESA}'               => 'GO Systems',
            '{SOPORTE_WA}'            => '999888777',
            '{VENDEDORA_NOMBRE}'      => 'María Vendedora',
            '{VENDEDORA_CELULAR}'     => '963958116',
            '{FECHA_INSTALACION}'     => $today->format('d/m/Y'),
            '{TURNO_INSTALACION}'     => 'Mañana',
            '{TECNICO_NOMBRE}'        => 'Carlos Técnico',
            '{ORDEN_INSTALACION_ID}'  => '1001',
            '{FACTURA_ID}'            => 'F-2026-001',
            '{TOTAL}'                 => '89.90',
            '{FECHA_VENCIMIENTO}'     => $dueDate->format('d/m/Y'),
            '{DETALLE_DEUDA}'         => 'Internet 100 Mbps',
            '{TICKET_ID}'             => 'T-4521',
            '{TIPO_TICKET}'           => 'Sin internet',
            '{ESTADO_TICKET}'         => 'Pendiente',
        ];
    }

    public static function render(string $content, ?array $overrides = null): string
    {
        $map = array_merge(self::sampleVariables(), $overrides ?? []);
        $rendered = $content;

        foreach ($map as $token => $value) {
            $rendered = str_replace($token, (string) $value, $rendered);
        }

        return $rendered;
    }
}
