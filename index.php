<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'auth.php';
startUserSession();
$isAuthenticated = isUserAuthenticated();
header('Cache-Control: no-store');

$userCsrfToken = userCsrfToken();

$page = file_get_contents(__DIR__ . DIRECTORY_SEPARATOR . 'index.html');
if ($page === false) {
    throw new RuntimeException('Halaman utama tidak dapat dibaca.');
}

$csrfToken = htmlspecialchars($userCsrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$page = str_replace('__USER_CSRF_TOKEN__', $csrfToken, $page);
$page = str_replace('__USER_ID__', (string) ((int) ($_SESSION['user']['id'] ?? 0)), $page);
echo str_replace('__USER_AUTHENTICATED__', $isAuthenticated ? 'true' : 'false', $page);