<?php
declare(strict_types=1);

/**
 * Finds the latest uploaded avatar file for a given user ID.
 * Returns a browser-usable relative path, or null if none exists.
 */
function peerlearn_get_avatar_url(int $userId, string $webPrefix = '../uploads/avatars/'): ?string
{
    if ($userId <= 0) {
        return null;
    }

    $uploadDir = dirname(__DIR__) . '/uploads/avatars';
    if (!is_dir($uploadDir)) {
        return null;
    }

    $pattern = $uploadDir . '/tutor_' . $userId . '_*.{jpg,jpeg,png}';
    $files = glob($pattern, GLOB_BRACE) ?: [];

    if (empty($files)) {
        return null;
    }

    usort($files, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
    return rtrim($webPrefix, '/') . '/' . basename($files[0]);
}

/**
 * Validates and saves an uploaded $_FILES['photo'] image to uploads/avatars/.
 * Returns ['ok' => true, 'url' => '...'] or ['ok' => false, 'error' => '...'].
 */
function peerlearn_save_tutor_avatar(int $userId, array $file, string $webPrefix = '../uploads/avatars/'): array
{
    $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errorCode === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'url' => peerlearn_get_avatar_url($userId, $webPrefix)];
    }

    if ($errorCode !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Upload failed (error code ' . $errorCode . ').'];
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    $fileSize = (int) ($file['size'] ?? 0);
    $maxBytes = 5 * 1024 * 1024; // 5 MB

    if ($fileSize <= 0 || $fileSize > $maxBytes) {
        return ['ok' => false, 'error' => 'Image size must be between 1 byte and 5 MB.'];
    }

    if (!is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'error' => 'Invalid uploaded file.'];
    }

    $imgInfo = @getimagesize($tmpPath);
    $mimeType = is_array($imgInfo) ? (string) ($imgInfo['mime'] ?? '') : '';

    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    if (!isset($allowedMimes[$mimeType])) {
        return ['ok' => false, 'error' => 'Only PNG and JPG/JPEG images are allowed.'];
    }

    $uploadDir = dirname(__DIR__) . '/uploads/avatars';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
        return ['ok' => false, 'error' => 'Unable to create uploads/avatars directory.'];
    }

    $ext = $allowedMimes[$mimeType];
    $newFileName = 'tutor_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
    $destPath = $uploadDir . '/' . $newFileName;

    if (!move_uploaded_file($tmpPath, $destPath)) {
        return ['ok' => false, 'error' => 'Failed to move uploaded file into uploads/avatars.'];
    }

    // Remove older avatar files for this tutor so only the latest one remains
    $oldFiles = glob($uploadDir . '/tutor_' . $userId . '_*.{jpg,jpeg,png}', GLOB_BRACE) ?: [];
    foreach ($oldFiles as $oldFile) {
        if (realpath($oldFile) !== realpath($destPath) && is_file($oldFile)) {
            @unlink($oldFile);
        }
    }

    return [
        'ok' => true,
        'url' => rtrim($webPrefix, '/') . '/' . $newFileName,
    ];
}