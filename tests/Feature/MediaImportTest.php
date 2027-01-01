<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MediaImportTest extends TestCase
{
    private string $storageRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->storageRoot = storage_path('framework/testing/media-import-'.bin2hex(random_bytes(4)));
        @mkdir($this->storageRoot, 0755, true);

        config([
            'media.tokens.stg' => 'test-token-stg',
            'media.tokens.prod' => 'test-token-prod',
            'media.storage_root' => $this->storageRoot,
            'media.public_base_url' => 'http://media.test/media',
        ]);
    }

    protected function tearDown(): void
    {
        $this->deleteDir($this->storageRoot);
        parent::tearDown();
    }

    public function test_import_success(): void
    {
        $imageBytes = $this->makeJpegBytes(200, 150);

        Http::fake([
            'online.moysklad.ru/*' => Http::response($imageBytes, 200, ['Content-Type' => 'image/jpeg']),
        ]);

        $response = $this->postJson('/api/v1/imports', [
            'source_url' => 'https://online.moysklad.ru/api/remap/1.2/download/abc123',
            'purpose' => 'catalog_product',
            'owner_ref' => 'ms-product-1',
            'idempotency_key' => 'import-key-1',
        ], [
            'Authorization' => 'Bearer test-token-stg',
        ]);

        $response->assertOk();
        $response->assertJsonPath('reason', null);
        $response->assertJsonStructure(['data' => ['url', 'path', 'mime', 'width', 'height', 'bytes']]);

        $data = $response->json('data');
        $this->assertSame('image/webp', $data['mime']);
        $this->assertSame(200, $data['width']);
        $this->assertSame(150, $data['height']);
        $this->assertStringStartsWith('stg/catalog_product/', $data['path']);
        $this->assertFileExists($this->storageRoot.'/'.$data['path']);
    }

    public function test_import_fail_safe_on_bad_host(): void
    {
        Http::fake();

        $response = $this->postJson('/api/v1/imports', [
            'source_url' => 'https://evil.example.com/image.jpg',
            'purpose' => 'catalog_product',
            'owner_ref' => 'ms-product-1',
        ], [
            'Authorization' => 'Bearer test-token-stg',
        ]);

        $response->assertOk();
        $response->assertJson([
            'data' => null,
        ]);
        $this->assertSame('host_not_allowed', $response->json('reason'));
        Http::assertNothingSent();
    }

    public function test_import_fail_safe_on_fetch_failure(): void
    {
        Http::fake([
            'online.moysklad.ru/*' => Http::response('not found', 404),
        ]);

        $response = $this->postJson('/api/v1/imports', [
            'source_url' => 'https://online.moysklad.ru/api/remap/1.2/download/missing',
            'purpose' => 'catalog_product',
            'owner_ref' => 'ms-product-2',
        ], [
            'Authorization' => 'Bearer test-token-stg',
        ]);

        $response->assertOk();
        $response->assertJson([
            'data' => null,
        ]);
        $this->assertStringContainsString('fetch_failed', (string) $response->json('reason'));
    }

    public function test_import_fail_safe_on_non_https(): void
    {
        Http::fake();

        $response = $this->postJson('/api/v1/imports', [
            'source_url' => 'http://online.moysklad.ru/api/remap/1.2/download/abc123',
            'purpose' => 'catalog_product',
            'owner_ref' => 'ms-product-1',
        ], [
            'Authorization' => 'Bearer test-token-stg',
        ]);

        $response->assertOk();
        $response->assertJson(['data' => null, 'reason' => 'only_https_allowed']);
        Http::assertNothingSent();
    }

    public function test_import_idempotency_returns_same_path(): void
    {
        $imageBytes = $this->makeJpegBytes(120, 80);

        Http::fake([
            'online.moysklad.ru/*' => Http::response($imageBytes, 200, ['Content-Type' => 'image/jpeg']),
        ]);

        $payload = [
            'source_url' => 'https://online.moysklad.ru/api/remap/1.2/download/abc123',
            'purpose' => 'catalog_product',
            'owner_ref' => 'ms-product-1',
            'idempotency_key' => 'same-key',
        ];

        $r1 = $this->postJson('/api/v1/imports', $payload, ['Authorization' => 'Bearer test-token-stg'])->assertOk();
        $r2 = $this->postJson('/api/v1/imports', $payload, ['Authorization' => 'Bearer test-token-stg'])->assertOk();

        $this->assertSame($r1->json('data.path'), $r2->json('data.path'));
        $files = glob($this->storageRoot.'/stg/catalog_product/*.webp');
        $this->assertCount(1, $files);
    }

    public function test_import_idempotency_replay_short_circuits_before_remote_fetch(): void
    {
        $imageBytes = $this->makeJpegBytes(120, 80);

        Http::fake([
            'online.moysklad.ru/*' => Http::response($imageBytes, 200, ['Content-Type' => 'image/jpeg']),
        ]);

        $payload = [
            'source_url' => 'https://online.moysklad.ru/api/remap/1.2/download/abc123',
            'purpose' => 'catalog_product',
            'owner_ref' => 'ms-product-1',
            'idempotency_key' => 'replay-key',
        ];

        $r1 = $this->postJson('/api/v1/imports', $payload, ['Authorization' => 'Bearer test-token-stg'])->assertOk();
        $this->assertNotNull($r1->json('data.path'));

        // Remote is now "down" — replay must NOT fetch and must still return existing data.
        Http::fake([
            'online.moysklad.ru/*' => Http::response('gateway error', 500),
        ]);

        $r2 = $this->postJson('/api/v1/imports', $payload, ['Authorization' => 'Bearer test-token-stg'])->assertOk();
        $this->assertSame($r1->json('data.path'), $r2->json('data.path'));
        $this->assertSame($r1->json('data.bytes'), $r2->json('data.bytes'));
        Http::assertNothingSent();
    }

    public function test_import_fail_safe_on_redirect(): void
    {
        Http::fake([
            'online.moysklad.ru/*' => Http::response('', 302, ['Location' => 'https://evil.example.com/payload.jpg']),
        ]);

        $response = $this->postJson('/api/v1/imports', [
            'source_url' => 'https://online.moysklad.ru/api/remap/1.2/download/redirect',
            'purpose' => 'catalog_product',
            'owner_ref' => 'ms-product-redirect',
        ], [
            'Authorization' => 'Bearer test-token-stg',
        ]);

        $response->assertOk();
        $response->assertJson(['data' => null]);
        $this->assertStringContainsString('fetch_failed', (string) $response->json('reason'));
    }

    public function test_import_fail_safe_on_oversized_content_length(): void
    {
        $imageBytes = $this->makeJpegBytes(50, 50);

        Http::fake([
            'online.moysklad.ru/*' => Http::response($imageBytes, 200, [
                'Content-Type' => 'image/jpeg',
                'Content-Length' => '99999999',
            ]),
        ]);

        $response = $this->postJson('/api/v1/imports', [
            'source_url' => 'https://online.moysklad.ru/api/remap/1.2/download/huge',
            'purpose' => 'catalog_product',
            'owner_ref' => 'ms-product-huge',
        ], [
            'Authorization' => 'Bearer test-token-stg',
        ]);

        $response->assertOk();
        $response->assertJson(['data' => null]);
        $this->assertStringContainsString('max_bytes_exceeded', (string) $response->json('reason'));
    }

    public function test_import_flattens_transparent_png_to_white_and_respects_800px(): void
    {
        $imageBytes = $this->makeTransparentPngBytes(1600, 1200);

        Http::fake([
            'online.moysklad.ru/*' => Http::response($imageBytes, 200, ['Content-Type' => 'image/png']),
        ]);

        $response = $this->postJson('/api/v1/imports', [
            'source_url' => 'https://online.moysklad.ru/api/remap/1.2/download/logo-transparent',
            'purpose' => 'merchant_logo',
            'owner_ref' => 'merchant-import-1',
        ], [
            'Authorization' => 'Bearer test-token-stg',
        ]);

        $response->assertOk();
        $response->assertJsonPath('reason', null);
        $data = $response->json('data');
        $this->assertSame('image/webp', $data['mime']);
        $this->assertSame(800, $data['width']);
        $this->assertSame(600, $data['height']);

        $fullPath = $this->storageRoot.'/'.$data['path'];
        $this->assertFileExists($fullPath);
        $this->assertImageCornerIsWhite($fullPath);
    }

    private function makeJpegBytes(int $width, int $height): string
    {
        $file = UploadedFile::fake()->image('source.jpg', $width, $height);
        $bytes = file_get_contents($file->getRealPath());
        $this->assertNotFalse($bytes);

        return $bytes;
    }

    private function makeTransparentPngBytes(int $width, int $height): string
    {
        $im = imagecreatetruecolor($width, $height);
        imagesavealpha($im, true);
        $transparent = imagecolorallocatealpha($im, 0, 0, 0, 127);
        imagefill($im, 0, 0, $transparent);

        $red = imagecolorallocatealpha($im, 255, 0, 0, 0);
        imagefilledrectangle($im, (int) ($width / 4), (int) ($height / 4), (int) ($width * 3 / 4), (int) ($height * 3 / 4), $red);

        $tmp = tempnam(sys_get_temp_dir(), 'png_');
        imagepng($im, $tmp);
        imagedestroy($im);

        $bytes = file_get_contents($tmp);
        @unlink($tmp);
        $this->assertNotFalse($bytes);

        return $bytes;
    }

    private function assertImageCornerIsWhite(string $path): void
    {
        $contents = file_get_contents($path);
        $this->assertNotFalse($contents);
        $im = imagecreatefromstring($contents);
        $this->assertNotFalse($im);

        $rgb = imagecolorat($im, 0, 0);
        $colors = imagecolorsforindex($im, $rgb);
        imagedestroy($im);

        $this->assertSame(255, $colors['red'], 'Corner red channel should be white');
        $this->assertSame(255, $colors['green'], 'Corner green channel should be white');
        $this->assertSame(255, $colors['blue'], 'Corner blue channel should be white');
        $this->assertSame(0, $colors['alpha'], 'Corner should be fully opaque');
    }

    private function deleteDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir.'/'.$item;
            if (is_dir($path)) {
                $this->deleteDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
