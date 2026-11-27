<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'auth.php';
requireUserAuthentication();

$userCsrfToken = userCsrfToken();

$page = file_get_contents(__DIR__ . DIRECTORY_SEPARATOR . 'index.html');
if ($page === false) {
    throw new RuntimeException('Halaman utama tidak dapat dibaca.');
}

$csrfToken = htmlspecialchars($userCsrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$userProfile = json_encode([
    'id' => (int) $_SESSION['user']['id'],
    'name' => (string) $_SESSION['user']['name'],
    'email' => (string) $_SESSION['user']['email'],
    'campus' => (string) ($_SESSION['user']['campus'] ?? ''),
    'city' => (string) ($_SESSION['user']['city'] ?? ''),
    'enrollmentYear' => $_SESSION['user']['enrollment_year'] ?? null,
    'hasProfilePhoto' => (string) ($_SESSION['user']['profile_image_data'] ?? '') !== ''
        && (string) ($_SESSION['user']['profile_image_mime'] ?? '') !== '',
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