<?php
declare(strict_types=1);
require __DIR__ . '/_manage.php';
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

manage('dining_tables', function (string $action, int $id, array $row) {

    if ($id && in_array($action, ['delete_table', 'restore'], true)) {
        $active = (int)($action === 'restore');
        queryAdmin('UPDATE dining_tables SET qr_session_version=qr_session_version+IF(is_active<>?,1,0), is_active=? WHERE id=?', [$active, $active, $id]);
        return;
    }
    if ($id && $action === 'rotate_qr') {
        queryAdmin('UPDATE dining_tables SET qr_token=?, qr_session_version=qr_session_version+1 WHERE id=?', [newTableQrToken(), $id]);
        return;
    }
    if ($action !== 'add_table') throw new DomainException(staffT('សកម្មភាពមិនត្រឹមត្រូវ។'));
    $code = strtoupper(field('table_code', 30, true));
    if (!preg_match('/^[A-Z0-9_-]+$/D', $code)) throw new DomainException(staffT('កូដតុអាចប្រើ A-Z, 0-9, _ និង - ។'));
    if ($id && $row['table_code'] !== $code) {
        $busy = queryAdmin("SELECT id FROM orders WHERE table_code=? AND status NOT IN ('PAID','CANCELLED') LIMIT 1", [$row['table_code']]);
        $alert = queryAdmin("SELECT id FROM service_alerts WHERE table_code=? AND status='OPEN' LIMIT 1", [$row['table_code']]);
        if ($row['occupied_since'] || $busy->fetch() || $alert->fetch()) throw new DomainException(staffT('សូមបញ្ចប់ Order និងសំណើរបស់តុមុនប្ដូរកូដ។'));
    }
    $data = [$code, field('table_name', 80) ?: staffT('តុ ') . $code, numberField('seats', 1, 255)];
    if ($id) {
        if ($row['table_code'] !== $code) {
            queryAdmin('UPDATE dining_tables SET table_code=?, table_name=?, seats=?, qr_token=?, qr_session_version=qr_session_version+1 WHERE id=?', [...$data, newTableQrToken(), $id]);
        } else {
            queryAdmin('UPDATE dining_tables SET table_code=?, table_name=?, seats=? WHERE id=?', [...$data, $id]);
        }
    } else {
        queryAdmin('INSERT INTO dining_tables (table_code, table_name, seats, qr_token) VALUES (?,?,?,?)', [...$data, newTableQrToken()]);
    }
});

ensureTableQrTokens($pdo);
$tables = $pdo->query('SELECT * FROM dining_tables ORDER BY is_active DESC, id ASC')->fetchAll();
$baseUrl = getBaseUrl();
?>
<!DOCTYPE html>
<html lang="km">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e(staffT("តុ & QR Code —")) ?> <?= e(shopName()) ?></title>
  <?php include __DIR__ . '/_styles.php'; ?>
  <script src="../assets/vendor/qrcodejs/qrcode-1.0.0.min.js" defer></script>
  <script src="../assets/js/table-qr.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/table-qr.js') ?>" defer></script>
</head>
<body class="admin-app qr-page">
  <?php include __DIR__ . "/_toolbar.php"; ?>
