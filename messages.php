<?php
declare(strict_types=1);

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
  <link rel="stylesheet" href="account-pages.css?v=8">
</head>
<body class="messages-page-body" data-user="<?= htmlspecialchars($userData, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" data-csrf="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
  <header class="topbar">
    <a class="brand" href="index.php" aria-label="SecondSpace beranda"><img class="brand-logo" src="secondspace-logo.png" alt=""></a>
    <nav class="main-nav" aria-label="Navigasi utama">
      <a class="nav-link" href="index.php#barang">Jelajahi</a>
      <a class="nav-link" href="index.php?view=saved#barang">Disimpan</a>
      <a class="nav-link active" id="messages-nav" href="messages.php" aria-current="page">Pesan</a>
      <a class="nav-link" href="profile.php">Profil saya</a>
    </nav>
    <div class="header-actions">
      <a class="sell-button header-sell-link" href="index.php?sell=1" aria-label="Jual barang"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg><span>Jual barang</span></a>
      <a class="avatar-button" href="profile.php" aria-label="Buka profil" title="Profil <?= htmlspecialchars($userName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?php if ($hasProfilePhoto): ?><img src="<?= htmlspecialchars($profilePhotoUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" alt="Foto profil <?= htmlspecialchars($userName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?php else: ?><span><?= htmlspecialchars($userInitial, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span><?php endif; ?></a>
    </div>
  </header>
  <main class="messages-main">
    <div class="messages-title">
      <div><div class="eyebrow">RUANG OBROLAN</div><h1>Pesan</h1><p>Percakapanmu dengan pembeli dan penjual.</p></div>
    </div>
    <p class="messages-notice" id="messages-notice" role="status" hidden></p>
    <div class="messages-layout">
      <aside class="inbox-panel" aria-label="Daftar percakapan">
        <div class="inbox-heading"><h2>Semua pesan</h2><span id="inbox-count"></span></div>
        <div class="messages-inbox-list" id="inbox-list" aria-live="polite"><p class="chat-empty">Memuat percakapan…</p></div>
      </aside>
      <section class="thread-panel" id="thread-panel" aria-label="Percakapan">
        <div class="thread-empty"><span class="thread-empty-mark">↗</span><h2>Pilih percakapan</h2><p>Pilih pesan di sebelah kiri untuk melihat obrolan.</p></div>
      </section>
    </div>
  </main>
  <script src="confirmation.js?v=1"></script>
  <script src="messages.js?v=50"></script>
</body>
</html>
