<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Uploads\ImageUploadService;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ImageUploadServiceTest extends TestCase
{
    public function testReturnsNullWhenNoFileUploaded(): void
    {
        $service = new ImageUploadService(sys_get_temp_dir());
        $this->assertNull($service->upload(null));
        $this->assertNull($service->upload(['error' => UPLOAD_ERR_NO_FILE]));
    }

    public function testRejectsNonImageMimeType(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'not_img_');
        file_put_contents($tmpFile, 'plain text file');

        try {
            $service = new ImageUploadService(sys_get_temp_dir());
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Only JPG, PNG, and WEBP images are allowed.');
            $service->upload([
                'error' => UPLOAD_ERR_OK,
                'size' => filesize($tmpFile),
                'tmp_name' => $tmpFile,
            ]);
        } finally {
            @unlink($tmpFile);
        }
    }

    public function testRejectsOversizedFile(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'big_img_');
        file_put_contents($tmpFile, 'x');

        try {
            $service = new ImageUploadService(sys_get_temp_dir());
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Image must be smaller than 5 MB.');
            $service->upload([
                'error' => UPLOAD_ERR_OK,
                'size' => ImageUploadService::MAX_BYTES + 1,
                'tmp_name' => $tmpFile,
            ]);
        } finally {
            @unlink($tmpFile);
        }
    }

    public function testStoresValidPngImageAndReturnsPublicPath(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'png_img_');
        // Minimal valid 1x1 PNG
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        file_put_contents($tmpFile, $pngBytes);

        $uploadDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cmp_upload_test_' . bin2hex(random_bytes(4));
        mkdir($uploadDir, 0755, true);

        try {
            $service = new ImageUploadService($uploadDir);
            $webPath = $service->upload([
                'error' => UPLOAD_ERR_OK,
                'size' => strlen($pngBytes),
                'tmp_name' => $tmpFile,
            ], 'complaint');

            $this->assertNotNull($webPath);
            $this->assertStringStartsWith('/uploads/complaints/complaint_', $webPath);
            $this->assertStringEndsWith('.png', $webPath);

            $savedFile = $uploadDir . DIRECTORY_SEPARATOR . basename($webPath);
            $this->assertFileExists($savedFile);
            @unlink($savedFile);
        } finally {
            @unlink($tmpFile);
            @rmdir($uploadDir);
        }
    }
}
