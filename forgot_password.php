<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'auth.php';
startUserSession();
redirectAuthenticatedUser();

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');

$notice = '';
$errorMessage = '';
$emailValue = '';
$studentIdValue = '';
$accessCode = '';
$requestStatus = '';
$resetToken = '';
$action = $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyUserCsrfToken()) {
        http_response_code(400);
        $errorMessage = 'Sesi formulir berakhir. Muat ulang halaman lalu coba lagi.';
    } elseif ($action === 'request_reset') {
        $email = $_POST['email'] ?? '';
        $studentId = $_POST['student_id'] ?? '';
        $studentIdValue = is_string($studentId) ? normalizeStudentId($studentId) : '';
        if (!is_string($email)
            || !is_string($studentId)
            || strlen($email) > 254
            || filter_var(trim($email), FILTER_VALIDATE_EMAIL) === false
            || !isValidStudentId(normalizeStudentId($studentId))) {
            http_response_code(422);
            $errorMessage = 'Masukkan email akun dan NIM yang valid.';
        } else {
            $email = strtolower(trim($email));
            $studentId = normalizeStudentId($studentId);
            $studentIdValue = $studentId;
            $emailValue = $email;
            $accessCode = bin2hex(random_bytes(32));
            $database = getDatabase();
            $statement = $database->prepare(
                'SELECT id FROM users WHERE email = :email AND student_id = :student_id LIMIT 1'
            );
            $statement->execute(['email' => $email, 'student_id' => $studentId]);
            $user = $statement->fetch();

            if ($user === false) {
                $accessCode = '';
                $errorMessage = 'Email dan NIM tidak sesuai dengan data akun. Periksa kembali lalu coba lagi.';
            } else {
                $notice = 'Permintaan reset dikirim ke admin untuk ditinjau. Simpan kode akses untuk memeriksa statusnya.';
                $database->beginTransaction();
                try {
                    $statement = $database->prepare('SELECT id FROM users WHERE id = :user_id FOR UPDATE');
                    $statement->execute(['user_id' => (int) $user['id']]);
                    if ($statement->fetch() !== false) {
                        $statement = $database->prepare(
                            "SELECT r.id, r.status, r.access_token_hash FROM password_reset_requests r
                             LEFT JOIN password_reset_tokens t ON t.user_id = r.user_id
                             WHERE r.user_id = :user_id
                               AND (
                                   r.status = 'pending'
                                   OR (r.status = 'issued' AND t.expires_at > :now)
                               )
                             ORDER BY r.id DESC LIMIT 1"
                        );
                        $statement->execute([
                            'user_id' => (int) $user['id'],
                            'now' => time(),
                        ]);
                        $existingRequest = $statement->fetch();
                        if ($existingRequest === false) {
                            $statement = $database->prepare(
                                "INSERT INTO password_reset_requests (user_id, status, access_token_hash)
                                 VALUES (:user_id, 'pending', :access_token_hash)"
                            );
                            $statement->execute([
                                'user_id' => (int) $user['id'],
                                'access_token_hash' => hash('sha256', $accessCode),
                            ]);
                        } elseif ($existingRequest['status'] === 'pending' && $existingRequest['access_token_hash'] === null) {
                            $statement = $database->prepare(
                                'UPDATE password_reset_requests
                                 SET access_token_hash = :access_token_hash
                                 WHERE id = :id AND access_token_hash IS NULL'
                            );
                            $statement->execute([
                                'access_token_hash' => hash('sha256', $accessCode),
                                'id' => (int) $existingRequest['id'],
                            ]);
                        } else {
                            $accessCode = '';
                            $notice = 'Permintaan reset untuk akun ini sudah ada. Masukkan kode akses yang diterima sebelumnya untuk melihat statusnya.';
                        }
                    } else {
                        $accessCode = '';
                        $notice = '';
                        $errorMessage = 'Email dan NIM tidak sesuai dengan data akun. Periksa kembali lalu coba lagi.';
                    }
                    $database->commit();
                } catch (Throwable $error) {
                    if ($database->inTransaction()) {
                        $database->rollBack();
                    }
                    throw $error;
                }
            }
        }
    } elseif ($action === 'check_reset') {
        $submittedCode = $_POST['access_code'] ?? '';
        if (!is_string($submittedCode) || preg_match('/\A[a-f0-9]{64}\z/', $submittedCode) !== 1) {
            http_response_code(422);
            $errorMessage = 'Kode akses tidak valid. Periksa kembali kode yang disimpan.';
        } else {
            $accessCode = $submittedCode;
            $database = getDatabase();
            $statement = $database->prepare(
                'SELECT status FROM password_reset_requests
                 WHERE access_token_hash = :access_token_hash
                 ORDER BY id DESC LIMIT 1'
            );
            $statement->execute(['access_token_hash' => hash('sha256', $accessCode)]);
            $request = $statement->fetch();

            if ($request === false) {
                $requestStatus = 'not_found';
            } elseif ($request['status'] === 'pending') {
                $requestStatus = 'pending';
            } elseif ($request['status'] === 'issued') {
                $statement = $database->prepare(
                    'SELECT token_hash FROM password_reset_tokens
                     WHERE token_hash = :token_hash AND expires_at > :now'
                );
                $tokenHash = hash('sha256', $accessCode);
                $statement->execute(['token_hash' => $tokenHash, 'now' => time()]);
                if ($statement->fetch() !== false) {
                    $requestStatus = 'approved';
                    $resetToken = $accessCode;
                } else {
                    $requestStatus = 'expired';
                }
            } else {
                $requestStatus = 'completed';
            }
        }
    } else {
        http_response_code(400);
        $errorMessage = 'Permintaan tidak valid. Muat ulang halaman lalu coba lagi.';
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
      <h1 id="auth-title">Lupa password?</h1>
      <p class="auth-intro">Masukkan email dan NIM yang terdaftar. Jika cocok, permintaan akan masuk ke dashboard admin. Setelah disetujui, kamu bisa membuat password baru di sini.</p>
      <?php if ($errorMessage !== ''): ?><p class="auth-message auth-error" role="alert"><?= escapeAuthHtml($errorMessage) ?></p><?php endif; ?>
      <?php if ($notice !== ''): ?><p class="auth-message auth-success" role="status"><?= escapeAuthHtml($notice) ?></p><?php endif; ?>
      <?php if ($accessCode !== '' && $action === 'request_reset'): ?>
        <p class="auth-message auth-success">Simpan kode akses ini. Kode diperlukan untuk memeriksa persetujuan dan hanya aktif setelah admin menyetujui.</p>
        <label for="issued-access-code">Kode akses
          <input id="issued-access-code" type="text" value="<?= escapeAuthHtml($accessCode) ?>" readonly onclick="this.select()" aria-label="Kode akses permintaan reset">
        </label>
      <?php endif; ?>
      <?php if ($requestStatus === 'pending'): ?>
        <p class="auth-message auth-success" role="status">Permintaanmu masih menunggu persetujuan admin. Cek kembali dengan kode ini nanti.</p>
      <?php elseif ($requestStatus === 'not_found'): ?>
        <p class="auth-message auth-error" role="status">Permintaan belum ditemukan atau belum disetujui. Periksa kode, lalu coba lagi setelah admin meninjau permintaan.</p>
      <?php elseif ($requestStatus === 'expired'): ?>
        <p class="auth-message auth-error" role="status">Persetujuan reset sudah kedaluwarsa. Ajukan permintaan baru kepada admin.</p>
      <?php elseif ($requestStatus === 'completed'): ?>
        <p class="auth-message auth-success" role="status">Password untuk permintaan ini sudah diubah. Silakan masuk.</p>
      <?php endif; ?>
      <?php if ($requestStatus !== 'approved'): ?>
        <form class="auth-form" method="post" action="forgot_password.php">
          <input type="hidden" name="csrf_token" value="<?= escapeAuthHtml($csrfToken) ?>">
          <input type="hidden" name="action" value="request_reset">
          <label for="email">Email akun
            <input id="email" name="email" type="email" autocomplete="email" required maxlength="254" value="<?= escapeAuthHtml($emailValue) ?>" autofocus>
          </label>
          <label for="student-id">NIM
            <input id="student-id" name="student_id" autocomplete="off" required maxlength="40" pattern="[A-Za-z0-9][A-Za-z0-9.\x2F\x2D]{3,39}" value="<?= escapeAuthHtml($studentIdValue) ?>">
          </label>
          <button class="auth-submit" type="submit">Minta bantuan admin <span aria-hidden="true">→</span></button>
        </form>
        <form class="auth-form" method="post" action="forgot_password.php">
          <input type="hidden" name="csrf_token" value="<?= escapeAuthHtml($csrfToken) ?>">
          <input type="hidden" name="action" value="check_reset">
          <label for="access-code">Sudah punya kode akses?
            <input id="access-code" name="access_code" type="text" inputmode="text" autocomplete="off" required minlength="64" maxlength="64" pattern="[a-f0-9]{64}" value="<?= escapeAuthHtml($action === 'check_reset' ? $accessCode : '') ?>">
          </label>
          <button class="auth-submit" type="submit">Periksa status persetujuan <span aria-hidden="true">→</span></button>
        </form>
      <?php else: ?>
        <p class="auth-message auth-success" role="status">Permintaan disetujui. Buat password baru di bawah.</p>
        <form class="auth-form" method="post" action="reset_password.php">
          <input type="hidden" name="csrf_token" value="<?= escapeAuthHtml($csrfToken) ?>">
          <input type="hidden" name="token" value="<?= escapeAuthHtml($resetToken) ?>">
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
      <p class="auth-switch"><a href="login.php">Kembali ke halaman masuk</a></p>
      <div class="auth-footnote">Jangan kirim password atau kode keamanan kepada siapa pun.</div>
      </div>
    </section>
  </main>
  <script src="auth.js" defer></script>
</body>
</html>
