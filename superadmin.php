<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'auth.php';

startUserSession();

function superadminEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function superadminCsrf(): string
{
    if (!isset($_SESSION['superadmin_csrf'])) {
        $_SESSION['superadmin_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['superadmin_csrf'];
}

function superadminVerifyCsrf(): bool
{
    $token = $_POST['csrf_token'] ?? null;
    return is_string($token)
        && isset($_SESSION['superadmin_csrf'])
        && hash_equals($_SESSION['superadmin_csrf'], $token);
}

$error = '';
$flash = $_SESSION['superadmin_flash'] ?? '';
unset($_SESSION['superadmin_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!superadminVerifyCsrf()) {
        http_response_code(400);
        $error = 'Sesi formulir berakhir. Muat ulang halaman lalu coba lagi.';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'login') {
            $username = $_POST['username'] ?? '';
            $password = $_POST['password'] ?? '';
            $configuration = getApplicationConfiguration();
            $configuredUsername = is_string($configuration['superadmin_username'] ?? null)
                ? $configuration['superadmin_username']
                : '';
            $configuredPassword = is_string($configuration['superadmin_password'] ?? null)
                ? $configuration['superadmin_password']
                : '';

            $valid = is_string($username)
                && is_string($password)
                && $configuredUsername !== ''
                && $configuredPassword !== ''
                && hash_equals($configuredUsername, $username)
                && hash_equals($configuredPassword, $password);

            if ($valid) {
                session_regenerate_id(true);
                $_SESSION['superadmin_authenticated'] = true;
                $_SESSION['superadmin_username'] = $configuredUsername;
                $_SESSION['superadmin_csrf'] = bin2hex(random_bytes(32));
                header('Location: superadmin.php', true, 303);
                exit;
            }
            $error = 'Username atau password superadmin tidak sesuai.';
        } elseif ($action === 'logout' && !empty($_SESSION['superadmin_authenticated'])) {
            $_SESSION = [];
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_destroy();
            }
            header('Location: superadmin.php', true, 303);
            exit;
        } elseif (!empty($_SESSION['superadmin_authenticated'])) {
            $database = getDatabase();
            if ($action === 'create_admin') {
                $username = trim((string) ($_POST['username'] ?? ''));
                $password = (string) ($_POST['password'] ?? '');
                if (!preg_match('/\A[A-Za-z0-9._-]{3,120}\z/', $username)) {
                    $error = 'Username admin tidak valid.';
                } elseif (strlen($password) < 12 || strlen($password) > 1024) {
                    $error = 'Password admin minimal 12 karakter.';
                } else {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    try {
                        $statement = $database->prepare(
                            'INSERT INTO admin_accounts (username, password_hash, is_active) VALUES (:username, :password_hash, 1)'
                        );
                        $statement->execute(['username' => $username, 'password_hash' => $hash]);
                        $_SESSION['superadmin_flash'] = 'Akun admin berhasil dibuat.';
                        header('Location: superadmin.php', true, 303);
                        exit;
                    } catch (PDOException $exception) {
                        $error = (int) $exception->getCode() === 23000
                            ? 'Username admin sudah digunakan.'
                            : 'Akun admin tidak dapat dibuat.';
                    }
                }
            } elseif ($action === 'delete_admin') {
                $adminId = filter_var($_POST['admin_id'] ?? null, FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]);
                if ($adminId !== false) {
                    $statement = $database->prepare('DELETE FROM admin_accounts WHERE id = :id');
                    $statement->execute(['id' => $adminId]);
                    $_SESSION['superadmin_flash'] = 'Akun admin berhasil dihapus.';
                    header('Location: superadmin.php', true, 303);
                    exit;
                }
                $error = 'Akun admin tidak valid.';
            }
        }
    }
}

