<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class BrandingService
{
    public const SIDEBAR_COVER_KEY = 'sidebar_cover_path';

    private const DISK = 'public';

    private const DIRECTORY = 'branding/sidebar-covers';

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

    public function toPublicArray(): array
    {
        return [
            'sidebar_cover_path' => $this->getSidebarCoverPath(),
            'sidebar_cover_url'  => $this->getSidebarCoverUrl(),
        ];
    }

    public function storeSidebarCover(UploadedFile $file): array
    {
        $this->deleteStoredFile($this->getSidebarCoverPath());

        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'jpg');
        $filename = 'sidebar-cover-' . now()->format('YmdHis') . '.' . $extension;
        $path = $file->storeAs(self::DIRECTORY, $filename, self::DISK);

        Setting::set(self::SIDEBAR_COVER_KEY, $path);

        return $this->toPublicArray();
    }

    public function removeSidebarCover(): array
    {
        $this->deleteStoredFile($this->getSidebarCoverPath());
        Setting::set(self::SIDEBAR_COVER_KEY, '');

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
}
