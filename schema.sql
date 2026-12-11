CREATE TABLE IF NOT EXISTS admin_accounts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(120) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_admin_accounts_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
    is_reserved TINYINT(1) NOT NULL DEFAULT 0,
    moderation_status VARCHAR(20) NOT NULL DEFAULT 'approved',
    rejection_reason VARCHAR(500) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_marketplace_listings_active (status, province, created_at DESC),
    KEY idx_marketplace_listings_seller (seller_user_id, created_at DESC),
    KEY idx_marketplace_listings_moderation (moderation_status, created_at DESC),
    KEY idx_marketplace_listings_available (status, moderation_status, is_reserved, created_at DESC),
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

CREATE TABLE IF NOT EXISTS transactions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    product_name VARCHAR(180) NOT NULL,
    seller VARCHAR(120) NOT NULL,
    seller_user_id BIGINT UNSIGNED NULL,
    amount INT NOT NULL,
    location VARCHAR(80) NOT NULL,
    listing_id BIGINT UNSIGNED NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'completed',
    buyer_confirmed_at DATETIME NULL,
    seller_confirmed_at DATETIME NULL,
    completed_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_transactions_created_at (created_at DESC, id DESC),
    KEY idx_transactions_user_id (user_id, created_at DESC),
    KEY idx_transactions_seller_user_id (seller_user_id, created_at DESC),
    KEY idx_transactions_listing_status (listing_id, status, created_at DESC),
    CONSTRAINT chk_transactions_product_name CHECK (CHAR_LENGTH(TRIM(product_name)) BETWEEN 1 AND 180),
    CONSTRAINT chk_transactions_seller CHECK (CHAR_LENGTH(TRIM(seller)) BETWEEN 1 AND 120),
    CONSTRAINT chk_transactions_amount CHECK (amount >= 1000),
    CONSTRAINT chk_transactions_location CHECK (CHAR_LENGTH(TRIM(location)) BETWEEN 1 AND 80),
    CONSTRAINT fk_transactions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_transactions_seller FOREIGN KEY (seller_user_id) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_transactions_listing FOREIGN KEY (listing_id) REFERENCES marketplace_listings (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS transaction_reviews (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    transaction_id BIGINT UNSIGNED NOT NULL,
    buyer_id BIGINT UNSIGNED NOT NULL,
    seller_id BIGINT UNSIGNED NOT NULL,
    rating TINYINT NOT NULL,
    review_text VARCHAR(500) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_transaction_reviews_transaction (transaction_id),
    KEY idx_transaction_reviews_seller_created (seller_id, created_at DESC),
    CONSTRAINT chk_transaction_reviews_rating CHECK (rating BETWEEN 1 AND 5),
    CONSTRAINT chk_transaction_reviews_text CHECK (CHAR_LENGTH(TRIM(review_text)) BETWEEN 1 AND 500),
    CONSTRAINT fk_transaction_reviews_transaction FOREIGN KEY (transaction_id) REFERENCES transactions (id) ON DELETE CASCADE,
    CONSTRAINT fk_transaction_reviews_buyer FOREIGN KEY (buyer_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_transaction_reviews_seller FOREIGN KEY (seller_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_threads (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    listing_id BIGINT UNSIGNED NOT NULL,
    buyer_id BIGINT UNSIGNED NOT NULL,
    seller_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_chat_threads_listing_buyer (listing_id, buyer_id),
    KEY idx_chat_threads_buyer_updated (buyer_id, updated_at DESC),
    KEY idx_chat_threads_seller_updated (seller_id, updated_at DESC),
    CONSTRAINT fk_chat_threads_listing FOREIGN KEY (listing_id) REFERENCES marketplace_listings (id) ON DELETE CASCADE,
    CONSTRAINT fk_chat_threads_buyer FOREIGN KEY (buyer_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_chat_threads_seller FOREIGN KEY (seller_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_messages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    thread_id BIGINT UNSIGNED NOT NULL,
    sender_id BIGINT UNSIGNED NOT NULL,
    message VARCHAR(1000) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_chat_messages_thread_created (thread_id, created_at ASC, id ASC),
    CONSTRAINT chk_chat_messages_message CHECK (CHAR_LENGTH(TRIM(message)) BETWEEN 1 AND 1000),
    CONSTRAINT fk_chat_messages_thread FOREIGN KEY (thread_id) REFERENCES chat_threads (id) ON DELETE CASCADE,
    CONSTRAINT fk_chat_messages_sender FOREIGN KEY (sender_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
