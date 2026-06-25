<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientEvidence;
use App\Models\Prospect;
use App\Models\ProspectEvidence;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ClientEvidenceImageService
{
    private const MAIN_MAX = 1280;
    private const THUMB_MAX = 300;
    private const MAIN_QUALITY = 72;
    private const THUMB_QUALITY = 70;
    public const STORAGE_DIR = 'evidencias/clientes';

    public static function canProcessImages(): bool
    {
        if (extension_loaded('imagick')) {
            return true;
        }

        return extension_loaded('gd')
            && function_exists('imagecreatefromjpeg')
            && function_exists('imagecreatefrompng')
            && function_exists('imagewebp');
    }

    /**
     * @return array{main_path: string, thumb_path: string, width: int, height: int, size_bytes: int, mime_type: string, file_name: string}
     */
    public function processAndStore(UploadedFile $file, Client $client): array
    {
        return $this->processAndStoreInDirectory($file, self::STORAGE_DIR, "evidencia-{$client->id}");
    }

    public function processAndStoreForProspect(UploadedFile $file, Prospect $prospect): array
    {
        return $this->processAndStoreInDirectory($file, 'evidencias/prospectos', "prospecto-{$prospect->id}");
    }

    /**
     * @return array{main_path: string, thumb_path: string, width: int, height: int, size_bytes: int, mime_type: string, file_name: string}
     */
    private function processAndStoreInDirectory(UploadedFile $file, string $storageDir, string $namePrefix): array
    {
        if (! self::canProcessImages()) {
            throw new RuntimeException(
                'No se pudo procesar la imagen porque el servidor no tiene GD/Imagick habilitado.'
            );
        }

        $this->assertValidImage($file);

        $uuid = Str::uuid()->toString();
        $baseName = "{$namePrefix}-{$uuid}";
        $thumbName = "thumb-{$namePrefix}-{$uuid}";
        $relativeMain = "{$storageDir}/{$baseName}.webp";
        $relativeThumb = "{$storageDir}/{$thumbName}.webp";

        Storage::disk('public')->makeDirectory($storageDir);

        $tempPath = $file->getRealPath() ?: $file->path();
        $imageInfo = @getimagesize($tempPath);
        if ($imageInfo === false) {
            throw new RuntimeException('El archivo no es una imagen válida.');
        }

        if (extension_loaded('imagick')) {
            [$width, $height, $sizeBytes] = $this->processWithImagick(
                $tempPath,
                Storage::disk('public')->path($relativeMain),
                Storage::disk('public')->path($relativeThumb)
            );
        } else {
            [$width, $height, $sizeBytes] = $this->processWithGd(
                $tempPath,
                $imageInfo[2],
                Storage::disk('public')->path($relativeMain),
                Storage::disk('public')->path($relativeThumb)
            );
        }

        return [
            'main_path'   => $relativeMain,
            'thumb_path'  => $relativeThumb,
            'width'       => $width,
            'height'      => $height,
            'size_bytes'  => $sizeBytes,
            'mime_type'   => 'image/webp',
            'file_name'   => "{$baseName}.webp",
        ];
    }

    public function deleteFiles(ClientEvidence $evidence): void
    {
        foreach ([$evidence->file_url, $evidence->thumbnail_url] as $url) {
            if (! $url) {
                continue;
            }
            $path = $this->urlToStoragePath($url);
            if ($path && Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);
            }
        }
    }

    public function deleteProspectEvidenceFiles(ProspectEvidence $evidence): void
    {
        foreach ([$evidence->file_url, $evidence->thumbnail_url] as $url) {
            if (! $url) {
                continue;
            }
            $path = $this->urlToStoragePath($url);
            if ($path && Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);
            }
        }
    }

    public function publicUrl(string $storagePath): string
    {
        return asset('storage/' . ltrim($storagePath, '/'));
    }

    private function urlToStoragePath(string $url): ?string
    {
        $prefix = '/storage/';
        $pos = strpos($url, $prefix);
        if ($pos === false) {
            return null;
        }

        return ltrim(substr($url, $pos + strlen($prefix)), '/');
    }

    private function assertValidImage(UploadedFile $file): void
    {
        if ($file->getSize() > ClientEvidence::MAX_UPLOAD_BYTES) {
            throw new RuntimeException('La imagen es demasiado pesada. Máximo permitido 8 MB.');
        }

        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
        $mime = $file->getMimeType();
        if (! in_array($mime, $allowedMimes, true)) {
            throw new RuntimeException('Solo se permiten imágenes JPG, PNG o WebP.');
        }

        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            throw new RuntimeException('Extensión de archivo no permitida.');
        }

        if (@getimagesize($file->getRealPath() ?: $file->path()) === false) {
            throw new RuntimeException('El archivo no es una imagen válida.');
        }
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function processWithGd(string $source, int $type, string $mainDest, string $thumbDest): array
    {
        $src = $this->loadGdImage($source, $type);
        if (! $src) {
            throw new RuntimeException('No se pudo leer la imagen.');
        }

        $srcW = imagesx($src);
        $srcH = imagesy($src);

        $main = $this->resizeGd($src, $srcW, $srcH, self::MAIN_MAX);
        if (! imagewebp($main, $mainDest, self::MAIN_QUALITY)) {
            imagedestroy($main);
            imagedestroy($src);
            throw new RuntimeException('No se pudo guardar la imagen optimizada.');
        }
        $mainW = imagesx($main);
        $mainH = imagesy($main);
        imagedestroy($main);

        $src2 = $this->loadGdImage($source, $type);
        $thumb = $this->resizeGd($src2, $srcW, $srcH, self::THUMB_MAX);
        imagewebp($thumb, $thumbDest, self::THUMB_QUALITY);
        imagedestroy($thumb);
        imagedestroy($src2);
        imagedestroy($src);

        return [$mainW, $mainH, (int) filesize($mainDest)];
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function processWithImagick(string $source, string $mainDest, string $thumbDest): array
    {
        $img = new \Imagick($source);
        $img->autoOrient();

        $main = clone $img;
        $main->setImageFormat('webp');
        $main->setImageCompressionQuality(self::MAIN_QUALITY);
        $main->thumbnailImage(self::MAIN_MAX, self::MAIN_MAX, true);
        $main->writeImage($mainDest);
        $mainW = $main->getImageWidth();
        $mainH = $main->getImageHeight();
        $main->destroy();

        $thumb = clone $img;
        $thumb->setImageFormat('webp');
        $thumb->setImageCompressionQuality(self::THUMB_QUALITY);
        $thumb->thumbnailImage(self::THUMB_MAX, self::THUMB_MAX, true);
        $thumb->writeImage($thumbDest);
        $thumb->destroy();
        $img->destroy();

        return [$mainW, $mainH, (int) filesize($mainDest)];
    }

    private function loadGdImage(string $path, int $type): \GdImage|false
    {
        return match ($type) {
            IMAGETYPE_JPEG => imagecreatefromjpeg($path),
            IMAGETYPE_PNG  => imagecreatefrompng($path),
            IMAGETYPE_WEBP => imagecreatefromwebp($path),
            default        => false,
        };
    }

    private function resizeGd(\GdImage $src, int $srcW, int $srcH, int $max): \GdImage
    {
        $ratio = min($max / $srcW, $max / $srcH, 1);
        $newW = max(1, (int) round($srcW * $ratio));
        $newH = max(1, (int) round($srcH * $ratio));

        $dst = imagecreatetruecolor($newW, $newH);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefill($dst, 0, 0, $transparent);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $srcW, $srcH);

        return $dst;
    }
}
