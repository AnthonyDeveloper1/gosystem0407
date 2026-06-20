<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Installation;
use Illuminate\Database\Eloquent\Builder;

class InstallationBucket
{
    public const BUCKETS = [
        'solicitudes',
        'programadas',
        'asignadas',
        'en-proceso',
        'finalizadas',
        'canceladas',
    ];

    public static function normalize(?string $bucket): string
    {
        $bucket = $bucket ?: 'solicitudes';

        return in_array($bucket, self::BUCKETS, true) ? $bucket : 'solicitudes';
    }

    public static function displayLabel(Client $client, ?Installation $installation): string
    {
        if ($client->estado === 'rechazada') {
            return 'Rechazada';
        }

        if ($client->estado === 'cancelada') {
            return 'Cancelada';
        }

        if ($installation && in_array($installation->estado, [
            'pendiente', 'en_camino', 'en_proceso', 'observado', 'finalizado', 'completado',
        ], true)) {
            return Installation::estadoOperativoLabel($installation->estado);
        }

        if (in_array($client->estado, ['instalada', 'activo'], true)) {
            return 'Instalada';
        }

        if ($client->estado === 'programada') {
            return 'Programada';
        }

        if (
            $installation
            && $installation->fechaProgramada()
            && $client->estado === 'pendiente_instalacion'
        ) {
            return 'Programada';
        }

        return 'Pendiente';
    }

    public static function matches(Client $client, ?Installation $installation, string $bucket): bool
    {
        $bucket = self::normalize($bucket);
        $label = self::displayLabel($client, $installation);

        return match ($bucket) {
            'solicitudes'  => in_array($label, ['Pendiente', 'Programada'], true),
            'programadas'  => $label === 'Programada',
            'asignadas'    => $installation
                && $installation->tecnico_id !== null
                && $installation->estado === 'pendiente',
            'en-proceso'   => in_array($label, ['En camino', 'En proceso', 'Observado'], true),
            'finalizadas'  => in_array($label, ['Finalizado', 'Completada', 'Instalada'], true),
            'canceladas'   => in_array($label, ['Rechazada', 'Cancelada'], true),
            default        => true,
        };
    }

    public static function scopeIndexQuery(Builder $query, string $bucket): Builder
    {
        $bucket = self::normalize($bucket);

        if ($bucket === 'canceladas') {
            return $query->whereIn('estado', ['cancelada', 'rechazada']);
        }

        if ($bucket === 'finalizadas') {
            return $query->where(function (Builder $q) {
                $q->whereIn('estado', ['instalada', 'activo'])
                    ->orWhereHas('installations', function (Builder $install) {
                        $install->whereIn('estado', ['finalizado', 'completado'])
                            ->whereRaw(
                                'installations.id = (SELECT MAX(i2.id) FROM installations i2 WHERE i2.client_id = installations.client_id)'
                            );
                    });
            });
        }

        return $query->where(function (Builder $q) {
            $q->whereIn('estado', [
                'pendiente_instalacion',
                'programada',
                'en_proceso',
                'instalada',
                'activo',
            ])->orWhereHas('installations', function (Builder $install) {
                $install->whereNotIn('estado', ['completado']);
            });
        });
    }
}
