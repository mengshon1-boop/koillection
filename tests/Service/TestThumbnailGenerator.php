<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\ThumbnailGenerator;

class TestThumbnailGenerator extends ThumbnailGenerator
{
    private static bool $throwOnGenerate = false;
    private static bool $throwOnCrop = false;

    public static function setThrowOnGenerate(bool $value): void
    {
        self::$throwOnGenerate = $value;
    }

    public static function setThrowOnCrop(bool $value): void
    {
        self::$throwOnCrop = $value;
    }

    public static function reset(): void
    {
        self::$throwOnGenerate = false;
        self::$throwOnCrop = false;
    }

    #[\Override]
    public function generate(string $path, string $thumbnailPath, int $thumbnailWidth, string $thumbnailFormat): bool
    {
        if (self::$throwOnGenerate) {
            throw new \Exception('Test exception: Thumbnail generation failed');
        }

        return parent::generate($path, $thumbnailPath, $thumbnailWidth, $thumbnailFormat);
    }

    #[\Override]
    public function crop(string $path, int $maxWidth, int $maxHeight): void
    {
        if (self::$throwOnCrop) {
            throw new \Exception('Test exception: Image crop failed');
        }

        parent::crop($path, $maxWidth, $maxHeight);
    }
}
