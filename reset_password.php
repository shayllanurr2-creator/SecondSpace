<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'auth.php';
startUserSession();
redirectAuthenticatedUser();

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');

$errorMessage = '';
$successMessage = '';
$token = $_POST['token'] ?? $_GET['token'] ?? '';
if (!is_string($token) || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
    $token = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyUserCsrfToken()) {
        http_response_code(400);
        $errorMessage = 'Sesi formulir berakhir. Muat ulang halaman lalu coba lagi.';
    } else {
        $password = $_POST['password'] ?? '';
        $passwordConfirmation = $_POST['password_confirmation'] ?? '';

        if ($token === '') {
            http_response_code(422);
            $errorMessage = 'Tautan reset tidak valid atau sudah kedaluwarsa.';
        } elseif (!is_string($password) || !is_string($passwordConfirmation)) {
            http_response_code(422);
            $errorMessage = 'Periksa kembali password yang kamu isi.';
        } elseif (strlen($password) < 12 || strlen($password) > 72) {
            http_response_code(422);
            $errorMessage = 'Password harus terdiri dari 12–72 byte.';
        } elseif (!hash_equals($password, $passwordConfirmation)) {
            http_response_code(422);
            $errorMessage = 'Konfirmasi password belum sama.';
        } else {
            $database = getDatabase();
            $database->beginTransaction();
            try {
                $statement = $database->prepare(
                    'SELECT user_id FROM password_reset_tokens
                     WHERE token_hash = :token_hash AND expires_at > :now'
                );
                $statement->execute([
                    'token_hash' => hash('sha256', $token),
                    'now' => time(),
                ]);
                $reset = $statement->fetch();

                if ($reset === false) {
                    $database->rollBack();
                    http_response_code(422);
                    $errorMessage = 'Tautan reset tidak valid atau sudah kedaluwarsa. Buat tautan baru.';
                } else {
                    $statement = $database->prepare(
                        'DELETE FROM password_reset_tokens
                         WHERE token_hash = :token_hash AND expires_at > :now'
                    );
                    $statement->execute([
                        'token_hash' => hash('sha256', $token),
                        'now' => time(),
                    ]);
                    if ($statement->rowCount() !== 1) {
                        $database->rollBack();
                        http_response_code(422);
                        $errorMessage = 'Tautan reset tidak valid atau sudah kedaluwarsa. Buat tautan baru.';
                    } else {
                        $statement = $database->prepare(
                            'UPDATE users SET password_hash = :password_hash WHERE id = :user_id'
                        );
                        $statement->execute([
                            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                            'user_id' => (int) $reset['user_id'],
                        ]);
                        $statement = $database->prepare(
                            "UPDATE password_reset_requests
                             SET status = 'completed'
                             WHERE user_id = :user_id AND status = 'issued'"
                        );
                        $statement->execute(['user_id' => (int) $reset['user_id']]);
                        $database->commit();
                        $successMessage = 'Password berhasil diubah. Silakan masuk dengan password baru.';
                        $token = '';
                    }
                }
            } catch (Throwable $error) {
                if ($database->inTransaction()) {
                    $database->rollBack();
                }
                throw $error;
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
  <title>Buat Password Baru — SecondSpace</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="theme.js?v=8"></script>
  <link rel="stylesheet" href="auth.css?v=20">
  <link rel="stylesheet" href="recovery.css">
</head>
<body>
  <main class="auth-page auth-recovery-page">
    <section class="auth-card auth-recovery-card" aria-labelledby="auth-title">
      <div class="auth-recovery-content">
      <a class="auth-brand" href="login.php" aria-label="SecondSpace">
        <img class="auth-brand-logo" src="secondspace-logo.png" alt="">
      </a>
      <div class="auth-eyebrow">PEMULIHAN AKUN</div>
      <h1 id="auth-title">Buat password baru</h1>
      <p class="auth-intro">Gunakan password baru untuk masuk kembali ke SecondSpace.</p>
      <?php if ($errorMessage !== ''): ?><p class="auth-message auth-error" role="alert"><?= escapeAuthHtml($errorMessage) ?></p><?php endif; ?>
      <?php if ($successMessage !== ''): ?><p class="auth-message auth-success" role="status"><?= escapeAuthHtml($successMessage) ?></p><?php endif; ?>
      <?php if ($token !== ''): ?>
        <form class="auth-form" method="post" action="reset_password.php">
          <input type="hidden" name="csrf_token" value="<?= escapeAuthHtml($csrfToken) ?>">
          <input type="hidden" name="token" value="<?= escapeAuthHtml($token) ?>">
          <div class="auth-field">
            <label for="password">Password baru</label>
            <span class="password-field"><input id="password" name="password" type="password" autocomplete="new-password" required minlength="12" maxlength="72"><button class="password-toggle" type="button" data-password-toggle="password" data-password-label="password" aria-label="Tampilkan password" aria-pressed="false">Lihat</button></span>
            <span class="auth-hint">Minimal 12 karakter, maksimal 72 byte.</span>
          </div>
          <div class="auth-field">
            <label for="password-confirmation">Konfirmasi password baru</label>
            <span class="password-field"><input id="password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" required minlength="12" maxlength="72"><button class="password-toggle" type="button" data-password-toggle="password-confirmation" data-password-label="konfirmasi password" aria-label="Tampilkan konfirmasi password" aria-pressed="false">Lihat</button></span>
          </div>
          <button class="auth-submit" type="submit">Simpan password baru <span aria-hidden="true">→</span></button>
        </form>
      <?php endif; ?>
      <p class="auth-switch"><a href="<?= $successMessage !== '' ? 'login.php' : 'forgot_password.php' ?>"><?= $successMessage !== '' ? 'Kembali ke halaman masuk' : 'Buat tautan reset baru' ?></a></p>
      <div class="auth-footnote">Tautan reset hanya berlaku sekali dan kedaluwarsa dalam 20 menit.</div>
      </div>
    </section>
  </main>
  <script src="auth.js" defer></script>
</body>
</html>
