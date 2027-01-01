<?php

namespace App\Services\Media;

use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use RuntimeException;
use Throwable;

class ImageProcessor
{
    private ImageManager $manager;

    public function __construct(?ImageManager $manager = null)
    {
        $this->manager = $manager ?? new ImageManager(new Driver());
    }

    /**
     * Normalize an image: EXIF-orient, scaleDown 1200x1200, encode WebP q=82.
     *
     * @return array{contents:string,mime:string,width:int,height:int,bytes:int,checksum:string}
     */
    public function process(string $bytes): array
    {
        try {
            $image = $this->manager->read($bytes);
        } catch (Throwable $e) {
            throw new RuntimeException('Unable to decode image: '.$e->getMessage(), 0, $e);
        }

        try {
            // EXIF orientation (no-op when no EXIF / not supported).
            $image->orient();
        } catch (Throwable) {
            // Fail-safe: keep original orientation if EXIF handling fails.
        }

        $maxW = (int) config('media.image.max_width', 1200);
        $maxH = (int) config('media.image.max_height', 1200);
        $quality = (int) config('media.image.quality', 82);

        $image->scaleDown($maxW, $maxH);

        $encoded = $image->toWebp($quality);
        $contents = (string) $encoded;

        $width = $image->width();
        $height = $image->height();

        if ($width < 1 || $height < 1) {
            throw new RuntimeException('Processed image has invalid dimensions.');
        }

        return [
            'contents' => $contents,
            'mime' => 'image/webp',
            'width' => $width,
            'height' => $height,
            'bytes' => strlen($contents),
            'checksum' => hash('sha256', $contents),
        ];
    }

    /**
     * @return array{width:int,height:int}
     */
    public function probe(string $bytes): array
    {
        try {
            $image = $this->manager->read($bytes);
        } catch (Throwable $e) {
            throw new RuntimeException('Unable to read image: '.$e->getMessage(), 0, $e);
        }

        return [
            'width' => $image->width(),
            'height' => $image->height(),
        ];
    }
}
