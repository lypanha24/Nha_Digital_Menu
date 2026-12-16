<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
requireAdminAuth();

$pdo = getDB();
$flash = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add_table') {
        $tableCode = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string)($_POST['table_code'] ?? '')));
        $tableName = trim((string)($_POST['table_name'] ?? ''));
        $seats = max(1, (int)($_POST['seats'] ?? 4));

        if ($tableCode !== '') {
            try {
                $stmt = $pdo->prepare('INSERT INTO dining_tables (table_code, table_name, seats) VALUES (?, ?, ?)');
                $stmt->execute([$tableCode, $tableName ?: ('តុ ' . $tableCode), $seats]);
                $flash = '✅ បានបង្កើតតុថ្មី និង QR Code រួចរាល់!';
            } catch (PDOException $e) {
                $flash = '❌ លេខកូដតុនេះមានរួចហើយ!';
            }
        }
    } elseif ($action === 'delete_table') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM dining_tables WHERE id = ?')->execute([$id]);
        $flash = '🗑️ បានលុបតុរួចរាល់!';
    }
}

$tables = $pdo->query('SELECT * FROM dining_tables ORDER BY id ASC')->fetchAll();
$baseUrl = getBaseUrl();
?>
<!DOCTYPE html>
<html lang="km">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>តុ &amp; QR Code — <?= e(APP_NAME) ?></title>
  <link rel="stylesheet" href="../assets/css/style.css">
  <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
</head>
<body>
  <div class="admin-layout">
    <?php include __DIR__ . '/_sidebar.php'; ?>

    <main class="admin-content">
      <div class="no-print" style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; margin-bottom:16px;">
        <h1 style="font-size:22px; font-weight:800;">📱 គ្រប់គ្រងតុ និង បង្កើត QR Code</h1>
        <button type="button" onclick="window.print()" class="btn-primary" style="width:auto; padding:10px 18px;">
          🖨️ Print QR Codes ទាំងអស់
        </button>
      </div>

      <?php if ($flash !== ''): ?>
        <div class="no-print" style="background:var(--success-soft); color:var(--success); padding:11px 14px; border-radius:12px; margin-bottom:16px; font-weight:600;">
          <?= e($flash) ?>
        </div>
      <?php endif; ?>

      <div class="panel-card no-print">
        <form method="POST" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:12px; align-items:end;">
          <input type="hidden" name="action" value="add_table">
          <div>
            <label style="font-size:12.5px; font-weight:600;">កូដតុ (ឧ. T05, VIP02) *</label>
            <input type="text" name="table_code" class="note-input" required placeholder="T05">
          </div>
          <div>
            <label style="font-size:12.5px; font-weight:600;">ឈ្មោះតុ</label>
            <input type="text" name="table_name" class="note-input" placeholder="តុទី ០៥ (Table 05)">
          </div>
          <div>
            <label style="font-size:12.5px; font-weight:600;">ចំនួនកៅអី</label>
            <input type="number" name="seats" class="note-input" value="4" min="1">
          </div>
          <div>
            <button type="submit" class="btn-primary" style="padding:11px 16px;">➕ បង្កើតតុ &amp; QR</button>
          </div>
        </form>
      </div>

      <div class="qr-grid">
        <?php foreach ($tables as $tbl): ?>
          <?php $menuUrl = $baseUrl . '/index.php?table=' . urlencode($tbl['table_code']); ?>
          <div class="qr-card">
            <div style="font-size:12px; font-weight:700; color:var(--accent-dark);"><?= e(APP_NAME) ?></div>
            <h3 style="font-size:18px; font-weight:800; margin-top:2px;"><?= e($tbl['table_name']) ?></h3>
            <div class="qr-box" data-qr-url="<?= e($menuUrl) ?>"></div>
            <div style="font-size:12px; color:var(--muted); margin-bottom:10px;">Scan ដើម្បីមើល Menu &amp; កុម្ម៉ង់</div>

            <div class="no-print" style="display:flex; justify-content:center; gap:8px;">
              <a href="../index.php?table=<?= urlencode($tbl['table_code']) ?>" target="_blank" class="btn-icon" style="text-decoration:none; font-size:12px;">
                🔗 សាកបើក
              </a>
              <form method="POST" onsubmit="return confirm('លុបតុនេះ?');">
                <input type="hidden" name="action" value="delete_table">
                <input type="hidden" name="id" value="<?= (int)$tbl['id'] ?>">
                <button type="submit" class="btn-icon" style="font-size:12px; color:var(--danger);">លុប</button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </main>
  </div>

  <script>
    document.querySelectorAll('[data-qr-url]').forEach((box) => {
      new QRCode(box, {
        text: box.dataset.qrUrl,
        width: 150,
        height: 150,
        colorDark: '#1C1917',
        colorLight: '#FFFFFF',
      });
    });
  </script>
</body>
</html>
