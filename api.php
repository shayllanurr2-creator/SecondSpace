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

function getConversationForParticipant(PDO $database, int $conversationId, int $userId): array
{
    $statement = $database->prepare(
        'SELECT c.*, l.name AS listing_name, l.price, l.location, l.province,
                buyer.name AS buyer_name, seller.name AS seller_name
         FROM conversations c
         INNER JOIN marketplace_listings l ON l.id = c.listing_id
         INNER JOIN users buyer ON buyer.id = c.buyer_id
         INNER JOIN users seller ON seller.id = c.seller_id
         WHERE c.id = :id AND (c.buyer_id = :buyer_id OR c.seller_id = :seller_id)'
    );
    $statement->execute(['id' => $conversationId, 'buyer_id' => $userId, 'seller_id' => $userId]);
    $conversation = $statement->fetch();
    if ($conversation === false) {
        throw new ApiException('Percakapan tidak ditemukan.', 404);
    }

    return $conversation;
}

function serializeMessage(array $message): array
{
    return [
        'id' => (int) $message['id'],
        'sender_id' => (int) $message['sender_id'],
        'sender_name' => $message['sender_name'],
        'body' => $message['body'],
        'image' => $message['image_data'] === null ? null : 'data:' . $message['image_mime'] . ';base64,' . $message['image_data'],
        'created_at' => $message['created_at'],
        'read_at' => $message['read_at'] ?? null,
    ];
}

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $resource = $_GET['resource'] ?? 'products';
    $supportedResources = ['products', 'health', 'transactions', 'listings', 'listing_image', 'profile_avatar', 'reported_image', 'conversations', 'messages', 'reports'];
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

    if ($resource === 'profile_avatar') {
        if ($method !== 'GET') {
            header('Allow: GET');
            throw new ApiException('Metode tidak diizinkan.', 405);
        }
        $userId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($userId === false || $userId === null) {
            throw new ApiException('ID pengguna tidak valid.', 400);
        }
        $database = getDatabase();
        $statement = $database->prepare('SELECT profile_image_data, profile_image_mime FROM users WHERE id = :id');
        $statement->execute(['id' => $userId]);
        $avatar = $statement->fetch();
        if ($avatar === false || $avatar['profile_image_data'] === '' || $avatar['profile_image_mime'] === '') {
            throw new ApiException('Foto profil tidak ditemukan.', 404);
        }
        header('Content-Type: ' . $avatar['profile_image_mime']);
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        echo base64_decode($avatar['profile_image_data'], true);
        exit;
    }

    if ($resource === 'reported_image') {
        if ($method !== 'GET') {
            header('Allow: GET');
            throw new ApiException('Metode tidak diizinkan.', 405);
        }
        startApiUserSession();
        if (empty($_SESSION['admin_authenticated'])) {
            throw new ApiException('Akses hanya untuk admin.', 403);
        }
        $messageId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($messageId === false || $messageId === null) {
            throw new ApiException('ID foto tidak valid.', 400);
        }
        $database = getDatabase();
        $statement = $database->prepare(
            'SELECT m.image_data, m.image_mime
             FROM user_reports r
             INNER JOIN conversation_messages m ON m.id = r.message_id
             WHERE m.id = :id AND m.image_data IS NOT NULL
             LIMIT 1'
        );
        $statement->execute(['id' => $messageId]);
        $image = $statement->fetch();
        if ($image === false) {
            throw new ApiException('Foto laporan tidak ditemukan.', 404);
        }
        header('Content-Type: ' . $image['image_mime']);
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        echo base64_decode($image['image_data'], true);
        exit;
    }

    if ($resource === 'transactions') {
        if ($method !== 'POST') {
            header('Allow: POST');
            throw new ApiException('Metode tidak diizinkan.', 405);
        }

        $userId = requireApiUser();
        requireApiCsrf();

        $body = readJsonBody();
        $productName = validateText($body, 'product_name', 180);
        $seller = validateText($body, 'seller', 120);
        $location = validateText($body, 'location', 80);
        $amount = filter_var($body['amount'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1000, 'max_range' => 2000000000],
        ]);
        if ($amount === false) {
            throw new ApiException('Harga transaksi tidak valid.', 422);
        }

        $database = getDatabase();
        $statement = $database->prepare(
            'INSERT INTO transactions (user_id, product_name, seller, amount, location)
             VALUES (:user_id, :product_name, :seller, :amount, :location)'
        );
        $statement->execute([
            'user_id' => $userId,
            'product_name' => $productName,
            'seller' => $seller,
            'amount' => $amount,
            'location' => $location,
        ]);

        respond(201, ['data' => ['id' => (int) $database->lastInsertId()]]);
    }

    $database = getDatabase();
    if ($resource === 'listings') {
        if ($method === 'GET') {
            startApiUserSession();
            $viewerId = $_SESSION['user']['id'] ?? null;
            $viewerId = is_int($viewerId) ? $viewerId : null;
            $statement = $database->prepare(
                "SELECT l.*, u.name AS seller_name,
                        COALESCE((SELECT AVG(r.rating) FROM seller_reviews r WHERE r.seller_id = l.seller_user_id), 0) AS seller_rating,
                        (SELECT COUNT(*) FROM seller_reviews r WHERE r.seller_id = l.seller_user_id) AS seller_reviews,
                        EXISTS (
                            SELECT 1
                            FROM conversations c
                            LEFT JOIN seller_reviews r
                              ON r.conversation_id = c.id AND r.reviewer_id = :reviewer_id
                            WHERE c.listing_id = l.id
                              AND c.buyer_id = :buyer_id
                              AND c.seller_id = l.seller_user_id
                              AND c.status = 'completed'
                              AND c.completed_by IS NOT NULL
                              AND r.id IS NULL
                        ) AS can_review_seller
                 FROM marketplace_listings l
                 INNER JOIN users u ON u.id = l.seller_user_id
                 WHERE l.status = 'active' AND l.moderation_status = 'approved'
                 ORDER BY l.created_at DESC, l.id DESC
                 LIMIT 100"
            );
            $statement->execute(['reviewer_id' => $viewerId, 'buyer_id' => $viewerId]);
            $listings = array_map(static function (array $listing): array {
                return [
                    'id' => 'listing-' . (int) $listing['id'],
                    'listing_id' => (int) $listing['id'],
                    'name' => $listing['name'],
                    'category' => $listing['category'],
                    'price' => (int) $listing['price'],
                    'condition' => $listing['condition'],
                    'location' => $listing['location'],
                    'province' => $listing['province'],
                    'campus' => $listing['campus'],
                    'image' => 'api.php?resource=listing_image&id=' . (int) $listing['id'],
                    'seller' => $listing['seller_name'],
                    'seller_user_id' => (int) $listing['seller_user_id'],
                    'can_review_seller' => (bool) $listing['can_review_seller'],
                    'avatar' => strtoupper(substr($listing['seller_name'], 0, 1)),
                    'rating' => (float) $listing['seller_rating'],
                    'reviews' => (int) $listing['seller_reviews'],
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
        $name = validateText($body, 'name', 60);
        $campus = validateText($body, 'campus', 120);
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

    if ($resource === 'conversations') {
        $userId = requireApiUser();
        if ($method === 'GET') {
            if (isset($_GET['id'])) {
                $conversationId = filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($conversationId === false) {
                    throw new ApiException('ID percakapan tidak valid.', 400);
                }
                $conversation = getConversationForParticipant($database, $conversationId, $userId);
                $conversation['id'] = (int) $conversation['id'];
                $conversation['listing_id'] = (int) $conversation['listing_id'];
                $conversation['buyer_id'] = (int) $conversation['buyer_id'];
                $conversation['seller_id'] = (int) $conversation['seller_id'];
                $conversation['price'] = (int) $conversation['price'];
                $reviewStatement = $database->prepare(
                    'SELECT rating FROM seller_reviews WHERE conversation_id = :conversation_id AND reviewer_id = :reviewer_id'
                );
                $reviewStatement->execute(['conversation_id' => $conversationId, 'reviewer_id' => $userId]);
                $reviewRating = $reviewStatement->fetchColumn();
                $conversation['seller_rating'] = $reviewRating === false ? null : (int) $reviewRating;
                respond(200, ['data' => $conversation]);
            }
            $statement = $database->prepare(
                'SELECT c.id, c.listing_id, c.status, c.created_at, c.completed_at, c.buyer_id, c.seller_id,
                        l.name AS listing_name, l.price, buyer.name AS buyer_name, seller.name AS seller_name,
                        (SELECT body FROM conversation_messages WHERE conversation_id = c.id ORDER BY id DESC LIMIT 1) AS last_message,
                        (SELECT created_at FROM conversation_messages WHERE conversation_id = c.id ORDER BY id DESC LIMIT 1) AS last_message_at,
                        (SELECT COUNT(*) FROM conversation_messages WHERE conversation_id = c.id AND sender_id != :user_id AND read_at IS NULL) AS unread_count
                 FROM conversations c
                 INNER JOIN marketplace_listings l ON l.id = c.listing_id
                 INNER JOIN users buyer ON buyer.id = c.buyer_id
                 INNER JOIN users seller ON seller.id = c.seller_id
                 WHERE c.buyer_id = :buyer_id OR c.seller_id = :seller_id
                 ORDER BY COALESCE(
                     (SELECT created_at FROM conversation_messages WHERE conversation_id = c.id ORDER BY id DESC LIMIT 1),
                     c.created_at
                 ) DESC'
            );
            $statement->execute(['user_id' => $userId, 'buyer_id' => $userId, 'seller_id' => $userId]);
            respond(200, ['data' => $statement->fetchAll()]);
        }
        if ($method !== 'POST') {
            header('Allow: GET, POST');
            throw new ApiException('Metode tidak diizinkan.', 405);
        }
        requireApiCsrf();
        $body = readJsonBody();
        if (($body['action'] ?? null) === 'review') {
            $conversationId = filter_var($body['conversation_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $rating = filter_var($body['rating'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
            if ($conversationId === false || $rating === false) {
                throw new ApiException('Percakapan atau rating tidak valid.', 422);
            }
            $conversation = getConversationForParticipant($database, $conversationId, $userId);
            if ((int) $conversation['buyer_id'] !== $userId) {
                throw new ApiException('Hanya pembeli yang dapat memberi rating kepada penjual.', 403);
            }
            if ($conversation['status'] !== 'completed' || $conversation['completed_by'] === null) {
                throw new ApiException('Rating hanya dapat diberikan setelah transaksi selesai.', 409);
            }
            try {
                $review = $database->prepare(
                    'INSERT INTO seller_reviews (conversation_id, reviewer_id, seller_id, rating)
                     VALUES (:conversation_id, :reviewer_id, :seller_id, :rating)'
                );
                $review->execute([
                    'conversation_id' => $conversationId,
                    'reviewer_id' => $userId,
                    'seller_id' => (int) $conversation['seller_id'],
                    'rating' => $rating,
                ]);
            } catch (PDOException $error) {
                if ($error->getCode() !== '23000') {
                    throw $error;
                }
                throw new ApiException('Kamu sudah memberi rating untuk transaksi ini.', 409);
            }
            respond(201, ['data' => ['rating' => $rating]]);
        }
        if (($body['action'] ?? null) === 'complete') {
            $conversationId = filter_var($body['conversation_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($conversationId === false) {
                throw new ApiException('Percakapan tidak valid.', 422);
            }
            $conversation = getConversationForParticipant($database, $conversationId, $userId);
            if ($conversation['status'] !== 'open') {
                throw new ApiException('Transaksi ini sudah selesai dan chat telah ditutup.', 409);
            }
            $database->beginTransaction();
            $update = $database->prepare(
                "UPDATE conversations SET status = 'completed', completed_by = :user_id, completed_at = CURRENT_TIMESTAMP
                 WHERE id = :conversation_id AND status = 'open'"
            );
            $update->execute(['user_id' => $userId, 'conversation_id' => $conversationId]);
            if ($update->rowCount() < 1) {
                $database->rollBack();
                throw new ApiException('Transaksi ini sudah selesai.', 409);
            }
            $closeOtherChats = $database->prepare(
                "UPDATE conversations SET status = 'completed', completed_by = NULL, completed_at = CURRENT_TIMESTAMP
                 WHERE listing_id = :listing_id AND id != :conversation_id AND status = 'open'"
            );
            $closeOtherChats->execute([
                'listing_id' => $conversation['listing_id'],
                'conversation_id' => $conversationId,
            ]);
            $listingUpdate = $database->prepare("UPDATE marketplace_listings SET status = 'sold' WHERE id = :id");
            $listingUpdate->execute(['id' => $conversation['listing_id']]);
            $transaction = $database->prepare(
                'INSERT INTO transactions (user_id, conversation_id, product_name, seller, seller_user_id, amount, location)
                 VALUES (:user_id, :conversation_id, :product_name, :seller, :seller_user_id, :amount, :location)'
            );
            $transaction->execute([
                'user_id' => (int) $conversation['buyer_id'],
                'conversation_id' => $conversationId,
                'product_name' => $conversation['listing_name'],
                'seller' => $conversation['seller_name'],
                'seller_user_id' => (int) $conversation['seller_id'],
                'amount' => (int) $conversation['price'],
                'location' => $conversation['location'],
            ]);
            $database->commit();
            respond(200, ['data' => ['status' => 'completed']]);
        }

        $listingId = filter_var($body['listing_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($listingId === false) {
            throw new ApiException('Barang tidak valid.', 422);
        }
        $listingStatement = $database->prepare(
            "SELECT seller_user_id FROM marketplace_listings
             WHERE id = :id AND status = 'active' AND moderation_status = 'approved'"
        );
        $listingStatement->execute(['id' => $listingId]);
        $sellerId = $listingStatement->fetchColumn();
        if ($sellerId === false) {
            throw new ApiException('Barang tidak tersedia untuk chat.', 404);
        }
        if ((int) $sellerId === $userId) {
            throw new ApiException('Kamu tidak dapat memulai chat pada barangmu sendiri.', 422);
        }
        $statement = $database->prepare(
            'INSERT INTO conversations (listing_id, buyer_id, seller_id)
             VALUES (:listing_id, :buyer_id, :seller_id)
             ON DUPLICATE KEY UPDATE listing_id = VALUES(listing_id)'
        );
        $statement->execute(['listing_id' => $listingId, 'buyer_id' => $userId, 'seller_id' => (int) $sellerId]);
        $statement = $database->prepare('SELECT id FROM conversations WHERE listing_id = :listing_id AND buyer_id = :buyer_id');
        $statement->execute(['listing_id' => $listingId, 'buyer_id' => $userId]);
        respond(201, ['data' => ['conversation_id' => (int) $statement->fetchColumn()]]);
    }

    if ($resource === 'messages') {
        $userId = requireApiUser();
        $conversationId = filter_input(INPUT_GET, 'conversation_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($conversationId === false || $conversationId === null) {
            throw new ApiException('ID percakapan tidak valid.', 400);
        }
        $conversation = getConversationForParticipant($database, $conversationId, $userId);
        if ($method === 'GET') {
            $markRead = $database->prepare(
                'UPDATE conversation_messages SET read_at = CURRENT_TIMESTAMP
                 WHERE conversation_id = :conversation_id AND sender_id != :user_id AND read_at IS NULL'
            );
            $markRead->execute(['conversation_id' => $conversationId, 'user_id' => $userId]);

            $statement = $database->prepare(
                'SELECT m.id, m.sender_id, u.name AS sender_name, m.body, m.image_data, m.image_mime, m.read_at, m.created_at
                 FROM conversation_messages m
                 INNER JOIN users u ON u.id = m.sender_id
                 WHERE m.conversation_id = :conversation_id ORDER BY m.id ASC LIMIT 500'
            );
            $statement->execute(['conversation_id' => $conversationId]);
            $messages = array_map('serializeMessage', $statement->fetchAll());
            respond(200, ['data' => $messages, 'conversation' => ['status' => $conversation['status']]]);
        }
        if ($method !== 'POST') {
            header('Allow: GET, POST');
            throw new ApiException('Metode tidak diizinkan.', 405);
        }
        requireApiCsrf();
        if ($conversation['status'] !== 'open') {
            throw new ApiException('Chat sudah ditutup karena transaksi selesai.', 409);
        }
        $body = readJsonBody();
        $text = $body['body'] ?? '';
        if (!is_string($text)) {
            throw new ApiException('Pesan harus berupa teks.', 422);
        }
        $text = trim($text);
        if (preg_match('/\A.{0,2000}\z/us', $text) !== 1) {
            throw new ApiException('Pesan maksimal 2.000 karakter.', 422);
        }
        $image = null;
        if (isset($body['image']) && $body['image'] !== '') {
            $image = validateImageData($body);
        }
        if ($text === '' && $image === null) {
            throw new ApiException('Isi pesan atau lampirkan foto.', 422);
        }
        $statement = $database->prepare(
            'INSERT INTO conversation_messages (conversation_id, sender_id, body, image_data, image_mime)
             VALUES (:conversation_id, :sender_id, :body, :image_data, :image_mime)'
        );
        $statement->execute([
            'conversation_id' => $conversationId,
            'sender_id' => $userId,
            'body' => $text,
            'image_data' => $image['data'] ?? null,
            'image_mime' => $image['mime'] ?? null,
        ]);
        respond(201, ['data' => ['id' => (int) $database->lastInsertId()]]);
    }

    if ($resource === 'reports') {
        if ($method !== 'POST') {
            header('Allow: POST');
            throw new ApiException('Metode tidak diizinkan.', 405);
        }
        $userId = requireApiUser();
        requireApiCsrf();
        $body = readJsonBody();
        $reason = $body['reason'] ?? null;
        $details = validateText($body, 'details', 1000);
        $conversationId = filter_var($body['conversation_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!is_string($reason) || !in_array($reason, ['inappropriate_image', 'harassment', 'fraud', 'other'], true)) {
            throw new ApiException('Pilih alasan laporan yang valid.', 422);
        }
        if ($conversationId === false || $conversationId === null) {
            throw new ApiException('ID percakapan tidak valid.', 422);
        }
        $conversation = getConversationForParticipant($database, $conversationId, $userId);
        $reportedUserId = (int) ($conversation['buyer_id'] === $userId ? $conversation['seller_id'] : $conversation['buyer_id']);
        $messageId = null;
        if (isset($body['message_id'])) {
            $messageId = filter_var($body['message_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($messageId === false) {
                throw new ApiException('Pesan yang dilaporkan tidak valid.', 422);
            }
            $messageStatement = $database->prepare(
                'SELECT sender_id, image_data FROM conversation_messages WHERE id = :id AND conversation_id = :conversation_id'
            );
            $messageStatement->execute(['id' => $messageId, 'conversation_id' => $conversationId]);
            $reportedMessage = $messageStatement->fetch();
            if ($reportedMessage === false || (int) $reportedMessage['sender_id'] !== $reportedUserId) {
                throw new ApiException('Kamu hanya dapat melaporkan pesan dari lawan bicara.', 403);
            }
            if ($reason === 'inappropriate_image' && $reportedMessage['image_data'] === null) {
                throw new ApiException('Pesan yang dipilih tidak berisi foto.', 422);
            }
        } elseif ($reason === 'inappropriate_image') {
            throw new ApiException('Pilih foto di chat yang ingin dilaporkan.', 422);
        }
        $statement = $database->prepare(
            'INSERT INTO user_reports (reporter_id, reported_user_id, conversation_id, message_id, reason, details)
             VALUES (:reporter_id, :reported_user_id, :conversation_id, :message_id, :reason, :details)'
        );
        $statement->execute([
            'reporter_id' => $userId,
            'reported_user_id' => $reportedUserId,
            'conversation_id' => $conversationId,
            'message_id' => $messageId,
            'reason' => $reason,
            'details' => $details,
        ]);
        respond(201, ['data' => ['report_id' => (int) $database->lastInsertId()]]);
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