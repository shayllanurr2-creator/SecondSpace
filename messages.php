<?php
declare(strict_types=1);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

require_once __DIR__ . DIRECTORY_SEPARATOR . 'auth.php';
requireUserAuthentication();

$csrfToken = userCsrfToken();
$userName = (string) $_SESSION['user']['name'];
$userInitial = strtoupper(substr($userName, 0, 1));
$database = getDatabase();
$photoStatement = $database->prepare('SELECT profile_image_data, profile_image_mime FROM users WHERE id = :id');
$photoStatement->execute(['id' => (int) $_SESSION['user']['id']]);
$photo = $photoStatement->fetch() ?: ['profile_image_data' => '', 'profile_image_mime' => ''];
$hasProfilePhoto = $photo['profile_image_data'] !== '' && $photo['profile_image_mime'] !== '';
$profilePhotoUrl = $hasProfilePhoto ? 'api.php?resource=profile_avatar&id=' . (int) $_SESSION['user']['id'] : '';
$userData = json_encode([
    'id' => (int) $_SESSION['user']['id'],
    'name' => $userName,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
if ($userData === false) {
    throw new RuntimeException('Data pengguna tidak dapat disiapkan.');
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#14263d">
  <title>Pesan — SecondSpace</title>
  <script src="theme.js?v=7"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="styles.css?v=47">
  <link rel="stylesheet" href="chat.css?v=3">
  <link rel="stylesheet" href="account-pages.css?v=20261209-messages-1">
</head>
<body class="messages-page-body" data-user="<?= htmlspecialchars($userData, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" data-csrf="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
  <main class="messages-main">
    <header class="messages-page-header">
      <button class="messages-back-button" id="messages-back-button" type="button" aria-label="Kembali ke semua pesan" hidden>←</button>
      <div class="messages-title">
        <div class="eyebrow">KOTAK MASUK</div>
        <h1 id="messages-page-heading">Semua pesan</h1>
      </div>
      <a class="messages-close-button" href="index.php" aria-label="Tutup pesan" title="Kembali ke beranda">×</a>
    </header>
    <p class="messages-notice" id="messages-notice" role="status" hidden></p>
    <div class="messages-layout">
      <aside class="inbox-panel" aria-label="Daftar percakapan">
        <div class="inbox-heading"><h2>Semua pesan</h2><span id="inbox-count"></span></div>
        <div class="inbox-toolbar">
          <label class="inbox-search">
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m16 16 4 4"></path></svg>
            <input id="inbox-search" type="search" placeholder="Cari percakapan..." autocomplete="off" aria-label="Cari percakapan">
          </label>
          <span class="inbox-unread-total" id="inbox-unread-total">0 pesan baru</span>
        </div>
        <div class="messages-inbox-list" id="inbox-list" aria-live="polite"><p class="chat-empty">Memuat percakapan…</p></div>
      </aside>
      <section class="thread-panel" id="thread-panel" aria-label="Percakapan">
        <div class="thread-empty"><span class="thread-empty-mark">↗</span><h2>Pilih percakapan</h2><p>Pilih pesan di sebelah kiri untuk melihat obrolan.</p></div>
      </section>
    </div>
  </main>
  <script src="confirmation.js?v=1"></script>
  <script src="messages.js?v=20261209-messages-1"></script>
</body>
</html>
