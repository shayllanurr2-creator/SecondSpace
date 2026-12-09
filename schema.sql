CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(254) NOT NULL,
    student_id VARCHAR(40) NULL,
    password_hash VARCHAR(255) NOT NULL,
    campus VARCHAR(120) NOT NULL DEFAULT '',
    city VARCHAR(100) NOT NULL DEFAULT '',
    enrollment_year SMALLINT NULL,
    profile_image_data MEDIUMTEXT NOT NULL,
    profile_image_mime VARCHAR(40) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_student_id (student_id),
    CONSTRAINT chk_users_name CHECK (CHAR_LENGTH(TRIM(name)) BETWEEN 1 AND 120)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(180) NOT NULL,
    category VARCHAR(40) NOT NULL,
    `condition` VARCHAR(30) NOT NULL,
    price INT NOT NULL,
    location VARCHAR(40) NOT NULL,
    description VARCHAR(1000) NOT NULL,
    image VARCHAR(2048) NOT NULL DEFAULT '',
    seller VARCHAR(120) NOT NULL DEFAULT 'Mahasiswa',
    avatar VARCHAR(10) NOT NULL DEFAULT 'M',
    views INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_products_created_at (created_at DESC, id DESC),
    KEY idx_products_category_location (category, location),
    KEY idx_products_price (price),
    CONSTRAINT chk_products_name CHECK (CHAR_LENGTH(TRIM(name)) BETWEEN 1 AND 180),
    CONSTRAINT chk_products_category CHECK (category IN ('Pakaian', 'Buku', 'Elektronik', 'Perlengkapan kos', 'Kuliah', 'Lainnya')),
    CONSTRAINT chk_products_condition CHECK (`condition` IN ('Like new', 'Sangat baik', 'Bekas baik')),
    CONSTRAINT chk_products_price CHECK (price >= 1000),
    CONSTRAINT chk_products_location CHECK (location IN ('UI Depok', 'Margonda', 'Kukusan', 'Beji')),
    CONSTRAINT chk_products_description CHECK (CHAR_LENGTH(TRIM(description)) BETWEEN 1 AND 1000),
    CONSTRAINT chk_products_views CHECK (views >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_reviews (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id BIGINT UNSIGNED NOT NULL,
    rating TINYINT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_product_reviews_product_id (product_id),
    CONSTRAINT chk_product_reviews_rating CHECK (rating BETWEEN 1 AND 5),
    CONSTRAINT fk_product_reviews_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_reset_tokens (
    token_hash CHAR(64) NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    expires_at INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (token_hash),
    UNIQUE KEY uq_password_reset_user (user_id),
    CONSTRAINT fk_password_reset_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_reset_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    access_token_hash CHAR(64) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_password_reset_requests_user_created (user_id, created_at),
    KEY idx_password_reset_requests_status_created (status, created_at),
    CONSTRAINT chk_password_reset_requests_status CHECK (status IN ('pending', 'issued', 'completed')),
    CONSTRAINT fk_password_reset_requests_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS marketplace_listings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    seller_user_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(60) NOT NULL,
    campus VARCHAR(120) NOT NULL,
    province VARCHAR(80) NOT NULL,
    category VARCHAR(40) NOT NULL,
    `condition` VARCHAR(30) NOT NULL,
    price INT NOT NULL,
    location VARCHAR(80) NOT NULL,
    description VARCHAR(300) NOT NULL,
    image_data MEDIUMTEXT NOT NULL,
    image_mime VARCHAR(40) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    moderation_status VARCHAR(20) NOT NULL DEFAULT 'approved',
    rejection_reason VARCHAR(500) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_marketplace_listings_active (status, province, created_at DESC),
    KEY idx_marketplace_listings_seller (seller_user_id, created_at DESC),
    KEY idx_marketplace_listings_moderation (moderation_status, created_at DESC),
    CONSTRAINT chk_marketplace_listings_name CHECK (CHAR_LENGTH(TRIM(name)) BETWEEN 1 AND 60),
    CONSTRAINT chk_marketplace_listings_campus CHECK (CHAR_LENGTH(TRIM(campus)) BETWEEN 1 AND 120),
    CONSTRAINT chk_marketplace_listings_province CHECK (CHAR_LENGTH(TRIM(province)) BETWEEN 1 AND 80),
    CONSTRAINT chk_marketplace_listings_category CHECK (category IN ('Pakaian', 'Buku', 'Elektronik', 'Perlengkapan kos', 'Kuliah', 'Lainnya')),
    CONSTRAINT chk_marketplace_listings_condition CHECK (`condition` IN ('Like new', 'Sangat baik', 'Bekas baik')),
    CONSTRAINT chk_marketplace_listings_price CHECK (price >= 1000),
    CONSTRAINT chk_marketplace_listings_location CHECK (CHAR_LENGTH(TRIM(location)) BETWEEN 1 AND 80),
    CONSTRAINT chk_marketplace_listings_description CHECK (CHAR_LENGTH(TRIM(description)) BETWEEN 1 AND 300),
    CONSTRAINT chk_marketplace_listings_image_mime CHECK (image_mime IN ('image/jpeg', 'image/png', 'image/webp')),
    CONSTRAINT chk_marketplace_listings_status CHECK (status IN ('active', 'sold', 'removed')),
    CONSTRAINT chk_marketplace_listings_moderation CHECK (moderation_status IN ('pending', 'approved', 'rejected')),
    CONSTRAINT fk_marketplace_listings_seller FOREIGN KEY (seller_user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS conversations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    listing_id BIGINT UNSIGNED NOT NULL,
    buyer_id BIGINT UNSIGNED NOT NULL,
    seller_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'open',
    completed_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_conversations_listing_buyer (listing_id, buyer_id),
    KEY idx_conversations_buyer (buyer_id, status, created_at DESC),
    KEY idx_conversations_seller (seller_id, status, created_at DESC),
    KEY idx_conversations_completed_by (completed_by),
    CONSTRAINT chk_conversations_status CHECK (status IN ('open', 'completed')),
    CONSTRAINT chk_conversations_participants CHECK (buyer_id <> seller_id),
    CONSTRAINT fk_conversations_listing FOREIGN KEY (listing_id) REFERENCES marketplace_listings (id) ON DELETE CASCADE,
    CONSTRAINT fk_conversations_buyer FOREIGN KEY (buyer_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_conversations_seller FOREIGN KEY (seller_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_conversations_completed_by FOREIGN KEY (completed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS transactions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    conversation_id BIGINT UNSIGNED NULL,
    product_name VARCHAR(180) NOT NULL,
    seller VARCHAR(120) NOT NULL,
    seller_user_id BIGINT UNSIGNED NULL,
    amount INT NOT NULL,
    location VARCHAR(80) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_transactions_created_at (created_at DESC, id DESC),
    KEY idx_transactions_user_id (user_id, created_at DESC),
    KEY idx_transactions_conversation_id (conversation_id),
    KEY idx_transactions_seller_user_id (seller_user_id, created_at DESC),
    CONSTRAINT chk_transactions_product_name CHECK (CHAR_LENGTH(TRIM(product_name)) BETWEEN 1 AND 180),
    CONSTRAINT chk_transactions_seller CHECK (CHAR_LENGTH(TRIM(seller)) BETWEEN 1 AND 120),
    CONSTRAINT chk_transactions_amount CHECK (amount >= 1000),
    CONSTRAINT chk_transactions_location CHECK (CHAR_LENGTH(TRIM(location)) BETWEEN 1 AND 80),
    CONSTRAINT fk_transactions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_transactions_seller FOREIGN KEY (seller_user_id) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_transactions_conversation FOREIGN KEY (conversation_id) REFERENCES conversations (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS seller_reviews (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conversation_id BIGINT UNSIGNED NOT NULL,
    reviewer_id BIGINT UNSIGNED NOT NULL,
    seller_id BIGINT UNSIGNED NOT NULL,
    rating TINYINT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_seller_reviews_conversation (conversation_id),
    KEY idx_seller_reviews_seller (seller_id, created_at DESC),
    KEY idx_seller_reviews_reviewer (reviewer_id),
    CONSTRAINT chk_seller_reviews_rating CHECK (rating BETWEEN 1 AND 5),
    CONSTRAINT fk_seller_reviews_conversation FOREIGN KEY (conversation_id) REFERENCES conversations (id) ON DELETE CASCADE,
    CONSTRAINT fk_seller_reviews_reviewer FOREIGN KEY (reviewer_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_seller_reviews_seller FOREIGN KEY (seller_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS conversation_messages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conversation_id BIGINT UNSIGNED NOT NULL,
    sender_id BIGINT UNSIGNED NOT NULL,
    body VARCHAR(2000) NOT NULL DEFAULT '',
    image_data MEDIUMTEXT NULL,
    image_mime VARCHAR(40) NULL,
    read_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_conversation_messages_created (conversation_id, created_at, id),
    KEY idx_conversation_messages_sender (sender_id),
    CONSTRAINT chk_conversation_messages_body_length CHECK (CHAR_LENGTH(body) <= 2000),
    CONSTRAINT chk_conversation_messages_content CHECK (CHAR_LENGTH(TRIM(body)) > 0 OR image_data IS NOT NULL),
    CONSTRAINT fk_conversation_messages_conversation FOREIGN KEY (conversation_id) REFERENCES conversations (id) ON DELETE CASCADE,
    CONSTRAINT fk_conversation_messages_sender FOREIGN KEY (sender_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_reports (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    reporter_id BIGINT UNSIGNED NOT NULL,
    reported_user_id BIGINT UNSIGNED NOT NULL,
    conversation_id BIGINT UNSIGNED NULL,
    message_id BIGINT UNSIGNED NULL,
    reason VARCHAR(40) NOT NULL,
    details VARCHAR(1000) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_user_reports_created (created_at DESC, id DESC),
    KEY idx_user_reports_reporter (reporter_id),
    KEY idx_user_reports_reported_user (reported_user_id),
    KEY idx_user_reports_conversation (conversation_id),
    KEY idx_user_reports_message (message_id),
    CONSTRAINT chk_user_reports_reason CHECK (reason IN ('inappropriate_image', 'harassment', 'fraud', 'other')),
    CONSTRAINT chk_user_reports_details CHECK (CHAR_LENGTH(TRIM(details)) BETWEEN 1 AND 1000),
    CONSTRAINT fk_user_reports_reporter FOREIGN KEY (reporter_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_user_reports_reported_user FOREIGN KEY (reported_user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_user_reports_conversation FOREIGN KEY (conversation_id) REFERENCES conversations (id) ON DELETE SET NULL,
    CONSTRAINT fk_user_reports_message FOREIGN KEY (message_id) REFERENCES conversation_messages (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
