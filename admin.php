<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'auth.php';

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

function escapeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirectToAdmin(string $page = 'overview'): never
{
    header('Location: admin.php?page=' . rawurlencode($page), true, 303);
    exit;
}

function getCsrfToken(): string
{
    if (!isset($_SESSION['admin_csrf'])) {
        $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['admin_csrf'];
}

function verifyCsrfToken(): bool
{
    $submittedToken = $_POST['csrf_token'] ?? null;
    return is_string($submittedToken)
        && isset($_SESSION['admin_csrf'])
        && hash_equals($_SESSION['admin_csrf'], $submittedToken);
}

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src 'self' https: data:; script-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");

$adminUsername = getApplicationSetting('SECONDSPACE_ADMIN_USER', 'admin_username');
$adminPassword = getApplicationSetting('SECONDSPACE_ADMIN_PASSWORD', 'admin_password');
$superadminConfiguration = getApplicationConfiguration();
$superadminUsername = is_string($superadminConfiguration['superadmin_username'] ?? null)
    ? $superadminConfiguration['superadmin_username']
    : null;
$superadminPassword = is_string($superadminConfiguration['superadmin_password'] ?? null)
    ? $superadminConfiguration['superadmin_password']
    : null;
$credentialsConfigured = $adminUsername !== null
    && $adminUsername !== ''
    && $adminPassword !== null
    && strlen($adminPassword) >= 12;
$superadminConfigured = $superadminUsername !== null
    && $superadminUsername !== ''
    && $superadminPassword !== null
    && strlen($superadminPassword) >= 11;
$loginConfigured = $credentialsConfigured || $superadminConfigured;
$errorMessage = '';

if (($_GET['probe'] ?? null) === 'superadmin') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'superadmin_configured' => $superadminConfigured,
        'username_configured' => $superadminUsername === 'shayllanurr',
        'password_length' => is_string($superadminPassword) ? strlen($superadminPassword) : 0,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken()) {
        http_response_code(400);
        $errorMessage = 'Sesi formulir berakhir. Muat ulang halaman lalu coba lagi.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'login') {
            $username = $_POST['username'] ?? '';
            $password = $_POST['password'] ?? '';

            if (!is_string($username) || !is_string($password)
                || strlen($username) > 120 || strlen($password) > 1024) {
                $errorMessage = 'Username atau password tidak sesuai.';
            } else {
                $role = null;
                $authenticatedUsername = '';

                if ($superadminConfigured
                    && is_string($superadminUsername)
                    && is_string($superadminPassword)
                    && hash_equals($superadminUsername, $username)
                    && hash_equals($superadminPassword, $password)) {
                    $role = 'superadmin';
                    $authenticatedUsername = $superadminUsername;
                } elseif ($credentialsConfigured
                    && hash_equals($adminUsername, $username)
                    && hash_equals($adminPassword, $password)) {
                    $role = 'admin';
                    $authenticatedUsername = $adminUsername;
                } else {
                    $database = getDatabase();
                    $statement = $database->prepare(
                        'SELECT id, username, password_hash FROM admin_accounts WHERE username = :username AND is_active = 1 LIMIT 1'
                    );
                    $statement->execute(['username' => $username]);
                    $account = $statement->fetch();
                    if ($account && password_verify($password, (string) $account['password_hash'])) {
                        $authenticatedUsername = (string) $account['username'];
                        $role = $superadminConfigured
                            && hash_equals($superadminUsername, $authenticatedUsername)
                            ? 'superadmin'
                            : 'admin';
                    }
                }

                if ($role === null) {
                    $errorMessage = 'Username atau password tidak sesuai.';
                } else {
                    session_regenerate_id(true);
                    $_SESSION['admin_authenticated'] = true;
                    $_SESSION['admin_role'] = $role;
                    $_SESSION['admin_username'] = $authenticatedUsername;
                    $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                    redirectToAdmin();
                }
            }
        } elseif ($action === 'logout' && !empty($_SESSION['admin_authenticated'])) {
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
                $errorMessage = 'Sesi admin tidak berhasil diakhiri. Coba lagi.';
            } else {
                header('Location: admin.php?status=logged_out', true, 303);
                exit;
            }
        } elseif (in_array($action, ['create_admin', 'update_admin', 'delete_admin'], true)
            && !empty($_SESSION['admin_authenticated'])
            && ($_SESSION['admin_role'] ?? '') === 'superadmin') {
            $database = getDatabase();

            if ($action === 'delete_admin') {
                $adminId = filter_var($_POST['admin_id'] ?? null, FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]);
                if ($adminId === false) {
                    http_response_code(422);
                    $errorMessage = 'Akun admin tidak valid.';
                } else {
                    $statement = $database->prepare('DELETE FROM admin_accounts WHERE id = :id');
                    $statement->execute(['id' => $adminId]);
                    $_SESSION['admin_flash'] = $statement->rowCount() === 1
                        ? 'Akun admin berhasil dihapus.'
                        : 'Akun admin tidak ditemukan.';
                    redirectToAdmin('admins');
                }
            } else {
                $username = trim((string) ($_POST['username'] ?? ''));
                $password = (string) ($_POST['password'] ?? '');
                $adminId = $action === 'update_admin'
                    ? filter_var($_POST['admin_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                    : null;

                if (!preg_match('/\A[A-Za-z0-9._-]{3,120}\z/', $username)) {
                    http_response_code(422);
                    $errorMessage = 'Username admin harus 3–120 karakter dan hanya boleh huruf, angka, titik, garis bawah, atau garis miring.';
                } elseif (strlen($password) < 12 || strlen($password) > 1024) {
                    http_response_code(422);
                    $errorMessage = 'Password admin minimal 12 karakter dan maksimal 1024 karakter.';
                } elseif ($action === 'update_admin' && $adminId === false) {
                    http_response_code(422);
                    $errorMessage = 'Akun admin tidak valid.';
                } else {
                    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                    if ($passwordHash === false) {
                        throw new RuntimeException('Password admin tidak dapat diproses.');
                    }

                    try {
                        if ($action === 'create_admin') {
                            $statement = $database->prepare(
                                'INSERT INTO admin_accounts (username, password_hash, is_active) VALUES (:username, :password_hash, 1)'
                            );
                            $statement->execute(['username' => $username, 'password_hash' => $passwordHash]);
                            $_SESSION['admin_flash'] = 'Akun admin berhasil dibuat.';
                        } else {
                            $statement = $database->prepare(
                                'UPDATE admin_accounts SET username = :username, password_hash = :password_hash, is_active = 1 WHERE id = :id'
                            );
                            $statement->execute([
                                'username' => $username,
                                'password_hash' => $passwordHash,
                                'id' => $adminId,
                            ]);
                            $_SESSION['admin_flash'] = $statement->rowCount() === 1
                                ? 'Akun admin berhasil diperbarui.'
                                : 'Akun admin tidak berubah atau tidak ditemukan.';
                        }
                    } catch (PDOException $error) {
                        if ((int) $error->getCode() === 23000) {
                            http_response_code(409);
                            $errorMessage = 'Username admin sudah digunakan.';
                        } else {
                            throw $error;
                        }
                    }

                    if ($errorMessage === '') {
                        redirectToAdmin('admins');
                    }
                }
            }
        } elseif ($action === 'update_user_nim' && !empty($_SESSION['admin_authenticated'])) {
            $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);
            $studentId = $_POST['student_id'] ?? '';

            if ($userId === false || !is_string($studentId)) {
                http_response_code(422);
                $errorMessage = 'Data NIM pengguna tidak valid.';
            } else {
                $studentId = normalizeStudentId($studentId);
                if (!isValidStudentId($studentId)) {
                    http_response_code(422);
                    $errorMessage = 'NIM harus berisi 4–40 karakter yang valid.';
                } else {
                    $database = getDatabase();
                    $statement = $database->prepare('SELECT id FROM users WHERE id = :id LIMIT 1');
                    $statement->execute(['id' => $userId]);

                    if ($statement->fetch() === false) {
                        $_SESSION['admin_flash'] = 'Pengguna tidak ditemukan.';
                        redirectToAdmin('users');
                    }

                    $statement = $database->prepare(
                        'SELECT id FROM users WHERE student_id = :student_id AND id <> :id LIMIT 1'
                    );
                    $statement->execute(['student_id' => $studentId, 'id' => $userId]);
                    if ($statement->fetch() !== false) {
                        http_response_code(409);
                        $errorMessage = 'NIM tersebut sudah terhubung ke akun lain.';
                    } else {
                        try {
                            $statement = $database->prepare(
                                'UPDATE users SET student_id = :student_id WHERE id = :id'
                            );
                            $statement->execute(['student_id' => $studentId, 'id' => $userId]);
                        } catch (PDOException $error) {
                            if ((int) $error->getCode() === 23000) {
                                http_response_code(409);
                                $errorMessage = 'NIM tersebut sudah terhubung ke akun lain.';
                            } else {
                                throw $error;
                            }
                        }

                        if ($errorMessage === '') {
                            $_SESSION['admin_flash'] = 'NIM pengguna berhasil disimpan.';
                            redirectToAdmin('users');
                        }
                    }
                }
            }
        } elseif ($action === 'delete_product' && !empty($_SESSION['admin_authenticated'])) {
            $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);
            $productSource = $_POST['product_source'] ?? 'product';

            if ($productId === false || !is_string($productSource) || !in_array($productSource, ['product', 'listing'], true)) {
                http_response_code(422);
                $errorMessage = 'Data barang tidak valid.';
            } else {
                $database = getDatabase();
                $statement = $database->prepare($productSource === 'listing'
                    ? "UPDATE marketplace_listings SET status = 'removed' WHERE id = :id AND status = 'active'"
                    : 'DELETE FROM products WHERE id = :id');
                $statement->execute(['id' => $productId]);
                $_SESSION['admin_flash'] = $statement->rowCount() === 1
                    ? ($productSource === 'listing' ? 'Barang berhasil diturunkan dari marketplace.' : 'Barang berhasil dihapus.')
                    : 'Barang tidak ditemukan atau sudah dihapus.';
                redirectToAdmin('products');
            }
        } elseif (in_array($action, ['approve_listing', 'reject_listing'], true) && !empty($_SESSION['admin_authenticated'])) {
            $listingId = filter_var($_POST['listing_id'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);
            $rejectionReason = $_POST['rejection_reason'] ?? '';
            if ($listingId === false) {
                http_response_code(422);
                $errorMessage = 'Data barang tidak valid.';
            } elseif ($action === 'reject_listing'
                && (!is_string($rejectionReason)
                    || preg_match('/\A.{1,500}\z/us', trim($rejectionReason)) !== 1)) {
                http_response_code(422);
                $errorMessage = 'Alasan penolakan wajib diisi dan maksimal 500 karakter.';
            } else {
                $database = getDatabase();
                if ($action === 'approve_listing') {
                    $statement = $database->prepare(
                        "UPDATE marketplace_listings
                         SET moderation_status = 'approved', rejection_reason = '', status = 'active'
                         WHERE id = :id AND moderation_status = 'pending' AND status = 'active'"
                    );
                    $statement->execute(['id' => $listingId]);
                    $_SESSION['admin_flash'] = $statement->rowCount() === 1
                        ? 'Barang disetujui dan sekarang tampil di Jelajahi.'
                        : 'Barang tidak ditemukan atau sudah ditinjau.';
                } else {
                    $statement = $database->prepare(
                        "UPDATE marketplace_listings
                         SET moderation_status = 'rejected', rejection_reason = :reason
                         WHERE id = :id AND moderation_status = 'pending' AND status = 'active'"
                    );
                    $statement->execute(['id' => $listingId, 'reason' => trim($rejectionReason)]);
                    $_SESSION['admin_flash'] = $statement->rowCount() === 1
                        ? 'Barang ditolak. Alasan penolakan akan terlihat di profil pemilik.'
                        : 'Barang tidak ditemukan atau sudah ditinjau.';
                }
                redirectToAdmin('approvals');
            }
        } elseif ($action === 'issue_password_reset' && !empty($_SESSION['admin_authenticated'])) {
            $requestId = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);
            $configuredAppUrl = getApplicationSetting('SECONDSPACE_APP_URL', 'app_url') ?? '';
            $parsedAppUrl = parse_url(trim($configuredAppUrl));
            $appUrlIsValid = is_array($parsedAppUrl)
                && strtolower((string) ($parsedAppUrl['scheme'] ?? '')) === 'https'
                && isset($parsedAppUrl['host'])
                && !isset($parsedAppUrl['user'])
                && !isset($parsedAppUrl['pass'])
                && !isset($parsedAppUrl['query'])
                && !isset($parsedAppUrl['fragment'])
                && filter_var(trim($configuredAppUrl), FILTER_VALIDATE_URL) !== false;

            if ($requestId === false) {
                http_response_code(422);
                $errorMessage = 'Permintaan reset tidak valid.';
            } elseif (!$appUrlIsValid) {
                http_response_code(422);
                $errorMessage = 'URL HTTPS aplikasi belum dikonfigurasi dengan benar.';
            } else {
                $database = getDatabase();
                $database->beginTransaction();
                try {
                    $statement = $database->prepare(
                        "SELECT r.user_id, r.access_token_hash, u.student_id
                         FROM password_reset_requests r
                         INNER JOIN users u ON u.id = r.user_id
                         WHERE r.id = :id AND r.status = 'pending'
                         FOR UPDATE"
                    );
                    $statement->execute(['id' => $requestId]);
                    $request = $statement->fetch();
                    if ($request === false) {
                        $database->rollBack();
                        $_SESSION['admin_flash'] = 'Permintaan tidak ditemukan atau sudah ditinjau.';
                        redirectToAdmin('password_resets');
                    }
                    if ($request['student_id'] === null || $request['student_id'] === '') {
                        $database->rollBack();
                        $_SESSION['admin_flash'] = 'Isi dan verifikasi NIM pengguna di halaman Pengguna terdaftar sebelum menyetujui reset.';
                        redirectToAdmin('password_resets');
                    }

                    $token = $request['access_token_hash'] === null
                        ? bin2hex(random_bytes(32))
                        : null;
                    $tokenHash = $request['access_token_hash'] ?? hash('sha256', (string) $token);
                    $statement = $database->prepare(
                        'INSERT INTO password_reset_tokens (token_hash, user_id, expires_at)
                         VALUES (:token_hash, :user_id, :expires_at)
                         ON DUPLICATE KEY UPDATE
                            token_hash = VALUES(token_hash),
                            expires_at = VALUES(expires_at),
                            created_at = CURRENT_TIMESTAMP'
                    );
                    $statement->execute([
                        'token_hash' => $tokenHash,
                        'user_id' => (int) $request['user_id'],
                        'expires_at' => time() + 1200,
                    ]);
                    $statement = $database->prepare(
                        "UPDATE password_reset_requests
                         SET status = 'issued'
                         WHERE id = :id AND status = 'pending'"
                    );
                    $statement->execute(['id' => $requestId]);
                    if ($statement->rowCount() !== 1) {
                        throw new RuntimeException('Permintaan reset tidak berhasil diproses.');
                    }
                    $database->commit();

                    if ($token !== null) {
                        $_SESSION['admin_reset_link'] = rtrim(trim($configuredAppUrl), '/')
                            . '/reset_password.php?token=' . rawurlencode($token);
                        $_SESSION['admin_flash'] = 'Tautan reset dibuat dan hanya dapat ditampilkan sekali di dashboard.';
                    } else {
                        $_SESSION['admin_flash'] = 'Permintaan disetujui. Pengguna dapat memeriksa status dengan kode aksesnya dan langsung membuat password baru.';
                    }
                    redirectToAdmin('password_resets');
                } catch (Throwable $error) {
                    if ($database->inTransaction()) {
                        $database->rollBack();
                    }
                    throw $error;
                }
            }
        } else {
            http_response_code(400);
            $errorMessage = 'Aksi tidak valid.';
        }
    }
}

