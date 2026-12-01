<?php


require_once __DIR__ . '/../../app/includes/auth.php';
require_once __DIR__ . '/../../app/includes/security.php';
require_once __DIR__ . '/../../app/includes/flash.php';
require_once __DIR__ . '/../../app/includes/profile_service.php';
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

try {
    $result = auth_write_as_actor($pdo, fn () => profile_update($pdo, $userId, $_POST));
} catch (DomainException $error) {
    auth_end_session('session_revoked');
    header('Location: /login.php');
    exit;
}

if (!$result['ok']) {
    flash_set('error', implode(' ', $result['errors']));
    header('Location: /profile.php');
    exit;
}

// Keep the session copy in sync so the navbar shows the new name immediately.
$_SESSION['user']['name'] = (string) $result['user']['name'];
$_SESSION['user']['phone'] = $result['user']['phone'];
$_SESSION['user']['bio'] = $result['user']['bio'];

flash_set('success', 'Profil berhasil diperbarui.');
header('Location: /profile.php');
exit;
