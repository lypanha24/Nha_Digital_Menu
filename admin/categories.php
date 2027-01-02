<?php
declare(strict_types=1);
require __DIR__ . '/_manage.php';

manage('categories', function (string $action, int $id, array $row) {

    if ($id && $action === 'toggle_active') {
        queryAdmin('UPDATE categories SET is_active=? WHERE id=?', [numberField('active', 0, 1), $id]);
        return;
    }
    if ($id && $action === 'delete_category') {
        $stmt = queryAdmin('DELETE FROM categories WHERE id=? AND NOT EXISTS (SELECT 1 FROM menu_items WHERE category_id=?)', [$id, $id]);
        if (!$stmt->rowCount()) throw new DomainException(staffT('មិនអាចលុបប្រភេទដែលមានមុខទំនិញបានទេ។'));
        return;
    }
    if ($action !== 'add_category') throw new DomainException(staffT('សកម្មភាពមិនត្រឹមត្រូវ។'));
    $name = field('name_km', 100, true);
    $data = [$name, field('name_en', 100) ?: $name, categoryIconName(field('icon', 64)), numberField('sort_order', -2147483648, 2147483647), numberField('is_active', 0, 1)];
    if ($id) {
        queryAdmin('UPDATE categories SET name_km=?, name_en=?, icon=?, sort_order=?, is_active=? WHERE id=?', [...$data, $id]);
    } else {
        queryAdmin('INSERT INTO categories (name_km,name_en,icon,sort_order,is_active) VALUES (?,?,?,?,?)', $data);
    }
});

$categories = $pdo->query('SELECT c.*, (SELECT COUNT(*) FROM menu_items m WHERE m.category_id = c.id) AS item_count FROM categories c ORDER BY c.sort_order ASC, c.id ASC')->fetchAll();
?>
<!DOCTYPE html>
<html lang="km">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e(staffT("ប្រភេទមុខទំនិញ —")) ?> <?= e(shopName()) ?></title>
  <?php include __DIR__ . '/_styles.php'; ?>
  <script src="../assets/js/category-icon-picker.js?v=<?= filemtime(dirname(__DIR__).'/assets/js/category-icon-picker.js') ?>" defer></script>
</head>
<body class="admin-app">
  <?php include __DIR__ . "/_toolbar.php"; ?>
