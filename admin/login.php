<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/telegram.php';
require_once __DIR__ . '/../config/security.php';

$pdo = getDB();
$configured = ensureDefaultAdmin($pdo);

$next = match ($_GET['next'] ?? '') {
    'service' => '../service/dashboard',
    'kitchen' => '../service/kitchen',
    'cashier' => '../cashier/dashboard',
    default => 'dashboard',
};
if (!empty($_SESSION['admin_id'])) {
    header('Location: ' . $next);
    exit;
}

$error = $configured ? '' : staffT('សូមកំណត់ INITIAL_ADMIN_PASSWORD ក្នុង config/local.php ជាមុន។');
if ($configured && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $lockSecs = loginLockoutSeconds($pdo);
    if ($lockSecs > 0) {
        $mins = (int)ceil($lockSecs / 60);
        $error = staffT('ព្យាយាមចូលខុសច្រើនដងពេក! សូមរង់ចាំ ') . $mins . staffT(' នាទីមុនសាកល្បងម្ដងទៀត។');
    } else {
        $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        if (strlen($password)>72 || str_contains($password, "\0") || mb_strlen($username)>60) {
            $username = '';
            $password = '';
        }

        $stmt = $pdo->prepare('SELECT id, username, password_hash, full_name, role, session_version, change_required FROM admins WHERE username = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$username]);
        $admin = $stmt->fetch();

        if ($admin && password_verify($password, $admin['password_hash'])) {
            clearLoginAttempts($pdo);
            session_regenerate_id(true);
            $_SESSION['login_fail_count'] = 0;
            $_SESSION['admin_id'] = (int)$admin['id'];
            $_SESSION['admin_name'] = $admin['full_name'];
            $_SESSION['admin_role'] = $admin['role'];
            $_SESSION['session_version'] = (int)$admin['session_version'];
            $_SESSION['must_change_password'] = (bool)$admin['change_required'] || $password === 'admin123';
            auditLog($pdo, 'LOGIN_OK', (string)$admin['username'], 'Login success (' . $admin['role'] . ')', (string)$admin['full_name'], (string)$admin['role']);
            telegramNotifyLogin($pdo, (string)$admin['username'], true, (string)$admin['full_name'], (string)$admin['role']);
            if ($_SESSION['must_change_password']) { header('Location: password'); exit; }
            if ($admin['role'] === 'owner' && $next === 'dashboard') {
                $_SESSION['notice'] = staffT('បានចូលប្រព័ន្ធដោយជោគជ័យ។');
            }
            header('Location: ' . $next);
            exit;
        }

        $attempts = recordFailedLogin($pdo, $username);
        $_SESSION['login_fail_count'] = $attempts;
        $isLockedNow = $attempts >= LOGIN_MAX_ATTEMPTS;
        auditLog(
            $pdo,
            $isLockedNow ? 'LOGIN_LOCKOUT' : 'LOGIN_FAILED',
            $username !== '' ? $username : '(empty)',
            $isLockedNow
                ? ('IP locked out for ' . LOGIN_WINDOW_MINUTES . ' min after ' . $attempts . ' failed logins')
                : ('Failed login attempt #' . $attempts),
            $username !== '' ? $username : 'Unknown',
            'guest'
        );
        telegramNotifyLogin($pdo, $username, false, '', '', $attempts);
        $error = $isLockedNow
            ? (staffT('ព្យាយាមចូលខុសច្រើនដងពេក! IP ត្រូវបានចាក់សោ ') . LOGIN_WINDOW_MINUTES . staffT(' នាទី។'))
            : staffT('ឈ្មោះគណនី ឬពាក្យសម្ងាត់មិនត្រឹមត្រូវទេ!');
    }
}
?>
<!DOCTYPE html>
<html lang="km">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $next === "dashboard" ? staffL("ចូលប្រព័ន្ធគ្រប់គ្រង","Admin Login") : staffL("ចូលប្រព័ន្ធបុគ្គលិក","Staff Login") ?> — <?= e(shopName()) ?></title>
  <?php include __DIR__ . '/_styles.php'; ?>
</head>
<body class="admin-app admin-auth-background">
  <div class="panel-card admin-login-card">
    <div style="text-align:center; margin-bottom:20px;">
      <img class="brand-logo login-brand-logo" src="<?= e(brandIconUrl('../')) ?>" alt="" width="76" height="76">
      <h2 style="font-size:20px; font-weight:800;"><?= e(shopName()) ?></h2>
      <p style="font-size:13px; color:var(--muted);"><?= $next === "dashboard" ? staffT("ចូលប្រព័ន្ធគ្រប់គ្រង Admin Panel") : staffT("ចូលប្រព័ន្ធ Service និង Kitchen") ?></p>
    </div>

    <?php if ($error !== ''): ?>
      <div class="alert alert-danger" data-admin-notice="error" role="alert">
        <?= e($error) ?>
      </div>
    <?php endif; ?>

    <div style="display:flex;justify-content:flex-end;margin-bottom:12px"><button type="button" class="staff-mode-toggle" data-staff-lang-toggle data-ui-icon="languages"><span data-lang-label>English</span></button></div>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
      <div style="margin-bottom:12px;">
        <label style="font-size:13px; font-weight:600;"><?= e(staffT("ឈ្មោះគណនី (Username)")) ?></label>
        <input type="text" name="username" class="note-input form-control" required autofocus autocomplete="username">
      </div>
      <div style="margin-bottom:18px;">
        <label style="font-size:13px; font-weight:600;"><?= e(staffT("ពាក្យសម្ងាត់ (Password)")) ?></label>
        <input type="password" name="password" class="note-input form-control" required placeholder="••••••••">
      </div>
      <button type="submit" class="btn btn-primary" data-ui-icon="log-in"><?= e(staffT("ចូលប្រព័ន្ធ")) ?></button>
    </form>

    <p style="margin-top:14px; font-size:12px; color:var(--muted); text-align:center;">
      <?= e(staffT("សូមប្រើគណនីដែលបានផ្ដល់ដោយម្ចាស់ហាង។")) ?>
    </p>
  </div>
</body>
</html>