$isAuthenticated = !empty($_SESSION['admin_authenticated']);
$adminRole = (string) ($_SESSION['admin_role'] ?? 'admin');
$adminDisplayUsername = (string) ($_SESSION['admin_username'] ?? $adminUsername);
$isSuperadmin = $adminRole === 'superadmin';
$adminPage = $_GET['page'] ?? 'overview';
if (!is_string($adminPage) || !in_array($adminPage, ['overview', 'approvals', 'products', 'categories', 'locations', 'reviews', 'users', 'password_resets', 'transactions', 'activities', 'admins'], true)) {
    $adminPage = 'overview';
}
$csrfToken = getCsrfToken();
$flashMessage = $_SESSION['admin_flash'] ?? '';
unset($_SESSION['admin_flash']);
$resetLink = $_SESSION['admin_reset_link'] ?? '';
unset($_SESSION['admin_reset_link']);
if (!is_string($resetLink)) {
    $resetLink = '';
}
if (($_GET['status'] ?? '') === 'logged_out') {
    $flashMessage = 'Kamu berhasil keluar dari dashboard.';
}
$productRows = [];
$approvalRows = [];
$pendingListingCount = 0;
$pendingPasswordResetCount = 0;
$directoryRows = [];
$reviewRows = [];
$userRows = [];
$passwordResetRows = [];
$transactionRows = [];
$categoryRows = [];
$activityRows = [];
$adminRows = [];
$stats = [
    'total_products' => 0,
    'total_categories' => 0,
    'total_locations' => 0,
    'average_rating' => 0.0,
    'total_reviews' => 0,
    'total_users' => 0,
    'total_transactions' => 0,
];

