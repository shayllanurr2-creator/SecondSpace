<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'database.php';

final class ApiException extends RuntimeException
{
    public int $status;

    public function __construct(string $message, int $status)
    {
        parent::__construct($message);
        $this->status = $status;
    }
}

function respond(int $status, array $payload): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        http_response_code(500);
        echo '{"error":"Respons JSON gagal dibuat."}';
        exit;
    }

    echo $json;
    exit;
}

function readJsonBody(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== 0) {
        throw new ApiException('Content-Type harus application/json.', 415);
    }

    $rawBody = file_get_contents('php://input');
    if ($rawBody === false || trim($rawBody) === '') {
        throw new ApiException('Body JSON wajib diisi.', 400);
    }

    $body = json_decode($rawBody, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($body)) {
        throw new ApiException('Body JSON tidak valid.', 400);
    }

    return $body;
}

function validateText(array $body, string $field, int $maxLength): string
{
    $value = $body[$field] ?? null;
    if (!is_string($value)) {
        throw new ApiException("Field {$field} wajib berupa teks.", 422);
    }

    $value = trim($value);
    if ($value === '' || preg_match('/\A.{1,' . $maxLength . '}\z/us', $value) !== 1) {
        throw new ApiException("Field {$field} wajib diisi dan maksimal {$maxLength} karakter.", 422);
    }

    return $value;
}

function serializeProduct(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => $row['name'],
        'category' => $row['category'],
        'condition' => $row['condition'],
        'price' => (int) $row['price'],
        'location' => $row['location'],
        'description' => $row['description'],
        'image' => $row['image'],
        'seller' => $row['seller'],
        'avatar' => $row['avatar'],
        'rating' => (float) $row['rating'],
        'reviews' => (int) $row['reviews'],
        'posted' => (int) $row['id'],
        'views' => (int) $row['views'],
        'created_at' => $row['created_at'],
    ];
}

function startApiUserSession(): void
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

function requireApiUser(): int
{
    startApiUserSession();
    $userId = $_SESSION['user']['id'] ?? null;
    if (!is_int($userId)) {
        throw new ApiException('Silakan masuk terlebih dahulu.', 401);
    }

    return $userId;
}

function requireApiCsrf(): void
{
    $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($csrfToken) || !isset($_SESSION['user_csrf']) || !hash_equals($_SESSION['user_csrf'], $csrfToken)) {
        throw new ApiException('Sesi keamanan tidak valid. Muat ulang halaman lalu coba lagi.', 403);
    }
}