$authenticated = !empty($_SESSION['superadmin_authenticated']);
$csrf = superadminCsrf();
$adminRows = [];
if ($authenticated) {
    $database = getDatabase();
    $adminRows = $database->query(
        'SELECT id, username, is_active, created_at FROM admin_accounts ORDER BY username ASC'
    )->fetchAll();
}

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Superadmin - SecondSpace</title>
  <style>
    * { box-sizing: border-box; }
    body { margin: 0; min-height: 100vh; color: #202a35; background: #f5f3ee; font-family: Arial, sans-serif; }
    .login { min-height: 100vh; display: grid; place-items: center; }
    .card { width: min(420px, calc(100% - 32px)); padding: 32px; border: 1px solid #e1ddd5; background: white; }
    h1 { margin: 0 0 8px; color: #14263d; }
    p { color: #68717c; }
    label { display: grid; gap: 7px; margin-top: 14px; font-size: 13px; font-weight: 700; }
    input { width: 100%; min-height: 43px; padding: 10px 12px; border: 1px solid #d8d3cb; }
    button { min-height: 42px; padding: 0 16px; border: 0; color: white; background: #793348; font-weight: 700; cursor: pointer; }
    .submit { width: 100%; margin-top: 18px; }
    .error { margin-top: 14px; padding: 11px; color: #842e38; background: #faecec; }
    .flash { padding: 11px; color: #2f5b38; background: #edf5ed; }
    .layout { min-height: 100vh; display: grid; grid-template-columns: 240px 1fr; }
    aside { padding: 24px; color: white; background: #14263d; }
    aside a { display: block; margin-top: 14px; color: white; text-decoration: none; }
    main { padding: 34px; }
    .top { display: flex; justify-content: space-between; align-items: center; }
    .panel { margin-top: 24px; padding: 20px; border: 1px solid #e1ddd5; background: white; }
    .create { display: grid; grid-template-columns: 1fr 1fr auto; gap: 12px; align-items: end; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: 12px; border-bottom: 1px solid #ece8e1; text-align: left; }
    .danger { background: #842e38; }
    @media (max-width: 760px) {
      .layout { grid-template-columns: 1fr; }
      .create { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body>
<?php if (!$authenticated): ?>
  <main class="login">
    <form class="card" method="post" action="superadmin.php">
      <h1>Superadmin</h1>
      <p>Masuk untuk mengelola akun admin.</p>
      <input type="hidden" name="csrf_token" value="<?= superadminEscape($csrf) ?>">
      <input type="hidden" name="action" value="login">
      <label>Username<input name="username" autocomplete="username" required></label>
      <label>Password<input name="password" type="password" autocomplete="current-password" required></label>
      <?php if ($error !== ''): ?><div class="error"><?= superadminEscape($error) ?></div><?php endif; ?>
      <button class="submit" type="submit">Masuk sebagai Superadmin</button>
    </form>
  </main>
<?php else: ?>
  <div class="layout">
    <aside>
      <h2>SecondSpace</h2>
      <strong>Superadmin</strong>
      <a href="admin.php?page=overview">Dashboard Admin</a>
      <a href="superadmin.php">Kelola Admin</a>
      <form method="post" action="superadmin.php" style="margin-top:18px">
        <input type="hidden" name="csrf_token" value="<?= superadminEscape($csrf) ?>">
        <input type="hidden" name="action" value="logout">
        <button type="submit">Keluar</button>
      </form>
    </aside>
    <main>
      <div class="top">
        <h1>Kelola Admin</h1>
      </div>
      <?php if ($flash !== ''): ?><div class="flash"><?= superadminEscape($flash) ?></div><?php endif; ?>
      <?php if ($error !== ''): ?><div class="error"><?= superadminEscape($error) ?></div><?php endif; ?>
      <section class="panel">
        <h2>Tambah admin</h2>
        <form class="create" method="post" action="superadmin.php">
          <input type="hidden" name="csrf_token" value="<?= superadminEscape($csrf) ?>">
          <input type="hidden" name="action" value="create_admin">
          <label>Username<input name="username" maxlength="120" autocomplete="username" required></label>
          <label>Password<input name="password" type="password" minlength="12" maxlength="1024" autocomplete="new-password" required></label>
          <button type="submit">Buat Admin</button>
        </form>
      </section>
      <section class="panel">
        <h2>Admin terdaftar</h2>
        <table>
          <thead><tr><th>Username</th><th>Status</th><th>Dibuat</th><th>Aksi</th></tr></thead>
          <tbody>
          <?php if (count($adminRows) === 0): ?>
            <tr><td colspan="4">Belum ada akun admin database.</td></tr>
          <?php else: foreach ($adminRows as $admin): ?>
            <tr>
              <td><?= superadminEscape((string) $admin['username']) ?></td>
              <td><?= (int) $admin['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?></td>
              <td><?= superadminEscape((string) $admin['created_at']) ?></td>
              <td>
                <form method="post" action="superadmin.php" onsubmit="return confirm('Hapus akun admin ini?')">
                  <input type="hidden" name="csrf_token" value="<?= superadminEscape($csrf) ?>">
                  <input type="hidden" name="action" value="delete_admin">
                  <input type="hidden" name="admin_id" value="<?= (int) $admin['id'] ?>">
                  <button class="danger" type="submit">Hapus</button>
                </form>
              </td>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table>
      </section>
    </main>
  </div>
<?php endif; ?>
</body>
</html>
