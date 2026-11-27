<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'auth.php';
requireUserAuthentication();

function redirectWithProfileError(string $message): never
{
    $_SESSION['profile_error'] = $message;
    header('Location: profile.php?edit=1', true, 303);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Metode tidak diizinkan.');
}

if (!verifyUserCsrfToken()) {
    http_response_code(400);
    redirectWithProfileError('Sesi formulir berakhir. Coba simpan profil sekali lagi.');
}

$name = $_POST['name'] ?? null;
$email = $_POST['email'] ?? null;
$campus = $_POST['campus'] ?? null;
$city = $_POST['city'] ?? null;
$enrollmentYear = $_POST['enrollment_year'] ?? null;

if (
    !is_string($name)
    || !is_string($email)
    || !is_string($campus)
    || !is_string($city)
    || !is_string($enrollmentYear)
) {
    http_response_code(422);
    redirectWithProfileError('Periksa kembali data profil yang kamu isi.');
}

$name = trim($name);
$email = strtolower(trim($email));
$campus = trim($campus);
$city = trim($city);
$currentYear = (int) date('Y');
$year = filter_var($enrollmentYear, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1950, 'max_range' => $currentYear],
]);

if ($name === '' || strlen($name) > 120) {
    http_response_code(422);
    redirectWithProfileError('Nama wajib diisi dan maksimal 120 karakter.');
}
if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    http_response_code(422);
    redirectWithProfileError('Masukkan alamat email yang valid.');
}
if ($campus === '' || strlen($campus) > 120) {
    http_response_code(422);
    redirectWithProfileError('Kampus wajib diisi dan maksimal 120 karakter.');
}
if ($city === '' || strlen($city) > 100) {
    http_response_code(422);
    redirectWithProfileError('Kota atau area wajib diisi dan maksimal 100 karakter.');
}
if ($year === false) {
    http_response_code(422);
    redirectWithProfileError("Tahun masuk harus antara 1950 dan {$currentYear}.");
}

$profileImageData = null;
$profileImageMime = null;
if (isset($_FILES['profile_photo']) && is_array($_FILES['profile_photo'])) {
    $upload = $_FILES['profile_photo'];
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if (($upload['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            http_response_code(422);
            redirectWithProfileError('Foto profil tidak berhasil diunggah.');
        }
        if (!isset($upload['tmp_name']) || !is_string($upload['tmp_name']) || !is_uploaded_file($upload['tmp_name'])) {
            http_response_code(422);
            redirectWithProfileError('Foto profil tidak valid.');
        }
        if (($upload['size'] ?? 0) > 2_000_000) {
            http_response_code(422);
            redirectWithProfileError('Foto profil maksimal 2 MB.');
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($upload['tmp_name']);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            http_response_code(422);
            redirectWithProfileError('Foto profil harus JPEG, PNG, atau WebP.');
        }
        $imageContent = file_get_contents($upload['tmp_name']);
        if ($imageContent === false) {
            http_response_code(422);
            redirectWithProfileError('Foto profil tidak dapat dibaca.');
        }
        $profileImageData = base64_encode($imageContent);
        $profileImageMime = $mime;
    }
}

$userId = $_SESSION['user']['id'];
$database = getDatabase();
$statement = $database->prepare(
    'SELECT id FROM users WHERE email = :email AND id != :id LIMIT 1'
);
$statement->execute([
    'email' => $email,
    'id' => $userId,
]);
if ($statement->fetch() !== false) {
    http_response_code(409);
    redirectWithProfileError('Email ini sudah digunakan akun lain.');
}

try {
    $photoUpdate = $profileImageData !== null
        ? ', profile_image_data = :profile_image_data, profile_image_mime = :profile_image_mime'
        : '';
    $statement = $database->prepare(
        'UPDATE users
         SET name = :name, email = :email, campus = :campus, city = :city, enrollment_year = :enrollment_year' . $photoUpdate . '
         WHERE id = :id'
    );
    $parameters = [
        'name' => $name,
        'email' => $email,
        'campus' => $campus,
        'city' => $city,
        'enrollment_year' => $year,
        'id' => $userId,
    ];
    if ($profileImageData !== null) {
        $parameters['profile_image_data'] = $profileImageData;
        $parameters['profile_image_mime'] = $profileImageMime;
    }
    $statement->execute($parameters);
} catch (PDOException $error) {
    if ((int) $error->getCode() === 23000 || str_contains(strtolower($error->getMessage()), 'unique')) {
        http_response_code(409);
        redirectWithProfileError('Email ini sudah digunakan akun lain.');
    }
    throw $error;
}

$_SESSION['user']['name'] = $name;
$_SESSION['user']['email'] = $email;
$_SESSION['user']['campus'] = $campus;
$_SESSION['user']['city'] = $city;
$_SESSION['user']['enrollment_year'] = (int) $year;
if ($profileImageData !== null) {
    $_SESSION['user']['profile_image_data'] = $profileImageData;
    $_SESSION['user']['profile_image_mime'] = $profileImageMime;
}
$_SESSION['user_csrf'] = bin2hex(random_bytes(32));

header('Location: profile.php?updated=1', true, 303);
exit;
