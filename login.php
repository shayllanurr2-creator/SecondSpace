<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'auth.php';
startUserSession();
redirectAuthenticatedUser();

$errorMessage = '';
$successMessage = '';
if (($_GET['registered'] ?? '') === '1') {
    $successMessage = 'Akun berhasil dibuat. Silakan masuk.';
} elseif (($_GET['status'] ?? '') === 'logged_out') {
    $successMessage = 'Kamu berhasil keluar.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyUserCsrfToken()) {
        http_response_code(400);
        $errorMessage = 'Sesi formulir berakhir. Muat ulang halaman lalu coba lagi.';
    } else {
        $email = $_POST['email'] ?? '';
        $password = $_POST['password'] ?? '';

        if (!is_string($email) || !is_string($password) || strlen($email) > 254 || strlen($password) > 1024) {
            http_response_code(422);
            $errorMessage = 'Email atau password tidak valid.';
        } else {
            $email = strtolower(trim($email));
            $statement = getDatabase()->prepare(
                'SELECT id, name, email, password_hash, campus, city, enrollment_year, profile_image_data, profile_image_mime
                 FROM users WHERE email = :email LIMIT 1'
            );
            $statement->execute(['email' => $email]);
            $user = $statement->fetch();

            if ($user === false || !password_verify($password, $user['password_hash'])) {
                $errorMessage = 'Email atau password tidak sesuai.';
            } else {
                establishUserSession($user);
                header('Location: index.php', true, 303);
                exit;
            }
        }
    }
}

$csrfToken = userCsrfToken();
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#17243d">
  <title>Masuk — SecondSpace</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="theme.js?v=7"></script>
  <link rel="stylesheet" href="auth.css?v=12">
</head>
<body>
  <main class="auth-page">
    <div class="auth-shell">
    <aside class="auth-visual" aria-labelledby="auth-visual-title">
      <a class="auth-brand auth-visual-brand" href="login.php" aria-label="SecondSpace">
        <span class="auth-brand-mark">s</span>
        <span class="auth-brand-name">second<span>space</span></span>
      </a>
      <div class="auth-visual-copy">
        <span class="auth-visual-kicker"><span></span> MARKETPLACE ANAK KAMPUS</span>
        <h2 id="auth-visual-title">Barang lama,<br><span>ruang baru.</span></h2>
        <p>Temukan barang yang kamu butuhkan atau berikan barangmu kesempatan kedua.</p>
      </div>
      <div class="auth-showcase" aria-hidden="true">
        <div class="showcase-orbit"></div>
        <div class="showcase-card showcase-card-front">
          <span class="showcase-item-image"><span class="showcase-item-shape"></span></span>
          <span class="showcase-item-copy"><strong>Barang pilihanmu</strong><small>Dari mahasiswa, untuk mahasiswa</small></span>
          <span class="showcase-item-arrow">↗</span>
        </div>
        <span class="showcase-dot showcase-dot-one"></span>
        <span class="showcase-dot showcase-dot-two"></span>
      </div>
      <div class="auth-visual-footer"><span>01</span><span class="auth-footer-line"></span><span>Jual dekat. Temu manfaat.</span></div>
    </aside>
    <section class="auth-card" aria-labelledby="auth-title">
      <a class="auth-brand" href="login.php" aria-label="SecondSpace">
        <span class="auth-brand-mark">s</span>
        <span class="auth-brand-name">second<span>space</span></span>
      </a>
      <div class="auth-eyebrow">RUANG KEDUA UNTUK BARANGMU</div>
      <h1 id="auth-title">Senang melihatmu lagi.</h1>
      <p class="auth-intro">Masuk untuk menjelajahi barang pilihan mahasiswa di sekitarmu.</p>
      <?php if ($successMessage !== ''): ?><p class="auth-message auth-success" role="status"><?= escapeAuthHtml($successMessage) ?></p><?php endif; ?>
      <?php if ($errorMessage !== ''): ?><p class="auth-message auth-error" role="alert"><?= escapeAuthHtml($errorMessage) ?></p><?php endif; ?>
      <form class="auth-form" method="post" action="login.php">
        <input type="hidden" name="csrf_token" value="<?= escapeAuthHtml($csrfToken) ?>">
        <label for="email"><span class="required-field-label">Email<span class="required-mark" aria-hidden="true">*</span></span>
          <input id="email" name="email" type="email" autocomplete="email" required maxlength="254" value="<?= escapeAuthHtml(is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '') ?>" autofocus>
        </label>
        <div class="auth-field">
          <label for="password"><span class="required-field-label">Password<span class="required-mark" aria-hidden="true">*</span></span></label>
          <span class="password-field"><input id="password" name="password" type="password" autocomplete="current-password" required maxlength="1024"><button class="password-toggle" type="button" data-password-toggle="password" data-password-label="password" aria-label="Tampilkan password" aria-pressed="false">Lihat</button></span>
        </div>
        <p class="auth-switch"><a href="forgot_password.php">Lupa password?</a></p>
        <button class="auth-submit" type="submit">Masuk ke SecondSpace <span aria-hidden="true">→</span></button>
      </form>
      <p class="auth-switch">Belum punya akun? <a href="register.php">Daftar sekarang</a></p>
      <div class="auth-footnote">Komunitas kampus. Transaksi lebih dekat.</div>
    </section>
    </div>
  </main>
  <script src="auth.js" defer></script>
</body>
</html>
