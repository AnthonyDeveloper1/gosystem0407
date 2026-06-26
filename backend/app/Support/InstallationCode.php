<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Installation;

class InstallationCode
{
    public static function generate(Installation $installation): string
    {
        $year = ($installation->created_at ?? now())->year;

        return sprintf(
            'OT-%d-%s',
            $year,
            str_pad((string) $installation->id, 6, '0', STR_PAD_LEFT),
        );
    }

    public static function legacyClientCode(Client $client): string
    {
        return 'INS-' . str_pad((string) $client->id, 5, '0', STR_PAD_LEFT);
    }

    /**
     * @return array{codigo: string, ot_code: string|null}
     */
    public static function resolveForClient(?Installation $installation, Client $client): array
    {
        $otCode = $installation?->ot_code;

        return [
            'codigo'  => $otCode ?? self::legacyClientCode($client),
            'ot_code' => $otCode,
        ];
    }

    /**
     * @return array{codigo: string|null, ot_code: string|null}
     */
    public static function resolveForInstallation(Installation $installation): array
    {
        $client = $installation->relationLoaded('client')
            ? $installation->client
            : $installation->client()->first();

        $otCode = $installation->ot_code;

        return [
            'codigo'  => $otCode ?? ($client ? self::legacyClientCode($client) : null),
            'ot_code' => $otCode,
        ];
    }
}
