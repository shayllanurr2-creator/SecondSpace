<?php
declare(strict_types=1);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

require_once __DIR__ . DIRECTORY_SEPARATOR . 'auth.php';
requireUserAuthentication();

$currentUser = $_SESSION['user'];
$database = getDatabase();
$viewedUserId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$isPublicProfile = $viewedUserId !== false && (int) $viewedUserId !== (int) $currentUser['id'];
$userId = $isPublicProfile ? (int) $viewedUserId : (int) $currentUser['id'];

$userStatement = $database->prepare('SELECT id, name, email, campus, city, enrollment_year FROM users WHERE id = :id LIMIT 1');
$userStatement->execute(['id' => $userId]);
$profileUser = $userStatement->fetch();
if ($profileUser === false) {
    http_response_code(404);
    $profileUser = $currentUser;
    $isPublicProfile = false;
    $userId = (int) $currentUser['id'];
}
$user = $profileUser;
$photoStatement = $database->prepare('SELECT profile_image_data, profile_image_mime FROM users WHERE id = :id');
$photoStatement->execute(['id' => $userId]);
$photo = $photoStatement->fetch() ?: ['profile_image_data' => '', 'profile_image_mime' => ''];
$user['profile_image_data'] = (string) $photo['profile_image_data'];
$user['profile_image_mime'] = (string) $photo['profile_image_mime'];
$hasProfilePhoto = $user['profile_image_data'] !== '' && $user['profile_image_mime'] !== '';
$profilePhotoUrl = $hasProfilePhoto ? 'api.php?resource=profile_avatar&id=' . $userId : '';
$headerUser = $user;
$headerHasProfilePhoto = $hasProfilePhoto;
$headerProfilePhotoUrl = $profilePhotoUrl;
if ($isPublicProfile) {
    $headerUser = $currentUser;
    $headerPhotoStatement = $database->prepare('SELECT profile_image_data, profile_image_mime FROM users WHERE id = :id');
    $headerPhotoStatement->execute(['id' => (int) $currentUser['id']]);
    $headerPhoto = $headerPhotoStatement->fetch() ?: ['profile_image_data' => '', 'profile_image_mime' => ''];
    $headerHasProfilePhoto = (string) $headerPhoto['profile_image_data'] !== '' && (string) $headerPhoto['profile_image_mime'] !== '';
    $headerProfilePhotoUrl = $headerHasProfilePhoto
        ? 'api.php?resource=profile_avatar&id=' . (int) $currentUser['id']
        : '';
}
$listingVisibilityCondition = $isPublicProfile ? " AND moderation_status = 'approved'" : '';
$statement = $database->prepare(
    "SELECT id, name, campus, province, category, `condition`, price, location, status, moderation_status, rejection_reason, created_at
     FROM marketplace_listings
     WHERE seller_user_id = :user_id AND status != 'removed'
       {$listingVisibilityCondition}
     ORDER BY created_at DESC, id DESC"
);
$statement->execute(['user_id' => $userId]);
$listings = $statement->fetchAll();

$transactions = [];
if (!$isPublicProfile) {
    $purchaseStatement = $database->prepare(
        "SELECT t.id, t.product_name, t.seller, t.amount, t.location, t.created_at,
                t.conversation_id,
                (SELECT r.rating FROM seller_reviews r
                 WHERE r.conversation_id = t.conversation_id AND r.reviewer_id = :reviewer_id) AS seller_rating,
                'Pembelian' AS transaction_type
         FROM transactions t WHERE t.user_id = :user_id"
    );
    $purchaseStatement->execute(['user_id' => $userId, 'reviewer_id' => $userId]);
    $saleStatement = $database->prepare(
        "SELECT id, product_name, seller, amount, location, created_at, NULL AS conversation_id,
                NULL AS seller_rating, 'Barang terjual' AS transaction_type
         FROM transactions WHERE seller_user_id = :seller_id AND user_id != :buyer_id"
    );
    $saleStatement->execute(['seller_id' => $userId, 'buyer_id' => $userId]);
    $transactions = array_merge($purchaseStatement->fetchAll(), $saleStatement->fetchAll());
    usort($transactions, static function (array $first, array $second): int {
        $dateOrder = strcmp((string) $second['created_at'], (string) $first['created_at']);
        return $dateOrder !== 0 ? $dateOrder : ((int) $second['id'] <=> (int) $first['id']);
    });
}