<div class="admin-layout">
    <?php include __DIR__ . '/_sidebar.php'; ?>

    <main class="admin-content">

      <header class="admin-page-head no-print">
        <div class="admin-page-head-left">
          <div class="admin-page-title-row">
            <h1><?= e(staffT("គ្រប់គ្រងប្រភេទមុខទំនិញ")) ?></h1>
            <span class="admin-count-pill"><?= count($categories) ?> <?= e(staffL("ប្រភេទ", "categories")) ?></span>
          </div>
          <p class="admin-page-sub"><?= e(staffL("បន្ថែម រៀបលំដាប់ ឬ បិទ/បើកប្រភេទមុខទំនិញទាំងអស់ក្នុងម៉ឺនុយ", "Organize, reorder, and toggle menu categories in one click")) ?></p>
        </div>
        <div class="admin-page-actions">
          <a class="btn btn-primary modal-add" href="categories?new=1" data-modal-open data-ui-icon="plus"><?= e(staffT("បន្ថែមប្រភេទ")) ?></a>
          <a class="btn btn-outline-primary" href="report-export?type=categories_list" data-ui-icon="download"><?= e(staffL("Export ប្រភេទ (.CSV)", "Export (.CSV)")) ?></a>
        </div>
      </header>

      <?php if ($flash !== ''): ?>
        <div class="alert no-print <?= $flashType === 'error' ? 'alert-danger' : 'alert-success' ?>" data-admin-notice="<?= e($flashType) ?>" role="status">
          <?= e($flash) ?>
        </div>
      <?php endif; ?>
        <dialog class="admin-modal " id="admin-editor" aria-labelledby="editor-title"
          data-auto-open="<?= ($_SERVER['REQUEST_METHOD'] === 'GET' && ($editing || isset($_GET['new']))) || ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_category') ? '1' : '0' ?>"
          data-reset-url="categories" data-editing="<?= $editing || $_SERVER['REQUEST_METHOD'] === 'POST' ? '1' : '0' ?>">
          <header class="admin-modal-header">
            <h2 id="editor-title" tabindex="-1" autofocus><?= $editing ? staffT('កែប្រែប្រភេទ') : staffT('បន្ថែមប្រភេទ') ?></h2>
            <button type="button" class="btn-close modal-close" data-modal-close aria-label="<?= e(staffT("បិទ")) ?>" data-ui-icon="x"></button>
          </header>
          <div class="admin-modal-body">
            <?php if ($flash && $_SERVER['REQUEST_METHOD'] === 'POST'): ?>
              <p class="modal-error" data-modal-inline-error role="alert"><?= e($flash) ?></p>
            <?php endif; ?>

            <form class="admin-modal-form" method="POST">
          <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
          <input type="hidden" name="action" value="add_category">
          <input type="hidden" name="id" value="<?= valueOf('id','0') ?>">
          <div>
            <label style="font-size:12.5px; font-weight:600;"><?= e(staffT("ឈ្មោះខ្មែរ *")) ?></label>
            <input type="text" name="name_km" value="<?= valueOf('name_km', '') ?>" class="note-input" required placeholder="<?= e(staffT("ឧ. ភេសជ្ជៈពិសេស")) ?>">
          </div>
          <div>
            <label style="font-size:12.5px; font-weight:600;"><?= e(staffT("ឈ្មោះអង់គ្លេស")) ?></label>
            <input type="text" name="name_en" value="<?= valueOf('name_en', '') ?>" class="note-input" placeholder="Special Drinks">
          </div>
          <?php $selectedIcon = categoryIconName(html_entity_decode(valueOf('icon','cup-soda'), ENT_QUOTES, 'UTF-8')); ?>
          <div class="category-icon-picker" data-icon-picker>
            <label for="category-icon-trigger"><?= e(staffL('រូបតំណាង', 'Category icon')) ?></label>
            <input type="hidden" id="category-icon-value" name="icon" value="<?= e($selectedIcon) ?>">
            <button type="button" id="category-icon-trigger" class="icon-picker-preview" data-icon-picker-toggle aria-expanded="false" aria-controls="category-icon-panel">
              <span class="icon-picker-preview-icon" data-icon-preview><?= categoryIconSvg($selectedIcon) ?></span>
              <span class="icon-picker-preview-text"><strong data-icon-preview-label><?= e(categoryIconLabel($selectedIcon)) ?></strong><small data-icon-preview-name><?= e($selectedIcon) ?></small></span>
              <span class="icon-picker-choose"><?= e(staffL('ជ្រើស Icon', 'Choose icon')) ?><span data-ui-icon="chevron-right" aria-hidden="true"></span></span>
            </button>
            <section class="icon-picker-panel" id="category-icon-panel" hidden>
              <div class="icon-picker-search">
                <span data-ui-icon="search" aria-hidden="true"></span>
                <input type="search" id="category-icon-search" data-icon-search placeholder="<?= e(staffL('ស្វែងរក Icon...', 'Search Lucide icons...')) ?>" aria-label="<?= e(staffL('ស្វែងរក Icon', 'Search icons')) ?>" autocomplete="off">
                <button type="button" class="icon-picker-clear" data-icon-search-clear data-ui-icon="x" aria-label="<?= e(staffL('សម្អាតការស្វែងរក', 'Clear search')) ?>" hidden></button>
              </div>
              <div class="icon-picker-groups">
                <label for="category-icon-group"><?= e(staffL('ក្រុម Icon', 'Icon group')) ?></label>
                <select id="category-icon-group" data-icon-group class="form-select" aria-label="<?= e(staffL('ក្រុម Icon', 'Icon group')) ?>">
                  <option value="all"><?= e(staffL('ក្រុមទាំងអស់', 'All groups')) ?> (<?= count(categoryIconCatalog()['icons']) ?>)</option>
                  <?php foreach (categoryIconCatalog()['groups'] as $group => $metadata): ?>
                    <option value="<?= e($group) ?>"><?= e(staffL($metadata['khmer'], $metadata['title'])) ?> (<?= (int)$metadata['count'] ?>)</option>
                  <?php endforeach; ?>
                </select>
                <div class="icon-picker-quick-groups" role="group" aria-label="<?= e(staffL('ក្រុមពេញនិយម', 'Popular groups')) ?>">
                  <button type="button" data-icon-quick-group="all" aria-pressed="true"><?= e(staffL('ទាំងអស់','All')) ?></button>
                  <button type="button" data-icon-quick-group="food-beverage" aria-pressed="false" data-ui-icon="utensils"><?= e(staffL('អាហារ និងភេសជ្ជៈ','Food & drinks')) ?></button>
                  <button type="button" data-icon-quick-group="shopping" aria-pressed="false" data-ui-icon="shopping-cart"><?= e(staffL('ការទិញទំនិញ','Shopping')) ?></button>
                  <button type="button" data-icon-quick-group="nature" aria-pressed="false"><?= e(staffL('ធម្មជាតិ','Nature')) ?></button>
                </div>
              </div>
              <div class="icon-picker-count" role="status" aria-live="polite"><span data-icon-count>0</span> <?= e(staffL('រូបតំណាង', 'icons')) ?><span class="icon-picker-status" data-icon-status></span></div>
              <div class="icon-picker-results" data-icon-results>
                <div class="icon-picker-grid" data-icon-grid></div>
                <button type="button" class="icon-picker-more btn btn-outline-secondary" data-icon-more hidden><?= e(staffL('បង្ហាញបន្ថែម', 'Load more')) ?></button>
              </div>
              <p class="icon-picker-empty" data-icon-empty hidden><?= e(staffL('រកមិនឃើញ Icon ទេ។ សូមសាកពាក្យផ្សេង។', 'No icons found. Try another search.')) ?></p>
            </section>
          </div>
          <div>
            <label style="font-size:12.5px; font-weight:600;"><?= e(staffT("លេខរៀង")) ?></label>
            <input type="number" name="sort_order" value="<?= valueOf('sort_order', '1') ?>" class="note-input">
          </div>
          <label><?= e(staffT("ស្ថានភាព")) ?>
            <select class="note-input form-select" name="is_active">
              <option value="1"><?= e(staffT("បង្ហាញ")) ?></option>
              <option value="0" <?= valueOf('is_active','1') === '0' ? 'selected' : '' ?>><?= e(staffT("លាក់")) ?></option>
            </select>
          </label>
          <div class="admin-modal-footer"><button type="button" class="btn btn-outline-secondary modal-secondary" data-modal-close data-ui-icon="x"><?= e(staffT("បោះបង់")) ?></button><button type="submit" class="btn btn-primary" style="padding:11px 16px;" data-ui-icon="save"><?= $editing ? staffT('រក្សាទុក') : staffT('បន្ថែម') ?></button></div>
        </form>
          </div>
        </dialog>

      <div class="panel-card detail-list-panel">
        <table class="table align-middle data-table detail-table category-detail-table">
          <thead>
            <tr>
              <th>Icon</th>
              <th><?= e(staffT("ឈ្មោះខ្មែរ")) ?></th>
              <th><?= e(staffT("ឈ្មោះអង់គ្លេស")) ?></th>
              <th><?= e(staffT("លេខរៀង")) ?></th>
              <th><?= e(staffT("ស្ថានភាព")) ?></th>
              <th><?= e(staffT("សកម្មភាព")) ?></th>
                <th class="row-chevron" aria-label="<?= e(staffT("ព័ត៌មានលម្អិត")) ?>"></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($categories as $cat):
                $detail = [
                    'heading' => staffT('ព័ត៌មានប្រភេទ'),
                    'title' => staffName($cat['name_km'], $cat['name_en']),
                    'subtitle' => $cat['name_en'],
                    'icon' => categoryIconName($cat['icon']),
                    'badge' => $cat['is_active'] ? staffT('កំពុងបង្ហាញ') : staffT('បានលាក់'),
                    'tone' => $cat['is_active'] ? 'success' : 'neutral',
                    'fields' => [
                        [staffT('លេខរៀង'), (int)$cat['sort_order']],
                        [staffT('ចំនួនមុខទំនិញ'), (int)$cat['item_count']],
                    ],
                ];
            ?>
              <tr class="detail-row" data-row-detail="<?= e(json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) ?>">
                <td class="row-image"><?= categoryIconSvg($cat['icon']) ?></td>
                <td class="row-primary"><strong><?= e($cat['name_km']) ?></strong> <small style="color:var(--admin-muted,#64748b)">(<?= (int)$cat['item_count'] ?>)</small></td>
                <td class="row-secondary"><?= e($cat['name_en']) ?></td>
                <td class="row-meta"><?= (int)$cat['sort_order'] ?></td>
                <td class="row-state">
                  <form method="POST" style="display:inline-flex;margin:0" data-confirm="<?= e(staffL('ប្ដូរស្ថានភាពបង្ហាញ/លាក់ប្រភេទនេះ?', 'Toggle visibility for this category?')) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                    <input type="hidden" name="action" value="toggle_active">
                    <input type="hidden" name="id" value="<?= (int)$cat['id'] ?>">
                    <input type="hidden" name="active" value="<?= $cat['is_active'] ? 0 : 1 ?>">
                    <button type="submit" class="admin-pill <?= $cat['is_active'] ? 'is-success' : 'is-danger' ?>" title="<?= e(staffL('ចុចដើម្បីបិទ ឬ បើក', 'Click to toggle')) ?>">
                      <?= $cat['is_active'] ? e(staffT('កំពុងបង្ហាញ')) : e(staffT('បានលាក់')) ?>
                    </button>
                  </form>
                </td>
                <td class="row-actions">
                  <div class="row-actions-inline">
                    <a class="edit-link" href="?edit=<?= (int)$cat['id'] ?>" data-ui-icon="pencil"><?= e(staffT("កែប្រែ")) ?></a>
                    <form method="POST" data-confirm="<?= e(staffT("លុបប្រភេទនេះ?")) ?>">
                      <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                      <input type="hidden" name="action" value="delete_category">
                      <input type="hidden" name="id" value="<?= (int)$cat['id'] ?>">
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
    </main>
  </div>
</body>
</html>
