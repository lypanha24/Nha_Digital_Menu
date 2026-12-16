<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';

$pdo = getDB();
ensureDefaultAdmin($pdo);

if (!empty($_SESSION['admin_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    $stmt = $pdo->prepare('SELECT id, username, password_hash, full_name, role FROM admins WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $admin = $stmt->fetch();

    if ($admin && password_verify($password, $admin['password_hash'])) {
        $_SESSION['admin_id'] = (int)$admin['id'];
        $_SESSION['admin_name'] = $admin['full_name'];
        $_SESSION['admin_role'] = $admin['role'];
        header('Location: index.php');
        exit;
    }

    $error = 'ឈ្មោះគណនី ឬពាក្យសម្ងាត់មិនត្រឹមត្រូវទេ!';
}
?>
<!DOCTYPE html>
<html lang="km">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Login — <?= e(APP_NAME) ?></title>
  <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body style="min-height:100vh; display:grid; place-items:center; padding:16px;">
  <div class="panel-card" style="width:100%; max-width:400px; padding:28px;">
    <div style="text-align:center; margin-bottom:20px;">
      <div class="brand-logo" style="margin:0 auto 10px; width:52px; height:52px; font-size:22px;">S</div>
      <h2 style="font-size:20px; font-weight:800;"><?= e(APP_NAME) ?></h2>
      <p style="font-size:13px; color:var(--muted);">ចូលប្រព័ន្ធគ្រប់គ្រង Admin Panel</p>
    </div>

    <?php if ($error !== ''): ?>
      <div style="background:var(--danger-soft); color:var(--danger); padding:10px 12px; border-radius:10px; font-size:13px; margin-bottom:14px;">
        <?= e($error) ?>
      </div>
    <?php endif; ?>

    <form method="POST">
      <div style="margin-bottom:12px;">
        <label style="font-size:13px; font-weight:600;">ឈ្មោះគណនី (Username)</label>
        <input type="text" name="username" class="note-input" required autofocus value="admin">
      </div>
      <div style="margin-bottom:18px;">
        <label style="font-size:13px; font-weight:600;">ពាក្យសម្ងាត់ (Password)</label>
        <input type="password" name="password" class="note-input" required placeholder="••••••••">
      </div>
      <button type="submit" class="btn-primary">ចូលប្រព័ន្ធ</button>
    </form>

    <p style="margin-top:14px; font-size:12px; color:var(--muted); text-align:center;">
      Default Login: <strong>admin</strong> / <strong>admin123</strong>
    </p>
  </div>
</body>
</html>