if ($isAuthenticated) {
    $database = getDatabase();
    if ($adminPage === 'admins' && !$isSuperadmin) {
        redirectToAdmin('overview');
    }
    if ($isSuperadmin && $adminPage === 'admins') {
        $adminRows = $database->query(
            'SELECT id, username, is_active, created_at, updated_at FROM admin_accounts ORDER BY username ASC'
        )->fetchAll();
    }
    $pendingListingCount = (int) $database->query(
        "SELECT COUNT(*) FROM marketplace_listings WHERE moderation_status = 'pending' AND status = 'active'"
    )->fetchColumn();
    $pendingPasswordResetCount = (int) $database->query(
        "SELECT COUNT(*) FROM password_reset_requests WHERE status = 'pending'"
    )->fetchColumn();
    if ($adminPage === 'approvals') {
        $approvalRows = $database->query(
            "SELECT l.id, l.name, l.campus, l.province, l.category, l.`condition`, l.price, l.location,
                    l.description, l.created_at, u.name AS seller_name
             FROM marketplace_listings l
             INNER JOIN users u ON u.id = l.seller_user_id
             WHERE l.moderation_status = 'pending' AND l.status = 'active'
             ORDER BY l.created_at ASC, l.id ASC"
        )->fetchAll();
    } elseif ($adminPage === 'overview') {
        $stats['total_products'] = (int) $database->query(
            "SELECT (SELECT COUNT(*) FROM products)
             + (SELECT COUNT(*) FROM marketplace_listings WHERE status = 'active' AND moderation_status = 'approved')"
        )->fetchColumn();
        $categories = $database->query(
            "SELECT category
             FROM products
             UNION
             SELECT category FROM marketplace_listings WHERE status = 'active' AND moderation_status = 'approved'"
        )->fetchAll(PDO::FETCH_COLUMN);
        $locations = $database->query(
            "SELECT location
             FROM products
             UNION
             SELECT location FROM marketplace_listings WHERE status = 'active' AND moderation_status = 'approved'"
        )->fetchAll(PDO::FETCH_COLUMN);
        $stats['total_categories'] = count(array_unique($categories));
        $stats['total_locations'] = count(array_unique($locations));
        $stats['total_users'] = (int) $database->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $stats['total_transactions'] = (int) $database->query('SELECT COUNT(*) FROM transactions')->fetchColumn();
        $reviewStats = $database->query(
            "SELECT COALESCE(AVG(rating), 0) AS average_rating, COUNT(*) AS total_reviews
             FROM (
                 SELECT rating FROM product_reviews
                 UNION ALL
                 SELECT rating FROM transaction_reviews
             ) AS all_reviews"
        )->fetch();
        $stats['average_rating'] = (float) $reviewStats['average_rating'];
        $stats['total_reviews'] = (int) $reviewStats['total_reviews'];

        $categoryRows = $database->query(
            "SELECT category, COUNT(*) AS total
             FROM (
                 SELECT category FROM products
                 UNION ALL
                 SELECT category FROM marketplace_listings WHERE status = 'active' AND moderation_status = 'approved'
             ) AS category_items
             GROUP BY category
             ORDER BY total DESC, category ASC"
        )->fetchAll();
    } elseif ($adminPage === 'products') {
        $productRows = $database->query(
            "SELECT id, name, category, price, location, seller, image, created_at, rating, reviews, source, province, campus
             FROM (
                 SELECT p.id, p.name, p.category, p.price, p.location, p.seller, p.image, p.created_at,
                        COALESCE(AVG(r.rating), 0) AS rating, COUNT(r.id) AS reviews, 'product' AS source,
                        '' AS province, '' AS campus
                 FROM products p
                 LEFT JOIN product_reviews r ON r.product_id = p.id
                 GROUP BY p.id
                 UNION ALL
                 SELECT l.id, l.name, l.category, l.price, l.location, u.name AS seller,
                        CONCAT('api.php?resource=listing_image&id=', l.id) AS image, l.created_at,
                        0 AS rating, 0 AS reviews, 'listing' AS source, l.province, l.campus
                 FROM marketplace_listings l
                 INNER JOIN users u ON u.id = l.seller_user_id
                 WHERE l.status = 'active' AND l.moderation_status = 'approved'
             ) AS product_items
             ORDER BY created_at DESC, id DESC"
        )->fetchAll();
    } elseif ($adminPage === 'categories') {
        $directoryRows = $database->query(
            "SELECT category AS name, COUNT(*) AS total
             FROM (
                 SELECT category FROM products
                 UNION ALL
                 SELECT category FROM marketplace_listings WHERE status = 'active' AND moderation_status = 'approved'
             ) AS category_items
             GROUP BY category
             ORDER BY total DESC, name ASC"
        )->fetchAll();
    } elseif ($adminPage === 'locations') {
        $directoryRows = $database->query(
            "SELECT location AS name, COUNT(*) AS total
             FROM (
                 SELECT location FROM products
                 UNION ALL
                 SELECT location FROM marketplace_listings WHERE status = 'active' AND moderation_status = 'approved'
             ) AS location_items
             GROUP BY location
             ORDER BY total DESC, name ASC"
        )->fetchAll();
    } elseif ($adminPage === 'reviews') {
        $reviewRows = $database->query(
            "SELECT 'Barang' AS review_type, p.name AS item_name, p.seller AS reviewer_name,
                    r.rating, r.created_at, r.id AS review_id, '' AS review_text
             FROM product_reviews r
             INNER JOIN products p ON p.id = r.product_id
             UNION ALL
             SELECT 'Transaksi' AS review_type, l.name AS item_name, buyer.name AS reviewer_name,
                    r.rating, r.created_at, r.id AS review_id, r.review_text
             FROM transaction_reviews r
             INNER JOIN transactions t ON t.id = r.transaction_id
             INNER JOIN marketplace_listings l ON l.id = t.listing_id
             INNER JOIN users buyer ON buyer.id = r.buyer_id
             ORDER BY created_at DESC, review_id DESC"
        )->fetchAll();
    } elseif ($adminPage === 'users') {
        $userRows = $database->query(
            "SELECT u.id, u.name, u.email, u.student_id, u.campus, u.city, u.enrollment_year, u.created_at,
                    (SELECT COUNT(*) FROM marketplace_listings l WHERE l.seller_user_id = u.id AND l.status != 'removed') AS listing_count
             FROM users u
             ORDER BY u.created_at DESC, u.id DESC"
        )->fetchAll();
    } elseif ($adminPage === 'password_resets') {
        $passwordResetRows = $database->query(
            "SELECT r.id, r.status, r.created_at, u.name, u.email, u.student_id
             FROM password_reset_requests r
             INNER JOIN users u ON u.id = r.user_id
             ORDER BY r.created_at DESC, r.id DESC"
        )->fetchAll();
    } elseif ($adminPage === 'transactions') {
        $transactionRows = $database->query(
            "SELECT t.id, t.product_name, t.seller, t.amount, t.location, t.created_at,
                    buyer.name AS buyer_name
             FROM transactions t
             INNER JOIN users buyer ON buyer.id = t.user_id
             ORDER BY t.created_at DESC, t.id DESC"
        )->fetchAll();
    } elseif ($adminPage === 'activities') {
        $activityRows = $database->query(
        "SELECT activity_type, activity_name, actor, amount, created_at
         FROM (
             SELECT 'registration' AS activity_type, name AS activity_name, email AS actor,
                    NULL AS amount, created_at, id AS activity_id
             FROM users
             UNION ALL
             SELECT 'transaction' AS activity_type, CONCAT(t.product_name, ' · Penjual: ', t.seller) AS activity_name,
                    CONCAT('Dilaporkan oleh ', u.name) AS actor, t.amount, t.created_at, t.id AS activity_id
             FROM transactions t
             INNER JOIN users u ON u.id = t.user_id
             UNION ALL
             SELECT 'listing' AS activity_type, CONCAT(l.name, ' · ', l.category) AS activity_name,
                    CONCAT('Dipasang oleh ', u.name) AS actor, l.price AS amount, l.created_at, l.id AS activity_id
             FROM marketplace_listings l
             INNER JOIN users u ON u.id = l.seller_user_id
         ) AS activity_items
         ORDER BY created_at DESC, activity_id DESC"
        )->fetchAll();
    }
}

