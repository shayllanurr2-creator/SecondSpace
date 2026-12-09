<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'auth.php';
startUserSession();
redirectAuthenticatedUser();

$errorMessage = '';
$nameValue = '';
$emailValue = '';
$studentIdValue = '';
$campusValue = '';
$cityValue = '';
$yearValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyUserCsrfToken()) {
        http_response_code(400);
        $errorMessage = 'Sesi formulir berakhir. Muat ulang halaman lalu coba lagi.';
    } else {
        $name = $_POST['name'] ?? '';
        $email = $_POST['email'] ?? '';
        $studentId = $_POST['student_id'] ?? '';
        $campus = $_POST['campus'] ?? '';
        $city = $_POST['city'] ?? '';
        $enrollmentYear = $_POST['enrollment_year'] ?? '';
        $password = $_POST['password'] ?? '';
        $passwordConfirmation = $_POST['password_confirmation'] ?? '';

        if (
            !is_string($name)
            || !is_string($email)
            || !is_string($studentId)
            || !is_string($campus)
            || !is_string($city)
            || !is_string($enrollmentYear)
            || !is_string($password)
            || !is_string($passwordConfirmation)
        ) {
            http_response_code(422);
            $errorMessage = 'Periksa kembali data yang kamu isi.';
        } else {
            $name = trim($name);
            $email = strtolower(trim($email));
            $studentId = normalizeStudentId($studentId);
            $campus = trim($campus);
            $city = trim($city);
            $nameValue = $name;
            $emailValue = $email;
            $studentIdValue = $studentId;
            $campusValue = $campus;
            $cityValue = $city;
            $yearValue = $enrollmentYear;
            $currentYear = (int) date('Y');
            $enrollmentYearValue = filter_var($enrollmentYear, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1950, 'max_range' => $currentYear],
            ]);

            if ($name === '' || strlen($name) > 120) {
                http_response_code(422);
                $errorMessage = 'Nama wajib diisi dan maksimal 120 karakter.';
            } elseif (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                http_response_code(422);
                $errorMessage = 'Masukkan alamat email yang valid.';
            } elseif (!isValidStudentId($studentId)) {
                http_response_code(422);
                $errorMessage = 'Masukkan NIM yang valid (4–40 karakter, huruf, angka, titik, garis miring, atau tanda hubung).';
            } elseif ($campus === '' || strlen($campus) > 120) {
                http_response_code(422);
                $errorMessage = 'Kampus wajib diisi dan maksimal 120 karakter.';
            } elseif ($city === '' || strlen($city) > 100) {
                http_response_code(422);
                $errorMessage = 'Kota atau area wajib diisi dan maksimal 100 karakter.';
            } elseif ($enrollmentYearValue === false) {
                http_response_code(422);
                $errorMessage = "Tahun masuk harus antara 1950 dan {$currentYear}.";
            } elseif (strlen($password) < 12 || strlen($password) > 72) {
                http_response_code(422);
                $errorMessage = 'Password harus terdiri dari 12–72 byte.';
            } elseif (!hash_equals($password, $passwordConfirmation)) {
                http_response_code(422);
                $errorMessage = 'Konfirmasi password belum sama.';
            } else {
                $database = getDatabase();
                $statement = $database->prepare(
                    'SELECT id FROM users WHERE email = :email LIMIT 1'
                );
                $statement->execute(['email' => $email]);

                if ($statement->fetch() !== false) {
                    http_response_code(409);
                    $errorMessage = 'Email ini sudah terdaftar. Silakan masuk.';
                } else {
                    $statement = $database->prepare(
                        'SELECT id FROM users WHERE student_id = :student_id LIMIT 1'
                    );
                    $statement->execute(['student_id' => $studentId]);

                    if ($statement->fetch() !== false) {
                        http_response_code(409);
                        $errorMessage = 'NIM ini sudah digunakan pada akun lain.';
                    } else {
                        try {
                            $statement = $database->prepare(
                                'INSERT INTO users (name, email, student_id, password_hash, campus, city, enrollment_year, profile_image_data)
                                 VALUES (:name, :email, :student_id, :password_hash, :campus, :city, :enrollment_year, :profile_image_data)'
                            );
                            $statement->execute([
                                'name' => $name,
                                'email' => $email,
                                'student_id' => $studentId,
                                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                                'campus' => $campus,
                                'city' => $city,
                                'enrollment_year' => $enrollmentYearValue,
                                'profile_image_data' => '',
                            ]);
                        } catch (PDOException $error) {
                            if ((int) $error->getCode() === 23000 || str_contains(strtolower($error->getMessage()), 'unique')) {
                                http_response_code(409);
                                $errorMessage = 'Email atau NIM ini sudah digunakan. Periksa kembali data akun.';
                            } else {
                                throw $error;
                            }
                        }

                        if ($errorMessage === '') {
                            header('Location: login.php?registered=1', true, 303);
                            exit;
                        }
                    }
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
  <title>Daftar — SecondSpace</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="theme.js?v=8"></script>
  <link rel="stylesheet" href="auth.css?v=20">
</head>
<body>
  <main class="auth-page">
    <div class="auth-shell">
    <aside class="auth-visual" aria-labelledby="auth-visual-title">
      <a class="auth-brand auth-visual-brand" href="login.php" aria-label="SecondSpace">
        <img class="auth-brand-logo" src="secondspace-logo.png" alt="">
      </a>
      <div class="auth-visual-copy">
        <span class="auth-visual-kicker"><span></span> KOMUNITAS MAHASISWA</span>
        <h2 id="auth-visual-title">Temukan cerita<br><span>berikutnya.</span></h2>
        <p>Satu akun untuk jual, beli, dan berbagi barang baik di sekitar kampusmu.</p>
      </div>
      <div class="auth-showcase" aria-hidden="true">
        <div class="showcase-orbit"></div>
        <div class="showcase-card showcase-card-front">
          <span class="showcase-item-image"><span class="showcase-item-shape"></span></span>
          <span class="showcase-item-copy"><strong>Ruang baru menanti</strong><small>Barangmu bisa jadi favorit berikutnya</small></span>
          <span class="showcase-item-arrow">↗</span>
        </div>
        <span class="showcase-dot showcase-dot-one"></span>
        <span class="showcase-dot showcase-dot-two"></span>
      </div>
      <div class="auth-visual-footer"><span>02</span><span class="auth-footer-line"></span><span>Mulai dari kampusmu.</span></div>
    </aside>
    <section class="auth-card" aria-labelledby="auth-title">
      <a class="auth-brand" href="login.php" aria-label="SecondSpace">
        <img class="auth-brand-logo" src="secondspace-logo.png" alt="">
      </a>
      <div class="auth-eyebrow">MULAI RUANG KEDUAMU</div>
      <h1 id="auth-title">Buat akun baru.</h1>
      <p class="auth-intro">Gabung dengan komunitas mahasiswa dan temukan barang untuk semester barumu.</p>
      <?php if ($errorMessage !== ''): ?><p class="auth-message auth-error" role="alert"><?= escapeAuthHtml($errorMessage) ?></p><?php endif; ?>
      <form class="auth-form" method="post" action="register.php">
        <input type="hidden" name="csrf_token" value="<?= escapeAuthHtml($csrfToken) ?>">
        <label for="name"><span class="required-field-label">Nama lengkap<span class="required-mark" aria-hidden="true">*</span></span>
          <input id="name" name="name" autocomplete="name" required maxlength="120" value="<?= escapeAuthHtml($nameValue) ?>" autofocus>
        </label>
        <label for="email"><span class="required-field-label">Email<span class="required-mark" aria-hidden="true">*</span></span>
          <input id="email" name="email" type="email" autocomplete="email" required maxlength="254" value="<?= escapeAuthHtml($emailValue) ?>">
        </label>
        <label for="student-id"><span class="required-field-label">NIM<span class="required-mark" aria-hidden="true">*</span></span>
          <input id="student-id" name="student_id" autocomplete="off" required maxlength="40" pattern="[A-Za-z0-9][A-Za-z0-9.\x2F\x2D]{3,39}" value="<?= escapeAuthHtml($studentIdValue) ?>" aria-describedby="student-id-hint">
          <span class="auth-hint" id="student-id-hint">Gunakan NIM yang tertera pada kartu mahasiswa. NIM dipakai untuk verifikasi pemulihan akun.</span>
        </label>
        <label for="campus"><span class="required-field-label">Kampus / universitas asal<span class="required-mark" aria-hidden="true">*</span></span>
          <input id="campus" name="campus" autocomplete="organization" required maxlength="120" placeholder="Contoh: Universitas Indonesia (UI)" value="<?= escapeAuthHtml($campusValue) ?>">
        </label>
        <label for="city"><span class="required-field-label">Kota / area<span class="required-mark" aria-hidden="true">*</span></span>
          <input id="city" name="city" autocomplete="address-level2" required maxlength="100" placeholder="Contoh: Depok" value="<?= escapeAuthHtml($cityValue) ?>">
        </label>
        <label for="enrollment-year"><span class="required-field-label">Tahun masuk<span class="required-mark" aria-hidden="true">*</span></span>
          <input id="enrollment-year" name="enrollment_year" type="number" inputmode="numeric" min="1950" max="<?= (int) date('Y') ?>" required value="<?= escapeAuthHtml($yearValue) ?>" placeholder="<?= (int) date('Y') ?>">
        </label>
        <div class="auth-field">
          <label for="password"><span class="required-field-label">Password<span class="required-mark" aria-hidden="true">*</span></span></label>
          <span class="password-field"><input id="password" name="password" type="password" autocomplete="new-password" required minlength="12" maxlength="72" aria-describedby="password-hint"><button class="password-toggle" type="button" data-password-toggle="password" data-password-label="password" aria-label="Tampilkan password" aria-pressed="false">Lihat</button></span>
          <span class="auth-hint" id="password-hint">Minimal 12 karakter, maksimal 72 byte.</span>
        </div>
        <div class="auth-field">
          <label for="password-confirmation"><span class="required-field-label">Konfirmasi password<span class="required-mark" aria-hidden="true">*</span></span></label>
          <span class="password-field"><input id="password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" required minlength="12" maxlength="72"><button class="password-toggle" type="button" data-password-toggle="password-confirmation" data-password-label="konfirmasi password" aria-label="Tampilkan konfirmasi password" aria-pressed="false">Lihat</button></span>
        </div>
        <button class="auth-submit" type="submit">Buat akun <span aria-hidden="true">→</span></button>
      </form>
      <p class="auth-switch">Sudah punya akun? <a href="login.php">Masuk</a></p>
      <div class="auth-footnote">Data akun disimpan dengan aman.</div>
    </section>
    </div>
  </main>
  <script src="auth.js" defer></script>
</body>
</html>
