<?php

namespace App\Support;

use App\Models\Installation;
use App\Services\PonNetworkAssignmentService;

class InstallationPresenter
{
    /**
     * Representación unificada de una instalación para listados centrales y portal técnico.
     *
     * @return array<string, mixed>|null
     */
    public static function embed(?Installation $installation): ?array
    {
        if (! $installation) {
            return null;
        }

        $tecnico = $installation->relationLoaded('tecnico')
            ? $installation->tecnico
            : ($installation->tecnico ?? $installation->user);

        $wizard = $installation->wizard_data ?? [];

        $finalizedAt = $installation->finalized_at
            ?? (isset($wizard['finalized_at']) ? \Carbon\Carbon::parse($wizard['finalized_at']) : null);

        $finalizedBy = $installation->relationLoaded('finalizedBy') && $installation->finalizedBy
            ? $installation->finalizedBy
            : null;

        if (! $finalizedBy && isset($wizard['finalized_by_id'])) {
            $finalizedBy = (object) [
                'id'   => $wizard['finalized_by_id'],
                'name' => $wizard['finalized_by_nombre'] ?? 'Técnico',
            ];
        }

        return [
            'id'                        => $installation->id,
            'ot_code'                   => $installation->ot_code,
            'fecha'                     => $installation->fechaProgramada()?->toDateString(),
            'fecha_programada'          => $installation->fechaProgramada()?->toDateString(),
            'turno'                     => $installation->turno_instalacion,
            'turno_label'               => Installation::turnoLabel($installation->turno_instalacion),
            'prioridad'                 => $installation->prioridad_instalacion ?? 'normal',
            'prioridad_label'           => Installation::prioridadLabel($installation->prioridad_instalacion),
            'duracion_estimada'         => $installation->duracion_estimada_instalacion,
            'duracion_estimada_label'   => Installation::duracionEstimadaLabel($installation->duracion_estimada_instalacion),
            'referencia_instalacion'    => $installation->referencia_instalacion,
            'observacion_instalacion'   => $installation->observacion_instalacion,
            'hora_inicio'               => $installation->hora_inicio
                ? substr((string) $installation->hora_inicio, 0, 5)
                : null,
            'hora_fin'                  => $installation->hora_fin
                ? substr((string) $installation->hora_fin, 0, 5)
                : null,
            'estado'                    => $installation->estado,
            'estado_label'              => Installation::estadoOperativoLabel($installation->estado),
            'comentario_final'          => $installation->comentario_final,
            'evidencias_campo_at'       => $installation->evidencias_campo_at?->toIso8601String(),
            'rx_onu_dbm'                => $installation->rx_onu_dbm !== null ? (float) $installation->rx_onu_dbm : null,
            'rx_olt_dbm'                => $installation->rx_olt_dbm !== null ? (float) $installation->rx_olt_dbm : null,
            'instalado_at'              => $installation->instalado_at?->toIso8601String(),
            'finalized_at'              => $finalizedAt?->toIso8601String(),
            'finalized_by'              => $finalizedBy ? [
                'id'   => $finalizedBy->id,
                'name' => $finalizedBy->name,
            ] : null,
            'tecnico'                   => $tecnico ? [
                'id'   => $tecnico->id,
                'name' => $tecnico->name,
            ] : null,
            'smartolt'                  => [
                'linked'        => ! empty($installation->smartolt_sn),
                'authorized'    => $installation->smartolt_authorized_at !== null,
                'sn'            => $installation->smartolt_sn,
                'olt_id'        => $installation->smartolt_olt_id,
                'olt_name'      => $installation->smartolt_olt_name,
                'board'         => $installation->smartolt_board,
                'port'          => $installation->smartolt_port,
                'pon_type'      => $installation->smartolt_pon_type,
                'onu_type'      => $installation->smartolt_onu_type,
                'status'        => $installation->smartolt_status,
                'authorized_at' => $installation->smartolt_authorized_at?->toIso8601String(),
            ],
            'network_assignment'        => app(PonNetworkAssignmentService::class)
                ->payloadForInstallation($installation),
        ];
    }
}