$adminPageTitles = [
    'overview' => 'Ringkasan',
    'approvals' => 'Persetujuan barang',
    'products' => 'Kelola barang',
    'categories' => 'Kategori aktif',
    'locations' => 'Area COD',
    'reviews' => 'Ulasan',
    'users' => 'Pengguna terdaftar',
    'password_resets' => 'Permintaan reset password',
    'transactions' => 'Transaksi dilaporkan',
    'activities' => 'Aktivitas',
    'admins' => 'Kelola admin',
];
$pageTitle = $isAuthenticated
    ? $adminPageTitles[$adminPage] . ' — Dashboard Admin — SecondSpace'
    : 'Login Admin — SecondSpace';
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#17243d">
  <title><?= escapeHtml($pageTitle) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    :root{font-family:"DM Sans",sans-serif;color:#17251d;background:#f5f6f1;font-synthesis:none;text-rendering:optimizeLegibility;--ink:#17251d;--forest:#174b37;--moss:#d8f064;--paper:#fff;--muted:#7b857d;--line:#e7eae3;--red:#bd5145;--display:"Manrope",sans-serif}
    *{box-sizing:border-box}body{margin:0;min-width:320px}button,input{font:inherit}button,a{-webkit-tap-highlight-color:transparent}a{color:inherit}.admin-layout{min-height:100vh}.sidebar{position:fixed;inset:0 auto 0 0;width:246px;background:#173c2e;color:#f8f9f4;padding:27px 18px;display:flex;flex-direction:column;z-index:5}.brand{display:flex;align-items:center;gap:10px;text-decoration:none;margin:0 8px 45px}.brand-mark{width:36px;height:36px;border-radius:11px 11px 11px 3px;display:grid;place-items:center;background:var(--moss);color:var(--forest);font:800 23px var(--display)}.brand-name{font:800 18px var(--display);letter-spacing:-.5px}.brand-name span{font-weight:500;color:#b9c5b7}.side-caption{padding:0 12px;margin:0 0 11px;color:#91a494;font-size:9px;font-weight:700;letter-spacing:1.5px}.side-link{display:flex;align-items:center;gap:12px;padding:12px;border-radius:5px;color:#c2cdc2;text-decoration:none;font-size:12px;font-weight:600;margin-bottom:4px}.side-link.active{background:rgba(216,240,100,.13);color:#e2f687}.side-link svg{width:18px;height:18px;flex:none;fill:none;stroke:currentColor;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}.sidebar-bottom{margin-top:auto}.store-link{display:flex;gap:10px;align-items:center;text-decoration:none;border-top:1px solid rgba(255,255,255,.14);padding:17px 9px 0;color:#d3dbd2;font-size:11px}.store-link span{color:#9bac9e}.main{margin-left:246px;min-height:100vh;padding:0 42px 48px}.topbar{height:78px;border-bottom:1px solid #e8eae4;display:flex;align-items:center;justify-content:space-between}.breadcrumb{font-size:11px;color:#8b948c}.breadcrumb strong{color:#26352a}.admin-user{display:flex;align-items:center;gap:11px}.admin-avatar{width:34px;height:34px;display:grid;place-items:center;border-radius:50%;background:#e4ebd3;color:#37533b;font-size:12px;font-weight:700}.admin-user-copy strong,.admin-user-copy span{display:block}.admin-user-copy strong{font-size:11px}.admin-user-copy span{font-size:10px;color:#8b948c;margin-top:2px}.logout-form{margin-left:8px}.logout-button{border:1px solid var(--line);border-radius:4px;background:#fff;padding:8px 11px;color:#637067;font-size:10px;font-weight:600;cursor:pointer}.page-heading{display:flex;justify-content:space-between;align-items:flex-end;margin:35px 0 24px}.eyebrow{font-size:9px;font-weight:700;letter-spacing:1.4px;color:#78847b;margin-bottom:9px}.page-heading h1,.login-card h1{font:700 27px/1.2 var(--display);letter-spacing:-.8px;margin:0}.page-heading p{font-size:11px;color:#858e86;margin:8px 0 0}.date-pill{background:#fff;border:1px solid var(--line);border-radius:4px;padding:9px 12px;color:#69756b;font-size:10px}.stats-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:15px;margin-bottom:18px}.stat-card{background:#fff;border:1px solid var(--line);border-radius:5px;padding:18px 18px 16px;min-height:121px}.stat-head{display:flex;align-items:center;justify-content:space-between;color:#778179;font-size:10px;font-weight:600}.stat-icon{width:29px;height:29px;display:grid;place-items:center;border-radius:5px;background:#edf2e8;color:var(--forest)}.stat-icon svg{width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}.stat-value{font:700 26px var(--display);letter-spacing:-.7px;margin-top:11px}.stat-foot{font-size:9px;color:#9aa29a;margin-top:3px}.overview-grid{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(260px,.85fr);gap:16px;margin-bottom:20px}.panel{background:#fff;border:1px solid var(--line);border-radius:5px}.panel-heading{padding:17px 18px 13px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #eef0eb}.panel-heading h2{font:700 13px var(--display);margin:0}.panel-heading p{font-size:9px;color:#929a93;margin:5px 0 0}.text-link{font-size:10px;color:var(--forest);font-weight:700;text-decoration:none}.category-list{padding:14px 18px 17px}.category-row{display:grid;grid-template-columns:115px 1fr 24px;align-items:center;gap:12px;margin:0 0 14px;font-size:10px}.category-row:last-child{margin-bottom:0}.category-name{color:#58655b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.bar-track{height:7px;border-radius:99px;background:#edf0e9;overflow:hidden}.bar-fill{height:100%;min-width:3px;background:#76936a;border-radius:99px}.category-count{text-align:right;color:#748077;font-weight:700}.empty-category{padding:19px;color:#909990;text-align:center;font-size:10px}.review-summary{padding:17px 18px 19px}.rating-line{display:flex;align-items:flex-end;gap:10px}.rating-number{font:700 35px/1 var(--display);letter-spacing:-1px}.stars{color:#d99d45;letter-spacing:2px;font-size:12px;padding-bottom:4px}.rating-caption{color:#929a92;font-size:9px;margin-top:7px}.review-divider{height:1px;background:#eef0eb;margin:15px 0 12px}.review-note{display:flex;justify-content:space-between;align-items:center;font-size:10px;color:#778179}.review-note strong{color:#36453a}.table-panel{overflow:hidden}.table-title{font:700 13px var(--display);margin:0}.table-tools{padding:15px 17px;display:flex;align-items:center;justify-content:space-between;gap:12px}.search-box{width:min(285px,100%);height:35px;border:1px solid var(--line);border-radius:4px;display:flex;align-items:center;gap:8px;padding:0 10px;color:#8a948b}.search-box svg{width:15px;height:15px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round}.search-box input{width:100%;border:0;outline:0;font-size:10px;color:#27362b}.search-box input::placeholder{color:#a0a8a0}.result-count{font-size:9px;color:#8d968e}.table-wrap{overflow:auto}table{width:100%;border-collapse:collapse;text-align:left;white-space:nowrap}thead{background:#f8f9f6}th{padding:11px 15px;color:#8a948c;font-size:9px;letter-spacing:.45px;font-weight:700;text-transform:uppercase;border-top:1px solid #edf0eb;border-bottom:1px solid #edf0eb}td{padding:12px 15px;font-size:10px;border-bottom:1px solid #eff1ed;color:#59665c}tbody tr:last-child td{border-bottom:0}.product-cell{display:flex;align-items:center;gap:10px;min-width:205px}.product-thumb{width:39px;height:39px;flex:none;object-fit:cover;border-radius:4px;background:#edf0e9}.product-placeholder{display:grid;place-items:center;color:#8b9c87;font-size:14px}.product-copy strong,.product-copy span{display:block}.product-copy strong{max-width:190px;overflow:hidden;text-overflow:ellipsis;color:#29382d;font-size:10px}.product-copy span{margin-top:4px;color:#959e96;font-size:9px}.category-tag{background:#eff3e9;color:#52644f;border-radius:99px;padding:5px 8px;font-size:9px}.price-cell{font-weight:700;color:#34463a}.seller-cell{max-width:120px;overflow:hidden;text-overflow:ellipsis}.row-actions{display:flex;justify-content:flex-end}.delete-button{border:1px solid #f0dedb;background:#fffafa;border-radius:4px;padding:7px 9px;color:var(--red);font-size:9px;font-weight:600;cursor:pointer}.delete-button:hover{background:#fdf0ee}.empty-table{padding:35px 20px;text-align:center;color:#8d978e;font-size:11px}.empty-table strong{display:block;color:#4a584d;font:700 13px var(--display);margin-bottom:5px}.flash-message,.error-message,.setup-message{padding:11px 13px;border-radius:4px;font-size:10px;margin:0 0 14px}.flash-message{border:1px solid #cfe2c8;background:#f1f8ec;color:#42633d}.error-message{border:1px solid #f0cfca;background:#fff5f3;color:#9b443a}.setup-message{border:1px solid #eadcb6;background:#fff9e9;color:#745b28;line-height:1.6}.login-page{min-height:100vh;display:grid;place-items:center;padding:24px;background:radial-gradient(ellipse at 75% 15%,rgba(216,240,100,.2),transparent 34%),#f5f6f1}.login-card{width:min(100%,415px);padding:34px;background:#fff;border:1px solid var(--line);border-radius:7px;box-shadow:0 18px 55px rgba(29,54,36,.07)}.login-brand{margin:0 0 33px}.login-card h1{font-size:25px}.login-intro{font-size:11px;color:#7e8980;line-height:1.7;margin:8px 0 23px}.login-form label{display:block;margin:0 0 14px;color:#536057;font-size:10px;font-weight:600}.login-form input{display:block;width:100%;height:42px;border:1px solid #e3e8df;border-radius:4px;padding:0 11px;margin-top:7px;font-size:11px;outline:none}.login-form input:focus{border-color:#75916c;box-shadow:0 0 0 3px rgba(117,145,108,.12)}.login-submit{width:100%;height:42px;border:0;border-radius:4px;margin-top:6px;background:var(--forest);color:#fff;font-size:11px;font-weight:700;cursor:pointer}.login-submit:disabled{background:#9aa59b;cursor:not-allowed}.back-link{display:block;text-align:center;margin-top:18px;color:#718074;font-size:10px;text-decoration:none}.back-link:hover{color:var(--forest)}.login-footer{margin-top:22px;padding-top:17px;border-top:1px solid #edf0eb;color:#99a199;text-align:center;font-size:9px}
    @media(max-width:1120px){.main{padding-left:27px;padding-right:27px}.sidebar{width:220px}.main{margin-left:220px}.stats-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.overview-grid{grid-template-columns:minmax(0,1.2fr) minmax(230px,.8fr)}}
    @media(max-width:820px){.sidebar{width:66px;padding:22px 10px}.brand{justify-content:center;margin:0 0 35px}.brand-name,.side-caption,.side-link span,.store-link span{display:none}.side-link{justify-content:center;padding:13px 10px}.store-link{justify-content:center;padding:16px 0 0}.main{margin-left:66px;padding:0 20px 35px}.overview-grid{grid-template-columns:1fr}.topbar{height:68px}}
    @media(max-width:560px){.main{padding:0 13px 28px}.topbar{height:62px}.admin-user-copy,.date-pill{display:none}.page-heading{margin:25px 0 18px}.page-heading h1{font-size:23px}.stats-grid{gap:9px}.stat-card{padding:13px;min-height:108px}.stat-head{font-size:9px}.stat-value{font-size:23px}.table-tools{align-items:flex-start;flex-direction:column}.search-box{width:100%}.login-card{padding:26px 21px}.category-row{grid-template-columns:95px 1fr 20px;gap:8px}}
    :root{color:#17243d;background:#faf8f8;--ink:#17243d;--forest:#17243d;--moss:#81233d;--paper:#fff;--muted:#747987;--line:#17243d}
    .sidebar{background:#14213b}
    .brand-mark{background:#81233d;color:#fff}
    .brand-mark span{color:#f2dbe2}
    .side-link.active{background:rgba(129,35,61,.3);color:#fff}
    .admin-avatar,.stat-icon{background:#edf0f6;color:#17243d}
    .bar-fill{background:#81233d}
    .text-link,.back-link{color:#81233d}
    .overview-grid .text-link{display:inline-flex;align-items:center;border:0!important;border-radius:4px;background:#81233d;color:#fff;padding:8px 11px;text-decoration:none}
    .overview-grid .text-link:hover{background:#671a30}
    .category-tag{background:#f3e8ec;color:#712039}
    .login-page{background:radial-gradient(ellipse at 75% 15%,rgba(129,35,61,.13),transparent 34%),#faf8f8}
    .login-submit{background:#17243d}
    .login-submit:hover{background:#263958}
    .logout-button,.date-pill{background:#81233d;color:#fff;border-color:#81233d!important}
    .logout-button:hover{background:#671a30}
    #products,#products *,#activities,#activities *{border:0!important}
    #products .search-box{width:min(460px,100%)}
    #products .search-box{border:1px solid #cbd0da!important}
    #products th,#products td,#activities th,#activities td{border:1px solid #d7d9e0!important}
    #products th,#activities th{background:#81233d;color:#fff;border-color:#a54a61!important}
    .icon,.side-link svg,.stat-icon svg{stroke-width:2.2}
  </style>
  <style>
    .approval-description{max-width:260px;white-space:normal;line-height:1.5}
    .approval-actions{display:grid;min-width:220px;gap:8px}
    .approval-actions textarea{width:100%;min-height:62px;padding:8px;border:1px solid var(--line);border-radius:4px;resize:vertical;font-size:10px}
    .approval-actions button{border:0;border-radius:4px;padding:8px 10px;background:var(--forest);color:#fff;font-size:10px;font-weight:700;cursor:pointer}
    .reset-request-actions button{border:0;border-radius:4px;padding:8px 10px;background:var(--forest);color:#fff;font-size:10px;font-weight:700;cursor:pointer}
    .approval-actions .reject-button{background:#81233d;color:#fff;border:1px solid #81233d}
    .approval-actions .reject-button:hover{background:#641a30;border-color:#641a30}
    .stat-card-link{display:block;color:inherit;text-decoration:none;transition:border-color .15s,box-shadow .15s}
    .stats-grid .stat-card-link:nth-child(1){background:#c9d8f4;border-color:#a9bee8}
    .stats-grid .stat-card-link:nth-child(1) .stat-icon{background:#a9c1f3;color:#244784}
    .stats-grid .stat-card-link:nth-child(2){background:#c8e8d6;border-color:#a6d5ba}
    .stats-grid .stat-card-link:nth-child(2) .stat-icon{background:#a9dbbc;color:#205d3d}
    .stats-grid .stat-card-link:nth-child(3){background:#f1dfbf;border-color:#e5c994}
    .stats-grid .stat-card-link:nth-child(3) .stat-icon{background:#f2d394;color:#86500f}
    .stats-grid .stat-card-link:nth-child(4){background:#eee3b3;border-color:#dfcf83}
    .stats-grid .stat-card-link:nth-child(4) .stat-icon{background:#ecd783;color:#71570e}
    .stats-grid .stat-card-link:nth-child(5){background:#ddd0f5;border-color:#c3b0e8}
    .stats-grid .stat-card-link:nth-child(5) .stat-icon{background:#c9b5f2;color:#523182}
    .stats-grid .stat-card-link:nth-child(6){background:#c6e6e8;border-color:#a2d2d6}
    .stats-grid .stat-card-link:nth-child(6) .stat-icon{background:#a8dadd;color:#1b5b62}
    .stats-grid .stat-card-link:nth-child(7){background:#f1d2cb;border-color:#e6b2a7}
    .stats-grid .stat-card-link:nth-child(7) .stat-icon{background:#efb9ae;color:#87362c}
    .stats-grid .stat-card-link:nth-child(8){background:#e8c8d1;border-color:#d9a8b7}
    .stats-grid .stat-card-link:nth-child(8) .stat-icon{background:#dfaebb;color:#681b32}
    .stat-card-link:hover{border-color:#b9c9b4;box-shadow:0 4px 14px rgba(23,60,46,.08)}
    .stat-card-link:focus-visible{outline:2px solid #81233d;outline-offset:3px}
    .approval-link-count{margin-left:auto;border-radius:99px;background:#81233d;color:#fff;padding:2px 7px;font-size:9px}
    .approval-actions form{display:grid;gap:6px}
    .user-student-id-form{display:grid;grid-template-columns:minmax(130px,1fr) auto;align-items:center;gap:6px;min-width:240px}
    .user-student-id-form input{width:100%;height:32px;border:1px solid #d7dce5;border-radius:4px;padding:0 8px;font-size:10px}
    .user-student-id-form button{height:32px;border:0;border-radius:4px;padding:0 9px;background:#17243d;color:#fff;font-size:9px;font-weight:700;cursor:pointer}
  </style>
  <style>
    .brand-name{font:600 14px/1.2 "DM Sans",sans-serif;letter-spacing:0}
    @media(max-width:820px){.sidebar .brand-name{display:block;font-size:8px;letter-spacing:-.3px;text-align:center;overflow-wrap:anywhere}}
  </style>
</head>
<body>
<?php if (!$isAuthenticated): ?>
  <main class="login-page">
    <section class="login-card" aria-labelledby="login-title">
      <a class="brand login-brand" href="index.php" aria-label="SecondSpace beranda">
        <span class="brand-name">SecondSpace</span>
      </a>
      <div class="eyebrow">AREA KHUSUS PENGELOLA</div>
      <h1 id="login-title">Masuk ke dashboard.</h1>
      <p class="login-intro">Pantau barang, kategori, dan aktivitas marketplace SecondSpace.</p>
      <?php if ($flashMessage !== ''): ?><p class="flash-message" role="status"><?= escapeHtml((string) $flashMessage) ?></p><?php endif; ?>
      <?php if ($errorMessage !== ''): ?><p class="error-message" role="alert"><?= escapeHtml($errorMessage) ?></p><?php endif; ?>
      <?php if (!$loginConfigured): ?>
        <p class="setup-message">Login belum aktif. Atur kredensial admin atau superadmin di environment server atau <code>hosting-config.php</code>. Password minimal 12 karakter.</p>
      <?php endif; ?>
      <form class="login-form" method="post" action="admin.php">
        <input type="hidden" name="csrf_token" value="<?= escapeHtml($csrfToken) ?>">
        <input type="hidden" name="action" value="login">
        <label for="username">Username
          <input id="username" name="username" autocomplete="username" required maxlength="120" <?= $loginConfigured ? 'autofocus' : 'disabled' ?>>
        </label>
        <label for="password">Password
          <input id="password" name="password" type="password" autocomplete="current-password" required maxlength="1024" <?= $loginConfigured ? '' : 'disabled' ?>>
        </label>
        <button class="login-submit" type="submit" <?= $loginConfigured ? '' : 'disabled' ?>>Masuk ke dashboard</button>
      </form>
      <a class="back-link" href="index.php">&larr; Kembali ke marketplace</a>
      <div class="login-footer">SecondSpace &middot; Area admin yang aman</div>
    </section>
  </main>
<?php else: ?>
  <div class="admin-layout">
    <aside class="sidebar">
      <a class="brand" href="index.php" aria-label="SecondSpace marketplace">
        <span class="brand-name">SecondSpace</span>
      </a>
      <p class="side-caption">WORKSPACE</p>
      <a class="side-link <?= $adminPage === 'overview' ? 'active' : '' ?>" href="admin.php?page=overview" title="Ringkasan" <?= $adminPage === 'overview' ? 'aria-current="page"' : '' ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="8" height="8" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="11" width="7" height="10" rx="1"/><rect x="3" y="14" width="8" height="7" rx="1"/></svg>
        <span>Ringkasan</span>
      </a>
      <a class="side-link <?= $adminPage === 'products' ? 'active' : '' ?>" href="admin.php?page=products" title="Kelola barang" <?= $adminPage === 'products' ? 'aria-current="page"' : '' ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 16l9 5 9-5"/></svg>
        <span>Kelola barang</span>
      </a>
      <a class="side-link <?= $adminPage === 'approvals' ? 'active' : '' ?>" href="admin.php?page=approvals" title="Persetujuan barang" <?= $adminPage === 'approvals' ? 'aria-current="page"' : '' ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 4 4L19 6"/><circle cx="12" cy="12" r="9"/></svg>
        <span>Persetujuan barang</span><?php if ($pendingListingCount > 0): ?><span class="approval-link-count"><?= $pendingListingCount ?></span><?php endif; ?>
      </a>
      <a class="side-link <?= $adminPage === 'password_resets' ? 'active' : '' ?>" href="admin.php?page=password_resets" title="Reset password" <?= $adminPage === 'password_resets' ? 'aria-current="page"' : '' ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"/></svg>
        <span>Reset password</span><?php if ($pendingPasswordResetCount > 0): ?><span class="approval-link-count"><?= $pendingPasswordResetCount ?></span><?php endif; ?>
      </a>
      <a class="side-link <?= $adminPage === 'activities' ? 'active' : '' ?>" href="admin.php?page=activities" title="Aktivitas" <?= $adminPage === 'activities' ? 'aria-current="page"' : '' ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 8v5l3 2"/><circle cx="12" cy="12" r="9"/><path d="M3 4v5h5"/></svg>
        <span>Aktivitas</span>
      </a>
      <?php if ($isSuperadmin): ?>
      <a class="side-link <?= $adminPage === 'admins' ? 'active' : '' ?>" href="admin.php?page=admins" title="Kelola admin" <?= $adminPage === 'admins' ? 'aria-current="page"' : '' ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0"/><path d="m18 8 2 2 3-3"/></svg>
        <span>Kelola admin</span>
      </a>
      <?php endif; ?>
      <div class="sidebar-bottom">
        <p class="side-caption">NAVIGASI</p>
        <a class="store-link" href="index.php">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10h18l-2 11H5L3 10Z"/><path d="M7 10a5 5 0 0 1 10 0M9 14v3m6-3v3"/></svg>
          <span>Kembali ke toko</span>
        </a>
      </div>
    </aside>
    <main class="main">
      <header class="topbar">
        <div class="breadcrumb">SecondSpace <span>&nbsp;/&nbsp;</span> <strong><?= escapeHtml($adminPageTitles[$adminPage]) ?></strong></div>
        <div class="admin-user">
          <span class="admin-avatar"><?= escapeHtml(strtoupper(substr($adminDisplayUsername, 0, 1))) ?></span>
          <span class="admin-user-copy"><strong><?= escapeHtml($adminDisplayUsername) ?></strong><span><?= $isSuperadmin ? 'Superadmin' : 'Administrator' ?></span></span>
          <form class="logout-form" method="post" action="admin.php">
            <input type="hidden" name="csrf_token" value="<?= escapeHtml($csrfToken) ?>">
            <input type="hidden" name="action" value="logout">
            <button class="logout-button" type="submit">Keluar</button>
          </form>
        </div>
      </header>
      <?php if ($flashMessage !== ''): ?><p class="flash-message" role="status"><?= escapeHtml((string) $flashMessage) ?></p><?php endif; ?>
      <?php if ($errorMessage !== ''): ?><p class="error-message" role="alert"><?= escapeHtml($errorMessage) ?></p><?php endif; ?>
      <?php if ($adminPage === 'password_resets' && $resetLink !== ''): ?>
        <p class="setup-message">
          Pastikan identitas pemohon diverifikasi melalui jalur tepercaya sebelum membagikan tautan ini.
          Tautan berlaku 20 menit dan hanya dapat digunakan sekali.
          <a href="<?= escapeHtml($resetLink) ?>" target="_blank" rel="noopener noreferrer">Buka tautan reset</a>
        </p>
      <?php endif; ?>
      <?php if ($adminPage === 'admins' && $isSuperadmin): ?>
      <section id="admins">
        <div class="page-heading">
          <div><div class="eyebrow">AKSES DASHBOARD</div><h1>Kelola admin</h1><p>Buat atau perbarui akun administrator yang dapat masuk ke dashboard.</p></div>
        </div>
        <div class="panel table-panel">
          <div class="panel-heading">
            <div><h2 class="table-title">Tambah admin baru</h2><p>Username 3–120 karakter; password minimal 12 karakter.</p></div>
          </div>
          <form method="post" action="admin.php?page=admins" class="filter-row" style="padding:18px">
            <input type="hidden" name="csrf_token" value="<?= escapeHtml($csrfToken) ?>">
            <input type="hidden" name="action" value="create_admin">
            <label>Username <input name="username" maxlength="120" autocomplete="username" required></label>
            <label>Password <input name="password" type="password" maxlength="1024" autocomplete="new-password" required></label>
            <button class="login-submit" type="submit" style="width:auto;padding:12px 18px">Buat admin</button>
          </form>
        </div>
        <section class="panel table-panel" style="margin-top:18px">
          <div class="panel-heading"><div><h2 class="table-title">Admin terdaftar</h2><p><?= count($adminRows) ?> akun admin database</p></div></div>
          <div class="table-wrap">
            <table>
              <thead><tr><th>Username</th><th>Role</th><th>Status</th><th>Dibuat</th><th>Aksi</th></tr></thead>
              <tbody>
              <?php if (count($adminRows) === 0): ?>
                <tr><td colspan="5" class="table-empty">Belum ada akun admin database.</td></tr>
              <?php else: foreach ($adminRows as $admin): ?>
                <tr>
                  <td><?= escapeHtml((string) $admin['username']) ?></td>
                  <td><span class="status-badge">Admin</span></td>
                  <td><?= (int) $admin['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?></td>
                  <td><?= escapeHtml(formatLocalDateTime((string) $admin['created_at'])) ?></td>
                  <td>
                    <details>
                      <summary>Perbarui</summary>
                      <form method="post" action="admin.php?page=admins" style="display:grid;gap:8px;min-width:230px">
                        <input type="hidden" name="csrf_token" value="<?= escapeHtml($csrfToken) ?>">
                        <input type="hidden" name="action" value="update_admin">
                        <input type="hidden" name="admin_id" value="<?= (int) $admin['id'] ?>">
                        <input name="username" value="<?= escapeHtml((string) $admin['username']) ?>" maxlength="120" required>
                        <input name="password" type="password" minlength="12" maxlength="1024" autocomplete="new-password" placeholder="Password baru" required>
                        <button type="submit" class="login-submit" style="width:auto;padding:8px 12px">Simpan</button>
                      </form>
                    </details>
                    <form method="post" action="admin.php?page=admins" style="display:inline;margin-left:8px" onsubmit="return confirm('Hapus akun admin ini?')">
                      <input type="hidden" name="csrf_token" value="<?= escapeHtml($csrfToken) ?>">
                      <input type="hidden" name="action" value="delete_admin">
                      <input type="hidden" name="admin_id" value="<?= (int) $admin['id'] ?>">
                      <button type="submit" class="reject-button">Hapus</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
              </tbody>
            </table>
          </div>
        </section>
      </section>
      <?php elseif ($adminPage === 'overview'): ?>
      <section id="overview">
        <div class="page-heading">
          <div><div class="eyebrow">OVERVIEW MARKETPLACE</div><h1>Selamat datang, Admin.</h1><p>Ringkasan barang, transaksi, pengguna, dan ulasan barang.</p></div>
          <div class="date-pill"><?= escapeHtml(date('d M Y')) ?></div>
        </div>
        <div class="stats-grid">
          <a class="stat-card stat-card-link" href="admin.php?page=products" aria-label="Lihat <?= $stats['total_products'] ?> barang">
            <div class="stat-head"><span>Total barang</span><span class="stat-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 16l9 5 9-5"/></svg></span></div>
            <div class="stat-value"><?= number_format($stats['total_products'], 0, ',', '.') ?></div><div class="stat-foot">Barang aktif dan katalog tersimpan</div>
          </a>
          <a class="stat-card stat-card-link" href="admin.php?page=categories" aria-label="Lihat <?= $stats['total_categories'] ?> kategori aktif">
            <div class="stat-head"><span>Kategori aktif</span><span class="stat-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 13 11 22 2 13V4h9l9 9Z"/><circle cx="7" cy="9" r="1"/></svg></span></div>
            <div class="stat-value"><?= number_format($stats['total_categories'], 0, ',', '.') ?></div><div class="stat-foot">Kategori dengan barang aktif</div>
          </a>
          <a class="stat-card stat-card-link" href="admin.php?page=locations" aria-label="Lihat <?= $stats['total_locations'] ?> area COD">
            <div class="stat-head"><span>Area COD</span><span class="stat-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></svg></span></div>
            <div class="stat-value"><?= number_format($stats['total_locations'], 0, ',', '.') ?></div><div class="stat-foot">Area dengan barang tersedia</div>
          </a>
          <a class="stat-card stat-card-link" href="admin.php?page=reviews" aria-label="Lihat <?= $stats['total_reviews'] ?> ulasan">
            <div class="stat-head"><span>Total ulasan</span><span class="stat-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9L12 3Z"/></svg></span></div>
            <div class="stat-value"><?= number_format($stats['total_reviews'], 0, ',', '.') ?></div><div class="stat-foot">Ulasan barang</div>
          </a>
          <a class="stat-card stat-card-link" href="admin.php?page=users" aria-label="Lihat <?= $stats['total_users'] ?> pengguna terdaftar">
            <div class="stat-head"><span>Pengguna terdaftar</span><span class="stat-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="4"/><path d="M2 21v-2a7 7 0 0 1 14 0v2M19 8v6m3-3h-6"/></svg></span></div>
            <div class="stat-value"><?= number_format($stats['total_users'], 0, ',', '.') ?></div><div class="stat-foot">Akun yang sudah mendaftar</div>
          </a>
          <a class="stat-card stat-card-link" href="admin.php?page=transactions" aria-label="Lihat <?= $stats['total_transactions'] ?> transaksi">
            <div class="stat-head"><span>Transaksi dilaporkan</span><span class="stat-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v14H4zM8 9h8m-8 4h5"/></svg></span></div>
            <div class="stat-value"><?= number_format($stats['total_transactions'], 0, ',', '.') ?></div><div class="stat-foot">Laporan transaksi dari pengguna</div>
          </a>
          <a class="stat-card stat-card-link" href="admin.php?page=approvals" aria-label="Lihat <?= $pendingListingCount ?> barang yang menunggu persetujuan">
            <div class="stat-head"><span>Menunggu persetujuan</span><span class="stat-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span></div>
            <div class="stat-value"><?= number_format($pendingListingCount, 0, ',', '.') ?></div><div class="stat-foot">Barang menunggu ditinjau · Lihat daftar &rarr;</div>
          </a>
        </div>
        <div class="overview-grid">
          <section class="panel" aria-labelledby="category-title">
            <div class="panel-heading"><div><h2 id="category-title">Barang per kategori</h2><p>Distribusi barang yang sedang tampil</p></div><a class="text-link" href="admin.php?page=products">Lihat daftar &rarr;</a></div>
            <?php if ($categoryRows === []): ?>
              <div class="empty-category">Belum ada barang di katalog.</div>
            <?php else: ?>
              <div class="category-list">
                <?php foreach ($categoryRows as $categoryRow): ?>
                  <?php $barWidth = (int) round(((int) $categoryRow['total'] / max(1, $stats['total_products'])) * 100); ?>
                  <div class="category-row">
                    <span class="category-name"><?= escapeHtml($categoryRow['category']) ?></span>
                    <span class="bar-track"><span class="bar-fill" style="display:block;width:<?= $barWidth ?>%"></span></span>
                    <span class="category-count"><?= number_format((int) $categoryRow['total'], 0, ',', '.') ?></span>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </section>
          <section class="panel" aria-labelledby="rating-title">
            <div class="panel-heading"><div><h2 id="rating-title">Kepuasan komunitas</h2><p>Nilai dari ulasan yang diterima</p></div></div>
            <div class="review-summary">
              <div class="rating-line"><span class="rating-number"><?= number_format($stats['average_rating'], 1, ',', '.') ?></span><span class="stars" aria-label="Rating rata-rata">★★★★★</span></div>
              <div class="rating-caption">Rata-rata rating dari ulasan tersimpan</div>
              <div class="review-divider"></div>
              <div class="review-note"><span>Total ulasan</span><strong><?= number_format($stats['total_reviews'], 0, ',', '.') ?> ulasan</strong></div>
              <div class="review-note" style="margin-top:10px"><span>Status katalog</span><strong><?= $stats['total_products'] > 0 ? 'Aktif' : 'Belum ada barang' ?></strong></div>
            </div>
          </section>
        </div>
      </section>
      <?php elseif ($adminPage === 'categories' || $adminPage === 'locations'): ?>
      <div class="page-heading"><div><div class="eyebrow">RINGKASAN KATALOG</div><h1><?= escapeHtml($adminPageTitles[$adminPage]) ?></h1><p>Daftar <?= $adminPage === 'categories' ? 'kategori yang digunakan barang aktif' : 'area COD dari barang yang tampil' ?>.</p></div></div>
      <section class="panel table-panel" aria-label="<?= escapeHtml($adminPageTitles[$adminPage]) ?>">
        <div class="panel-heading"><div><h2 class="table-title"><?= $adminPage === 'categories' ? 'Kategori barang' : 'Lokasi barang' ?></h2><p><?= count($directoryRows) ?> <?= $adminPage === 'categories' ? 'kategori' : 'area' ?> tersedia</p></div></div>
        <div class="table-wrap">
          <table>
            <thead><tr><th><?= $adminPage === 'categories' ? 'Kategori' : 'Area COD' ?></th><th>Jumlah barang aktif</th></tr></thead>
            <tbody><?php foreach ($directoryRows as $directoryRow): ?>
              <tr><td><?= escapeHtml($directoryRow['name']) ?></td><td><?= number_format((int) $directoryRow['total'], 0, ',', '.') ?></td></tr>
            <?php endforeach; ?></tbody>
          </table>
          <?php if ($directoryRows === []): ?><div class="empty-table"><strong>Belum ada data.</strong>Data katalog akan muncul di sini saat barang tersedia.</div><?php endif; ?>
        </div>
      </section>
      <?php elseif ($adminPage === 'reviews'): ?>
      <div class="page-heading"><div><div class="eyebrow">ULASAN MARKETPLACE</div><h1>Rating dan ulasan</h1><p>Rating katalog dan ulasan transaksi dari pembeli.</p></div></div>
      <section class="panel table-panel" aria-label="Daftar ulasan">
        <div class="panel-heading"><div><h2 class="table-title">Semua ulasan</h2><p>Rating dan ulasan yang tersimpan</p></div></div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Jenis</th><th>Barang</th><th>Pemberi rating</th><th>Rating</th><th>Ulasan</th><th>Waktu</th></tr></thead>
            <tbody><?php foreach ($reviewRows as $review): ?>
              <tr>
                <td><span class="category-tag"><?= escapeHtml($review['review_type']) ?></span></td>
                <td><?= escapeHtml($review['item_name']) ?></td>
                <td><?= escapeHtml($review['reviewer_name']) ?></td>
                <td><span class="stars" aria-label="<?= (int) $review['rating'] ?> dari 5"><?= str_repeat('★', (int) $review['rating']) ?><?= str_repeat('☆', 5 - (int) $review['rating']) ?></span></td>
                <td><?= $review['review_text'] !== '' ? escapeHtml($review['review_text']) : '—' ?></td>
                <td><?= escapeHtml(formatLocalDateTime((string) $review['created_at'])) ?></td>
              </tr>
            <?php endforeach; ?></tbody>
          </table>
          <?php if ($reviewRows === []): ?><div class="empty-table"><strong>Belum ada ulasan.</strong>Ulasan barang akan muncul di sini.</div><?php endif; ?>
        </div>
      </section>
      <?php elseif ($adminPage === 'users'): ?>
      <div class="page-heading"><div><div class="eyebrow">AKUN MARKETPLACE</div><h1>Pengguna terdaftar</h1><p>Verifikasi NIM akun lama melalui data kampus tepercaya sebelum menyimpannya.</p></div></div>
      <section class="panel table-panel" aria-label="Pengguna terdaftar">
        <div class="panel-heading"><div><h2 class="table-title">Daftar pengguna</h2><p><?= number_format(count($userRows), 0, ',', '.') ?> akun terdaftar</p></div></div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Nama</th><th>Email</th><th>NIM</th><th>Kampus</th><th>Kota / area</th><th>Tahun masuk</th><th>Barang dipasang</th><th>Terdaftar</th></tr></thead>
            <tbody><?php foreach ($userRows as $userRow): ?>
              <tr>
                <td><?= escapeHtml($userRow['name']) ?></td>
                <td><?= escapeHtml($userRow['email']) ?></td>
                <td>
                  <form class="user-student-id-form" method="post" action="admin.php?page=users">
                    <input type="hidden" name="csrf_token" value="<?= escapeHtml($csrfToken) ?>">
                    <input type="hidden" name="action" value="update_user_nim">
                    <input type="hidden" name="user_id" value="<?= (int) $userRow['id'] ?>">
                    <input name="student_id" aria-label="NIM untuk <?= escapeHtml($userRow['name']) ?>" required maxlength="40" pattern="[A-Za-z0-9][A-Za-z0-9.\x2F\x2D]{3,39}" value="<?= escapeHtml((string) ($userRow['student_id'] ?? '')) ?>">
                    <button type="submit">Simpan NIM</button>
                  </form>
                </td>
                <td><?= escapeHtml($userRow['campus'] !== '' ? $userRow['campus'] : '—') ?></td>
                <td><?= escapeHtml($userRow['city'] !== '' ? $userRow['city'] : '—') ?></td>
                <td><?= $userRow['enrollment_year'] === null ? '—' : (int) $userRow['enrollment_year'] ?></td>
                <td><?= number_format((int) $userRow['listing_count'], 0, ',', '.') ?></td>
                <td><?= escapeHtml(formatLocalDateTime((string) $userRow['created_at'])) ?></td>
              </tr>
            <?php endforeach; ?></tbody>
          </table>
          <?php if ($userRows === []): ?><div class="empty-table"><strong>Belum ada pengguna.</strong>Akun yang mendaftar akan tampil di sini.</div><?php endif; ?>
        </div>
      </section>
      <?php elseif ($adminPage === 'password_resets'): ?>
      <div class="page-heading"><div><div class="eyebrow">PEMULIHAN AKUN</div><h1>Permintaan reset password</h1><p>Permintaan baru hanya dibuat setelah email dan NIM cocok. Tinjau permintaan, lalu setujui agar pengguna dapat membuat password baru.</p></div></div>
      <section class="panel table-panel" aria-label="Permintaan reset password">
        <div class="panel-heading"><div><h2 class="table-title">Permintaan terbaru</h2><p>Pastikan data pengguna lama sudah memiliki NIM sebelum menyetujui.</p></div></div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Nama</th><th>Email akun</th><th>NIM akun</th><th>Status</th><th>Waktu permintaan</th><th>Aksi</th></tr></thead>
            <tbody><?php foreach ($passwordResetRows as $resetRequest): ?>
              <tr>
                <td><?= escapeHtml($resetRequest['name']) ?></td>
                <td><?= escapeHtml($resetRequest['email']) ?></td>
                <td><?= escapeHtml((string) ($resetRequest['student_id'] ?? '—')) ?></td>
                <td><?= $resetRequest['status'] === 'pending' ? 'Menunggu ditinjau' : ($resetRequest['status'] === 'issued' ? 'Disetujui' : 'Selesai') ?></td>
                <td><?= escapeHtml(formatLocalDateTime((string) $resetRequest['created_at'])) ?></td>
                <td>
                  <?php if ($resetRequest['status'] === 'pending'): ?>
                    <div class="reset-request-actions">
                      <form method="post" action="admin.php?page=password_resets">
                        <input type="hidden" name="csrf_token" value="<?= escapeHtml($csrfToken) ?>">
                        <input type="hidden" name="action" value="issue_password_reset">
                        <input type="hidden" name="request_id" value="<?= (int) $resetRequest['id'] ?>">
                        <button type="submit">Setujui reset password</button>
                      </form>
                    </div>
                  <?php else: ?>
                    —
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?></tbody>
          </table>
          <?php if ($passwordResetRows === []): ?><div class="empty-table"><strong>Belum ada permintaan reset.</strong>Permintaan pengguna akan muncul di sini.</div><?php endif; ?>
        </div>
      </section>
      <?php elseif ($adminPage === 'transactions'): ?>
      <div class="page-heading"><div><div class="eyebrow">RIWAYAT TRANSAKSI</div><h1>Transaksi dilaporkan</h1><p>Transaksi yang dicatat pengguna.</p></div></div>
      <section class="panel table-panel" aria-label="Transaksi dilaporkan">
        <div class="panel-heading"><div><h2 class="table-title">Daftar transaksi</h2><p>Semua transaksi yang tercatat</p></div></div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Barang</th><th>Pembeli</th><th>Penjual</th><th>Jumlah</th><th>Lokasi</th><th>Waktu</th></tr></thead>
            <tbody><?php foreach ($transactionRows as $transaction): ?>
              <tr>
                <td><?= escapeHtml($transaction['product_name']) ?></td>
                <td><?= escapeHtml($transaction['buyer_name']) ?></td>
                <td><?= escapeHtml($transaction['seller']) ?></td>
                <td class="price-cell">Rp<?= number_format((int) $transaction['amount'], 0, ',', '.') ?></td>
                <td><?= escapeHtml($transaction['location']) ?></td>
                <td><?= escapeHtml(formatLocalDateTime((string) $transaction['created_at'])) ?></td>
              </tr>
            <?php endforeach; ?></tbody>
          </table>
          <?php if ($transactionRows === []): ?><div class="empty-table"><strong>Belum ada transaksi.</strong>Transaksi yang selesai akan tercatat di sini.</div><?php endif; ?>
        </div>
      </section>
      <?php elseif ($adminPage === 'activities'): ?>
      <div class="page-heading"><div><div class="eyebrow">AKTIVITAS MARKETPLACE</div><h1>Aktivitas</h1><p>Pendaftaran akun, barang yang dipasang, dan transaksi yang tercatat.</p></div></div>
      <section class="panel table-panel" id="activities" aria-labelledby="activities-title">
        <div class="panel-heading"><div><h2 class="table-title" id="activities-title">Aktivitas terbaru</h2><p>Pendaftaran akun, barang yang dipasang, dan transaksi yang tercatat</p></div></div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Aktivitas</th><th>Detail</th><th>Pengguna</th><th>Nilai</th><th>Waktu</th></tr></thead>
            <tbody>
              <?php foreach ($activityRows as $activity): ?>
                <tr>
                  <td><span class="category-tag"><?= match ($activity['activity_type']) {
                      'registration' => 'Pendaftaran',
                      'listing' => 'Barang dipasang',
                      default => 'Transaksi dilaporkan',
                  } ?></span></td>
                  <td><?= escapeHtml($activity['activity_name']) ?></td>
                  <td><?= escapeHtml($activity['actor']) ?></td>
                  <td class="price-cell"><?= $activity['amount'] === null ? '—' : 'Rp' . number_format((int) $activity['amount'], 0, ',', '.') ?></td>
                  <td><?= escapeHtml(formatLocalDateTime((string) $activity['created_at'])) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <?php if ($activityRows === []): ?><div class="empty-table"><strong>Belum ada aktivitas.</strong>Pendaftaran, barang, dan transaksi akan muncul di sini.</div><?php endif; ?>
        </div>
      </section>
      <?php elseif ($adminPage === 'approvals'): ?>
      <div class="page-heading"><div><div class="eyebrow">TINJAUAN BARANG BARU</div><h1>Persetujuan barang</h1><p>Setujui barang agar tampil di Jelajahi, atau tolak dengan alasan yang jelas.</p></div></div>
      <section class="panel table-panel" aria-labelledby="approvals-title">
        <div class="panel-heading"><div><h2 class="table-title" id="approvals-title">Menunggu persetujuan</h2><p><?= number_format($pendingListingCount, 0, ',', '.') ?> barang menunggu ditinjau</p></div></div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Barang</th><th>Deskripsi</th><th>Harga</th><th>Penjual</th><th>Lokasi</th><th>Dipasang</th><th>Aksi</th></tr></thead>
            <tbody>
              <?php foreach ($approvalRows as $listing): ?>
                <tr>
                  <td><div class="product-cell"><img class="product-thumb" src="api.php?resource=listing_image&amp;id=<?= (int) $listing['id'] ?>" alt="" loading="lazy"><span class="product-copy"><strong><?= escapeHtml($listing['name']) ?></strong><span><?= escapeHtml($listing['category']) ?> · <?= escapeHtml($listing['condition']) ?></span></span></div></td>
                  <td class="approval-description"><?= escapeHtml($listing['description']) ?></td>
                  <td class="price-cell">Rp<?= number_format((int) $listing['price'], 0, ',', '.') ?></td>
                  <td class="seller-cell"><?= escapeHtml($listing['seller_name']) ?></td>
                  <td><?= escapeHtml($listing['campus']) ?> · <?= escapeHtml($listing['province']) ?><br><?= escapeHtml($listing['location']) ?></td>
                  <td><?= escapeHtml(formatLocalDateTime((string) $listing['created_at'])) ?></td>
                  <td>
                    <div class="approval-actions">
                      <form method="post" action="admin.php?page=approvals">
                        <input type="hidden" name="csrf_token" value="<?= escapeHtml($csrfToken) ?>">
                        <input type="hidden" name="action" value="approve_listing">
                        <input type="hidden" name="listing_id" value="<?= (int) $listing['id'] ?>">
                        <button type="submit">Setujui &amp; terbitkan</button>
                      </form>
                      <form method="post" action="admin.php?page=approvals">
                        <input type="hidden" name="csrf_token" value="<?= escapeHtml($csrfToken) ?>">
                        <input type="hidden" name="action" value="reject_listing">
                        <input type="hidden" name="listing_id" value="<?= (int) $listing['id'] ?>">
                        <textarea name="rejection_reason" maxlength="500" required placeholder="Tuliskan alasan penolakan (maks. 500 karakter)"></textarea>
                        <button class="reject-button" type="submit">Tolak barang</button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <?php if ($approvalRows === []): ?><div class="empty-table"><strong>Tidak ada barang yang menunggu.</strong>Barang baru dari pengguna akan muncul di sini.</div><?php endif; ?>
        </div>
      </section>
      <?php elseif ($adminPage === 'products'): ?>
      <div class="page-heading"><div><div class="eyebrow">KATALOG MARKETPLACE</div><h1>Kelola barang</h1><p>Cari dan kelola daftar barang yang dipasang mahasiswa.</p></div></div>
      <section class="panel table-panel" id="products" aria-labelledby="products-title">
        <div class="panel-heading"><div><h2 class="table-title" id="products-title">Barang di marketplace</h2><p>Kelola daftar barang yang dipasang mahasiswa</p></div></div>
        <div class="table-tools">
          <label class="search-box" for="product-search">
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 4.5 4.5"/></svg>
            <input id="product-search" type="search" placeholder="Cari nama, penjual, kategori, kampus, provinsi..." autocomplete="off">
          </label>
          <span class="result-count" id="result-count"><?= number_format(count($productRows), 0, ',', '.') ?> barang ditampilkan</span>
        </div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Barang</th><th>Kategori</th><th>Harga</th><th>Penjual</th><th>Lokasi</th><th>Rating</th><th><span class="sr-only">Aksi</span></th></tr></thead>
            <tbody id="product-table-body">
              <?php foreach ($productRows as $product): ?>
                <?php $searchText = implode(' ', [$product['name'], $product['category'], $product['seller'], $product['location'], $product['province'], $product['campus']]); ?>
                <tr data-search="<?= escapeHtml(strtolower($searchText)) ?>">
                  <td><div class="product-cell">
                    <?php if ($product['image'] !== ''): ?>
                      <img class="product-thumb" src="<?= escapeHtml($product['image']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
                    <?php else: ?>
                      <span class="product-thumb product-placeholder" aria-hidden="true">&#9633;</span>
                    <?php endif; ?>
                    <span class="product-copy"><strong><?= escapeHtml($product['name']) ?></strong><span>#<?= (int) $product['id'] ?> &middot; <?= escapeHtml(formatLocalDateTime((string) $product['created_at'], 'd M Y')) ?></span></span>
                  </div></td>
                  <td><span class="category-tag"><?= escapeHtml($product['category']) ?></span></td>
                  <td class="price-cell">Rp<?= number_format((int) $product['price'], 0, ',', '.') ?></td>
                  <td class="seller-cell"><?= escapeHtml($product['seller']) ?></td>
                  <td><?= escapeHtml($product['location']) ?><?= $product['province'] !== '' ? ' · ' . escapeHtml($product['province']) : '' ?></td>
                  <td><?= number_format((float) $product['rating'], 1, ',', '.') ?> <span class="stars" aria-hidden="true">&starf;</span> <span style="color:#9aa29a">(<?= (int) $product['reviews'] ?>)</span></td>
                  <td><div class="row-actions">
                    <form class="delete-product-form" method="post" action="admin.php?page=products">
                      <input type="hidden" name="csrf_token" value="<?= escapeHtml($csrfToken) ?>">
                      <input type="hidden" name="action" value="delete_product">
                      <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                      <input type="hidden" name="product_source" value="<?= escapeHtml($product['source']) ?>">
                      <button class="delete-button" type="submit" aria-label="<?= $product['source'] === 'listing' ? 'Turunkan' : 'Hapus' ?> <?= escapeHtml($product['name']) ?>"><?= $product['source'] === 'listing' ? 'Turunkan' : 'Hapus' ?></button>
                    </form>
                  </div></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <?php if ($productRows === []): ?>
            <div class="empty-table" id="empty-products"><strong>Belum ada barang.</strong>Barang yang dipasang akan muncul di sini.</div>
          <?php else: ?>
            <div class="empty-table" id="no-search-results" hidden><strong>Tidak ada hasil.</strong>Coba kata kunci pencarian yang lain.</div>
          <?php endif; ?>
        </div>
      </section>
      <?php endif; ?>
    </main>
  </div>
  <script src="admin.js?v=2" defer></script>
<?php endif; ?>
</body>
</html>
