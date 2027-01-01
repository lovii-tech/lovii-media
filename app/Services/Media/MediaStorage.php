<?php

namespace App\Services\Media;

interface MediaStorage
{
    /**
     * Store bytes at a relative path (immutable). Must not overwrite silently.
     */
    public function put(string $path, string $contents): void;

    /**
     * Check if a relative path exists.
     */
    public function exists(string $path): bool;

    /**
     * Read bytes from a relative path.
     */
    public function get(string $path): string;

    /**
     * Return the stable public URL for a stored relative path.
     */
    public function url(string $path): string;
}
