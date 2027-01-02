<?php
declare(strict_types=1);
require __DIR__ . '/_manage.php';

manage('admins', function (string $action, int $id, array $row) {
    if ($id === $_SESSION['admin_id']) {
        throw new DomainException(staffT('សូមប្រើទំព័រប្ដូរពាក្យសម្ងាត់សម្រាប់គណនីផ្ទាល់ខ្លួន។'));
    }
    if ($id && in_array($action, ['disable', 'enable'], true)) {
        queryAdmin('UPDATE admins SET is_active = ?, session_version = session_version + 1 WHERE id = ?', [(int)($action === 'enable'), $id]);
        return;
    }
    if ($action !== 'save') throw new DomainException(staffT('សកម្មភាពមិនត្រឹមត្រូវ។'));
    $username = field('username', 60, true);
    $name = field('full_name', 120, true);
    $role = field('role', 5, true);
    if (!in_array($role, ['owner', 'staff'], true) || preg_match('/\s/u', $username)) {
        throw new DomainException(staffT('សូមពិនិត្យឈ្មោះគណនី និងតួនាទី។'));
    }
    $password = $_POST['password'] ?? '';
    if (!is_string($password) || ((!$id || $password !== '') &&
        (mb_strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")))) {
        throw new DomainException(staffT('ពាក្យសម្ងាត់ត្រូវមានយ៉ាងតិច 12 តួ និងមិនលើស 72 bytes។'));
    }
    if (!$id) {
        queryAdmin('INSERT INTO admins (username,full_name,role,password_hash,change_required) VALUES (?,?,?,?,1)',
            [$username, $name, $role, password_hash($password, PASSWORD_DEFAULT)]);
        return;
    }
    queryAdmin('UPDATE admins SET username=?, full_name=?, role=?, session_version=session_version+1 WHERE id=?',
        [$username, $name, $role, $id]);
    if ($password !== '') {
        queryAdmin('UPDATE admins SET password_hash=?, change_required=1 WHERE id=?', [password_hash($password, PASSWORD_DEFAULT), $id]);
    }
});
$users = queryAdmin('SELECT id, username, full_name, role, is_active, change_required, created_at FROM admins ORDER BY is_active DESC, username')->fetchAll();
?>
<!doctype html>
<html lang="km">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e(staffT("គណនីបុគ្គលិក —")) ?> <?= e(shopName()) ?></title>
  <?php include __DIR__ . '/_styles.php'; ?>
</head>
<body class="admin-app">
<?php include __DIR__ . "/_toolbar.php"; ?>
<div class="admin-layout">
  <?php include __DIR__ . '/_sidebar.php'; ?>
  <main class="admin-content">

    <header class="admin-page-head no-print">
      <div class="admin-page-head-left">
        <div class="admin-page-title-row">
          <h1><?= e(staffT("គ្រប់គ្រងគណនី")) ?></h1>
          <span class="admin-count-pill"><?= count($users) ?> <?= e(staffL("គណនី", "accounts")) ?></span>
        </div>
        <p class="admin-page-sub"><?= e(staffL("គ្រប់គ្រងគណនីម្ចាស់ហាង និងបុគ្គលិក សិទ្ធិប្រើប្រាស់ និងសុវត្ថិភាពពាក្យសម្ងាត់", "Manage owner and staff accounts, roles, and access control")) ?></p>
      </div>
      <div class="admin-page-actions">
        <a class="btn btn-primary modal-add" href="users?new=1" data-modal-open data-ui-icon="plus"><?= e(staffT("បង្កើតគណនី")) ?></a>
        <a class="btn btn-outline-primary" href="report-export?type=staff_directory" data-ui-icon="download"><?= e(staffL("Export (.CSV)", "Export (.CSV)")) ?></a>
      </div>
    </header>
    <?php if ($flash): ?><p class="alert <?= $flashType === 'error' ? 'alert-danger' : 'alert-success' ?>" data-admin-notice="<?= e($flashType) ?>" role="status"><?= e($flash) ?></p><?php endif; ?>
        <dialog class="admin-modal " id="admin-editor" aria-labelledby="editor-title"
          data-auto-open="<?= ($_SERVER['REQUEST_METHOD'] === 'GET' && ($editing || isset($_GET['new']))) || ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') ? '1' : '0' ?>"
          data-reset-url="users" data-editing="<?= $editing || $_SERVER['REQUEST_METHOD'] === 'POST' ? '1' : '0' ?>">
          <header class="admin-modal-header">
            <h2 id="editor-title" tabindex="-1" autofocus><?= $editing ? staffT('កែប្រែគណនី') : staffT('បង្កើតគណនី') ?></h2>
            <button type="button" class="btn-close modal-close" data-modal-close aria-label="<?= e(staffT("បិទ")) ?>" data-ui-icon="x"></button>
          </header>
          <div class="admin-modal-body">
            <?php if ($flash && $_SERVER['REQUEST_METHOD'] === 'POST'): ?>
              <p class="modal-error" data-modal-inline-error role="alert"><?= e($flash) ?></p>
            <?php endif; ?>
            <p class="modal-hint"><?= e(staffT("Owner អាចគ្រប់គ្រងហាង និងគណនីទាំងអស់។ Staff អាចប្រើផ្ទាំងសេវាកម្ម។")) ?></p>
            <form method="post" class="admin-modal-form">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="id" value="<?= valueOf('id','0') ?>">
        <input type="hidden" name="action" value="save">
        <label><?= e(staffT("ឈ្មោះពេញ")) ?><input name="full_name" class="note-input form-control" maxlength="120" required value="<?= valueOf('full_name') ?>"></label>
        <label><?= e(staffT("ឈ្មោះគណនី")) ?><input name="username" class="note-input form-control" maxlength="60" required value="<?= valueOf('username') ?>"></label>
        <label><?= e(staffT("តួនាទី")) ?><select name="role" class="note-input form-select">
          <option value="staff"><?= e(staffL("បុគ្គលិក", "Staff")) ?></option>
          <option value="owner" <?= valueOf('role') === 'owner' ? 'selected' : '' ?>><?= e(staffL("ម្ចាស់ហាង", "Owner")) ?></option>
        </select></label>
        <label><?= e(staffT("ពាក្យសម្ងាត់បណ្ដោះអាសន្ន")) ?><input class="note-input form-control" type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" <?= $editing ? '' : 'required' ?>></label>
        <p><?= e(staffT("យ៉ាងតិច 12 តួ។ អ្នកប្រើត្រូវប្ដូរពេលចូលលើកដំបូង។")) ?> <?= $editing ? staffT('ទុកទទេដើម្បីរក្សាពាក្យសម្ងាត់ចាស់។') : '' ?></p>
        <div class="admin-modal-footer"><button type="button" class="btn btn-outline-secondary modal-secondary" data-modal-close data-ui-icon="x"><?= e(staffT("បោះបង់")) ?></button><button class="btn btn-primary" data-ui-icon="save"><?= e(staffT("រក្សាទុក")) ?></button></div>
        </form>
          </div>
        </dialog>
    <section class="panel-card detail-list-panel">
      <table class="table align-middle data-table detail-table user-detail-table">
        <thead><tr><th><?= e(staffT("ឈ្មោះពេញ")) ?></th><th><?= e(staffT("គណនី")) ?></th><th><?= e(staffT("តួនាទី")) ?></th><th><?= e(staffT("ស្ថានភាព")) ?></th><th><?= e(staffT("សកម្មភាព")) ?></th>
                <th class="row-chevron" aria-label="<?= e(staffT("ព័ត៌មានលម្អិត")) ?>"></th></tr></thead>
        <tbody>
        <?php foreach ($users as $user):
            $status = !$user['is_active'] ? staffT('បានបិទ') : ($user['change_required'] ? staffT('រង់ចាំប្ដូរពាក្យសម្ងាត់') : staffT('កំពុងប្រើ'));
            $tone = !$user['is_active'] ? 'danger' : ($user['change_required'] ? 'warning' : 'success');
            $detail = [
                'heading' => staffT('ព័ត៌មានគណនី'),
                'title' => $user['full_name'],
                'subtitle' => $user['username'],
                'badge' => $status,
                'tone' => $tone,
                'fields' => [
                    [staffT('តួនាទី'), ucfirst($user['role'])],
                    [staffT('ស្ថានភាព'), $status],
                    [staffT('បានបង្កើត'), $user['created_at']],
                ],
            ];
        ?>
          <tr class="detail-row" data-row-detail="<?= e(json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) ?>">
            <td class="row-primary"><strong><?= e($user['full_name']) ?></strong></td>
            <td class="row-secondary"><?= e($user['username']) ?></td>
            <td class="row-role"><span class="admin-pill <?= $user['role'] === 'owner' ? 'is-info' : 'is-neutral' ?>"><?= e(ucfirst($user['role'])) ?></span></td>
            <td class="row-state"><span class="admin-pill is-<?= e($tone) ?>"><?= e($status) ?></span></td>
            <td class="row-actions">
              <div class="row-actions-inline">
              <?php if ((int)$user['id'] === $_SESSION['admin_id']): ?>
                <a class="account-password-link" href="password" data-ui-icon="key-round"><?= e(staffT("ប្ដូរពាក្យសម្ងាត់")) ?></a>
              <?php else: ?>
                <a class="edit-link" href="?edit=<?= (int)$user['id'] ?>" data-ui-icon="pencil"><?= e(staffT("កែប្រែ")) ?></a>
                <form method="post" data-confirm="<?= e(staffT("ប្ដូរស្ថានភាពគណនីនេះ?")) ?>">
                  <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                  <input type="hidden" name="id" value="<?= (int)$user['id'] ?>">
                  <button class="btn-icon <?= $user['is_active'] ? 'act-warn' : 'act-success' ?>" name="action" value="<?= $user['is_active'] ? 'disable' : 'enable' ?>" data-ui-icon="power"><?= $user['is_active'] ? staffT('បិទ') : staffT('បើកវិញ') ?></button>
                </form>
              <?php endif; ?>
              </div>
            </td>
            <td class="row-chevron"><button type="button" class="detail-trigger" data-row-open aria-label="<?= e(staffT("មើលព័ត៌មានលម្អិត")) ?>" data-ui-icon="chevron-right"></button></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </section>
  </main>
</div>
</body>
</html>
