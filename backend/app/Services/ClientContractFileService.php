<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientContract;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ClientContractFileService
{
    public const STORAGE_DIR = 'contratos/clientes';

    public function store(UploadedFile $file, Client $client): array
    {
        if ($file->getSize() > ClientContract::MAX_UPLOAD_BYTES) {
            throw new RuntimeException('El archivo supera el máximo de 10 MB.');
        }

        $mime = $file->getMimeType() ?: 'application/octet-stream';
        $allowed = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];
        if (! in_array($mime, $allowed, true)) {
            throw new RuntimeException('Formato no permitido. Use PDF, JPG, PNG o WebP.');
        }

        $ext = match ($mime) {
            'application/pdf' => 'pdf',
            'image/png'       => 'png',
            'image/webp'      => 'webp',
            default           => 'jpg',
        };

        $baseName = 'contrato-' . $client->id . '-' . Str::uuid();
        $path = self::STORAGE_DIR . "/{$baseName}.{$ext}";

        Storage::disk('public')->makeDirectory(self::STORAGE_DIR);
        Storage::disk('public')->putFileAs(self::STORAGE_DIR, $file, "{$baseName}.{$ext}");

        return [
            'file_url'   => $this->publicUrl($path),
            'file_name'  => $file->getClientOriginalName() ?: "{$baseName}.{$ext}",
            'mime_type'  => $mime,
            'size_bytes' => (int) $file->getSize(),
        ];
    }

    public function deleteFiles(ClientContract $contract): void
    {
        $path = $this->storagePathFromUrl($contract->file_url);
        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    public function publicUrl(string $path): string
    {
        return Storage::disk('public')->url($path);
    }

    private function storagePathFromUrl(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        $marker = '/storage/';
        $pos = strpos($url, $marker);
        if ($pos === false) {
            return null;
        }

        return ltrim(substr($url, $pos + strlen($marker)), '/');
    }
}
