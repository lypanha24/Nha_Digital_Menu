<?php
declare(strict_types=1);
require __DIR__ . '/_manage.php';
require_once __DIR__ . '/../config/menu_options.php';
ensureMenuBadgeColumn($pdo);

$badgeOptions = [
    ''      => staffT('គ្មានស្លាក'),
    'best'  => '🔥 ' . staffT('លក់ដាច់បំផុត (Best Seller)'),
    'new'   => '✨ ' . staffT('មុខទំនិញថ្មី (New)'),
    'promo' => '⚡ ' . staffT('ប្រូម៉ូសិន (Promo)'),
    'rec'   => '⭐ ' . staffT('ណែនាំពិសេស (Recommended)'),
];

manage('menu_items', function (string $action, int $id, array $row) {

    if ($id && $action === 'toggle_avail') {
        queryAdmin('UPDATE menu_items SET is_available=? WHERE id=?', [numberField('available', 0, 1), $id]);
        return;
    }
    if ($id && $action === 'delete_item') {
        $oldImage = (string)($row['image_url'] ?? '');
        queryAdmin('DELETE FROM menu_items WHERE id=?', [$id]);
        if (preg_match('~^uploads/menu/item_[a-f0-9]{24}\.(jpg|png|webp)$~D', $oldImage) && is_file(dirname(__DIR__) . '/' . $oldImage)) {
            @unlink(dirname(__DIR__) . '/' . $oldImage);
        }
        return;
    }
    if ($action !== 'add_item') throw new DomainException(staffT('សកម្មភាពមិនត្រឹមត្រូវ។'));
    $category = numberField('category_id', 1, 4294967295);
    if (!queryAdmin('SELECT id FROM categories WHERE id=?', [$category])->fetch()) throw new DomainException(staffT('សូមជ្រើសប្រភេទ។'));
    $name = field('name_km', 150, true);
    $price = field('price', 11, true);
    if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/D', $price)) throw new DomainException(staffT('តម្លៃមិនត្រឹមត្រូវ។'));
    $url = field('image_url', 500);
    if ($url && (!filter_var($url, FILTER_VALIDATE_URL) || !in_array(parse_url($url, PHP_URL_SCHEME), ['http','https'], true))) {
        throw new DomainException(staffT('តំណរូបភាពមិនត្រឹមត្រូវ។'));
    }
    if ($url === '' && str_starts_with($row['image_url'] ?? '', 'uploads/menu/') && empty($_POST['remove_image'])) {
        $url = $row['image_url'];
    }
    $file = $_FILES['image_file'] ?? null;
    $upload = $file && $file['error'] !== UPLOAD_ERR_NO_FILE;
    if ($upload) {
        $types = ['image/jpeg'=>'jpg', 'image/png'=>'png', 'image/webp'=>'webp'];
        $info = $file['error'] === UPLOAD_ERR_OK ? @getimagesize($file['tmp_name']) : false;
        if (!$info || !isset($types[$info['mime']]) || $file['size'] > 5242880) {
            throw new DomainException(staffT('សូមប្រើ JPG, PNG ឬ WebP ទំហំរហូតដល់ 5 MB។'));
        }
        $url = 'uploads/menu/item_' . bin2hex(random_bytes(12)) . '.' . $types[$info['mime']];
    }
    $customization = customizationFromForm($_POST, (int)round((float)$price * 100));
    $badgeType = is_string($_POST['badge_type'] ?? null) ? trim($_POST['badge_type']) : '';
    if (!in_array($badgeType, ['', 'best', 'new', 'promo', 'rec'], true)) $badgeType = '';
    $data = [$category, $name, field('name_en', 150) ?: $name, field('description_km', 255),
        field('description_en', 255), $price, $url, (int)isset($_POST['is_popular']), $badgeType, $customization];
    if ($id) {
        queryAdmin('UPDATE menu_items SET category_id=?, name_km=?, name_en=?, description_km=?, description_en=?, price=?, image_url=?, is_popular=?, badge_type=?, customization_json=? WHERE id=?', [...$data, $id]);
    } else {
        queryAdmin('INSERT INTO menu_items (category_id,name_km,name_en,description_km,description_en,price,image_url,is_popular,badge_type,customization_json) VALUES (?,?,?,?,?,?,?,?,?,?)', $data);
    }
    if ($upload && !move_uploaded_file($file['tmp_name'], dirname(__DIR__) . '/' . $url)) {
        throw new DomainException(staffT('មិនអាចរក្សាទុករូបភាពបានទេ។'));
    }
    $oldImage = (string)($row['image_url'] ?? '');
    if ($id && $oldImage !== '' && $oldImage !== $url && preg_match('~^uploads/menu/item_[a-f0-9]{24}\.(jpg|png|webp)$~D', $oldImage) && is_file(dirname(__DIR__) . '/' . $oldImage)) {
        @unlink(dirname(__DIR__) . '/' . $oldImage);
    }
});

