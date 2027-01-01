<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class MediaAuthTest extends TestCase
{
    private string $storageRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->storageRoot = storage_path('framework/testing/media-auth-'.bin2hex(random_bytes(4)));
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

    public function test_upload_requires_auth(): void
    {
        $response = $this->postJson('/api/v1/uploads', []);
        $response->assertStatus(401);
    }

    public function test_upload_rejects_invalid_token(): void
    {
        $response = $this->postJson('/api/v1/uploads', [], [
            'Authorization' => 'Bearer wrong-token',
        ]);
        $response->assertStatus(401);
    }

    public function test_upload_rejects_empty_bearer_token(): void
    {
        config(['media.tokens.stg' => '']);

        $response = $this->postJson('/api/v1/uploads', [], [
            'Authorization' => 'Bearer ',
        ]);
        $response->assertStatus(401);
    }

    public function test_import_requires_auth(): void
    {
        $response = $this->postJson('/api/v1/imports', []);
        $response->assertStatus(401);
    }

    public function test_stg_token_maps_to_stg_env_and_prefix(): void
    {
        $file = UploadedFile::fake()->image('photo.jpg', 100, 100);

        $response = $this->post('/api/v1/uploads', [
            'file' => $file,
            'purpose' => 'catalog_product',
            'owner_ref' => 'product-123',
        ], [
            'Authorization' => 'Bearer test-token-stg',
        ]);

        $response->assertOk();
        $data = $response->json('data');
        $this->assertStringStartsWith('stg/catalog_product/', $data['path']);
        $this->assertStringStartsWith('http://media.test/media/stg/catalog_product/', $data['url']);
        $this->assertFileExists($this->storageRoot.'/'.$data['path']);
    }

    public function test_prod_token_maps_to_prod_env_and_prefix(): void
    {
        $file = UploadedFile::fake()->image('logo.png', 50, 50);

        $response = $this->post('/api/v1/uploads', [
            'file' => $file,
            'purpose' => 'merchant_logo',
            'owner_ref' => 'merchant-9',
        ], [
            'Authorization' => 'Bearer test-token-prod',
        ]);

        $response->assertOk();
        $data = $response->json('data');
        $this->assertStringStartsWith('prod/merchant_logo/', $data['path']);
        $this->assertStringStartsWith('http://media.test/media/prod/merchant_logo/', $data['url']);
        $this->assertFileExists($this->storageRoot.'/'.$data['path']);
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
