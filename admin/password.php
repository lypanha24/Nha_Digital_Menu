<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/telegram.php';
require_once __DIR__ . '/../config/security.php';
requireServiceAuth(false, true);
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $old = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
    $new = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
    $confirm = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
    $pdo = getDB();
    $stmt = $pdo->prepare('SELECT password_hash FROM admins WHERE id = ?');
    $stmt->execute([$_SESSION['admin_id']]);
    $hash = $stmt->fetchColumn();
    if (!$hash || strlen($old)>72 || str_contains($old, "\0") || !password_verify($old, $hash)) {
        $message = staffT('ពាក្យសម្ងាត់បច្ចុប្បន្នមិនត្រឹមត្រូវ។');
    } elseif (mb_strlen($new) < 12 || $new === $old || str_contains($new, "\0") || strlen($new) > 72 || $new !== $confirm || $new === 'admin123') {
        $message = staffT('ពាក្យសម្ងាត់ថ្មីត្រូវមានយ៉ាងតិច 12 តួ (អតិបរមា 72 bytes) ខុសពីពាក្យចាស់ និងផ្ទៀងផ្ទាត់ត្រូវគ្នា។');
    } else {
        $update = $pdo->prepare('UPDATE admins SET password_hash = ?, change_required = 0, session_version = session_version + 1 WHERE id = ? AND session_version = ? AND is_active = 1');
        $update->execute([password_hash($new, PASSWORD_DEFAULT), $_SESSION['admin_id'], $_SESSION['session_version']]);
        if (!$update->rowCount()) {
            header('Location: login');
            exit;
        }
        $_SESSION['session_version']++;
        session_regenerate_id(true);
        $_SESSION['must_change_password'] = false;
        auditLog($pdo, 'PASSWORD_CHANGED', (string)($_SESSION['admin_name'] ?? 'Staff'), 'Account password updated');
        telegramNotifyPasswordChanged($pdo, (string)($_SESSION['admin_name'] ?? 'Staff'), (string)($_SESSION['admin_role'] ?? ''));
        if ($_SESSION['admin_role'] === 'owner') {
            $_SESSION['notice'] = staffT('បានប្ដូរពាក្យសម្ងាត់ដោយជោគជ័យ។');
        }
        header('Location: ' . ($_SESSION['admin_role'] === 'owner' ? 'dashboard' : '../service/dashboard'));
        exit;
    }
}
?>
<!doctype html>
<html lang="km"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= e(staffT("ប្ដូរពាក្យសម្ងាត់")) ?></title><?php include __DIR__ . '/_styles.php'; ?></head>
<body class="admin-app admin-auth-background">
<dialog class="admin-modal modal-password" id="admin-editor" aria-labelledby="editor-title" data-auto-open="1" data-required="<?= !empty($_SESSION['must_change_password']) ? '1' : '0' ?>"
        data-editing="1" data-reset-url="<?= $_SESSION['admin_role'] === 'owner' ? 'dashboard' : '../service/dashboard' ?>">
<header class="admin-modal-header"><h2 id="editor-title"><?= e(staffT("ប្ដូរពាក្យសម្ងាត់")) ?></h2><button type="button" class="staff-mode-toggle" data-staff-lang-toggle data-ui-icon="languages"><span data-lang-label>English</span></button></header>
<div class="admin-modal-body">
<form method="POST" class="admin-modal-form">
<?php if ($message): ?><p class="modal-error" data-admin-notice="error" data-modal-inline-error role="alert"><?= e($message) ?></p><?php endif; ?>
<input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
<label><?= e(staffT("ពាក្យសម្ងាត់បច្ចុប្បន្ន")) ?><input required class="note-input form-control" type="password" name="current_password" autocomplete="current-password"></label>
<label><?= e(staffT("ពាក្យសម្ងាត់ថ្មី")) ?><input required class="note-input form-control" type="password" name="new_password" minlength="12" maxlength="72" autocomplete="new-password"></label>
<label><?= e(staffT("ផ្ទៀងផ្ទាត់ពាក្យសម្ងាត់ថ្មី")) ?><input required class="note-input form-control" type="password" name="confirm_password" minlength="12" maxlength="72" autocomplete="new-password"></label>
<button class="btn btn-primary" data-ui-icon="save"><?= e(staffT("រក្សាទុក")) ?></button>
<?php if (!empty($_SESSION['must_change_password'])): ?>
<p><?= e(staffT("សូមប្ដូរពាក្យសម្ងាត់មុនចូលប្រើប្រព័ន្ធ។")) ?></p>
<button class="btn btn-outline-secondary modal-secondary" formnovalidate formaction="logout" data-confirm-message="<?= e(staffT("ចាកចេញពីប្រព័ន្ធ?")) ?>" data-ui-icon="log-out"><?= e(staffT("ចាកចេញ")) ?></button>
<?php else: ?><a href="<?= $_SESSION['admin_role'] === 'owner' ? 'dashboard' : '../service/dashboard' ?>"><?= e(staffT("ត្រឡប់")) ?></a><?php endif; ?>
</form></div></dialog></body></html>
