<?php


require_once __DIR__ . '/../../app/includes/auth.php';
require_once __DIR__ . '/../../app/includes/security.php';
require_once __DIR__ . '/../../app/includes/flash.php';
require_once __DIR__ . '/../../app/includes/upload.php';
require_once __DIR__ . '/../../app/includes/profile_service.php';
require_once __DIR__ . '/../../app/includes/rate_limit.php';
require_once __DIR__ . '/../../app/config/database.php';

/** @var PDO $pdo */

require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Metode tidak diizinkan.');
}

if (!verify_csrf_token()) {
    flash_set('error', 'Sesi form tidak valid atau sudah kedaluwarsa. Silakan coba lagi.');
    header('Location: /profile.php');
    exit;
}

$userId = (int) $_SESSION['user']['id'];

$file = $_FILES['avatar'] ?? null;
if (!is_array($file)) {
    flash_set('error', 'Tidak ada file yang dipilih.');
    header('Location: /profile.php');
    exit;
}

try {
    if (auth_rate_limit_reserve('upload', (string) $userId, UPLOAD_USER_MAX, AUTH_RATE_LIMIT_WINDOW)) {
        throw new UploadRejected('Terlalu banyak unggahan. Silakan coba lagi nanti.');
    }
    $filename = upload_store_image($file, 'avatar');
} catch (UploadRejected $e) {
    // UploadRejected messages are written for end users and never contain paths.
    flash_set('error', $e->getMessage());
    header('Location: /profile.php');
    exit;
} catch (Throwable $e) {
    error_log('Avatar upload failed: ' . $e->getMessage());
    flash_set('error', 'Foto gagal diproses. Silakan coba lagi.');
    header('Location: /profile.php');
    exit;
}

try {
    $previousAvatar = auth_write_as_actor($pdo, function (array $actor) use ($pdo, $userId, $filename) {
        profile_set_avatar($pdo, $userId, $filename);
        return $actor['avatar'];
    });
} catch (Throwable $e) {
    error_log('Avatar DB update failed: ' . $e->getMessage());
    upload_delete('avatar', $filename);
    flash_set('error', 'Foto gagal disimpan. Silakan coba lagi.');
    header('Location: /profile.php');
    exit;
}

// Only after the new file is committed do we remove the previous one.
upload_delete('avatar', $previousAvatar);

$_SESSION['user']['avatar'] = $filename;
flash_set('success', 'Foto profil berhasil diperbarui.');
header('Location: /profile.php');
exit;
