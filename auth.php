<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'database.php';

function startUserSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $forwardedProto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '';
    $forwardedProto = is_string($forwardedProto) ? strtok($forwardedProto, ',') : '';
    $forwardedProto = is_string($forwardedProto) ? $forwardedProto : '';
    $isSecure = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower(trim($forwardedProto)) === 'https';
    session_set_cookie_params([
        'httponly' => true,
        'secure' => $isSecure,
        'samesite' => 'Strict',
    ]);
    session_start();
}

function userCsrfToken(): string
{
    startUserSession();
    if (!isset($_SESSION['user_csrf'])) {
        $_SESSION['user_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['user_csrf'];
}

function verifyUserCsrfToken(): bool
{
    startUserSession();
    $submittedToken = $_POST['csrf_token'] ?? null;

    return is_string($submittedToken)
        && isset($_SESSION['user_csrf'])
        && hash_equals($_SESSION['user_csrf'], $submittedToken);
}

function isUserAuthenticated(): bool
{
    startUserSession();
    return isset($_SESSION['user']['id']) && is_int($_SESSION['user']['id']);
}

function requireUserAuthentication(): void
{
    if (!isUserAuthenticated()) {
        header('Location: login.php', true, 303);
        exit;
    }
}

function escapeAuthHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function normalizeStudentId(string $studentId): string
{
    return strtoupper((string) preg_replace('/\s+/', '', trim($studentId)));
}

function isValidStudentId(string $studentId): bool
{
    return preg_match('/\A[A-Z0-9][A-Z0-9.\/-]{3,39}\z/', $studentId) === 1;
}

function establishUserSession(array $user): void
{
    startUserSession();
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'name' => (string) $user['name'],
        'email' => (string) $user['email'],
        'campus' => (string) ($user['campus'] ?? ''),
        'city' => (string) ($user['city'] ?? ''),
        'enrollment_year' => isset($user['enrollment_year']) ? (int) $user['enrollment_year'] : null,
        'profile_image_data' => (string) ($user['profile_image_data'] ?? ''),
        'profile_image_mime' => (string) ($user['profile_image_mime'] ?? ''),
    ];
    $_SESSION['user_csrf'] = bin2hex(random_bytes(32));
}

function redirectAuthenticatedUser(): void
{
    if (isUserAuthenticated()) {
        header('Location: index.php', true, 303);
        exit;
    }
}
