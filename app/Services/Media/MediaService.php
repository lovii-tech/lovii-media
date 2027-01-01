<?php

namespace App\Services\Media;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class MediaService
{
    public function __construct(
        private readonly ImageProcessor $processor,
        private readonly MediaStorage $storage,
    ) {
    }

    /**
     * Store an uploaded image (raw bytes). Idempotent by deterministic name when key is provided.
     *
     * @return array{url:string,path:string,mime:string,width:int,height:int,bytes:int}
     */
    public function storeUpload(
        string $env,
        string $purpose,
        string $ownerRef,
        string $bytes,
        ?string $idempotencyKey = null,
    ): array {
        $idempotencyKey = ($idempotencyKey !== null && $idempotencyKey !== '') ? $idempotencyKey : null;
        $path = $this->buildPath($env, $purpose, $ownerRef, $idempotencyKey);

        // Idempotent replay: same key => same deterministic path. Return existing without rewriting.
        if ($idempotencyKey !== null && $this->storage->exists($path)) {
            return $this->existingResponse($path);
        }

        $processed = $this->processor->process($bytes);

        // For non-idempotent uploads (ULID) collision is practically impossible; for idempotent
        // uploads a race may try to write the same path - treat as success if same file appeared.
        if (! $this->storage->exists($path)) {
            try {
                $this->storage->put($path, $processed['contents']);
            } catch (RuntimeException $e) {
                // Race on deterministic key: if file appeared meanwhile, return it.
                if ($idempotencyKey !== null && $this->storage->exists($path)) {
                    return $this->existingResponse($path);
                }
                throw $e;
            }
        } elseif ($idempotencyKey !== null) {
            return $this->existingResponse($path);
        } else {
            // ULID collision (practically impossible) - regenerate.
            $path = $this->buildPath($env, $purpose, $ownerRef, null);
            $this->storage->put($path, $processed['contents']);
        }

        return [
            'url' => $this->storage->url($path),
            'path' => $path,
            'mime' => $processed['mime'],
            'width' => $processed['width'],
            'height' => $processed['height'],
            'bytes' => $processed['bytes'],
        ];
    }

    /**
     * Import image from a remote URL. Fail-safe: returns null+reason on fetch/processing failure.
     *
     * @return array{data:?array{url:string,path:string,mime:string,width:int,height:int,bytes:int},reason:?string}
     */
    public function importFromUrl(
        string $env,
        string $purpose,
        string $ownerRef,
        string $sourceUrl,
        ?string $idempotencyKey = null,
    ): array {
        $idempotencyKey = ($idempotencyKey !== null && $idempotencyKey !== '') ? $idempotencyKey : null;

        // Idempotency replay: short-circuit before any remote fetch.
        if ($idempotencyKey !== null) {
            $path = $this->buildPath($env, $purpose, $ownerRef, $idempotencyKey);
            if ($this->storage->exists($path)) {
                try {
                    return ['data' => $this->existingResponse($path), 'reason' => null];
                } catch (Throwable $e) {
                    // Corrupt/unreadable existing file: fall through to refetch.
                }
            }
        }

        $validationError = $this->validateImportUrl($sourceUrl);
        if ($validationError !== null) {
            return ['data' => null, 'reason' => $validationError];
        }

        try {
            $bytes = $this->fetchRemoteImage($sourceUrl);
        } catch (Throwable $e) {
            return ['data' => null, 'reason' => 'fetch_failed: '.$this->safeReason($e)];
        }

        try {
            $data = $this->storeUpload(
                env: $env,
                purpose: $purpose,
                ownerRef: $ownerRef,
                bytes: $bytes,
                idempotencyKey: $idempotencyKey,
            );

            return ['data' => $data, 'reason' => null];
        } catch (Throwable $e) {
            return ['data' => null, 'reason' => 'processing_failed: '.$this->safeReason($e)];
        }
    }

