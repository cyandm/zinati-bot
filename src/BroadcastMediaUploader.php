<?php

/**
 * Validate and store broadcast media uploads.
 */

class BroadcastMediaUploader
{
    private const MAX_PHOTO_BYTES = 10485760; // 10 MB
    private const MAX_VIDEO_BYTES = 52428800; // 50 MB

    private string $storageDir;

    public function __construct()
    {
        $this->storageDir = __DIR__ . '/../storage/uploads';

        if (!is_dir($this->storageDir)) {
            mkdir($this->storageDir, 0755, true);
        }
    }

    /**
     * @return array{media_type: string, media_path: string}|array{error: string}
     */
    public function resolveFromUpload(string $broadcastType, array $files): array
    {
        if ($broadcastType === 'text') {
            return ['media_type' => 'text', 'media_path' => ''];
        }

        if ($broadcastType === 'photo') {
            return $this->storeFile($files['media_file'] ?? null, 'photo', [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
            ], self::MAX_PHOTO_BYTES, 'عکس');
        }

        if ($broadcastType === 'video') {
            return $this->storeFile($files['media_file'] ?? null, 'video', [
                'video/mp4' => 'mp4',
                'video/quicktime' => 'mov',
            ], self::MAX_VIDEO_BYTES, 'ویدیو');
        }

        return ['error' => 'نوع پیام نامعتبر است.'];
    }

    /**
     * @param array<string, string> $allowedMimeToExt
     * @return array{media_type: string, media_path: string}|array{error: string}
     */
    private function storeFile(
        ?array $file,
        string $mediaType,
        array $allowedMimeToExt,
        int $maxBytes,
        string $labelFa
    ): array {
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['error' => "فایل {$labelFa} را انتخاب کنید."];
        }

        if (($file['size'] ?? 0) > $maxBytes) {
            $maxMb = (int) ($maxBytes / 1048576);
            return ['error' => "حجم فایل {$labelFa} نباید بیشتر از {$maxMb} مگابایت باشد."];
        }

        $mime = '';
        if (function_exists('mime_content_type')) {
            $mime = mime_content_type($file['tmp_name']) ?: '';
        }
        if ($mime === '') {
            $mime = $file['type'] ?? '';
        }

        if (!isset($allowedMimeToExt[$mime])) {
            $extFromName = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
            $extMap = array_flip($allowedMimeToExt);
            if (!isset($extMap[$extFromName])) {
                return ['error' => "فرمت فایل {$labelFa} پشتیبانی نمی‌شود."];
            }
            $ext = $extFromName;
        } else {
            $ext = $allowedMimeToExt[$mime];
        }
        $filename = uniqid("broadcast_{$mediaType}_", true) . '.' . $ext;
        $destination = $this->storageDir . DIRECTORY_SEPARATOR . $filename;

        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            return ['error' => "ذخیره فایل {$labelFa} ناموفق بود."];
        }

        return [
            'media_type' => $mediaType,
            'media_path' => $destination,
        ];
    }
}
