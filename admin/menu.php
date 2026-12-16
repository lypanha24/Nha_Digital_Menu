<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
requireAdminAuth();

$pdo = getDB();
$flash = '';

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_item') {
        $categoryId = (int)($_POST['category_id'] ?? 0);
        $nameKm = trim((string)($_POST['name_km'] ?? ''));
        $nameEn = trim((string)($_POST['name_en'] ?? ''));
        $descKm = trim((string)($_POST['description_km'] ?? ''));
        $descEn = trim((string)($_POST['description_en'] ?? ''));
        $price = (float)($_POST['price'] ?? 0);
        $imageUrl = trim((string)($_POST['image_url'] ?? ''));
        $isPopular = isset($_POST['is_popular']) ? 1 : 0;

        // Upload រូបភាពបើមានជ្រើសរើស File
        if (!empty($_FILES['image_file']['name']) && $_FILES['image_file']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['image_file']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $uploadDir = __DIR__ . '/../uploads/menu/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                $filename = 'item_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
                if (move_uploaded_file($_FILES['image_file']['tmp_name'], $uploadDir . $filename)) {
                    $imageUrl = 'uploads/menu/' . $filename;
                }
            }
        }

        if ($categoryId > 0 && $nameKm !== '' && $price >= 0) {
            $stmt = $pdo->prepare(
                'INSERT INTO menu_items (category_id, name_km, name_en, description_km, description_en, price, image_url, is_available, is_popular)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)'
            );
            $stmt->execute([$categoryId, $nameKm, $nameEn ?: $nameKm, $descKm, $descEn, $price, $imageUrl, $isPopular]);
            $flash = '✅ បានបន្ថែមមុខទំនិញថ្មីរួចរាល់!';
        }
    } elseif ($action === 'toggle_avail') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('UPDATE menu_items SET is_available = IF(is_available = 1, 0, 1) WHERE id = ?')->execute([$id]);
        $flash = '✅ បានប្តូរស្ថានភាពស្តុករួចរាល់!';
    } elseif ($action === 'delete_item') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM menu_items WHERE id = ?')->execute([$id]);
        $flash = '🗑️ បានលុបមុខទំនិញរួចរាល់!';
    }
}