<div class="admin-layout">
    <?php include __DIR__ . '/_sidebar.php'; ?>

    <main class="admin-content">

      <header class="admin-page-head no-print">
        <div class="admin-page-head-left">
          <div class="admin-page-title-row">
            <h1><?= e(staffT("គ្រប់គ្រងតុ និង បង្កើត QR Code")) ?></h1>
            <span class="admin-count-pill"><?= count($tables) ?> <?= e(staffL("តុ", "tables")) ?></span>
          </div>
          <p class="admin-page-sub"><?= e(staffL("គ្រប់គ្រងតុអង្គុយ លេខកូដ QR សម្ងាត់ និងបោះពុម្ព QR សម្រាប់ភ្ញៀវស្កេន", "Manage dining tables, secure QR tokens, and printable table cards")) ?></p>
        </div>
        <div class="admin-page-actions">
          <a class="btn btn-primary modal-add" href="tables-qr?new=1" data-modal-open data-ui-icon="plus"><?= e(staffT("បង្កើតតុថ្មី")) ?></a>
          <a class="btn btn-outline-primary" href="report-export?type=tables_directory" data-ui-icon="download"><?= e(staffL("Export (.CSV)", "Export (.CSV)")) ?></a>
          <button type="button" data-print-all-qr disabled class="btn btn-outline-secondary" data-ui-icon="printer"><?= e(staffT("Print QR Codes ទាំងអស់")) ?></button>
        </div>
      </header>

      <?php if ($flash !== ''): ?>
        <div class="alert no-print <?= $flashType === 'error' ? 'alert-danger' : 'alert-success' ?>" data-admin-notice="<?= e($flashType) ?>" role="status">
          <?= e($flash) ?>
        </div>
      <?php endif; ?>
        <dialog class="admin-modal " id="admin-editor" aria-labelledby="editor-title"
          data-auto-open="<?= ($_SERVER['REQUEST_METHOD'] === 'GET' && ($editing || isset($_GET['new']))) || ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_table') ? '1' : '0' ?>"
          data-reset-url="tables-qr" data-editing="<?= $editing || $_SERVER['REQUEST_METHOD'] === 'POST' ? '1' : '0' ?>">
          <header class="admin-modal-header">
            <h2 id="editor-title" tabindex="-1" autofocus><?= $editing ? staffT('កែប្រែតុ') : staffT('បង្កើតតុថ្មី') ?></h2>
            <button type="button" class="btn-close modal-close" data-modal-close aria-label="<?= e(staffT("បិទ")) ?>" data-ui-icon="x"></button>
          </header>
          <div class="admin-modal-body">
            <?php if ($flash && $_SERVER['REQUEST_METHOD'] === 'POST'): ?>
              <p class="modal-error" data-modal-inline-error role="alert"><?= e($flash) ?></p>
            <?php endif; ?>
            <?php if ($editing): ?><p class="modal-hint"><?= e(staffT("បើប្ដូរកូដតុ សូមបោះពុម្ព QR ថ្មី។")) ?></p><?php endif; ?>
            <form class="admin-modal-form" method="POST">
          <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
          <input type="hidden" name="action" value="add_table">
          <input type="hidden" name="id" value="<?= valueOf('id','0') ?>">
          <div>
            <label style="font-size:12.5px; font-weight:600;"><?= e(staffT("កូដតុ (ឧ. T05, VIP02) *")) ?></label>
            <input type="text" name="table_code" value="<?= valueOf('table_code', '') ?>" class="note-input" required placeholder="T05">
          </div>
          <div>
            <label style="font-size:12.5px; font-weight:600;"><?= e(staffT("ឈ្មោះតុ")) ?></label>
            <input type="text" name="table_name" value="<?= valueOf('table_name', '') ?>" class="note-input" placeholder="<?= e(staffT("តុទី ០៥ (Table 05)")) ?>">
          </div>
          <div>
            <label style="font-size:12.5px; font-weight:600;"><?= e(staffT("ចំនួនកៅអី")) ?></label>
            <input type="number" name="seats" value="<?= valueOf('seats', '4') ?>" class="note-input" min="1">
          </div>
          <div class="admin-modal-footer"><button type="button" class="btn btn-outline-secondary modal-secondary" data-modal-close data-ui-icon="x"><?= e(staffT("បោះបង់")) ?></button><button type="submit" class="btn btn-primary" style="padding:11px 16px;" data-ui-icon="save"><?= $editing ? staffT('រក្សាទុក') : staffT('បង្កើតតុ និង QR') ?></button></div>
        </form>
          </div>
        </dialog>

      <p class="alert alert-info no-print"><?= e(staffT("QR Code មានលេខសម្ងាត់សម្រាប់តុនីមួយៗ។ សូមបោះពុម្ព QR ថ្មីជំនួស QR ចាស់។ ប្រសិនបើមានអ្នកថតចម្លង QR អាចប្ដូរ QR Key របស់តុនោះបាន។")) ?></p>
      <div class="qr-grid" id="qr-list">
        <?php foreach ($tables as $tbl): ?>
          <?php
              $qrQuery = tableQrQuery($tbl);
              $menuUrl = $baseUrl . '/menu?' . $qrQuery;
              $detail = [
                  'heading' => staffT('ព័ត៌មានតុ'),
                  'title' => 'TABLE ' . $tbl['table_code'],
                  'subtitle' => $tbl['table_name'],
                  'badge' => $tbl['is_active'] ? staffT('បើក QR') : staffT('បានបិទ'),
                  'tone' => $tbl['is_active'] ? 'success' : 'neutral',
                  'fields' => [
                      [staffT('លេខកូដតុ'), $tbl['table_code']],
                      [staffT('ចំនួនកៅអី'), (int)$tbl['seats']],
                      [staffT('បានបង្កើត'), $tbl['created_at']],
                  ],
                  'qr' => (bool)$tbl['is_active'],
              ];
          ?>
          <div class="qr-card detail-card <?= !$tbl['is_active'] ? 'no-print' : '' ?>" data-table-code="<?= e($tbl['table_code']) ?>" data-row-detail="<?= e(json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) ?>">
            <button type="button" class="detail-trigger detail-card-trigger no-print" data-row-open aria-label="<?= e(staffT("មើលព័ត៌មានតុ")) ?>" data-ui-icon="chevron-right"></button>
            <div class="qr-brand">
              <img class="qr-brand-icon" data-qr-brand-icon src="<?= e(brandIconUrl('../')) ?>" alt="" width="38" height="38">
              <span data-qr-brand><?= e(shopName()) ?></span>
            </div>
            <div class="qr-table-code">TABLE <?= e($tbl['table_code']) ?></div>
            <h3 class="qr-table-name" data-qr-table-name><?= e($tbl['table_name']) ?></h3>
            <p class="qr-table-seats"><?= (int)$tbl['seats'] ?> <?= e(staffT("កៅអី")) ?></p>
            <?php if ($tbl['is_active']): ?>
            <div class="qr-box" data-qr-url="<?= e($menuUrl) ?>"></div>
            <div class="qr-scan-note" data-qr-note><?= e(staffT("Scan ដើម្បីមើល Menu & កុម្ម៉ង់")) ?></div>
            <?php else: ?><p><?= e(staffT("បានបិទ")) ?></p><?php endif; ?>

            <div class="no-print" style="display:flex; justify-content:center; flex-wrap:wrap; gap:8px;">
              <?php if ($tbl['is_active']): ?>
                <button type="button" class="btn btn-outline-primary qr-print-button" data-print-qr disabled
                  aria-label="Print QR <?= e($tbl['table_code']) ?>" data-ui-icon="printer">Print QR</button>
                <button type="button" class="btn btn-primary qr-save-button" data-save-qr disabled
                  aria-label="Save QR <?= e($tbl['table_code']) ?>" data-ui-icon="download">Save QR</button>
                <a href="../menu?<?= e($qrQuery) ?>" target="_blank" rel="noopener noreferrer" class="btn-icon" style="text-decoration:none; font-size:12px;" data-ui-icon="external-link">
                <?= e(staffT("សាកបើក")) ?>
              </a>
              <form method="POST" data-confirm="<?= e(staffT("ប្ដូរ QR Key? QR ចាស់ និងសិទ្ធិកម្ម៉ង់ចាស់នឹងលែងប្រើបាន។ សូមបោះពុម្ព QR ថ្មី។")) ?>">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="rotate_qr">
                <input type="hidden" name="id" value="<?= (int)$tbl['id'] ?>">
                <button type="submit" class="btn-icon" style="font-size:12px;" data-ui-icon="key-round"><?= e(staffT("ប្ដូរ QR Key")) ?></button>
              </form><?php endif; ?>
              <a class="edit-link" href="?edit=<?= (int)$tbl['id'] ?>" data-ui-icon="pencil"><?= e(staffT("កែប្រែ")) ?></a>
              <form method="POST" data-confirm="<?= e(staffT("ប្ដូរស្ថានភាពតុនេះ?")) ?>">
          <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="<?= $tbl['is_active'] ? 'delete_table' : 'restore' ?>">
                <input type="hidden" name="id" value="<?= (int)$tbl['id'] ?>">
                <button type="submit" class="btn-icon" style="font-size:12px; color:var(--danger);" data-ui-icon="power"><?= $tbl['is_active'] ? staffT('បិទ') : staffT('បើកវិញ') ?></button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </main>
  </div>


</body>
</html>
