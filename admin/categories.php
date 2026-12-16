<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
requireAdminAuth();

$pdo = getDB();
$flash = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add_category') {
        $nameKm = trim((string)($_POST['name_km'] ?? ''));
        $nameEn = trim((string)($_POST['name_en'] ?? ''));
        $icon = trim((string)($_POST['icon'] ?? '🍽️')) ?: '🍽️';
        $sortOrder = (int)($_POST['sort_order'] ?? 0);

        if ($nameKm !== '') {
            $stmt = $pdo->prepare('INSERT INTO categories (name_km, name_en, icon, sort_order) VALUES (?, ?, ?, ?)');
            $stmt->execute([$nameKm, $nameEn ?: $nameKm, $icon, $sortOrder]);
            $flash = '✅ បានបន្ថែមប្រភេទថ្មីរួចរាល់!';
        }
    } elseif ($action === 'delete_category') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
        $flash = '🗑️ បានលុបប្រភេទរួចរាល់!';
    }
}

$categories = $pdo->query('SELECT * FROM categories ORDER BY sort_order ASC, id ASC')->fetchAll();
?>
<!DOCTYPE html>
<html lang="km">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>ប្រភេទមុខទំនិញ — <?= e(APP_NAME) ?></title>
  <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
  <div class="admin-layout">
    <?php include __DIR__ . '/_sidebar.php'; ?>

    <main class="admin-content">
      <h1 style="font-size:22px; font-weight:800; margin-bottom:16px;">📂 គ្រប់គ្រងប្រភេទមុខទំនិញ</h1>

      <?php if ($flash !== ''): ?>
        <div style="background:var(--success-soft); color:var(--success); padding:11px 14px; border-radius:12px; margin-bottom:16px; font-weight:600;">
          <?= e($flash) ?>
        </div>
      <?php endif; ?>

      <div class="panel-card">
        <form method="POST" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:12px; align-items:end;">
          <input type="hidden" name="action" value="add_category">
          <div>
            <label style="font-size:12.5px; font-weight:600;">ឈ្មោះខ្មែរ *</label>
            <input type="text" name="name_km" class="note-input" required placeholder="ឧ. ភេសជ្ជៈពិសេស">
          </div>
          <div>
            <label style="font-size:12.5px; font-weight:600;">ឈ្មោះអង់គ្លេស</label>
            <input type="text" name="name_en" class="note-input" placeholder="Special Drinks">
          </div>
          <div>
            <label style="font-size:12.5px; font-weight:600;">Icon (Emoji)</label>
            <input type="text" name="icon" class="note-input" value="🍹">
          </div>
          <div>
            <label style="font-size:12.5px; font-weight:600;">លេខរៀង</label>
            <input type="number" name="sort_order" class="note-input" value="1">
          </div>
          <div>
            <button type="submit" class="btn-primary" style="padding:11px 16px;">➕ បន្ថែម</button>
          </div>
        </form>
      </div>

      <div class="panel-card">
        <table class="data-table">
          <thead>
            <tr>
              <th>Icon</th>
              <th>ឈ្មោះខ្មែរ</th>
              <th>ឈ្មោះអង់គ្លេស</th>
              <th>លេខរៀង</th>
              <th>សកម្មភាព</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($categories as $cat): ?>
              <tr>
                <td style="font-size:20px;"><?= e($cat['icon']) ?></td>
                <td><strong><?= e($cat['name_km']) ?></strong></td>
                <td><?= e($cat['name_en']) ?></td>
                <td><?= (int)$cat['sort_order'] ?></td>
                <td>
                  <form method="POST" onsubmit="return confirm('លុបប្រភេទនេះ? (មុខទំនិញក្នុងប្រភេទនេះក៏នឹងត្រូវលុបដែរ)');">
                    <input type="hidden" name="action" value="delete_category">
                    <input type="hidden" name="id" value="<?= (int)$cat['id'] ?>">
                    <button type="submit" class="btn-icon" style="padding:5px 10px; font-size:12px; color:var(--danger);">លុប</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </main>
  </div>
</body>
</html>
