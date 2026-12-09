<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'auth.php';
requireUserAuthentication();
header('Cache-Control: no-store');

$userCsrfToken = userCsrfToken();

$page = file_get_contents(__DIR__ . DIRECTORY_SEPARATOR . 'index.html');
if ($page === false) {
    throw new RuntimeException('Halaman utama tidak dapat dibaca.');
}

$csrfToken = htmlspecialchars($userCsrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$userProfile = json_encode([
    'name' => (string) $_SESSION['user']['name'],
    'email' => (string) $_SESSION['user']['email'],
    'role' => 'buyer',
    'campus' => (string) ($_SESSION['user']['campus'] ?? ''),
    'studyProgram' => '',
    'entryYear' => isset($_SESSION['user']['enrollment_year'])
        ? (string) $_SESSION['user']['enrollment_year']
        : '',
    'campusCity' => (string) ($_SESSION['user']['city'] ?? ''),
    'bio' => '',
    'isAuthenticated' => true,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
if ($userProfile === false) {
    throw new RuntimeException('Data profil tidak dapat disiapkan.');
}

$userName = (string) $_SESSION['user']['name'];
$userInitial = strtoupper(substr(trim($userName), 0, 1));
$page = str_replace('__USER_CSRF_TOKEN__', $csrfToken, $page);
$page = str_replace('__USER_PROFILE_JSON__', htmlspecialchars($userProfile, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $page);
$page = str_replace('__USER_INITIAL__', htmlspecialchars($userInitial, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $page);
echo str_replace('__USER_NAME__', htmlspecialchars($userName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $page);