$activeListings = count(array_filter(
    $listings,
    static fn (array $listing): bool => $listing['status'] === 'active' && $listing['moderation_status'] === 'approved'
));
$soldListings = count(array_filter(
    $listings,
    static fn (array $listing): bool => $listing['status'] === 'sold'
));
$sellerRatingStatement = $database->prepare(
    'SELECT COALESCE(AVG(rating), 0) AS average_rating, COUNT(*) AS review_count
     FROM seller_reviews WHERE seller_id = :seller_id'
);
$sellerRatingStatement->execute(['seller_id' => $userId]);
$sellerRatingSummary = $sellerRatingStatement->fetch();
$reviewableConversation = null;
$viewerReviewCount = 0;
if ($isPublicProfile) {
    $reviewableStatement = $database->prepare(
        "SELECT c.id, l.name AS product_name
         FROM conversations c
         INNER JOIN marketplace_listings l ON l.id = c.listing_id
         LEFT JOIN seller_reviews r ON r.conversation_id = c.id AND r.reviewer_id = :reviewer_id
         WHERE c.seller_id = :seller_id AND c.buyer_id = :reviewer_id
           AND c.status = 'completed' AND r.id IS NULL
         ORDER BY c.completed_at DESC, c.id DESC
         LIMIT 1"
    );
    $reviewableStatement->execute(['seller_id' => $userId, 'reviewer_id' => (int) $currentUser['id']]);
    $reviewableConversation = $reviewableStatement->fetch() ?: null;
    $viewerReviewStatement = $database->prepare(
        'SELECT COUNT(*) FROM seller_reviews WHERE seller_id = :seller_id AND reviewer_id = :reviewer_id'
    );
    $viewerReviewStatement->execute(['seller_id' => $userId, 'reviewer_id' => (int) $currentUser['id']]);
    $viewerReviewCount = (int) $viewerReviewStatement->fetchColumn();
}

$reviews = [];
$legacyReviewStatement = $database->prepare(
    'SELECT r.id, r.rating, r.created_at, p.name AS product_name
     FROM product_reviews r
     INNER JOIN products p ON p.id = r.product_id
     WHERE LOWER(TRIM(p.seller)) = LOWER(TRIM(:seller_name))'
);
$legacyReviewStatement->execute(['seller_name' => (string) $user['name']]);
$sellerReviewStatement = $database->prepare(
    'SELECT r.id, r.rating, r.created_at, l.name AS product_name
     FROM seller_reviews r
     INNER JOIN conversations c ON c.id = r.conversation_id
     INNER JOIN marketplace_listings l ON l.id = c.listing_id
     WHERE r.seller_id = :seller_id'
);
$sellerReviewStatement->execute(['seller_id' => $userId]);
$reviews = array_merge($legacyReviewStatement->fetchAll(), $sellerReviewStatement->fetchAll());
usort($reviews, static function (array $first, array $second): int {
    $dateOrder = strcmp((string) $second['created_at'], (string) $first['created_at']);
    return $dateOrder !== 0 ? $dateOrder : ((int) $second['id'] <=> (int) $first['id']);
});
$reviewError = $_SESSION['profile_error'] ?? '';
unset($_SESSION['profile_error']);
$profileUpdated = ($_GET['updated'] ?? '') === '1';
$editRequested = !$isPublicProfile && (($_GET['edit'] ?? '') === '1' || $reviewError !== '');
$tab = $_GET['tab'] ?? 'listings';
if (!is_string($tab) || !in_array($tab, ['listings', 'transactions', 'reviews'], true)) {
    $tab = 'listings';
}
if ($isPublicProfile && $tab === 'transactions') {
    $tab = 'listings';
}
$csrfToken = userCsrfToken();
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$money = static fn (int $amount): string => 'Rp' . number_format($amount, 0, ',', '.');
$initial = strtoupper(substr((string) $user['name'], 0, 1));
$headerInitial = strtoupper(substr(trim((string) $headerUser['name']), 0, 1));
$profileDetails = trim((string) ($user['campus'] ?? '')) !== ''
    ? 'Mahasiswa ' . $user['campus'] . ((string) ($user['city'] ?? '') !== '' ? ' · ' . $user['city'] : '')
    : 'Lengkapi informasi kampusmu.';
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#14263d">
  <title><?= $isPublicProfile ? 'Profil penjual' : 'Profil saya' ?> — SecondSpace</title>
  <script src="theme.js?v=9"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="styles.css?v=47">
  <link rel="stylesheet" href="account-pages.css?v=20261209-profile">
