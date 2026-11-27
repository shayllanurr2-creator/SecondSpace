<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'auth.php';
startUserSession();
redirectAuthenticatedUser();

$message = '';
$resetUrl = '';
$emailValue = '';
$messageIsError = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyUserCsrfToken()) {
        http_response_code(400);
        $message = 'Sesi formulir berakhir. Muat ulang halaman lalu coba lagi.';
        $messageIsError = true;
    } else {
        $email = $_POST['email'] ?? '';
        if (!is_string($email) || strlen($email) > 254) {
            http_response_code(422);
            $message = 'Masukkan alamat email yang valid.';
            $messageIsError = true;
        } else {
            $email = strtolower(trim($email));
            $emailValue = $email;
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                http_response_code(422);
                $message = 'Masukkan alamat email yang valid.';
                $messageIsError = true;
            } else {
                $message = 'Jika email terdaftar, tautan reset lokal akan tersedia di bawah. Tautan berlaku selama 20 menit.';
                $database = getDatabase();
                $statement = $database->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
                $statement->execute(['email' => $email]);
                $user = $statement->fetch();

                if ($user !== false) {
                    $token = bin2hex(random_bytes(32));
                    $tokenHash = hash('sha256', $token);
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
                        'user_id' => (int) $user['id'],
                        'expires_at' => time() + 1200,
                    ]);
                    $basePath = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
                    $forwardedProto = (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '');
                    $scheme = strtolower(trim(strtok($forwardedProto, ',')));
                    if ($scheme !== 'http' && $scheme !== 'https') {
                        $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                    }
                    $host = (string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? ($_SERVER['HTTP_HOST'] ?? 'localhost'));
                    $host = trim(explode(',', $host)[0]);
                    $resetUrl = $scheme . '://' . $host . $basePath . '/reset_password.php?token=' . rawurlencode($token);
                }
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
  <title>Lupa Password — SecondSpace</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="theme.js?v=7"></script>
  <link rel="stylesheet" href="auth.css?v=12">
</head>
<body>
  <main class="auth-page">
    <section class="auth-card" aria-labelledby="auth-title">
      <a class="auth-brand" href="login.php" aria-label="SecondSpace">
        <span class="auth-brand-mark">s</span>
        <span class="auth-brand-name">second<span>space</span></span>
      </a>
      <div class="auth-eyebrow">PEMULIHAN AKUN</div>
      <h1 id="auth-title">Lupa password?</h1>
      <p class="auth-intro">Masukkan email akunmu untuk membuat tautan reset password lokal.</p>
      <?php if ($message !== ''): ?><p class="auth-message <?= $messageIsError ? 'auth-error' : 'auth-success' ?>" role="<?= $messageIsError ? 'alert' : 'status' ?>"><?= escapeAuthHtml($message) ?></p><?php endif; ?>
      <?php if ($resetUrl !== ''): ?>
        <p class="auth-message auth-local-reset">
          Tautan ini hanya ditampilkan di halaman lokal. Jangan bagikan kepada orang lain.
          <a href="<?= escapeAuthHtml($resetUrl) ?>">Buat password baru</a>
        </p>
      <?php endif; ?>
      <form class="auth-form" method="post" action="forgot_password.php">
        <input type="hidden" name="csrf_token" value="<?= escapeAuthHtml($csrfToken) ?>">
        <label for="email"><span class="required-field-label">Email<span class="required-mark" aria-hidden="true">*</span></span>
          <input id="email" name="email" type="email" autocomplete="email" required maxlength="254" value="<?= escapeAuthHtml($emailValue) ?>" autofocus>
        </label>
        <button class="auth-submit" type="submit">Buat tautan reset <span aria-hidden="true">→</span></button>
      </form>
      <p class="auth-switch"><a href="login.php">Kembali ke halaman masuk</a></p>
      <div class="auth-footnote">Tautan hanya berlaku sekali dan kedaluwarsa dalam 20 menit.</div>
    </section>
  </main>
</body>
</html>
