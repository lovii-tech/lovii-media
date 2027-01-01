<?php

namespace App\Services\Media;

use RuntimeException;

class LocalMediaStorage implements MediaStorage
{
    public function __construct(
        private readonly string $root,
        private readonly string $publicBaseUrl,
    ) {
    }

    public static function fromConfig(): self
    {
        return new self(
            root: rtrim((string) config('media.storage_root'), '/'),
            publicBaseUrl: rtrim((string) config('media.public_base_url'), '/'),
        );
    }

    public function put(string $path, string $contents): void
    {
        $fullPath = $this->fullPath($path);
        $dir = dirname($fullPath);

        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException("Unable to create media directory: {$dir}");
        }

        // Immutable name: refuse accidental overwrite.
        if (file_exists($fullPath)) {
            throw new RuntimeException("Media file already exists: {$path}");
        }

        $written = file_put_contents($fullPath, $contents, LOCK_EX);
        if ($written === false || $written !== strlen($contents)) {
            throw new RuntimeException("Failed to write media file: {$path}");
        }
    }

    public function exists(string $path): bool
    {
        return is_file($this->fullPath($path));
    }

    public function get(string $path): string
    {
        $fullPath = $this->fullPath($path);
        $bytes = @file_get_contents($fullPath);
        if ($bytes === false) {
            throw new RuntimeException("Unable to read media file: {$path}");
        }

        return $bytes;
    }

    public function url(string $path): string
    {
        $normalized = ltrim($path, '/');

        return $this->publicBaseUrl.'/'.$normalized;
    }

    public function fullPath(string $path): string
    {
        $normalized = ltrim($path, '/');
        $this->assertSafePath($normalized);

        return $this->root.'/'.$normalized;
    }

    private function assertSafePath(string $path): void
    {
        if ($path === '' || str_contains($path, "\0")) {
            throw new RuntimeException('Invalid media path.');
        }

        $segments = explode('/', $path);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new RuntimeException('Invalid media path.');
            }
        }
    }
}