function validateImageData(array $body, string $field = 'image'): array
{
    $image = $body[$field] ?? null;
    if (!is_string($image) || strlen($image) > 3_000_000
        || preg_match('/^data:(image\\/(?:jpeg|png|webp));base64,([A-Za-z0-9+\\/=]+)$/', $image, $matches) !== 1) {
        throw new ApiException('Foto harus berupa JPEG, PNG, atau WebP dengan ukuran maksimal 2 MB.', 422);
    }

    $binary = base64_decode($matches[2], true);
    if ($binary === false || strlen($binary) > 2_000_000) {
        throw new ApiException('Ukuran foto maksimal 2 MB.', 422);
    }
    $imageInfo = getimagesizefromstring($binary);
    if ($imageInfo === false || $imageInfo['mime'] !== $matches[1]) {
        throw new ApiException('Isi file foto tidak valid.', 422);
    }

    return ['data' => base64_encode($binary), 'mime' => $matches[1]];
}

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $resource = $_GET['resource'] ?? 'products';
    $supportedResources = ['products', 'health', 'transactions', 'transaction_reviews', 'profile', 'listings', 'listing_image', 'chats', 'chat_messages'];
    if (!is_string($resource) || !in_array($resource, $supportedResources, true)) {
        throw new ApiException('Resource tidak ditemukan.', 404);
    }

    if ($resource === 'health') {
        if ($method !== 'GET') {
            header('Allow: GET');
            throw new ApiException('Metode tidak diizinkan.', 405);
        }
        getDatabase();
        respond(200, ['status' => 'ok']);
    }

    if ($resource === 'profile') {
        if (!in_array($method, ['GET', 'PUT'], true)) {
            header('Allow: GET, PUT');
            throw new ApiException('Metode tidak diizinkan.', 405);
        }
        $userId = requireApiUser();
        requireApiCsrf();
        $database = getDatabase();

        if ($method === 'PUT') {
            $body = readJsonBody();
            $name = validateText($body, 'name', 120);
            $campus = validateText($body, 'campus', 120);
            $city = validateText($body, 'city', 100);
            $studentId = $body['student_id'] ?? '';
            if (!is_string($studentId)) {
                throw new ApiException('NIM wajib berupa teks.', 422);
            }
            $studentId = trim($studentId);
            if ($studentId !== '' && preg_match('/\A[A-Za-z0-9][A-Za-z0-9.\/-]{3,39}\z/', $studentId) !== 1) {
                throw new ApiException('Masukkan NIM yang valid (4–40 karakter, huruf, angka, titik, garis miring, atau tanda hubung).', 422);
            }

            $yearValue = $body['enrollment_year'] ?? null;
            $enrollmentYear = null;
            if ($yearValue !== null && $yearValue !== '') {
                if (!is_int($yearValue) && !is_string($yearValue)) {
                    throw new ApiException('Tahun masuk tidak valid.', 422);
                }
                $enrollmentYear = filter_var($yearValue, FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1950, 'max_range' => (int) date('Y')],
                ]);
                if ($enrollmentYear === false) {
                    throw new ApiException('Tahun masuk tidak valid.', 422);
                }
            }

            $profileImage = null;
            if (array_key_exists('profile_image', $body)) {
                $profileImage = $body['profile_image'] === null
                    ? ['data' => '', 'mime' => '']
                    : validateImageData($body, 'profile_image');
            }

            $imageUpdate = $profileImage === null
                ? ''
                : ', profile_image_data = :profile_image_data, profile_image_mime = :profile_image_mime';
            $parameters = [
                'name' => $name,
                'student_id' => $studentId === '' ? null : $studentId,
                'campus' => $campus,
                'city' => $city,
                'enrollment_year' => $enrollmentYear,
                'user_id' => $userId,
            ];
            if ($profileImage !== null) {
                $parameters['profile_image_data'] = $profileImage['data'];
                $parameters['profile_image_mime'] = $profileImage['mime'];
            }

            try {
                $statement = $database->prepare(
                    'UPDATE users
                     SET name = :name, student_id = :student_id, campus = :campus,
                         city = :city, enrollment_year = :enrollment_year' . $imageUpdate . '
                     WHERE id = :user_id'
                );
                $statement->execute($parameters);
            } catch (PDOException $error) {
                if ((int) $error->getCode() === 23000 || str_contains(strtolower($error->getMessage()), 'unique')) {
                    throw new ApiException('NIM tersebut sudah digunakan akun lain.', 409);
                }
                throw $error;
            }

            if (isset($_SESSION['user']) && is_array($_SESSION['user'])) {
                $_SESSION['user']['name'] = $name;
                $_SESSION['user']['campus'] = $campus;
                $_SESSION['user']['city'] = $city;
                $_SESSION['user']['enrollment_year'] = $enrollmentYear;
            }
        }

        $statement = $database->prepare(
            'SELECT name, email, student_id, campus, city, enrollment_year,
                    profile_image_data, profile_image_mime
             FROM users WHERE id = :user_id LIMIT 1'
        );
        $statement->execute(['user_id' => $userId]);
        $profile = $statement->fetch();
        if ($profile === false) {
            throw new ApiException('Profil pengguna tidak ditemukan.', 404);
        }

        $profileImageData = $profile['profile_image_data'] ?? '';
        $profileImageMime = $profile['profile_image_mime'] ?? '';
        $profileImage = is_string($profileImageData)
            && $profileImageData !== ''
            && in_array($profileImageMime, ['image/jpeg', 'image/png', 'image/webp'], true)
                ? 'data:' . $profileImageMime . ';base64,' . $profileImageData
                : null;
        $profileData = [
            'name' => $profile['name'],
            'email' => $profile['email'],
            'student_id' => $profile['student_id'],
            'campus' => $profile['campus'],
            'city' => $profile['city'],
            'enrollment_year' => $profile['enrollment_year'] === null ? null : (int) $profile['enrollment_year'],
            'profile_image' => $profileImage,
        ];

        if ($method === 'PUT') {
            respond(200, ['data' => ['profile' => $profileData]]);
        }

        $statement = $database->prepare(
            "SELECT id, name, category, `condition`, price, location, description, created_at, is_reserved
             FROM marketplace_listings
             WHERE seller_user_id = :user_id AND status = 'active' AND moderation_status = 'approved'
             ORDER BY created_at DESC, id DESC
             LIMIT 100"
        );
        $statement->execute(['user_id' => $userId]);
        $listings = array_map(static function (array $listing): array {
            return [
                'id' => (int) $listing['id'],
                'name' => $listing['name'],
                'category' => $listing['category'],
                'condition' => $listing['condition'],
                'price' => (int) $listing['price'],
                'location' => $listing['location'],
                'description' => $listing['description'],
                'is_reserved' => (bool) $listing['is_reserved'],
                'image' => 'api.php?resource=listing_image&id=' . (int) $listing['id'],
                'created_at' => $listing['created_at'],
            ];
        }, $statement->fetchAll());

        respond(200, [
            'data' => [
                'profile' => $profileData,
                'listings' => $listings,
            ],
        ]);
    }

    if ($resource === 'listing_image') {
        if ($method !== 'GET') {
            header('Allow: GET');
            throw new ApiException('Metode tidak diizinkan.', 405);
        }
        $listingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($listingId === false || $listingId === null) {
            throw new ApiException('ID barang tidak valid.', 400);
        }
        $database = getDatabase();
        startApiUserSession();
        $viewerId = $_SESSION['user']['id'] ?? null;
        $isAdmin = !empty($_SESSION['admin_authenticated']);
        $statement = $database->prepare(
            "SELECT image_data, image_mime FROM marketplace_listings
             WHERE id = :id AND (
                 (moderation_status = 'approved' AND status IN ('active', 'sold'))
                 OR (:seller_id IS NOT NULL AND seller_user_id = :seller_id AND status != 'removed')
                 OR (:is_admin = 1 AND status != 'removed')
             )"
        );
        $statement->execute([
            'id' => $listingId,
            'seller_id' => is_int($viewerId) ? $viewerId : null,
            'is_admin' => $isAdmin ? 1 : 0,
        ]);
        $image = $statement->fetch();
        if ($image === false) {
            throw new ApiException('Foto barang tidak ditemukan.', 404);
        }
        header('Content-Type: ' . $image['image_mime']);
        header('Cache-Control: ' . ($isAdmin || is_int($viewerId) ? 'private, no-store' : 'public, max-age=3600'));
        header('X-Content-Type-Options: nosniff');
        echo base64_decode($image['image_data'], true);
        exit;
    }

    if ($resource === 'chats') {
        $userId = requireApiUser();
        requireApiCsrf();
        $database = getDatabase();

        if ($method === 'GET') {
            $statement = $database->prepare(
                "SELECT t.id, t.listing_id, t.buyer_id, t.seller_id, t.updated_at,
                        l.name AS listing_name, l.price, l.location,
                        buyer.name AS buyer_name, seller.name AS seller_name,
                        (SELECT cm.message FROM chat_messages cm
                         WHERE cm.thread_id = t.id ORDER BY cm.created_at DESC, cm.id DESC LIMIT 1) AS last_message,
                        (SELECT cm.created_at FROM chat_messages cm
                         WHERE cm.thread_id = t.id ORDER BY cm.created_at DESC, cm.id DESC LIMIT 1) AS last_message_at
                 FROM chat_threads t
                 INNER JOIN marketplace_listings l ON l.id = t.listing_id
                 INNER JOIN users buyer ON buyer.id = t.buyer_id
                 INNER JOIN users seller ON seller.id = t.seller_id
                 WHERE t.buyer_id = :user_id OR t.seller_id = :user_id
                 ORDER BY t.updated_at DESC"
            );
            $statement->execute(['user_id' => $userId]);
            $threads = array_map(static function (array $thread) use ($userId): array {
                $counterpart = (int) $thread['buyer_id'] === $userId
                    ? $thread['seller_name']
                    : $thread['buyer_name'];
                return [
                    'id' => (int) $thread['id'],
                    'listing_id' => (int) $thread['listing_id'],
                    'listing_name' => $thread['listing_name'],
                    'price' => (int) $thread['price'],
                    'location' => $thread['location'],
                    'listing_image' => 'api.php?resource=listing_image&id=' . (int) $thread['listing_id'],
                    'counterpart' => $counterpart,
                    'last_message' => $thread['last_message'],
                    'last_message_at' => $thread['last_message_at'],
                ];
            }, $statement->fetchAll());
            respond(200, ['data' => $threads]);
        }

        if ($method !== 'POST') {
            header('Allow: GET, POST');
            throw new ApiException('Metode tidak diizinkan.', 405);
        }

        $body = readJsonBody();
        $listingId = filter_var($body['listing_id'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($listingId === false) {
            throw new ApiException('ID barang tidak valid.', 422);
        }
        $statement = $database->prepare(
            "SELECT id, seller_user_id FROM marketplace_listings
             WHERE id = :id AND status = 'active' AND moderation_status = 'approved' AND is_reserved = 0"
        );
        $statement->execute(['id' => $listingId]);
        $listing = $statement->fetch();
        if ($listing === false) {
            throw new ApiException('Barang tidak ditemukan atau belum disetujui.', 404);
        }
        $sellerId = (int) $listing['seller_user_id'];
        if ($sellerId === $userId) {
            throw new ApiException('Anda tidak dapat memulai chat untuk barang milik sendiri.', 422);
        }
        $statement = $database->prepare(
            'SELECT id FROM chat_threads WHERE listing_id = :listing_id AND buyer_id = :buyer_id'
        );
        $statement->execute(['listing_id' => $listingId, 'buyer_id' => $userId]);
        $thread = $statement->fetch();
        if ($thread === false) {
            $statement = $database->prepare(
                'INSERT INTO chat_threads (listing_id, buyer_id, seller_id) VALUES (:listing_id, :buyer_id, :seller_id)'
            );
            $statement->execute([
                'listing_id' => $listingId,
                'buyer_id' => $userId,
                'seller_id' => $sellerId,
            ]);
            $threadId = (int) $database->lastInsertId();
        } else {
            $threadId = (int) $thread['id'];
        }
        respond(201, ['data' => ['thread_id' => $threadId]]);
    }

    if ($resource === 'chat_messages') {
        $userId = requireApiUser();
        requireApiCsrf();
        $database = getDatabase();
        $threadId = filter_var($_GET['thread_id'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($threadId === false) {
            throw new ApiException('ID percakapan tidak valid.', 400);
        }
        $statement = $database->prepare(
            'SELECT id FROM chat_threads WHERE id = :thread_id AND (buyer_id = :user_id OR seller_id = :user_id)'
        );
        $statement->execute(['thread_id' => $threadId, 'user_id' => $userId]);
        if ($statement->fetch() === false) {
            throw new ApiException('Percakapan tidak ditemukan.', 404);
        }

        if ($method === 'GET') {
            $statement = $database->prepare(
                'SELECT cm.id, cm.sender_id, cm.message, cm.created_at, u.name AS sender_name
                 FROM chat_messages cm
                 INNER JOIN users u ON u.id = cm.sender_id
                 WHERE cm.thread_id = :thread_id
                 ORDER BY cm.created_at ASC, cm.id ASC'
            );
            $statement->execute(['thread_id' => $threadId]);
            respond(200, ['data' => $statement->fetchAll()]);
        }
        if ($method !== 'POST') {
            header('Allow: GET, POST');
            throw new ApiException('Metode tidak diizinkan.', 405);
        }
        $body = readJsonBody();
        $message = validateText($body, 'message', 1000);
        $statement = $database->prepare(
            'INSERT INTO chat_messages (thread_id, sender_id, message) VALUES (:thread_id, :sender_id, :message)'
        );
        $statement->execute(['thread_id' => $threadId, 'sender_id' => $userId, 'message' => $message]);
        $database->prepare('UPDATE chat_threads SET updated_at = CURRENT_TIMESTAMP WHERE id = :thread_id')
            ->execute(['thread_id' => $threadId]);
        respond(201, ['data' => ['id' => (int) $database->lastInsertId()]]);
    }

    if ($resource === 'transactions') {
        $userId = requireApiUser();
        requireApiCsrf();
        $database = getDatabase();

        if ($method === 'GET') {
            $statement = $database->prepare(
                'SELECT t.id, t.listing_id, t.user_id AS buyer_id, t.seller_user_id AS seller_id,
                        t.product_name, t.seller, t.amount, t.location, t.status, t.created_at,
                        t.buyer_confirmed_at, t.seller_confirmed_at, t.completed_at,
                        buyer.name AS buyer_name, seller.name AS seller_name,
                        r.rating, r.review_text
                 FROM transactions t
                 INNER JOIN users buyer ON buyer.id = t.user_id
                 LEFT JOIN users seller ON seller.id = t.seller_user_id
                 LEFT JOIN transaction_reviews r ON r.transaction_id = t.id
                 WHERE t.user_id = :buyer_id OR t.seller_user_id = :seller_id
                 ORDER BY t.created_at DESC, t.id DESC
                 LIMIT 100'
            );
            $statement->execute(['buyer_id' => $userId, 'seller_id' => $userId]);
            $transactions = array_map(static function (array $row) use ($userId): array {
                $isBuyer = (int) $row['buyer_id'] === $userId;
                return [
                    'id' => (int) $row['id'],
                    'listing_id' => $row['listing_id'] === null ? null : (int) $row['listing_id'],
                    'product_name' => $row['product_name'],
                    'counterpart' => $isBuyer ? ($row['seller_name'] ?? $row['seller']) : $row['buyer_name'],
                    'role' => $isBuyer ? 'buyer' : 'seller',
                    'amount' => (int) $row['amount'],
                    'location' => $row['location'],
                    'status' => $row['status'],
                    'created_at' => $row['created_at'],
                    'buyer_confirmed' => $row['buyer_confirmed_at'] !== null,
                    'seller_confirmed' => $row['seller_confirmed_at'] !== null,
                    'review' => $row['rating'] === null ? null : [
                        'rating' => (int) $row['rating'],
                        'text' => $row['review_text'],
                    ],
                ];
            }, $statement->fetchAll());
            respond(200, ['data' => $transactions]);
        }

        if ($method === 'POST') {
            $body = readJsonBody();
            $listingIds = $body['listing_ids'] ?? null;
            if (!is_array($listingIds) || $listingIds === [] || count($listingIds) > 30) {
                throw new ApiException('Pilih 1 sampai 30 barang marketplace untuk transaksi.', 422);
            }
            $validatedIds = [];
            foreach ($listingIds as $listingId) {
                $validatedId = filter_var($listingId, FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]);
                if ($validatedId === false || in_array($validatedId, $validatedIds, true)) {
                    throw new ApiException('Daftar barang transaksi tidak valid.', 422);
                }
                $validatedIds[] = $validatedId;
            }
            sort($validatedIds, SORT_NUMERIC);

            $transactionIds = [];
            $database->beginTransaction();
            try {
                foreach ($validatedIds as $listingId) {
                    $statement = $database->prepare(
                        "SELECT l.id, l.seller_user_id, l.name, l.price, l.location, u.name AS seller_name
                         FROM marketplace_listings l
                         INNER JOIN users u ON u.id = l.seller_user_id
                         WHERE l.id = :id AND l.status = 'active'
                           AND l.moderation_status = 'approved' AND l.is_reserved = 0
                         FOR UPDATE"
                    );
                    $statement->execute(['id' => $listingId]);
                    $listing = $statement->fetch();
                    if ($listing === false) {
                        throw new ApiException('Salah satu barang sudah dipesan atau tidak tersedia.', 409);
                    }
                    if ((int) $listing['seller_user_id'] === $userId) {
                        throw new ApiException('Anda tidak dapat membeli barang milik sendiri.', 422);
                    }

                    $reservation = $database->prepare(
                        "UPDATE marketplace_listings SET is_reserved = 1
                         WHERE id = :id AND status = 'active' AND is_reserved = 0"
                    );
                    $reservation->execute(['id' => $listingId]);
                    if ($reservation->rowCount() !== 1) {
                        throw new ApiException('Salah satu barang baru saja dipesan pengguna lain.', 409);
                    }

                    $statement = $database->prepare(
                        "INSERT INTO transactions
                            (user_id, product_name, seller, seller_user_id, amount, location, listing_id, status)
                         VALUES
                            (:buyer_id, :product_name, :seller, :seller_id, :amount, :location, :listing_id, 'pending')"
                    );
                    $statement->execute([
                        'buyer_id' => $userId,
                        'product_name' => $listing['name'],
                        'seller' => $listing['seller_name'],
                        'seller_id' => (int) $listing['seller_user_id'],
                        'amount' => (int) $listing['price'],
                        'location' => $listing['location'],
                        'listing_id' => (int) $listing['id'],
                    ]);
                    $transactionIds[] = (int) $database->lastInsertId();
                }
                $database->commit();
            } catch (Throwable $error) {
                if ($database->inTransaction()) {
                    $database->rollBack();
                }
                throw $error;
            }

            respond(201, ['data' => ['ids' => $transactionIds]]);
        }

        if ($method === 'PUT') {
            $transactionId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);
            if ($transactionId === false) {
                throw new ApiException('ID transaksi tidak valid.', 400);
            }
            $body = readJsonBody();
            $action = $body['action'] ?? null;
            if (!is_string($action) || !in_array($action, ['confirm', 'cancel'], true)) {
                throw new ApiException('Aksi transaksi tidak valid.', 422);
            }

            $database->beginTransaction();
            try {
                $statement = $database->prepare(
                    'SELECT id, listing_id, user_id, seller_user_id, status,
                            buyer_confirmed_at, seller_confirmed_at
                     FROM transactions WHERE id = :id FOR UPDATE'
                );
                $statement->execute(['id' => $transactionId]);
                $transaction = $statement->fetch();
                if ($transaction === false
                    || ((int) $transaction['user_id'] !== $userId && (int) $transaction['seller_user_id'] !== $userId)) {
                    throw new ApiException('Transaksi tidak ditemukan.', 404);
                }
                if ($transaction['status'] !== 'pending') {
                    throw new ApiException('Transaksi ini sudah tidak menunggu konfirmasi.', 409);
                }

                if ($action === 'cancel') {
                    $database->prepare(
                        "UPDATE transactions SET status = 'cancelled' WHERE id = :id AND status = 'pending'"
                    )->execute(['id' => $transactionId]);
                    if ($transaction['listing_id'] !== null) {
                        $database->prepare(
                            "UPDATE marketplace_listings SET is_reserved = 0
                             WHERE id = :listing_id AND status = 'active' AND is_reserved = 1"
                        )->execute(['listing_id' => $transaction['listing_id']]);
                    }
                    $status = 'cancelled';
                } else {
                    $isBuyer = (int) $transaction['user_id'] === $userId;
                    $confirmationColumn = $isBuyer ? 'buyer_confirmed_at' : 'seller_confirmed_at';
                    $database->prepare(
                        "UPDATE transactions SET {$confirmationColumn} = COALESCE({$confirmationColumn}, CURRENT_TIMESTAMP)
                         WHERE id = :id AND status = 'pending'"
                    )->execute(['id' => $transactionId]);
                    $buyerConfirmed = $isBuyer || $transaction['buyer_confirmed_at'] !== null;
                    $sellerConfirmed = !$isBuyer || $transaction['seller_confirmed_at'] !== null;
                    if ($buyerConfirmed && $sellerConfirmed) {
                        $database->prepare(
                            "UPDATE transactions
                             SET status = 'completed', completed_at = CURRENT_TIMESTAMP
                             WHERE id = :id AND status = 'pending'"
                        )->execute(['id' => $transactionId]);
                        if ($transaction['listing_id'] !== null) {
                            $database->prepare(
                                "UPDATE marketplace_listings SET status = 'sold', is_reserved = 0
                                 WHERE id = :listing_id AND status = 'active' AND is_reserved = 1"
                            )->execute(['listing_id' => $transaction['listing_id']]);
                        }
                        $status = 'completed';
                    } else {
                        $status = 'pending';
                    }
                }
                $database->commit();
            } catch (Throwable $error) {
                if ($database->inTransaction()) {
                    $database->rollBack();
                }
                throw $error;
            }

            respond(200, ['data' => ['status' => $status]]);
        }

        header('Allow: GET, POST, PUT');
        throw new ApiException('Metode tidak diizinkan.', 405);
    }

    if ($resource === 'transaction_reviews') {
        if ($method !== 'POST') {
            header('Allow: POST');
            throw new ApiException('Metode tidak diizinkan.', 405);
        }
        $userId = requireApiUser();
        requireApiCsrf();
        $body = readJsonBody();
        $transactionId = filter_var($body['transaction_id'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        $rating = filter_var($body['rating'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 5],
        ]);
        if ($transactionId === false || $rating === false) {
            throw new ApiException('Transaksi atau rating tidak valid.', 422);
        }
        $reviewText = validateText($body, 'review', 500);
        $database = getDatabase();
        $database->beginTransaction();
        try {
            $statement = $database->prepare(
                'SELECT user_id, seller_user_id, listing_id, status
                 FROM transactions WHERE id = :id FOR UPDATE'
            );
            $statement->execute(['id' => $transactionId]);
            $transaction = $statement->fetch();
            if ($transaction === false || (int) $transaction['user_id'] !== $userId) {
                throw new ApiException('Transaksi tidak ditemukan.', 404);
            }
            if ($transaction['status'] !== 'completed' || $transaction['seller_user_id'] === null || $transaction['listing_id'] === null) {
                throw new ApiException('Ulasan hanya dapat diberikan setelah transaksi marketplace selesai.', 409);
            }
            $statement = $database->prepare(
                'SELECT id FROM transaction_reviews WHERE transaction_id = :transaction_id'
            );
            $statement->execute(['transaction_id' => $transactionId]);
            if ($statement->fetch() !== false) {
                throw new ApiException('Anda sudah mengulas transaksi ini.', 409);
            }
            $statement = $database->prepare(
                'INSERT INTO transaction_reviews (transaction_id, buyer_id, seller_id, rating, review_text)
                 VALUES (:transaction_id, :buyer_id, :seller_id, :rating, :review_text)'
            );
            $statement->execute([
                'transaction_id' => $transactionId,
                'buyer_id' => $userId,
                'seller_id' => (int) $transaction['seller_user_id'],
                'rating' => $rating,
                'review_text' => $reviewText,
            ]);
            $database->commit();
        } catch (Throwable $error) {
            if ($database->inTransaction()) {
                $database->rollBack();
            }
            throw $error;
        }

        respond(201, ['data' => ['id' => (int) $database->lastInsertId()]]);
    }

    $database = getDatabase();
    if ($resource === 'listings') {
        if ($method === 'GET') {
            $statement = $database->prepare(
                "SELECT l.*, u.name AS seller_name
                 FROM marketplace_listings l
                 INNER JOIN users u ON u.id = l.seller_user_id
                 WHERE l.status = 'active' AND l.moderation_status = 'approved' AND l.is_reserved = 0
                 ORDER BY l.created_at DESC, l.id DESC
                 LIMIT 100"
            );
            $statement->execute();
            $listings = array_map(static function (array $listing): array {
                return [
                    'id' => 'listing-' . (int) $listing['id'],
                    'listing_id' => (int) $listing['id'],
                    'seller_id' => (int) $listing['seller_user_id'],
                    'name' => $listing['name'],
                    'category' => $listing['category'],
                    'price' => (int) $listing['price'],
                    'condition' => $listing['condition'],
                    'location' => $listing['location'],
                    'province' => $listing['province'],
                    'campus' => $listing['campus'],
                    'image' => 'api.php?resource=listing_image&id=' . (int) $listing['id'],
                    'seller' => $listing['seller_name'],
                    'posted' => (int) $listing['id'],
                    'views' => 0,
                    'description' => $listing['description'],
                ];
            }, $statement->fetchAll());
            respond(200, ['data' => $listings]);
        }

        if ($method !== 'POST') {
            header('Allow: GET, POST');
            throw new ApiException('Metode tidak diizinkan.', 405);
        }
        $userId = requireApiUser();
        requireApiCsrf();
        $body = readJsonBody();
        $sessionUser = $_SESSION['user'] ?? null;
        if (!is_array($sessionUser)) {
            throw new ApiException('Sesi pengguna tidak valid. Silakan masuk kembali.', 401);
        }
        $name = validateText($body, 'name', 60);
        $campus = validateText($sessionUser, 'campus', 120);
        $province = validateText($body, 'province', 80);
        $category = validateText($body, 'category', 80);
        $condition = validateText($body, 'condition', 40);
        $location = validateText($body, 'location', 80);
        $description = validateText($body, 'description', 300);
        if (!in_array($category, ['Pakaian', 'Buku', 'Elektronik', 'Perlengkapan kos', 'Kuliah', 'Lainnya'], true)) {
            throw new ApiException('Kategori barang tidak valid.', 422);
        }
        if (!in_array($condition, ['Like new', 'Sangat baik', 'Bekas baik'], true)) {
            throw new ApiException('Kondisi barang tidak valid.', 422);
        }
        $price = filter_var($body['price'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1000, 'max_range' => 2000000000],
        ]);
        if ($price === false) {
            throw new ApiException('Harga barang tidak valid.', 422);
        }
        $image = validateImageData($body);
        $statement = $database->prepare(
            'INSERT INTO marketplace_listings
                (seller_user_id, name, campus, province, category, `condition`, price, location, description, image_data, image_mime, moderation_status)
             VALUES
                (:seller_user_id, :name, :campus, :province, :category, :condition, :price, :location, :description, :image_data, :image_mime, :moderation_status)'
        );
        $statement->execute([
            'seller_user_id' => $userId,
            'name' => $name,
            'campus' => $campus,
            'province' => $province,
            'category' => $category,
            'condition' => $condition,
            'price' => $price,
            'location' => $location,
            'description' => $description,
            'image_data' => $image['data'],
            'image_mime' => $image['mime'],
            'moderation_status' => 'pending',
        ]);
        respond(201, ['data' => ['listing_id' => (int) $database->lastInsertId(), 'moderation_status' => 'pending']]);
    }

    if ($method === 'GET') {
        $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (isset($_GET['id']) && $id === false) {
            throw new ApiException('ID barang tidak valid.', 400);
        }

        $select = 'SELECT p.*, COALESCE(AVG(r.rating), 0) AS rating, COUNT(r.id) AS reviews
                   FROM products p
                   LEFT JOIN product_reviews r ON r.product_id = p.id';

        if ($id !== null && $id !== false) {
            $statement = $database->prepare($select . ' WHERE p.id = :id GROUP BY p.id');
            $statement->execute(['id' => $id]);
            $product = $statement->fetch();
            if ($product === false) {
                throw new ApiException('Barang tidak ditemukan.', 404);
            }
            respond(200, ['data' => serializeProduct($product)]);
        }

        $conditions = [];
        $parameters = [];
        foreach (['category' => 'p.category', 'location' => 'p.location'] as $key => $column) {
            if (isset($_GET[$key]) && $_GET[$key] !== '') {
                if (!is_string($_GET[$key]) || strlen($_GET[$key]) > 80) {
                    throw new ApiException("Filter {$key} tidak valid.", 400);
                }
                $conditions[] = "{$column} = :{$key}";
                $parameters[$key] = $_GET[$key];
            }
        }

        if (isset($_GET['q']) && $_GET['q'] !== '') {
            if (!is_string($_GET['q']) || strlen($_GET['q']) > 120) {
                throw new ApiException('Kata kunci pencarian maksimal 120 byte.', 400);
            }
            $conditions[] = '(p.name LIKE :query OR p.description LIKE :query OR p.category LIKE :query)';
            $parameters['query'] = '%' . trim($_GET['q']) . '%';
        }

        if (isset($_GET['max_price'])) {
            $maxPrice = filter_var($_GET['max_price'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($maxPrice === false) {
                throw new ApiException('Filter max_price tidak valid.', 400);
            }
            $conditions[] = 'p.price <= :max_price';
            $parameters['max_price'] = $maxPrice;
        }

        $sort = $_GET['sort'] ?? 'recent';
        $sortOptions = [
            'recent' => 'p.created_at DESC, p.id DESC',
            'popular' => 'p.views DESC, p.id DESC',
            'price_low' => 'p.price ASC, p.id DESC',
            'price_high' => 'p.price DESC, p.id DESC',
        ];
        if (!is_string($sort) || !isset($sortOptions[$sort])) {
            throw new ApiException('Pilihan sort tidak valid.', 400);
        }

        $limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if (isset($_GET['limit']) && $limit === false) {
            throw new ApiException('Limit harus berupa angka antara 1 dan 100.', 400);
        }
        $limit = $limit === null || $limit === false ? 100 : $limit;

        $offset = filter_input(INPUT_GET, 'offset', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if (isset($_GET['offset']) && $offset === false) {
            throw new ApiException('Offset harus berupa bilangan bulat nol atau lebih.', 400);
        }
        $offset = $offset === null || $offset === false ? 0 : $offset;

        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
        $countStatement = $database->prepare('SELECT COUNT(*) FROM products p' . $where);
        $countStatement->execute($parameters);
        $total = (int) $countStatement->fetchColumn();

        $statement = $database->prepare(
            $select . $where . ' GROUP BY p.id ORDER BY ' . $sortOptions[$sort] . ' LIMIT :limit OFFSET :offset'
        );
        foreach ($parameters as $key => $value) {
            $statement->bindValue(':' . $key, $value);
        }
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();
        $products = array_map('serializeProduct', $statement->fetchAll());

        respond(200, [
            'data' => $products,
            'pagination' => [
                'total' => $total,
                'limit' => $limit,
                'offset' => $offset,
            ],
        ]);
    }

    header('Allow: GET');
    if ($method === 'POST') {
        throw new ApiException('Pemasangan barang hanya tersedia melalui akun dan menunggu persetujuan admin.', 405);
    }
    throw new ApiException('Metode tidak diizinkan.', 405);
} catch (ApiException $error) {
    respond($error->status, ['error' => $error->getMessage()]);
} catch (Throwable $error) {
    error_log('SecondSpace API error: ' . $error->getMessage());
    respond(500, ['error' => 'Terjadi kesalahan pada server.']);
}