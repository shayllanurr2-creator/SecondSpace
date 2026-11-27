<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'auth.php';
startUserSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyUserCsrfToken()) {
    http_response_code($_SERVER['REQUEST_METHOD'] === 'POST' ? 400 : 405);
    header('Allow: POST');
    exit('Permintaan logout tidak valid.');
}

$_SESSION = [];
$cookieParameters = session_get_cookie_params();
if (ini_get('session.use_cookies')) {
    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $cookieParameters['path'],
        'domain' => $cookieParameters['domain'],
        'secure' => $cookieParameters['secure'],
        'httponly' => $cookieParameters['httponly'],
        'samesite' => $cookieParameters['samesite'] ?? 'Strict',
    ]);
}

if (!session_destroy()) {
    http_response_code(500);
    exit('Sesi tidak berhasil diakhiri.');
}

header('Location: login.php?status=logged_out', true, 303);
exit;