</head>
<body class="profile-page-body" data-csrf="<?= $escape($csrfToken) ?>">
  <header class="topbar">
    <a class="brand" href="index.php" aria-label="SecondSpace beranda"><img class="brand-logo" src="secondspace-logo.png" alt=""></a>
    <nav class="main-nav" aria-label="Navigasi utama">
      <a class="nav-link" href="index.php#barang">Jelajahi</a>
      <a class="nav-link" href="index.php?view=saved#barang">Disimpan</a>
      <a class="nav-link" href="messages.php">Pesan</a>
      <?php if (!$isPublicProfile): ?><a class="nav-link active" href="profile.php" aria-current="page">Profil saya</a><?php endif; ?>
    </nav>
    <div class="header-actions">
      <a class="sell-button header-sell-link" href="index.php?sell=1" aria-label="Jual barang"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg><span>Jual barang</span></a>
      <a class="avatar-button" href="profile.php" aria-label="Buka profil" title="Profil <?= $escape((string) $headerUser['name']) ?>"><?php if ($headerHasProfilePhoto): ?><img src="<?= $escape($headerProfilePhotoUrl) ?>" alt="Foto profil <?= $escape((string) $headerUser['name']) ?>"><?php else: ?><span><?= $escape($headerInitial) ?></span><?php endif; ?></a>
    </div>
  </header>
  <main class="profile-main">
    <?php if ($editRequested): ?>
      <section class="profile-editor-page" aria-labelledby="profile-editor-title">
        <header class="profile-editor-header">
          <div><div class="eyebrow">AKUNMU, CARA KAMU</div><h1 id="profile-editor-title">Edit profil</h1><p>Perbarui data diri dan informasi kampusmu.</p></div>
          <a class="profile-editor-close" href="profile.php" aria-label="Tutup edit profil" title="Kembali ke profil">×</a>
        </header>
        <?php if ($reviewError !== ''): ?><p class="profile-page-message error" role="alert"><?= $escape(is_string($reviewError) ? $reviewError : '') ?></p><?php endif; ?>
        <form class="profile-edit-form" id="profile-edit-form" method="post" action="update_profile.php" enctype="multipart/form-data">
          <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
          <div class="profile-photo-field">
            <?php if ($hasProfilePhoto): ?><img id="profile-photo-preview" src="<?= $escape($profilePhotoUrl) ?>" alt="Foto profil saat ini"><?php else: ?><span id="profile-photo-preview" class="profile-photo-placeholder"><?= $escape($initial) ?></span><?php endif; ?>
            <label><span>Foto profil</span><input id="profile-photo-input" name="profile_photo" type="file" accept="image/jpeg,image/png,image/webp"><small>JPEG, PNG, atau WebP maksimal 2 MB</small></label>
          </div>
          <label><span>Nama lengkap</span><input name="name" required maxlength="120" autocomplete="name" value="<?= $escape((string) $user['name']) ?>"></label>
          <label><span>Email</span><input name="email" type="email" required maxlength="254" autocomplete="email" value="<?= $escape((string) $user['email']) ?>"></label>
          <label><span>Kampus / universitas</span><input name="campus" required maxlength="120" autocomplete="organization" value="<?= $escape((string) ($user['campus'] ?? '')) ?>"></label>
          <label><span>Kota / area</span><input name="city" required maxlength="100" autocomplete="address-level2" value="<?= $escape((string) ($user['city'] ?? '')) ?>"></label>
          <label><span>Tahun masuk</span><input name="enrollment_year" type="number" inputmode="numeric" min="1950" max="<?= (int) date('Y') ?>" required value="<?= !empty($user['enrollment_year']) ? (int) $user['enrollment_year'] : '' ?>"></label>
          <button class="profile-page-save" type="submit">Simpan perubahan</button>
        </form>
      </section>
    <?php else: ?>
    <?php if (!$isPublicProfile): ?><div class="profile-page-title"><div class="eyebrow">AKUN MAHASISWA</div><h1>Profil saya</h1><a class="profile-page-close" href="index.php" aria-label="Tutup profil" title="Kembali ke beranda">×</a></div><?php endif; ?>
    <?php if ($profileUpdated): ?><p class="profile-page-message success" role="status">Profil berhasil diperbarui.</p><?php endif; ?>
    <section class="profile-summary" aria-label="Ringkasan profil">
      <div class="profile-summary-person">
        <?php if ($hasProfilePhoto): ?><img class="profile-page-avatar profile-page-avatar-image" src="<?= $escape($profilePhotoUrl) ?>" alt="Foto profil <?= $escape((string) $user['name']) ?>"><?php else: ?><span class="profile-page-avatar"><?= $escape($initial) ?></span><?php endif; ?>
        <div class="profile-summary-copy"><h2><?= $escape((string) $user['name']) ?></h2><p><?= $escape($profileDetails) ?><?php if (!empty($user['enrollment_year'])): ?> · angkatan <?= (int) $user['enrollment_year'] ?><?php endif; ?></p><?php if (!$isPublicProfile): ?><span><?= $escape((string) $user['email']) ?></span><?php endif; ?><span class="profile-verified">✓ Mahasiswa terverifikasi</span></div>
        <?php if (!$isPublicProfile): ?><a class="profile-page-edit" href="profile.php?edit=1">Edit profil</a><?php endif; ?>
      </div>
      <div class="profile-page-stats"><div><strong><?= $soldListings ?></strong><span>Terjual</span></div><div><strong><?= number_format((float) $sellerRatingSummary['average_rating'], 1, ',', '.') ?></strong><span>Rating</span></div><div><strong id="profile-favorite-count">0</strong><span>Favorit</span></div></div>
      <?php if ($isPublicProfile): ?>
        <div class="profile-seller-rating-summary">
          <span class="star" aria-hidden="true">★</span>
          <strong><?= number_format((float) $sellerRatingSummary['average_rating'], 1, ',', '.') ?></strong>
          <span class="profile-rating-caption" data-count="<?= number_format((int) $sellerRatingSummary['review_count'], 0, ',', '.') ?>"><?= number_format((int) $sellerRatingSummary['review_count'], 0, ',', '.') ?> ulasan penjual</span>
          <?php if ($reviewableConversation !== null): ?><a class="profile-rating-cta" href="profile.php?id=<?= (int) $userId ?>&amp;tab=reviews#seller-review">Tambahkan ulasan</a><?php endif; ?>
        </div>
      <?php endif; ?>
    </section>
    <?php if (!$isPublicProfile): ?>
    <section class="profile-dashboard-grid" aria-label="Menu profil">
      <a class="profile-dashboard-card" href="profile.php?tab=listings"><span class="profile-dashboard-icon mint" aria-hidden="true">▦</span><span class="profile-dashboard-copy"><strong>Barang saya</strong><small><?= $activeListings ?> barang aktif</small></span><span class="profile-dashboard-arrow" aria-hidden="true">›</span></a>
      <a class="profile-dashboard-card" href="index.php?view=saved#barang"><span class="profile-dashboard-icon peach" aria-hidden="true">♡</span><span class="profile-dashboard-copy"><strong>Barang favorit</strong><small id="profile-favorite-card-count">0 tersimpan</small></span><span class="profile-dashboard-arrow" aria-hidden="true">›</span></a>
      <a class="profile-dashboard-card" href="profile.php?tab=transactions"><span class="profile-dashboard-icon butter" aria-hidden="true">ϟ</span><span class="profile-dashboard-copy"><strong>Riwayat transaksi</strong><small><?= count($transactions) ?> transaksi</small></span><span class="profile-dashboard-arrow" aria-hidden="true">›</span></a>
      <a class="profile-dashboard-card" href="profile.php?tab=listings"><span class="profile-dashboard-icon lavender" aria-hidden="true">●</span><span class="profile-dashboard-copy"><strong>Lokasi COD</strong><small><?= $escape((string) ($user['city'] ?? 'Belum ditambahkan')) ?></small></span><span class="profile-dashboard-arrow" aria-hidden="true">›</span></a>
      <a class="profile-dashboard-card" href="profile.php?tab=reviews"><span class="profile-dashboard-icon sage" aria-hidden="true">▰</span><span class="profile-dashboard-copy"><strong>Ulasan saya</strong><small><?= count($reviews) ?> ulasan diberikan</small></span><span class="profile-dashboard-arrow" aria-hidden="true">›</span></a>
      <a class="profile-dashboard-card" href="profile.php?edit=1"><span class="profile-dashboard-icon rose" aria-hidden="true">♙</span><span class="profile-dashboard-copy"><strong>Pengaturan akun</strong><small>Privasi dan keamanan</small></span><span class="profile-dashboard-arrow" aria-hidden="true">›</span></a>
    </section>
    <?php endif; ?>
    <section class="profile-activity">
      <nav class="profile-page-tabs" aria-label="Aktivitas profil">
        <a class="<?= $tab === 'listings' ? 'active' : '' ?>" href="profile.php<?= $isPublicProfile ? '?id=' . (int) $userId . '&amp;' : '?' ?>tab=listings" <?= $tab === 'listings' ? 'aria-current="page"' : '' ?>><?= $isPublicProfile ? 'Barang dipasang' : 'Barang saya' ?></a>
        <?php if (!$isPublicProfile): ?>
        <a class="<?= $tab === 'transactions' ? 'active' : '' ?>" href="profile.php?tab=transactions" <?= $tab === 'transactions' ? 'aria-current="page"' : '' ?>>Riwayat transaksi</a>
        <?php endif; ?>
        <a class="<?= $tab === 'reviews' ? 'active' : '' ?>" href="profile.php<?= $isPublicProfile ? '?id=' . (int) $userId . '&amp;' : '?' ?>tab=reviews" <?= $tab === 'reviews' ? 'aria-current="page"' : '' ?>>Ulasan</a>
      </nav>
      <?php if (!$isPublicProfile && array_filter($listings, static fn (array $listing): bool => $listing['moderation_status'] === 'rejected') !== []): ?>
        <p class="profile-moderation-notice" role="status">Ada barang yang ditolak. Lihat alasan penolakan pada daftar barangmu.</p>
      <?php endif; ?>
      <?php if (!$isPublicProfile && $tab === 'listings'): ?>
        <p class="profile-listings-privacy">Daftar dan status barang ini hanya bisa dilihat olehmu.</p>
      <?php endif; ?>
      <?php if ($isPublicProfile && $tab === 'reviews'): ?>
        <section class="profile-public-review" id="seller-review" aria-labelledby="seller-review-title">
          <h2 id="seller-review-title">Ulasan penjual</h2>
          <?php if ($reviewableConversation !== null): ?>
            <form class="profile-seller-rating-form" data-conversation-id="<?= (int) $reviewableConversation['id'] ?>">
              <fieldset><legend class="profile-seller-rating-legend">Beri rating untuk penjual</legend><p class="profile-review-product" data-product="<?= $escape((string) $reviewableConversation['product_name']) ?>">Transaksi: <?= $escape((string) $reviewableConversation['product_name']) ?></p><div class="seller-rating-choices">
                <?php for ($rating = 1; $rating <= 5; $rating++): ?><label><input type="radio" name="rating" value="<?= $rating ?>" required><span aria-hidden="true">★</span><span class="sr-only"><?= $rating ?> bintang</span></label><?php endfor; ?>
              </div></fieldset>
              <button type="submit">Kirim rating</button>
            </form>
          <?php elseif ($viewerReviewCount > 0): ?>
            <p class="profile-review-status" data-indonesian="Kamu sudah memberi ulasan untuk penjual ini." data-english="You have already reviewed this seller.">Kamu sudah memberi ulasan untuk penjual ini.</p>
          <?php else: ?>
            <p class="profile-review-status" data-indonesian="Rating dapat diberikan setelah transaksi dengan penjual ini selesai." data-english="You can rate this seller after completing a transaction with them.">Rating dapat diberikan setelah transaksi dengan penjual ini selesai.</p>
          <?php endif; ?>
        </section>
      <?php endif; ?>
      <div class="profile-page-list">
        <?php if ($tab === 'listings' && $listings !== []): ?>
          <?php foreach ($listings as $listing): ?>
            <article class="profile-page-item">
              <img src="api.php?resource=listing_image&amp;id=<?= (int) $listing['id'] ?>" alt="<?= $escape((string) $listing['name']) ?>" loading="lazy">
              <div><strong><?= $escape((string) $listing['name']) ?></strong><small><?= $escape((string) $listing['campus']) ?> · <?= $escape((string) $listing['location']) ?> · <?= $escape((string) $listing['category']) ?></small>
                <?php if ($listing['moderation_status'] === 'rejected' && (string) $listing['rejection_reason'] !== ''): ?><small class="profile-rejection-reason"><span class="rejection-reason-label">Alasan penolakan:</span> <?= $escape((string) $listing['rejection_reason']) ?></small><?php endif; ?>
              </div>
              <span class="profile-page-price"><?= $escape($money((int) $listing['price'])) ?></span>
              <?php
                $listingStatusClass = match (true) {
                    $listing['moderation_status'] === 'pending' => 'pending',
                    $listing['moderation_status'] === 'rejected' => 'rejected',
                    $listing['status'] === 'sold' => 'sold',
                    default => $isPublicProfile ? 'active' : 'approved',
                };
                $listingStatusText = match ($listingStatusClass) {
                    'pending' => 'Menunggu persetujuan',
                    'rejected' => 'Ditolak',
                    'sold' => 'Barang terjual',
                    default => $isPublicProfile ? 'Aktif' : 'Disetujui',
                };
              ?>
              <span class="profile-page-status <?= $listingStatusClass ?>"><?= $listingStatusText ?></span>
            </article>
          <?php endforeach; ?>
        <?php elseif ($tab === 'transactions' && $transactions !== []): ?>
          <?php foreach ($transactions as $transaction): ?>
            <article class="profile-page-item transaction-item">
              <span class="profile-transaction-mark">✓</span>
              <div><strong><?= $escape((string) $transaction['product_name']) ?></strong><small><?= $escape((string) $transaction['transaction_type']) ?> · <?= $escape((string) $transaction['seller']) ?> · <?= $escape((string) $transaction['location']) ?> · <?= $escape(formatLocalDateTime((string) $transaction['created_at'])) ?></small>
                <?php if ($transaction['transaction_type'] === 'Pembelian' && $transaction['conversation_id'] !== null): ?>
                  <?php if ($transaction['seller_rating'] === null): ?>
                    <form class="profile-seller-rating-form" data-conversation-id="<?= (int) $transaction['conversation_id'] ?>">
                      <fieldset><legend class="profile-seller-rating-legend">Beri rating untuk penjual</legend><div class="seller-rating-choices">
                        <?php for ($rating = 1; $rating <= 5; $rating++): ?><label><input type="radio" name="rating" value="<?= $rating ?>" required><span aria-hidden="true">★</span><span class="sr-only"><?= $rating ?> bintang</span></label><?php endfor; ?>
                      </div></fieldset>
                      <button type="submit">Kirim rating</button>
                    </form>
                  <?php else: ?>
                    <small class="profile-seller-rating-submitted" data-rating="<?= (int) $transaction['seller_rating'] ?>" role="status">Rating kamu: <?= str_repeat('★', (int) $transaction['seller_rating']) ?><?= str_repeat('☆', 5 - (int) $transaction['seller_rating']) ?></small>
                  <?php endif; ?>
                <?php endif; ?>
              </div>
              <span class="profile-page-price"><?= $escape($money((int) $transaction['amount'])) ?></span>
            </article>
          <?php endforeach; ?>
        <?php elseif ($tab === 'reviews' && $reviews !== []): ?>
          <?php foreach ($reviews as $review): ?>
            <article class="profile-page-item review-item">
              <span class="profile-transaction-mark">★</span>
              <div><strong><?= str_repeat('★', (int) $review['rating']) ?><?= str_repeat('☆', 5 - (int) $review['rating']) ?></strong><small><?= $escape((string) $review['product_name']) ?> · <?= $escape(formatLocalDateTime((string) $review['created_at'])) ?></small></div>
              <span class="profile-page-status"><?= (int) $review['rating'] ?>/5</span>
            </article>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="profile-page-empty">
            <span aria-hidden="true"><?= $tab === 'reviews' ? '★' : '＋' ?></span>
            <h2><?= $tab === 'reviews' ? 'Belum ada ulasan' : ($tab === 'transactions' ? 'Belum ada riwayat transaksi' : 'Belum ada barang') ?></h2>
            <p><?= $tab === 'reviews' ? 'Ulasan akan muncul di sini jika tersedia.' : ($tab === 'transactions' ? 'Transaksi yang tercatat di akunmu akan muncul di sini.' : ($isPublicProfile ? 'Penjual ini belum memasang barang lain.' : 'Barang yang kamu pasang akan muncul di sini.')) ?></p>
            <?php if ($tab === 'listings' && !$isPublicProfile): ?><a href="index.php">Jelajahi dan pasang barang</a><?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    </section>
    <?php endif; ?>
    <?php if (!$editRequested && !$isPublicProfile): ?>
    <section class="profile-completeness" aria-label="Kelengkapan profil">
      <div class="profile-completeness-heading"><div><strong>Kelengkapan profil</strong><small>Tambahkan nomor WhatsApp</small></div><strong class="profile-completeness-percent">85%</strong></div>
      <div class="profile-completeness-track" role="progressbar" aria-label="Kelengkapan profil" aria-valuemin="0" aria-valuemax="100" aria-valuenow="85"><span></span></div>
    </section>
    <section class="profile-account-actions" aria-label="Akun">
      <form class="profile-logout-form" method="post" action="logout.php">
        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
        <button class="profile-logout-button" type="submit">Keluar dari akun</button>
      </form>
    </section>
    <?php endif; ?>
  </main>
  <script>
    const favoriteCountElement = document.querySelector('#profile-favorite-count');
    const favoriteCardCountElement = document.querySelector('#profile-favorite-card-count');
    try {
      const savedItems = JSON.parse(localStorage.getItem('secondspace:saved:<?= (int) $currentUser['id'] ?>') || '[]');
      const savedCount = Array.isArray(savedItems) ? savedItems.length : 0;
      if (favoriteCountElement) favoriteCountElement.textContent = String(savedCount);
      if (favoriteCardCountElement) favoriteCardCountElement.textContent = `${savedCount} tersimpan`;
    } catch (_) {}

    const profileRatingTranslations = {
      "Silakan pilih rating 1 sampai 5.": "Choose a rating from 1 to 5.",
      "Rating penjual berhasil dikirim.": "Seller rating submitted.",
      "Rating tidak dapat dikirim.": "Rating could not be submitted.",
      "Kamu sudah memberi rating untuk transaksi ini.": "You have already rated this transaction.",
      "Rating hanya dapat diberikan setelah transaksi selesai.": "A rating can only be submitted after the transaction is complete."
    };
    const profileEnglish = () => document.documentElement.lang === 'en';
    const translateProfileRating = (indonesian, english) => profileEnglish() ? english : indonesian;
    document.querySelectorAll('.profile-seller-rating-form').forEach(form => {
      form.addEventListener('submit', async event => {
        event.preventDefault();
        const rating = Number(new FormData(form).get('rating'));
        const submit = form.querySelector('button[type="submit"]');
        let feedback = form.querySelector('.profile-rating-feedback');
        if (!Number.isInteger(rating) || rating < 1 || rating > 5) {
          if (!feedback) {
            feedback = document.createElement('small');
            feedback.className = 'profile-rating-feedback';
            feedback.setAttribute('role', 'alert');
            form.appendChild(feedback);
          }
          feedback.dataset.message = 'Silakan pilih rating 1 sampai 5.';
          feedback.textContent = translateProfileRating(feedback.dataset.message, profileRatingTranslations[feedback.dataset.message]);
          return;
        }

        submit.disabled = true;
        try {
          const response = await fetch('api.php?resource=conversations', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-CSRF-Token': document.body.dataset.csrf
            },
            body: JSON.stringify({
              action: 'review',
              conversation_id: Number(form.dataset.conversationId),
              rating
            })
          });
          let result;
          try {
            result = await response.json();
          } catch {
            throw new Error('Rating tidak dapat dikirim.');
          }
          if (!response.ok) throw new Error(result.error || 'Rating tidak dapat dikirim.');

          const confirmation = document.createElement('small');
          confirmation.className = 'profile-seller-rating-submitted';
          confirmation.dataset.rating = String(rating);
          confirmation.setAttribute('role', 'status');
          confirmation.textContent = `${translateProfileRating('Rating kamu:', 'Your rating:')} ${'★'.repeat(rating)}${'☆'.repeat(5 - rating)}`;
          form.replaceWith(confirmation);
        } catch (error) {
          submit.disabled = false;
          if (!feedback) {
            feedback = document.createElement('small');
            feedback.className = 'profile-rating-feedback';
            feedback.setAttribute('role', 'alert');
            form.appendChild(feedback);
          }
          feedback.dataset.message = error instanceof Error ? error.message : 'Rating tidak dapat dikirim.';
          const english = profileRatingTranslations[feedback.dataset.message];
          feedback.textContent = translateProfileRating(feedback.dataset.message, english || feedback.dataset.message);
        }
      });
    });
    document.addEventListener('secondspace:languagechange', event => {
      document.querySelectorAll('.profile-rating-feedback').forEach(feedback => {
        const english = profileRatingTranslations[feedback.dataset.message];
        feedback.textContent = event.detail?.language === 'en'
          ? (english || feedback.dataset.message)
          : feedback.dataset.message;
      });
    });

    const profilePhotoInput = document.querySelector('#profile-photo-input');
    if (profilePhotoInput) {
      profilePhotoInput.addEventListener('change', () => {
        const file = profilePhotoInput.files[0];
        if (!file) return;
        const preview = document.querySelector('#profile-photo-preview');
        if (preview) {
          if (preview.tagName === 'IMG') preview.src = URL.createObjectURL(file);
          else {
            const image = document.createElement('img');
            image.id = 'profile-photo-preview';
            image.src = URL.createObjectURL(file);
            image.alt = 'Pratinjau foto profil';
            preview.replaceWith(image);
          }
        }
      });
    }
  </script>
</body>
</html>
