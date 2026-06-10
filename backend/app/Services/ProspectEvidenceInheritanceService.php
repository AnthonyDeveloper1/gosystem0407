<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientEvidence;
use App\Models\Prospect;
use App\Models\ProspectEvidence;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProspectEvidenceInheritanceService
{
    private const INHERIT_TYPES = [
        'REGISTRO_FACHADA',
        'RECIBO_AGUA_LUZ',
    ];

    public function __construct(
        private readonly ClientEvidenceImageService $imageService,
    ) {}

    /**
     * Copia evidencias comerciales del prospecto al cliente (sin borrar las del prospecto).
     *
     * @return string[] Tipos copiados
     */
    public function inheritToClient(Prospect $prospect, Client $client): array
    {
        $prospect->loadMissing('evidence');
        $copied = [];

        foreach ($prospect->evidence as $prospectEvidence) {
            if (! in_array($prospectEvidence->type, self::INHERIT_TYPES, true)) {
                continue;
            }

            $alreadyExists = ClientEvidence::query()
                ->where('client_id', $client->id)
                ->where('type', $prospectEvidence->type)
                ->where('origin', 'REGISTRO')
                ->exists();

            if ($alreadyExists) {
                continue;
            }

            $paths = $this->copyStoredFiles($prospectEvidence, $client);
            if (! $paths) {
                continue;
            }

            ClientEvidence::create([
                'client_id'      => $client->id,
                'type'           => $prospectEvidence->type,
                'title'          => $prospectEvidence->title ?: ProspectEvidence::typeLabel($prospectEvidence->type),
                'description'    => 'Heredada del prospecto #' . $prospect->id,
                'file_url'       => $this->imageService->publicUrl($paths['main_path']),
                'thumbnail_url'  => $paths['thumb_path']
                    ? $this->imageService->publicUrl($paths['thumb_path'])
                    : null,
                'file_name'      => $paths['file_name'],
                'mime_type'      => $prospectEvidence->mime_type ?: 'image/webp',
                'size_bytes'     => $prospectEvidence->size_bytes,
                'width'          => $prospectEvidence->width,
                'height'         => $prospectEvidence->height,
                'origin'         => 'REGISTRO',
                'created_by_id'  => $prospectEvidence->created_by_id,
            ]);

            $copied[] = $prospectEvidence->type;
        }

        return $copied;
    }

    /**
     * @return array{main_path: string, thumb_path: ?string, file_name: string}|null
     */
    private function copyStoredFiles(ProspectEvidence $evidence, Client $client): ?array
    {
        $sourceMain = $this->storagePathFromUrl($evidence->file_url);
        if (! $sourceMain || ! Storage::disk('public')->exists($sourceMain)) {
            return null;
        }

        $uuid = Str::uuid()->toString();
        $baseName = "evidencia-{$client->id}-{$uuid}";
        $thumbName = "thumb-evidencia-{$client->id}-{$uuid}";
        $destMain = ClientEvidenceImageService::STORAGE_DIR . "/{$baseName}.webp";
        $destThumb = ClientEvidenceImageService::STORAGE_DIR . "/{$thumbName}.webp";

        Storage::disk('public')->makeDirectory(ClientEvidenceImageService::STORAGE_DIR);
        Storage::disk('public')->copy($sourceMain, $destMain);

        $sourceThumb = $this->storagePathFromUrl($evidence->thumbnail_url);
        $thumbCopied = false;
        if ($sourceThumb && Storage::disk('public')->exists($sourceThumb)) {
            Storage::disk('public')->copy($sourceThumb, $destThumb);
            $thumbCopied = true;
        }

        return [
            'main_path'  => $destMain,
            'thumb_path' => $thumbCopied ? $destThumb : null,
            'file_name'  => "{$baseName}.webp",
        ];
    }

    private function storagePathFromUrl(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        $prefix = '/storage/';
        $pos = strpos($url, $prefix);
        if ($pos === false) {
            return null;
        }

        return ltrim(substr($url, $pos + strlen($prefix)), '/');
    }
}
