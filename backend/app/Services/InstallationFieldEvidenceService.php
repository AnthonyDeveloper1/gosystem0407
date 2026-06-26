<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientEvidence;
use App\Models\Installation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class InstallationFieldEvidenceService
{
    public const REQUIRED_PHOTO_TYPES = [
        'INSTALACION_FACHADA',
        'INSTALACION_CTO',
    ];

    public function __construct(
        private readonly InstallationService $installations,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function statusForClient(Client $client): array
    {
        $installation = $client->installations()->latest('id')->first();
        $typesPresent = ClientEvidence::query()
            ->where('client_id', $client->id)
            ->whereIn('type', self::REQUIRED_PHOTO_TYPES)
            ->pluck('type')
            ->unique()
            ->all();

        $hasFachada = in_array('INSTALACION_FACHADA', $typesPresent, true);
        $hasCto = in_array('INSTALACION_CTO', $typesPresent, true);
        $hasGps = $this->hasGps($client, $installation);
        $markedComplete = $installation?->evidencias_campo_at !== null;

        return [
            'evidencias_campo_at' => $installation?->evidencias_campo_at?->toIso8601String(),
            'marked_complete'     => $markedComplete,
            'ready_for_onu'       => $markedComplete || ($hasFachada && $hasCto && $hasGps),
            'checks'              => [
                'fachada' => [
                    'ok'    => $hasFachada,
                    'label' => 'Foto fachada',
                ],
                'cto' => [
                    'ok'    => $hasCto,
                    'label' => 'Foto caja / CTO',
                ],
                'gps' => [
                    'ok'       => $hasGps,
                    'label'    => 'Ubicación GPS',
                    'latitud'  => $client->latitud ?? $installation?->latitud_instalacion,
                    'longitud' => $client->longitud ?? $installation?->longitud_instalacion,
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function complete(Client $client, User $technician, array $data): array
    {
        $this->installations->assertCanAccessClient($client, $technician);

        $status = $this->statusForClient($client);
        if (! ($status['checks']['fachada']['ok'] ?? false)) {
            throw new RuntimeException('Suba la foto de fachada antes de continuar.');
        }
        if (! ($status['checks']['cto']['ok'] ?? false)) {
            throw new RuntimeException('Suba la foto de caja / CTO antes de continuar.');
        }

        $lat = $data['latitud'] ?? null;
        $lng = $data['longitud'] ?? null;
        if ($lat === null || $lng === null || $lat === '' || $lng === '') {
            throw new RuntimeException('Marque la ubicación GPS del domicilio.');
        }

        return DB::transaction(function () use ($client, $lat, $lng) {
            $installation = $client->installations()->latest('id')->first();
            if (! $installation) {
                throw new RuntimeException('No hay instalación asociada.');
            }

            $client->update([
                'latitud'  => $lat,
                'longitud' => $lng,
            ]);

            $installation->update([
                'latitud_instalacion'  => $lat,
                'longitud_instalacion' => $lng,
                'evidencias_campo_at'  => now(),
            ]);

            return $this->statusForClient($client->fresh());
        });
    }

    private function hasGps(Client $client, ?Installation $installation): bool
    {
        $lat = $client->latitud ?? $installation?->latitud_instalacion;
        $lng = $client->longitud ?? $installation?->longitud_instalacion;

        return $lat !== null && $lat !== '' && $lng !== null && $lng !== '';
    }
}
