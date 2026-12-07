<?php

declare(strict_types=1);

namespace App\Uploads;

use RuntimeException;

final class ImageUploadService
{
    public const MAX_BYTES = 5242880; // 5 MB

    /** @var array<string, string> */
    private const ALLOWED_MIME_TO_EXT = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(private readonly ?string $uploadDir = null)
    {
    }

    /**
     * Validate and store an uploaded image from $_FILES, returning its public web path or null if no file was uploaded.
     *
     * @param array<string, mixed>|null $file
     */
    public function upload(?array $file, string $prefix = 'img'): ?string
    {
        if ($file === null || !isset($file['error']) || (int) $file['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        if ((int) $file['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Image upload failed. Please try again.');
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw new RuntimeException('Image must be smaller than 5 MB.');
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_file($tmpPath)) {
            throw new RuntimeException('Uploaded image file is missing.');
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo !== false ? (string) finfo_file($finfo, $tmpPath) : '';
        if ($finfo !== false) {
            finfo_close($finfo);
        }

        $ext = self::ALLOWED_MIME_TO_EXT[$mime] ?? null;
        if ($ext === null) {
            throw new RuntimeException('Only JPG, PNG, and WEBP images are allowed.');
        }

        $dir = $this->uploadDir ?? (dirname(__DIR__, 2) . '/public/uploads/complaints');
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Failed to create upload directory.');
        }

        $safePrefix = preg_replace('/[^a-z0-9_-]/i', '', $prefix) ?: 'img';
        $filename = $safePrefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $targetPath = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $filename;

        $moved = is_uploaded_file($tmpPath)
            ? move_uploaded_file($tmpPath, $targetPath)
            : copy($tmpPath, $targetPath);

        if (!$moved) {
            throw new RuntimeException('Failed to save uploaded image.');
        }

        return '/uploads/complaints/' . $filename;
    }
}