$categories = $pdo->query('SELECT id, name_km, name_en FROM categories ORDER BY sort_order ASC, id ASC')->fetchAll();
$items = $pdo->query(
    'SELECT m.*, c.name_km AS category_name
     FROM menu_items m
     LEFT JOIN categories c ON c.id = m.category_id
     ORDER BY m.id DESC'
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="km">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>គ្រប់គ្រង Menu — <?= e(APP_NAME) ?></title>
  <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
  <div class="admin-layout">
    <?php include __DIR__ . '/_sidebar.php'; ?>

    <main class="admin-content">
      <h1 style="font-size:22px; font-weight:800; margin-bottom:16px;">☕ គ្រប់គ្រងមុខទំនិញ (Menu Items)</h1>

      <?php if ($flash !== ''): ?>
        <div style="background:var(--success-soft); color:var(--success); padding:11px 14px; border-radius:12px; margin-bottom:16px; font-weight:600;">
          <?= e($flash) ?>
        </div>
      <?php endif; ?>

      <!-- Add Menu Item Form -->
      <div class="panel-card">
        <h3 style="font-size:16px; font-weight:700; margin-bottom:12px;">➕ បន្ថែមមុខទំនិញថ្មី</h3>
        <form method="POST" enctype="multipart/form-data" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:12px;">
          <input type="hidden" name="action" value="add_item">

          <div>
            <label style="font-size:12.5px; font-weight:600;">ប្រភេទ (Category)</label>
            <select name="category_id" class="note-input" required>
              <?php foreach ($categories as $cat): ?>
                <option value="<?= (int)$cat['id'] ?>"><?= e($cat['name_km']) ?> (<?= e($cat['name_en']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>

          <div>
            <label style="font-size:12.5px; font-weight:600;">ឈ្មោះភាសាខ្មែរ *</label>
            <input type="text" name="name_km" class="note-input" required placeholder="ឧ. កាហ្វេទឹកដោះគោ">
          </div>

          <div>
            <label style="font-size:12.5px; font-weight:600;">ឈ្មោះភាសាអង់គ្លេស</label>
            <input type="text" name="name_en" class="note-input" placeholder="e.g. Iced Latte">
          </div>

          <div>
            <label style="font-size:12.5px; font-weight:600;">តម្លៃ (<?= e(APP_CURRENCY) ?>) *</label>
            <input type="number" step="0.01" min="0" name="price" class="note-input" required placeholder="2.50">
          </div>

          <div>
            <label style="font-size:12.5px; font-weight:600;">ការពិពណ៌នា (ខ្មែរ)</label>
            <input type="text" name="description_km" class="note-input" placeholder="ពណ៌នាខ្លីៗ...">
          </div>

          <div>
            <label style="font-size:12.5px; font-weight:600;">Link រូបភាព (URL)</label>
            <input type="url" name="image_url" class="note-input" placeholder="https://...">
          </div>

          <div>
            <label style="font-size:12.5px; font-weight:600;">ឬ Upload រូបភាពពីម៉ាស៊ីន</label>
            <input type="file" name="image_file" accept="image/*" class="note-input">
          </div>

          <div style="display:flex; align-items:flex-end; gap:10px;">
            <label style="display:flex; align-items:center; gap:6px; font-size:13px; cursor:pointer; padding-bottom:10px;">
              <input type="checkbox" name="is_popular" value="1"> ⭐ ពេញនិយម
            </label>
          </div>

          <div style="grid-column:1/-1;">
            <button type="submit" class="btn-primary" style="width:auto; padding:11px 22px;">រក្សាទុកមុខទំនិញ</button>
          </div>
        </form>
      </div>

      <!-- Menu List -->
      <div class="panel-card">
        <h3 style="font-size:16px; font-weight:700; margin-bottom:12px;">បញ្ជីមុខទំនិញទាំងអស់ (<?= count($items) ?>)</h3>
        <div style="overflow-x:auto;">
          <table class="data-table">
            <thead>
              <tr>
                <th>រូបភាព</th>
                <th>ឈ្មោះ</th>
                <th>ប្រភេទ</th>
                <th>តម្លៃ</th>
                <th>ស្ថានភាព</th>
                <th>សកម្មភាព</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($items as $it): ?>
                <tr>
                  <td>
                    <?php
                      $imgSrc = $it['image_url'] ?: 'https://images.unsplash.com/photo-1509042239860-f550ce710b93?auto=format&fit=crop&w=120&q=60';
                      if (strpos($imgSrc, 'http') !== 0) {
                          $imgSrc = '../' . ltrim($imgSrc, '/');
                      }
                    ?>
                    <img src="<?= e($imgSrc) ?>" alt="" style="width:48px; height:48px; object-fit:cover; border-radius:10px;">
                  </td>
                  <td>
                    <strong><?= e($it['name_km']) ?></strong>
                    <div style="font-size:12px; color:var(--muted);"><?= e($it['name_en']) ?></div>
                  </td>
                  <td><?= e($it['category_name']) ?></td>
                  <td style="font-weight:700;"><?= formatPrice($it['price']) ?></td>
                  <td>
                    <form method="POST" style="display:inline;">
                      <input type="hidden" name="action" value="toggle_avail">
                      <input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
                      <button type="submit" class="btn-icon" style="padding:5px 10px; font-size:12px; background:<?= $it['is_available'] ? 'var(--success-soft)' : 'var(--danger-soft)' ?>; color:<?= $it['is_available'] ? 'var(--success)' : 'var(--danger)' ?>; border:none;">
                        <?= $it['is_available'] ? '✓ មានលក់' : '✕ អស់ស្តុក' ?>
                      </button>
                    </form>
                  </td>
                  <td>
                    <form method="POST" style="display:inline;" onsubmit="return confirm('លុបមុខទំនិញនេះ?');">
                      <input type="hidden" name="action" value="delete_item">
                      <input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
                      <button type="submit" class="btn-icon" style="padding:5px 10px; font-size:12px; color:var(--danger);">លុប</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </main>
  </div>
</body>
</html>