$categories = $pdo->query('SELECT id, name_km, name_en FROM categories ORDER BY sort_order ASC, id ASC')->fetchAll();
$items = $pdo->query(
    'SELECT m.*, c.name_km AS category_name, c.name_en AS category_name_en
     FROM menu_items m
     LEFT JOIN categories c ON c.id = m.category_id
     ORDER BY m.id DESC'
)->fetchAll();

$optionConfig = customizationConfig($record['customization_json'] ?? null);
$editingOptions = $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_item';
$drinkEnabled = $editingOptions ? isset($_POST['drink_options']) : !empty($optionConfig);
$smallDelta = $editingOptions ? ($_POST['small_delta'] ?? '0') : (string)(($optionConfig['small_delta_cents'] ?? 0) / 100);
$largeDelta = $editingOptions ? ($_POST['large_delta'] ?? '0') : (string)(($optionConfig['large_delta_cents'] ?? 0) / 100);

$imageUrlValue = (string)($record['image_url'] ?? '');
$savedLocalImage = '';
if ($editing) {
    foreach ($items as $item) {
        if ((int)$item['id'] === (int)($record['id'] ?? 0)
            && str_starts_with((string)$item['image_url'], 'uploads/menu/')) {
            $savedLocalImage = '../' . $item['image_url'];
            break;
        }
    }
}
if (str_starts_with($imageUrlValue, 'uploads/menu/')) {
    $imageUrlValue = '';
}
$removeExisting = $editingOptions ? isset($_POST['remove_image']) : !empty($record['remove_image']);
$isPopular = $editingOptions ? isset($_POST['is_popular']) : !empty($record['is_popular']);
$selectedBadge = $editingOptions ? (string)($_POST['badge_type'] ?? '') : (string)($record['badge_type'] ?? '');
$previewSource = '';
if (filter_var($imageUrlValue, FILTER_VALIDATE_URL)
    && in_array(parse_url($imageUrlValue, PHP_URL_SCHEME), ['http','https'], true)) {
    $previewSource = $imageUrlValue;
} elseif ($imageUrlValue === '' && !$removeExisting) {
    $previewSource = $savedLocalImage;
}
?>
<!DOCTYPE html>
<html lang="km">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e(staffT("គ្រប់គ្រង Menu —")) ?> <?= e(shopName()) ?></title>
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
            <h1><?= e(staffT("គ្រប់គ្រងមុខទំនិញ (Menu Items)")) ?></h1>
            <span class="admin-count-pill"><?= count($items) ?> <?= e(staffL("មុខទំនិញ", "items")) ?></span>
          </div>
          <p class="admin-page-sub"><?= e(staffL("គ្រប់គ្រងមុខម្ហូប ភេសជ្ជៈ តម្លៃ ស្លាកពិសេស និងស្ថានភាពមានលក់/អស់", "Manage items, pricing, badges, drink options, and availability")) ?></p>
        </div>
        <div class="admin-page-actions">
          <a class="btn btn-primary modal-add" href="menu?new=1" data-modal-open data-ui-icon="plus"><?= e(staffT("បន្ថែមមុខទំនិញ")) ?></a>
          <a class="btn btn-outline-primary" href="report-export?type=menu_catalog" data-ui-icon="download"><?= e(staffL("Export (.CSV)", "Export (.CSV)")) ?></a>
          <a class="btn btn-outline-secondary" href="report-export?type=menu_catalog&format=print" target="_blank" rel="noopener" data-ui-icon="printer"><?= e(staffL("Print តារាងតម្លៃ", "Print Price List")) ?></a>
        </div>
      </header>

      <?php if ($flash !== ''): ?>
        <div class="alert no-print <?= $flashType === 'error' ? 'alert-danger' : 'alert-success' ?>" data-admin-notice="<?= e($flashType) ?>" role="status">
          <?= e($flash) ?>
        </div>
      <?php endif; ?>
        <dialog class="admin-modal wide" id="admin-editor" aria-labelledby="editor-title"
          data-auto-open="<?= ($_SERVER['REQUEST_METHOD'] === 'GET' && ($editing || isset($_GET['new']))) || ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_item') ? '1' : '0' ?>"
          data-reset-url="menu" data-editing="<?= $editing || $_SERVER['REQUEST_METHOD'] === 'POST' ? '1' : '0' ?>">
          <header class="admin-modal-header">
            <h2 id="editor-title" tabindex="-1" autofocus><?= $editing ? staffT('កែប្រែមុខទំនិញ') : staffT('បន្ថែមមុខទំនិញ') ?></h2>
            <button type="button" class="btn-close modal-close" data-modal-close aria-label="<?= e(staffT("បិទ")) ?>" data-ui-icon="x"></button>
          </header>
          <div class="admin-modal-body">
            <?php if ($flash && $_SERVER['REQUEST_METHOD'] === 'POST'): ?>
              <p class="modal-error" data-modal-inline-error role="alert"><?= e($flash) ?></p>
            <?php endif; ?>

            <form class="admin-modal-form" method="POST" enctype="multipart/form-data">
          <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
          <input type="hidden" name="action" value="add_item">
          <input type="hidden" name="id" value="<?= valueOf('id','0') ?>">

          <div>
            <label style="font-size:12.5px; font-weight:600;"><?= e(staffT("ប្រភេទ (Category)")) ?></label>
            <select name="category_id" class="note-input form-select" required>
              <?php foreach ($categories as $cat): ?>
                <option <?= (int)($record['category_id'] ?? 0) === (int)$cat['id'] ? 'selected' : '' ?> value="<?= (int)$cat['id'] ?>"><?= e($cat['name_km']) ?> (<?= e($cat['name_en']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>

          <div>
            <label style="font-size:12.5px; font-weight:600;"><?= e(staffT("ឈ្មោះភាសាខ្មែរ *")) ?></label>
            <input type="text" name="name_km" value="<?= valueOf('name_km', '') ?>" class="note-input" required placeholder="<?= e(staffT("ឧ. កាហ្វេទឹកដោះគោ")) ?>">
          </div>

          <div>
            <label style="font-size:12.5px; font-weight:600;"><?= e(staffT("ឈ្មោះភាសាអង់គ្លេស")) ?></label>
            <input type="text" name="name_en" value="<?= valueOf('name_en', '') ?>" class="note-input" placeholder="e.g. Iced Latte">
          </div>

          <div>
            <label style="font-size:12.5px; font-weight:600;"><?= e(staffT("តម្លៃ (")) ?><?= e(APP_CURRENCY) ?>) *</label>
            <input type="number" step="0.01" min="0" name="price" value="<?= valueOf('price', '') ?>" class="note-input" required placeholder="2.50">
          </div>

          <div>
            <label for="description-km"><?= e(staffT("ការពិពណ៌នា (ខ្មែរ)")) ?></label>
            <textarea id="description-km" name="description_km" class="form-control" rows="2" maxlength="255" placeholder="<?= e(staffT("ពណ៌នាខ្លីៗ...")) ?>"><?= valueOf('description_km') ?></textarea>
          </div>
          <div>
            <label for="description-en"><?= e(staffT("ការពិពណ៌នា (អង់គ្លេស)")) ?></label>
            <textarea id="description-en" name="description_en" class="form-control" rows="2" maxlength="255" placeholder="Short description"><?= valueOf('description_en') ?></textarea>
          </div>
          <div class="modal-media">
            <figure class="media-figure">
              <div class="media-preview" data-image-preview data-saved-local="<?= e($savedLocalImage) ?>">
                <?php if ($previewSource !== ''): ?>
                  <img src="<?= e($previewSource) ?>" alt="<?= e(staffT("រូបភាពមុខទំនិញ")) ?>">
                <?php else: ?>
                  <span class="media-placeholder"><?= e(staffT("រូបភាពមុខទំនិញ")) ?></span>
                <?php endif; ?>
              </div>
              <figcaption><?= e(staffT("រូបភាពមើលជាមុន")) ?></figcaption>
            </figure>
            <div class="media-fields">
              <div class="media-upload" data-image-dropzone>
                <input id="image-file" type="file" name="image_file" accept="image/jpeg,image/png,image/webp" class="visually-hidden media-file-input" aria-describedby="image-upload-hint image-upload-status">
                <label for="image-file" class="media-upload-target">
                  <span class="media-upload-icon" aria-hidden="true" data-ui-icon="upload"></span>
                  <span class="media-upload-text">
                    <strong data-upload-title><?= e(staffT("ជ្រើសរូបភាព")) ?></strong>
                    <span id="image-upload-hint"><?= e(staffT("អូសរូបភាពចូលទីនេះ ឬចុចជ្រើស")) ?></span>
                  </span>
                  <span class="media-upload-action" aria-hidden="true" data-upload-action><?= e(staffL("ជ្រើសឯកសារ", "Browse")) ?></span>
                </label>
                <div class="media-upload-meta">
                  <span id="image-upload-status" class="media-upload-status" role="status"><?= e(staffT("JPG, PNG, WebP · អតិបរមា 5 MB")) ?></span>
                  <button type="button" class="btn media-clear" data-clear-file hidden data-ui-icon="x"><?= e(staffT("ដករូបថ្មី")) ?></button>
                </div>
                <p class="media-upload-error" data-upload-error role="alert" hidden></p>
              </div>
              <div class="media-url-field">
                <label for="image-url"><?= e(staffT("ឬបញ្ចូលតំណរូបភាព (URL)")) ?></label>
                <input id="image-url" type="url" class="form-control" name="image_url" maxlength="500" value="<?= e($imageUrlValue) ?>" placeholder="https://...">
              </div>
              <?php if ($savedLocalImage !== ''): ?>
                <label class="form-check">
                  <input class="form-check-input" type="checkbox" name="remove_image" value="1" <?= $removeExisting ? 'checked' : '' ?>>
                  <?= e(staffT("ដករូបភាពចាស់")) ?>
                </label>
              <?php endif; ?>
            </div>
          </div>
          <div style="display:flex; align-items:flex-end; gap:14px; flex-wrap:wrap;">
            <label style="display:flex; align-items:center; gap:6px; font-size:13px; cursor:pointer; padding-bottom:10px;">
              <input class="form-check-input" type="checkbox" <?= $isPopular ? 'checked' : '' ?> name="is_popular" value="1"> <?= e(staffT("⭐ ពេញនិយម")) ?>
            </label>
            <label style="flex:1; min-width:190px; font-size:12.5px; font-weight:600;">
              <?= e(staffT("ស្លាកពិសេស (Highlight Badge)")) ?>
              <select name="badge_type" class="note-input form-select">
                <?php foreach ($badgeOptions as $bKey => $bLbl): ?>
                  <option value="<?= e($bKey) ?>" <?= $selectedBadge === $bKey ? 'selected' : '' ?>><?= e($bLbl) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
          </div>

          <fieldset class="drink-options-admin">
            <legend><?= e(staffT("ជម្រើសភេសជ្ជៈ (Drink customization)")) ?></legend>
            <label class="form-check">
              <input class="form-check-input" type="checkbox" name="drink_options" value="1" <?= $drinkEnabled ? 'checked' : '' ?> data-drink-toggle>
              <?= e(staffT("បើកជម្រើសទំហំ ស្ករ ទឹកកក និង Topping")) ?>
            </label>
            <div class="drink-option-fields" <?= $drinkEnabled ? '' : 'hidden' ?> data-drink-fields>
              <p class="modal-hint"><?= e(staffT("តម្លៃ M ប្រើតម្លៃដើម។ កំណត់ថ្លៃបន្ថែម ឬបន្ថយសម្រាប់ S/L និង Topping តាមតម្លៃហាង។")) ?></p>
              <div class="drink-price-grid">
                <label><?= e(staffT("ទំហំ S (កែតម្លៃ $)")) ?>
                  <input class="form-control" type="number" step="0.01" name="small_delta" value="<?= e(is_string($smallDelta) ? $smallDelta : '0') ?>">
                </label>
                <label><?= e(staffT("ទំហំ L (កែតម្លៃ $)")) ?>
                  <input class="form-control" type="number" step="0.01" name="large_delta" value="<?= e(is_string($largeDelta) ? $largeDelta : '0') ?>">
                </label>
              </div>
              <div class="drink-toppings">
                <?php foreach (toppingCatalog() as $key => $label):
                    $toppingActive = $editingOptions ? isset($_POST['topping_enabled'][$key]) : isset($optionConfig['toppings'][$key]);
                    $toppingPrice = $editingOptions ? ($_POST['topping_price'][$key] ?? '0') : (string)(($optionConfig['toppings'][$key] ?? 0) / 100);
                ?>
                  <label class="drink-topping-row">
                    <span><input type="checkbox" class="form-check-input" name="topping_enabled[<?= e($key) ?>]" value="1" <?= $toppingActive ? 'checked' : '' ?>> <?= e($label['km']) ?> (<?= e($label['en']) ?>)</span>
                    <input class="form-control" aria-label="<?= e($label['en']) ?> price" type="number" min="0" step="0.01" name="topping_price[<?= e($key) ?>]" value="<?= e(is_string($toppingPrice) ? $toppingPrice : '0') ?>">
                  </label>
                <?php endforeach; ?>
              </div>
            </div>
          </fieldset>
          <div class="admin-modal-footer"><button type="button" class="btn btn-outline-secondary modal-secondary" data-modal-close data-ui-icon="x"><?= e(staffT("បោះបង់")) ?></button><button type="submit" class="btn btn-primary" style="width:auto; padding:11px 22px;" data-ui-icon="save"><?= e(staffT("រក្សាទុកមុខទំនិញ")) ?></button></div>
        </form>
          </div>
        </dialog>

      <!-- Menu List -->
      <div class="panel-card detail-list-panel">
        <div style="overflow-x:auto;">
          <table class="table align-middle data-table detail-table menu-detail-table">
            <thead>
              <tr>
                <th><?= e(staffT("រូបភាព")) ?></th>
                <th><?= e(staffT("ឈ្មោះ")) ?></th>
                <th><?= e(staffT("ប្រភេទ")) ?></th>
                <th><?= e(staffT("តម្លៃ")) ?></th>
                <th><?= e(staffT("ស្ថានភាព")) ?></th>
                <th><?= e(staffT("សកម្មភាព")) ?></th>
                <th class="row-chevron" aria-label="<?= e(staffT("ព័ត៌មានលម្អិត")) ?>"></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($items as $it):
                  $imgSrc = $it['image_url'] ?: 'https://images.unsplash.com/photo-1509042239860-f550ce710b93?auto=format&fit=crop&w=120&q=60';
                  if (strpos($imgSrc, 'http') !== 0) {
                      $imgSrc = '../' . ltrim($imgSrc, '/');
                  }
                  $detail = [
                      'heading' => staffT('ព័ត៌មានមុខទំនិញ'),
                      'title' => staffName($it['name_km'], $it['name_en']),
                      'subtitle' => $it['name_en'],
                      'image' => $imgSrc,
                      'badge' => $it['is_available'] ? staffT('មានលក់') : staffT('អស់ស្តុក'),
                      'tone' => $it['is_available'] ? 'success' : 'danger',
                      'fields' => [
                          [staffT('ប្រភេទ'), staffName($it['category_name'], $it['category_name_en'])],
                          [staffT('តម្លៃ'), formatPrice($it['price'])],
                          [staffT('ពេញនិយម'), $it['is_popular'] ? staffT('បាទ/ចាស') : staffT('ទេ')],
                          [staffT('ជម្រើសភេសជ្ជៈ'), customizationConfig($it['customization_json']) ? staffT('បានបើក') : staffT('បានបិទ')],
                          [staffT('បានបង្កើត'), $it['created_at']],
                      ],
                      'notes' => [
                          [staffT('ការពិពណ៌នា (ខ្មែរ)'), $it['description_km']],
                          [staffT('ការពិពណ៌នា (អង់គ្លេស)'), $it['description_en']],
                      ],
                  ];
              ?>
                <tr class="detail-row" data-row-detail="<?= e(json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) ?>">
                  <td class="row-image">
                    <img src="<?= e($imgSrc) ?>" alt="" style="width:48px; height:48px; object-fit:cover; border-radius:10px;">
                  </td>
                  <td class="row-primary">
                    <strong><?= e(staffName($it['name_km'], $it['name_en'])) ?></strong>
                    <?php if (!empty($it['badge_type']) && isset($badgeOptions[$it['badge_type']])): ?>
                      <span class="badge bg-warning text-dark" style="margin-left:4px;font-size:11px"><?= e($badgeOptions[$it['badge_type']]) ?></span>
                    <?php endif; ?>
                    <?php $subName = staffLanguage() === 'en' ? (string)$it['name_km'] : (string)$it['name_en']; ?>
                    <?php if ($subName !== '' && $subName !== staffName($it['name_km'], $it['name_en'])): ?>
                      <div style="font-size:12px; color:var(--muted);"><?= e($subName) ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="row-secondary"><?= e(staffName($it['category_name'], $it['category_name_en'])) ?></td>
                  <td class="row-price" style="font-weight:700;"><?= formatPrice($it['price']) ?></td>
                  <td class="row-state">
                    <form method="POST" style="display:inline-flex;margin:0" data-confirm="<?= e(staffT("ប្ដូរស្ថានភាពមុខទំនិញនេះ?")) ?>">
                      <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                      <input type="hidden" name="action" value="toggle_avail">
                      <input type="hidden" name="available" value="<?= 1 - (int)$it['is_available'] ?>">
                      <input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
                      <button type="submit" class="admin-pill <?= $it['is_available'] ? 'is-success' : 'is-danger' ?>">
                        <?= $it['is_available'] ? staffT('មានលក់') : staffT('អស់ស្តុក') ?>
                      </button>
                    </form>
                  </td>
                  <td class="row-actions">
                    <div class="row-actions-inline">
                      <a class="edit-link" href="?edit=<?= (int)$it['id'] ?>" data-ui-icon="pencil"><?= e(staffT("កែប្រែ")) ?></a>
                      <form method="POST" data-confirm="<?= e(staffT("លុបមុខទំនិញនេះ?")) ?>">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="action" value="delete_item">
                        <input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
                        <button type="submit" class="btn-icon act-danger" data-ui-icon="trash-2"><?= e(staffT("លុប")) ?></button>
                      </form>
                    </div>
                  </td>
                  <td class="row-chevron"><button type="button" class="detail-trigger" data-row-open aria-label="<?= e(staffT("មើលព័ត៌មានលម្អិត")) ?>" data-ui-icon="chevron-right"></button></td>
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
