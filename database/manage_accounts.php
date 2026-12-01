<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/includes/password.php';

$mode = $argv[1] ?? '';
$email = trim($argv[2] ?? '');
$name = trim($argv[3] ?? '');
if (!in_array($mode, ['provision-admin', 'rotate', 'rotate-and-activate'], true)
    || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150
    || ($mode === 'provision-admin' && ($name === '' || mb_strlen($name, 'UTF-8') > 100))) {
    fwrite(STDERR, "Usage: manage_accounts.php provision-admin email name | rotate email | rotate-and-activate email\n");
    exit(2);
}
if (stream_isatty(STDIN)) {
    fwrite(STDERR, "Pass the new password through piped standard input.\n");
    exit(2);
}
$line = fgets(STDIN, AUTH_PASSWORD_MAX_LENGTH + 3);
$password = $line === false ? '' : rtrim($line, "\r\n");

try {
    require __DIR__ . '/../app/config/database.php';
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT id, name, password FROM users WHERE email = ? FOR UPDATE');
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if (($mode === 'provision-admin') === (bool) $user) {
        throw new DomainException('Account already exists or could not be found.');
    }
    if (auth_password_policy_errors($password, $email, $user ? $user['name'] : $name) !== []
        || ($user && password_verify($password, $user['password']))) {
        throw new DomainException('Choose a new password that meets policy.');
    }
    $hash = auth_password_hash($password);
    if ($mode === 'provision-admin') {
        $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'admin')")
            ->execute([$name, $email, $hash]);
    } else {
        $pdo->prepare("UPDATE users SET password = ?, password_changed_at = NOW(),
            session_version = session_version + 1, status = IF(? = 1, 'active', status) WHERE id = ?")
            ->execute([$hash, $mode === 'rotate-and-activate' ? 1 : 0, $user['id']]);
        $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$user['id']]);
    }
    $pdo->commit();
    fwrite(STDOUT, "Account operation completed.\n");
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, $e instanceof DomainException ? $e->getMessage() . PHP_EOL : "Account operation failed.\n");
    exit(1);
}