    public function validateImportUrl(string $url): ?string
    {
        $parts = parse_url($url);
        if (! is_array($parts)) {
            return 'invalid_url';
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'https') {
            return 'only_https_allowed';
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '') {
            return 'missing_host';
        }

        // Disallow credentials / weird hosts.
        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'credentials_not_allowed';
        }

        if (! $this->isAllowedHost($host)) {
            return 'host_not_allowed';
        }

        // Basic SSRF guard: reject literal IPs.
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return 'ip_host_not_allowed';
        }

        return null;
    }

    private function isAllowedHost(string $host): bool
    {
        $suffixes = (array) config('media.import_allowed_host_suffixes', []);
        foreach ($suffixes as $suffix) {
            $suffix = strtolower((string) $suffix);
            if ($suffix === '') {
                continue;
            }
            if (str_starts_with($suffix, '.')) {
                // ".moysklad.ru" matches subdomains AND we also allow the apex via explicit "moysklad.ru" entry.
                $base = substr($suffix, 1);
                if ($host === $base || str_ends_with($host, $suffix)) {
                    return true;
                }
            } else {
                if ($host === $suffix) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @throws RuntimeException
     */
    private function fetchRemoteImage(string $url): string
    {
        $timeout = (int) config('media.import_timeout_seconds', 5);
        $maxBytes = (int) config('media.import_max_bytes', 5 * 1024 * 1024);

        try {
            $response = Http::timeout($timeout)
                ->connectTimeout($timeout)
                ->withoutRedirecting()
                ->withOptions(['allow_redirects' => false])
                ->withHeaders(['Accept' => 'image/*'])
                ->get($url);
        } catch (ConnectionException $e) {
            throw new RuntimeException('connection_error', 0, $e);
        } catch (Throwable $e) {
            throw new RuntimeException('request_error', 0, $e);
        }

        if (! $response->successful()) {
            throw new RuntimeException('http_status_'.$response->status());
        }

        $contentLength = $response->header('Content-Length');
        if (is_string($contentLength) && ctype_digit(trim($contentLength)) && (int) $contentLength > $maxBytes) {
            throw new RuntimeException('max_bytes_exceeded');
        }

        $body = (string) $response->body();
        if ($body === '') {
            throw new RuntimeException('empty_body');
        }

        if (strlen($body) > $maxBytes) {
            throw new RuntimeException('max_bytes_exceeded');
        }

        $contentType = strtolower((string) $response->header('Content-Type', ''));
        $contentType = trim(explode(';', $contentType)[0]);
        $allowed = (array) config('media.allowed_mimes', []);
        if ($contentType !== '' && ! in_array($contentType, $allowed, true)) {
            throw new RuntimeException('unsupported_content_type');
        }

        return $body;
    }

    private function buildPath(string $env, string $purpose, string $ownerRef, ?string $idempotencyKey): string
    {
        if ($idempotencyKey !== null) {
            $name = hash('sha256', $env.'|'.$purpose.'|'.$ownerRef.'|'.$idempotencyKey);
        } else {
            $name = strtolower((string) Str::ulid());
        }

        return implode('/', [$env, $purpose, $name.'.webp']);
    }

    /**
     * @return array{url:string,path:string,mime:string,width:int,height:int,bytes:int}
     */
    private function existingResponse(string $path): array
    {
        $contents = $this->storage->get($path);
        $info = $this->processor->probe($contents);

        return [
            'url' => $this->storage->url($path),
            'path' => $path,
            'mime' => 'image/webp',
            'width' => $info['width'],
            'height' => $info['height'],
            'bytes' => strlen($contents),
        ];
    }

    private function safeReason(Throwable $e): string
    {
        $msg = $e->getMessage();
        $msg = preg_replace('/\s+/', ' ', $msg) ?? $msg;
        $msg = trim($msg);
        if ($msg === '') {
            return 'unknown';
        }

        return mb_substr($msg, 0, 200);
    }
}
