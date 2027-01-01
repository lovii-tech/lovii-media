<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class MediaUploadTest extends TestCase
{
    private string $storageRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->storageRoot = storage_path('framework/testing/media-upload-'.bin2hex(random_bytes(4)));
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

    public function test_upload_happy_path_returns_normalized_webp(): void
    {
        $file = UploadedFile::fake()->image('photo.jpg', 1600, 1200);

        $response = $this->post('/api/v1/uploads', [
            'file' => $file,
            'purpose' => 'catalog_product',
            'owner_ref' => 'product-123',
        ], [
            'Authorization' => 'Bearer test-token-stg',
        ]);

        $response->assertOk();
        $response->assertJsonStructure(['data' => ['url', 'path', 'mime', 'width', 'height', 'bytes']]);

        $data = $response->json('data');
        $this->assertSame('image/webp', $data['mime']);
        $this->assertLessThanOrEqual(1200, $data['width']);
        $this->assertLessThanOrEqual(1200, $data['height']);
        $this->assertSame(1200, $data['width']);
        $this->assertSame(900, $data['height']);
        $this->assertGreaterThan(0, $data['bytes']);
        $this->assertStringEndsWith('.webp', $data['path']);
        $this->assertStringStartsWith('http://media.test/media/stg/catalog_product/', $data['url']);

        $fullPath = $this->storageRoot.'/'.$data['path'];
        $this->assertFileExists($fullPath);
        $this->assertSame($data['bytes'], filesize($fullPath));
    }

    public function test_upload_rejects_invalid_mime(): void
    {
        $file = UploadedFile::fake()->create('doc.txt', 10, 'text/plain');

        $response = $this->post('/api/v1/uploads', [
            'file' => $file,
            'purpose' => 'catalog_product',
            'owner_ref' => 'product-123',
        ], [
            'Authorization' => 'Bearer test-token-stg',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['file']);
    }

    public function test_upload_rejects_oversized_file(): void
    {
        config(['media.max_upload_bytes' => 1024]); // 1 KB

        $file = UploadedFile::fake()->create('big.jpg', 10, 'image/jpeg'); // 10 KB

        $response = $this->post('/api/v1/uploads', [
            'file' => $file,
            'purpose' => 'catalog_product',
            'owner_ref' => 'product-123',
        ], [
            'Authorization' => 'Bearer test-token-stg',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['file']);
    }

    public function test_upload_rejects_invalid_purpose(): void
    {
        $file = UploadedFile::fake()->image('photo.jpg', 100, 100);

        $response = $this->post('/api/v1/uploads', [
            'file' => $file,
            'purpose' => 'avatar',
            'owner_ref' => 'product-123',
        ], [
            'Authorization' => 'Bearer test-token-stg',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['purpose']);
    }

    public function test_upload_requires_owner_ref(): void
    {
        $file = UploadedFile::fake()->image('photo.jpg', 100, 100);

        $response = $this->post('/api/v1/uploads', [
            'file' => $file,
            'purpose' => 'catalog_product',
        ], [
            'Authorization' => 'Bearer test-token-stg',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['owner_ref']);
    }

    public function test_upload_rejects_whitespace_only_owner_ref(): void
    {
        $file = UploadedFile::fake()->image('photo.jpg', 100, 100);

        $response = $this->post('/api/v1/uploads', [
            'file' => $file,
            'purpose' => 'catalog_product',
            'owner_ref' => '   ',
        ], [
            'Authorization' => 'Bearer test-token-stg',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['owner_ref']);
    }

    public function test_upload_idempotency_returns_same_record_and_no_duplicate_file(): void
    {
        $payload = [
            'file' => UploadedFile::fake()->image('photo.jpg', 100, 100),
            'purpose' => 'catalog_product',
            'owner_ref' => 'product-123',
            'idempotency_key' => 'upload-key-1',
        ];

        $r1 = $this->post('/api/v1/uploads', $payload, [
            'Authorization' => 'Bearer test-token-stg',
        ])->assertOk();

        $r2 = $this->post('/api/v1/uploads', [
            'file' => UploadedFile::fake()->image('photo.jpg', 100, 100),
            'purpose' => 'catalog_product',
            'owner_ref' => 'product-123',
            'idempotency_key' => 'upload-key-1',
        ], [
            'Authorization' => 'Bearer test-token-stg',
        ])->assertOk();

        $d1 = $r1->json('data');
        $d2 = $r2->json('data');

        $this->assertSame($d1['path'], $d2['path']);
        $this->assertSame($d1['url'], $d2['url']);
        $this->assertSame($d1['bytes'], $d2['bytes']);

        // Only one file should exist for that deterministic path.
        $this->assertFileExists($this->storageRoot.'/'.$d1['path']);
        $files = glob($this->storageRoot.'/stg/catalog_product/*.webp');
        $this->assertCount(1, $files);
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
