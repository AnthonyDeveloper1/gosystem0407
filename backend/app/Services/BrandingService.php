<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class BrandingService
{
    public const SIDEBAR_COVER_KEY = 'sidebar_cover_path';

    public const LOGIN_TITLE_KEY = 'login_title';

    public const LOGIN_SUBTITLE_KEY = 'login_subtitle';

    public const LOGIN_LOGO_KEY = 'login_logo_path';

    public const LOGIN_BRAND_LOGO_KEY = 'login_brand_logo_path';

    public const ERP_LOGO_KEY = 'erp_logo_path';

    public const PORTAL_LOGO_KEY = 'portal_logo_path';

    public const PWA_ICON_KEY = 'pwa_icon_path';

    public const PWA_ICON_192_KEY = 'pwa_icon_192_path';

    private const DISK = 'public';

    private const SIDEBAR_DIRECTORY = 'branding/sidebar-covers';

    private const LOGIN_LOGO_DIRECTORY = 'branding/login-logos';

    private const LOGIN_BRAND_LOGO_DIRECTORY = 'branding/login-brand-logos';

    private const ERP_LOGO_DIRECTORY = 'branding/erp-logos';

    private const PORTAL_LOGO_DIRECTORY = 'branding/portal-logos';

    private const PWA_ICON_DIRECTORY = 'branding/pwa-icons';

    private const DEFAULT_LOGIN_TITLE = 'Iniciar sesión';

    private const DEFAULT_LOGIN_SUBTITLE = 'Accede a tu panel administrativo';

    public function getSidebarCoverPath(): ?string
    {
        $path = Setting::get(self::SIDEBAR_COVER_KEY);

        if (! $path || ! Storage::disk(self::DISK)->exists($path)) {
            return null;
        }

        return $path;
    }

    public function getSidebarCoverUrl(): ?string
    {
        $path = $this->getSidebarCoverPath();

        if (! $path) {
            return null;
        }

        $updatedAt = Setting::where('key', self::SIDEBAR_COVER_KEY)->value('updated_at');
        $version = $updatedAt ? strtotime((string) $updatedAt) : time();

        return asset('storage/' . ltrim($path, '/')) . '?v=' . $version;
    }

    public function getLoginTitle(): string
    {
        $value = trim((string) Setting::get(self::LOGIN_TITLE_KEY, ''));

        return $value !== '' ? $value : self::DEFAULT_LOGIN_TITLE;
    }

    public function getLoginSubtitle(): string
    {
        $value = trim((string) Setting::get(self::LOGIN_SUBTITLE_KEY, ''));

        return $value !== '' ? $value : self::DEFAULT_LOGIN_SUBTITLE;
    }

    public function getLoginLogoPath(): ?string
    {
        $path = Setting::get(self::LOGIN_LOGO_KEY);

        if (! $path || ! Storage::disk(self::DISK)->exists($path)) {
            return null;
        }

        return $path;
    }

    public function getLoginLogoUrl(): ?string
    {
        return $this->fileUrl(self::LOGIN_LOGO_KEY, $this->getLoginLogoPath());
    }

    public function getLoginBrandLogoPath(): ?string
    {
        return $this->getStoredPath(self::LOGIN_BRAND_LOGO_KEY);
    }

    public function getLoginBrandLogoUrl(): ?string
    {
        return $this->fileUrl(self::LOGIN_BRAND_LOGO_KEY, $this->getLoginBrandLogoPath());
    }

    public function getErpLogoPath(): ?string
    {
        return $this->getStoredPath(self::ERP_LOGO_KEY);
    }

    public function getErpLogoUrl(): ?string
    {
        return $this->fileUrl(self::ERP_LOGO_KEY, $this->getErpLogoPath());
    }

    public function getPortalLogoPath(): ?string
    {
        return $this->getStoredPath(self::PORTAL_LOGO_KEY);
    }

    public function getPortalLogoUrl(): ?string
    {
        return $this->fileUrl(self::PORTAL_LOGO_KEY, $this->getPortalLogoPath());
    }

    public function getPwaIconPath(): ?string
    {
        return $this->getStoredPath(self::PWA_ICON_KEY);
    }

    public function getPwaIconUrl(): ?string
    {
        return $this->fileUrl(self::PWA_ICON_KEY, $this->getPwaIconPath());
    }

    public function getPwaIcon192Path(): ?string
    {
        return $this->getStoredPath(self::PWA_ICON_192_KEY);
    }

    public function getPwaIcon192Url(): ?string
    {
        return $this->fileUrl(self::PWA_ICON_192_KEY, $this->getPwaIcon192Path());
    }

    /**
     * URL relativa para manifest PWA (misma origen en celular y producción).
     */
    public function getPwaIconManifestUrl(): ?string
    {
        return $this->manifestFileUrl(self::PWA_ICON_KEY, $this->getPwaIconPath());
    }

    public function getPwaIcon192ManifestUrl(): ?string
    {
        return $this->manifestFileUrl(self::PWA_ICON_192_KEY, $this->getPwaIcon192Path());
    }

    public function hasPwaIcon(): bool
    {
        return $this->getPwaIconPath() !== null;
    }

    /**
     * Íconos para manifest PWA (192/512, tipos MIME correctos, fallback si falta PWA dedicado).
     *
     * @return list<array{src: string, sizes: string, type: string, purpose: string}>
     */
    public function buildManifestIcons(): array
    {
        $icons = [];
        $icon192 = $this->getPwaIcon192ManifestUrl();
        $icon512 = $this->getPwaIconManifestUrl();
        $path192 = $this->getPwaIcon192Path();
        $path512 = $this->getPwaIconPath();

        if ($icon192 && $path192) {
            $icons[] = [
                'src'     => $icon192,
                'sizes'   => '192x192',
                'type'    => $this->manifestIconType($path192),
                'purpose' => 'any',
            ];
        }

        if ($icon512 && $path512) {
            $type = $this->manifestIconType($path512);
            $icons[] = [
                'src'     => $icon512,
                'sizes'   => '512x512',
                'type'    => $type,
                'purpose' => 'any',
            ];
            $icons[] = [
                'src'     => $icon512,
                'sizes'   => '512x512',
                'type'    => $type,
                'purpose' => 'maskable',
            ];
        } elseif ($icon192 && $path192) {
            $icons[] = [
                'src'     => $icon192,
                'sizes'   => '512x512',
                'type'    => $this->manifestIconType($path192),
                'purpose' => 'any',
            ];
        }

        if ($icons !== []) {
            return $icons;
        }

        foreach ([
            [self::LOGIN_BRAND_LOGO_KEY, $this->getLoginBrandLogoPath()],
            [self::LOGIN_LOGO_KEY, $this->getLoginLogoPath()],
        ] as [$key, $path]) {
            if (! $path) {
                continue;
            }

            $url = $this->manifestFileUrl($key, $path);
            if (! $url) {
                continue;
            }

            $type = $this->manifestIconType($path);
            $icons[] = ['src' => $url, 'sizes' => '192x192', 'type' => $type, 'purpose' => 'any'];
            $icons[] = ['src' => $url, 'sizes' => '512x512', 'type' => $type, 'purpose' => 'any'];

            break;
        }

        return $icons;
    }

    public function toPublicArray(): array
    {
        return [
            'sidebar_cover_path' => $this->getSidebarCoverPath(),
            'sidebar_cover_url'  => $this->getSidebarCoverUrl(),
            'login_title'        => $this->getLoginTitle(),
            'login_subtitle'     => $this->getLoginSubtitle(),
            'login_logo_path'       => $this->getLoginLogoPath(),
            'login_logo_url'        => $this->getLoginLogoUrl(),
            'login_brand_logo_path' => $this->getLoginBrandLogoPath(),
            'login_brand_logo_url'  => $this->getLoginBrandLogoUrl(),
            'erp_logo_path'         => $this->getErpLogoPath(),
            'erp_logo_url'       => $this->getErpLogoUrl(),
            'portal_logo_path'   => $this->getPortalLogoPath(),
            'portal_logo_url'    => $this->getPortalLogoUrl(),
            'pwa_icon_path'      => $this->getPwaIconPath(),
            'pwa_icon_url'       => $this->getPwaIconUrl(),
            'pwa_icon_192_path'  => $this->getPwaIcon192Path(),
            'pwa_icon_192_url'   => $this->getPwaIcon192Url(),
            'pwa_ready'          => $this->hasPwaIcon(),
        ];
    }

    public function updateLoginBranding(string $title, string $subtitle): array
    {
        Setting::set(self::LOGIN_TITLE_KEY, trim($title));
        Setting::set(self::LOGIN_SUBTITLE_KEY, trim($subtitle));

        return $this->toPublicArray();
    }

    public function storeLoginLogo(UploadedFile $file): array
    {
        return $this->storeBrandingFile($file, self::LOGIN_LOGO_KEY, self::LOGIN_LOGO_DIRECTORY, 'login-form-logo');
    }

    public function removeLoginLogo(): array
    {
        return $this->removeBrandingFile(self::LOGIN_LOGO_KEY, $this->getLoginLogoPath());
    }

    public function storeLoginBrandLogo(UploadedFile $file): array
    {
        return $this->storeBrandingFile($file, self::LOGIN_BRAND_LOGO_KEY, self::LOGIN_BRAND_LOGO_DIRECTORY, 'login-brand-logo');
    }

    public function removeLoginBrandLogo(): array
    {
        return $this->removeBrandingFile(self::LOGIN_BRAND_LOGO_KEY, $this->getLoginBrandLogoPath());
    }

    public function storeErpLogo(UploadedFile $file): array
    {
        return $this->storeBrandingFile($file, self::ERP_LOGO_KEY, self::ERP_LOGO_DIRECTORY, 'erp-logo');
    }

    public function removeErpLogo(): array
    {
        return $this->removeBrandingFile(self::ERP_LOGO_KEY, $this->getErpLogoPath());
    }

    public function storePortalLogo(UploadedFile $file): array
    {
        return $this->storeBrandingFile($file, self::PORTAL_LOGO_KEY, self::PORTAL_LOGO_DIRECTORY, 'portal-logo');
    }

    public function removePortalLogo(): array
    {
        return $this->removeBrandingFile(self::PORTAL_LOGO_KEY, $this->getPortalLogoPath());
    }

    public function storePwaIcon(UploadedFile $file): array
    {
        $this->deletePwaIconFiles();

        if (! extension_loaded('gd')) {
            $this->storeBrandingFile($file, self::PWA_ICON_KEY, self::PWA_ICON_DIRECTORY, 'pwa-icon');
            Setting::set(self::PWA_ICON_192_KEY, Setting::get(self::PWA_ICON_KEY));

            return $this->toPublicArray();
        }

        $timestamp = now()->format('YmdHis');
        $path512 = self::PWA_ICON_DIRECTORY . '/pwa-icon-512-' . $timestamp . '.png';
        $path192 = self::PWA_ICON_DIRECTORY . '/pwa-icon-192-' . $timestamp . '.png';

        $this->generatePwaIconVariants($file, $path512, $path192);

        Setting::set(self::PWA_ICON_KEY, $path512);
        Setting::set(self::PWA_ICON_192_KEY, $path192);

        return $this->toPublicArray();
    }

    public function removePwaIcon(): array
    {
        $this->deletePwaIconFiles();
        Setting::set(self::PWA_ICON_KEY, '');
        Setting::set(self::PWA_ICON_192_KEY, '');

        return $this->toPublicArray();
    }

    public function storeSidebarCover(UploadedFile $file): array
    {
        $this->deleteStoredFile($this->getSidebarCoverPath());

        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'jpg');
        $filename = 'sidebar-cover-' . now()->format('YmdHis') . '.' . $extension;
        $path = $file->storeAs(self::SIDEBAR_DIRECTORY, $filename, self::DISK);

        Setting::set(self::SIDEBAR_COVER_KEY, $path);

        return $this->toPublicArray();
    }

    public function removeSidebarCover(): array
    {
        $this->deleteStoredFile($this->getSidebarCoverPath());
        Setting::set(self::SIDEBAR_COVER_KEY, '');

        return $this->toPublicArray();
    }

    private function getStoredPath(string $key): ?string
    {
        $path = Setting::get($key);

        if (! $path || ! Storage::disk(self::DISK)->exists($path)) {
            return null;
        }

        return $path;
    }

    private function fileUrl(string $key, ?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        $updatedAt = Setting::where('key', $key)->value('updated_at');
        $version = $updatedAt ? strtotime((string) $updatedAt) : time();

        return asset('storage/' . ltrim($path, '/')) . '?v=' . $version;
    }

    private function manifestFileUrl(string $key, ?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        $updatedAt = Setting::where('key', $key)->value('updated_at');
        $version = $updatedAt ? strtotime((string) $updatedAt) : time();

        return '/storage/' . ltrim($path, '/') . '?v=' . $version;
    }

    private function manifestIconType(string $path): string
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            default => 'image/png',
        };
    }

    private function storeBrandingFile(UploadedFile $file, string $key, string $directory, string $prefix): array
    {
        $this->deleteStoredFile(Setting::get($key));

        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'png');
        $filename = $prefix . '-' . now()->format('YmdHis') . '.' . $extension;
        $path = $file->storeAs($directory, $filename, self::DISK);

        Setting::set($key, $path);

        return $this->toPublicArray();
    }

    private function removeBrandingFile(string $key, ?string $path): array
    {
        $this->deleteStoredFile($path);
        Setting::set($key, '');

        return $this->toPublicArray();
    }

    private function deleteStoredFile(?string $path): void
    {
        if (! $path) {
            return;
        }

        if (Storage::disk(self::DISK)->exists($path)) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    private function deletePwaIconFiles(): void
    {
        $this->deleteStoredFile($this->getPwaIconPath());
        $this->deleteStoredFile($this->getPwaIcon192Path());
    }

    private function generatePwaIconVariants(UploadedFile $file, string $path512, string $path192): void
    {
        $source = $this->createImageFromUpload($file);
        if (! $source) {
            throw new \RuntimeException('No se pudo procesar la imagen del ícono PWA.');
        }

        $width = imagesx($source);
        $height = imagesy($source);

        $icon512 = $this->resizeSquareImage($source, $width, $height, 512);
        $icon192 = $this->resizeSquareImage($source, $width, $height, 192);

        imagedestroy($source);

        Storage::disk(self::DISK)->makeDirectory(self::PWA_ICON_DIRECTORY);

        $absolute512 = Storage::disk(self::DISK)->path($path512);
        $absolute192 = Storage::disk(self::DISK)->path($path192);

        imagepng($icon512, $absolute512);
        imagepng($icon192, $absolute192);

        imagedestroy($icon512);
        imagedestroy($icon192);
    }

    private function createImageFromUpload(UploadedFile $file): ?\GdImage
    {
        $mime = strtolower((string) $file->getMimeType());
        $path = $file->getRealPath();

        if (! $path) {
            return null;
        }

        return match ($mime) {
            'image/jpeg', 'image/jpg' => imagecreatefromjpeg($path) ?: null,
            'image/png' => imagecreatefrompng($path) ?: null,
            'image/webp' => function_exists('imagecreatefromwebp') ? (imagecreatefromwebp($path) ?: null) : null,
            default => null,
        };
    }

    private function resizeSquareImage(\GdImage $source, int $width, int $height, int $size): \GdImage
    {
        $canvas = imagecreatetruecolor($size, $size);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefilledrectangle($canvas, 0, 0, $size, $size, $transparent);

        $scale = min($size / max($width, 1), $size / max($height, 1));
        $targetWidth = (int) round($width * $scale);
        $targetHeight = (int) round($height * $scale);
        $offsetX = (int) round(($size - $targetWidth) / 2);
        $offsetY = (int) round(($size - $targetHeight) / 2);

        imagecopyresampled(
            $canvas,
            $source,
            $offsetX,
            $offsetY,
            0,
            0,
            $targetWidth,
            $targetHeight,
            $width,
            $height,
        );

        return $canvas;
    }
}
