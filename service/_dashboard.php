<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
$kitchen = ($mode ?? 'service') === 'kitchen';
requireServiceAuth(false, false, $kitchen ? 'kitchen' : 'service');
header('Cache-Control: no-store');
$assets = dirname(__DIR__) . '/assets/';
$title = $kitchen ? staffL('ផ្ទាំងផ្ទះបាយ','Kitchen Display') : staffL('ផ្ទាំងសេវាកម្ម','Service Dashboard');
?>
<!DOCTYPE html>
<html lang="km">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?> — <?= e(shopName()) ?></title>
  <link rel="icon" href="<?= e(brandIconUrl('../')) ?>">
  <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime($assets . 'css/style.css') ?>">
  <link rel="stylesheet" href="../assets/css/service-dashboard.css?v=<?= filemtime($assets . 'css/service-dashboard.css') ?>">
  <link rel="stylesheet" href="../assets/vendor/sweetalert2/sweetalert2-11.26.28.min.css">
  <script src="../assets/vendor/sweetalert2/sweetalert2-11.26.28.min.js" defer></script>
  <?php require_once __DIR__ . '/../config/staff_alerts_view.php'; staffAlertAssets($kitchen ? 'kitchen' : 'service'); ?>
  <?php shopThemeAssets('../', false, true); ?>
</head>
<body class="service-mode service-app <?= $kitchen ? 'kitchen-mode' : '' ?>">
<?php $staffWorkspace = $kitchen ? 'kitchen' : 'service'; include __DIR__ . '/../config/staff_header.php'; ?>
<main class="service-main">
  <div class="service-heading">
    <div><h1><?= e($title) ?></h1><p><?= $kitchen ? staffT('រៀបចំម្ហូប និងភេសជ្ជៈតាមលំដាប់កម្ម៉ង់') : staffT('គ្រប់គ្រងតុ កម្ម៉ង់ និងសំណើភ្ញៀវ') ?></p></div>
    <div class="service-controls">
      <div class="connection-pill" id="connectionStatus" data-state="connecting" role="status"><i></i><span id="connectionLabel"><?= e(staffT("កំពុងភ្ជាប់...")) ?></span><time id="serverClock">--:--:--</time></div>
      <?php if (!$kitchen): ?>
      <button type="button" class="service-control service-control-primary" id="takeOrderBtn" data-ui-icon="plus"><?= e(staffT("កម្ម៉ង់ឱ្យតុ")) ?></button>
      <?php endif; ?>
      <button type="button" class="service-control" id="menuAvailBtn" data-ui-icon="coffee"><?= e(staffT("បិទ/បើកមុខទំនិញ")) ?></button>
      <button type="button" class="service-control" id="soundToggleBtn" aria-pressed="false" data-ui-icon="volume-x"><?= e(staffT("បើកសំឡេង")) ?></button>
      <button type="button" class="service-control" id="testSoundBtn" data-ui-icon="play"><?= e(staffT("សាកសំឡេង")) ?></button>
      <button type="button" class="service-control" id="refreshBtn" data-ui-icon="refresh-cw"><?= e(staffL("ធ្វើបច្ចុប្បន្នភាព", "Refresh")) ?></button>
    </div>
  </div>
  <div id="offlineBanner" class="offline-banner" role="alert" hidden><?= e(staffT("បាត់ការតភ្ជាប់ Server។ កំពុងព្យាយាមភ្ជាប់ម្ដងទៀត។ ទិន្នន័យខាងក្រោមជាព័ត៌មានចុងក្រោយដែលបានទទួល។")) ?></div>
  <div id="soundBanner" class="sound-banner" role="status" hidden><?= e(staffT("មានកម្ម៉ង់ ឬសំណើកំពុងរង់ចាំ។ សូមចុចបើកសំឡេងដើម្បីទទួលការជូនដំណឹង។")) ?></div>

  <?php if (!$kitchen): ?>
  <section class="service-metrics" id="serviceMetrics" aria-label="<?= e(staffT("ស្ថានភាពសរុប")) ?>">
    <button type="button" class="service-metric metric-btn" data-floor-filter="free" aria-pressed="false"><span><?= e(staffT("តុទំនេរ")) ?></span><strong id="countFreeTables">—</strong><small class="metric-free">● Available</small></button>
    <button type="button" class="service-metric metric-btn" data-floor-filter="occupied" aria-pressed="false"><span><?= e(staffT("តុកំពុងប្រើ")) ?></span><strong id="countOccupiedTables">—</strong><small class="metric-busy">● Occupied</small></button>
    <button type="button" class="service-metric metric-btn" data-floor-filter="pending" aria-pressed="false"><span><?= e(staffT("កម្ម៉ង់រង់ចាំ")) ?></span><strong id="metricPending">—</strong><small class="metric-pending">● Pending</small></button>
    <button type="button" class="service-metric metric-btn" data-floor-filter="alert" aria-pressed="false"><span><?= e(staffT("សំណើភ្ញៀវ")) ?></span><strong id="metricAlerts">—</strong><small class="metric-alert">● Service requests</small></button>
  </section>

  <section id="alertsSection" class="service-section" hidden>
    <div class="section-heading"><h2><?= e(staffT("សំណើពីភ្ញៀវ")) ?></h2><span class="section-count" id="alertCount">0</span></div>
    <div class="alert-banner-list" id="alertsList"></div>
  </section>

  <div class="service-workspace" id="serviceWorkspace">
  <section class="service-section service-tables">
    <div class="section-heading">
      <h2><?= e(staffT("ស្ថានភាពតុ")) ?></h2>
      <div class="service-section-actions">
        <div class="table-view-switch" id="tableViewSwitch" role="group" aria-label="<?= e(staffT("របៀបមើលតុ")) ?>">
          <button type="button" class="active" data-table-view="3d" aria-pressed="true">3D</button>
          <button type="button" data-table-view="3d-full" aria-pressed="false">Full 3D</button>
          <button type="button" data-table-view="grid" aria-pressed="false">Grid</button>
        </div>
        <button type="button" class="service-control compact" id="showAllTables" aria-pressed="true" data-ui-icon="layout-dashboard"><?= e(staffT("មើលតុទាំងអស់")) ?></button>
      </div>
    </div>
    <div class="floor3d-shell" id="tableFloor3D">
      <div class="floor3d-bar">
        <div class="floor3d-legend">
          <span><i class="lg-dot lg-free"></i><?= e(staffT("ទំនេរ")) ?></span>
          <span><i class="lg-dot lg-busy"></i><?= e(staffT("កំពុងប្រើ")) ?></span>
          <span><i class="lg-dot lg-alert"></i><?= e(staffT("មានសំណើ/Order")) ?></span>
        </div>
        <div class="floor3d-bar-tools">
          <button type="button" class="floor3d-angle-btn" id="floor3dEditBtn" aria-pressed="false" title="<?= e(staffT("កែប្លង់ហាង 3D")) ?>">✎ <?= e(staffT("កែប្លង់")) ?></button>
          <button type="button" class="floor3d-angle-btn" id="floor3dAngleBtn" aria-pressed="true">3D</button>
          <button type="button" class="floor3d-angle-btn" id="floor3dExpandBtn" aria-pressed="false" title="<?= e(staffT("ពង្រីកពេញអេក្រង់")) ?>">⛶ Full</button>
        </div>
      </div>

      <div class="floor3d-floors-bar" id="floor3dFloorsBar" hidden></div>

      <div class="floor3d-editor" id="floor3dEditor" hidden>
        <div class="floor3d-editor-row">
          <span class="floor3d-editor-label"><?= e(staffT("កម្រាលហាង")) ?>:</span>
          <div class="floor3d-theme-picks" id="floor3dThemePicks">
            <button type="button" data-floor-theme="wood" class="active"><i class="th-swatch sw-wood"></i><?= e(staffT("Seoul Oak")) ?></button>
            <button type="button" data-floor-theme="marble"><i class="th-swatch sw-marble"></i><?= e(staffT("Cloud Cream")) ?></button>
            <button type="button" data-floor-theme="slate"><i class="th-swatch sw-slate"></i><?= e(staffT("Cyber Neon")) ?></button>
            <button type="button" data-floor-theme="terrazzo"><i class="th-swatch sw-terrazzo"></i><?= e(staffT("Pastel Tile")) ?></button>
          </div>
        </div>
        <div class="floor3d-editor-row">
          <span class="floor3d-editor-label"><?= e(staffT("បន្ថែមវត្ថុ")) ?>:</span>
          <div class="floor3d-add-picks" id="floor3dAddPicks">
            <button type="button" data-add-fixture="bar">☕ Bar</button>
            <button type="button" data-add-fixture="entrance">🚪 <?= e(staffT("ច្រកចូល")) ?></button>
            <button type="button" data-add-fixture="plant">🪴 <?= e(staffT("ដើមឈើ")) ?></button>
            <button type="button" data-add-fixture="window">🪟 <?= e(staffT("បង្អួច")) ?></button>
            <button type="button" data-add-fixture="cashier">💳 Cashier</button>
            <button type="button" data-add-fixture="zone">🏷️ <?= e(staffT("តំបន់")) ?></button>
          </div>
          <div class="floor3d-editor-actions">
            <button type="button" class="floor3d-act-btn" id="floor3dUndoBtn" disabled title="Ctrl+Z">↶ <?= e(staffT("ត្រឡប់វិញ")) ?></button>
            <button type="button" class="floor3d-act-btn" id="floor3dResetBtn"><?= e(staffT("លំនាំដើម")) ?></button>
            <button type="button" class="floor3d-act-btn" id="floor3dCancelBtn"><?= e(staffT("បោះបង់")) ?></button>
            <button type="button" class="floor3d-act-btn primary" id="floor3dSaveBtn">✓ <?= e(staffT("រក្សាទុកប្លង់")) ?></button>
          </div>
        </div>
      </div>

      <div class="floor3d-body" id="floor3dBody">
        <div class="floor3d-stage">
          <div class="lsp-scene" id="floor3dScene">
            <canvas id="floor3dGlCanvas" aria-label="<?= e(staffT("ស្ថានភាពតុ")) ?>"></canvas>
            <div id="floor3dLabels" class="lsp-table-labels"></div>
          </div>
          <div class="lsp-camera-bar" id="floor3dCameraBar">
            <div class="lsp-scene-tools" role="group" aria-label="<?= e(staffT("គ្រប់គ្រងកាមេរ៉ា 3D")) ?>">
              <button type="button" id="camRotLeft" title="<?= e(staffT("បង្វិលឆ្វេង")) ?>" aria-label="<?= e(staffT("បង្វិលឆ្វេង")) ?>">↶</button>
              <button type="button" id="camRotRight" title="<?= e(staffT("បង្វិលស្ដាំ")) ?>" aria-label="<?= e(staffT("បង្វិលស្ដាំ")) ?>">↷</button>
              <button type="button" id="camTiltUp" title="<?= e(staffT("មើលពីលើ")) ?>" aria-label="<?= e(staffT("មើលពីលើ")) ?>">↑</button>
              <button type="button" id="camTiltDown" title="<?= e(staffT("មើលទាប")) ?>" aria-label="<?= e(staffT("មើលទាប")) ?>">↓</button>
              <span class="lsp-tool-sep"></span>
              <button type="button" id="camZoomOut" title="<?= e(staffT("បង្រួម")) ?>" aria-label="<?= e(staffT("បង្រួម")) ?>">−</button>
              <button type="button" id="camZoomIn" title="<?= e(staffT("ពង្រីក")) ?>" aria-label="<?= e(staffT("ពង្រីក")) ?>">+</button>
              <button type="button" id="camReset" title="<?= e(staffT("កំណត់កាមេរ៉ាដើម")) ?>" aria-label="<?= e(staffT("កំណត់កាមេរ៉ាដើម")) ?>">⌂</button>
            </div>
            <span class="lsp-scene-hint" id="floor3dSceneHint"><?= e(staffT("អូសដើម្បីបង្វិល 360° · រំកិលកង់ Mouse ដើម្បីពង្រីក")) ?></span>
          </div>
        </div>
        <aside class="lsp-side-detail" id="floor3dSideDetail" aria-live="polite" hidden></aside>
      </div>
      <div class="floor3d-dock" id="floor3dDock">
        <p class="floor3d-hint"><?= e(staffT("ចុចលើតុ 3D ដើម្បីមើល Order ឬកម្ម៉ង់ជូនភ្ញៀវ")) ?></p>
      </div>
    </div>
    <div class="table-board" id="tableBoard" hidden><p class="service-empty"><?= e(staffT("កំពុងទាញទិន្នន័យ...")) ?></p></div>
  </section>

  <section class="service-section service-orders">
    <div class="section-heading"><h2 id="ordersHeading"><?= e(staffT("កម្ម៉ង់តាមតុ")) ?></h2><div class="service-section-actions"><button type="button" class="service-control compact" id="clearTableFilter" hidden data-ui-icon="filter-x"><?= e(staffT("លុបការច្រោះតុ")) ?></button><span class="section-count" id="countAll">0</span></div></div>
    <div class="service-filters" id="filterTabs" aria-label="<?= e(staffT("ច្រោះស្ថានភាពកម្ម៉ង់")) ?>">
      <button class="service-filter active" type="button" data-filter="ALL" aria-pressed="true" data-ui-icon="list-filter"><?= e(staffT("ទាំងអស់")) ?></button>
      <button class="service-filter" type="button" data-filter="PENDING" aria-pressed="false" data-ui-icon="clock"><?= e(staffT("ថ្មី")) ?> <span id="countPending">0</span></button>
      <button class="service-filter" type="button" data-filter="PREPARING" aria-pressed="false" data-ui-icon="chef-hat"><?= e(staffT("កំពុងរៀបចំ")) ?> <span id="countPreparing">0</span></button>
      <button class="service-filter" type="button" data-filter="READY" aria-pressed="false" data-ui-icon="circle-check"><?= e(staffT("រួចរាល់")) ?> <span id="countReady">0</span></button>
      <button class="service-filter" type="button" data-filter="SERVED" aria-pressed="false" data-ui-icon="check"><?= e(staffT("បានបម្រើ")) ?> <span id="countServed">0</span></button>
    </div>
    <div class="grouped-orders" id="ordersBoard"><p class="service-empty"><?= e(staffT("កំពុងទាញទិន្នន័យ...")) ?></p></div>
  </section>
  </div>
  <?php else: ?>
  <section class="kitchen-board" id="kitchenBoard" aria-label="Kitchen Display">
    <?php foreach (['PENDING'=>[staffT('កម្ម៉ង់ថ្មី'),'New orders'],'PREPARING'=>[staffT('កំពុងរៀបចំ'),'Preparing'],'READY'=>[staffT('រួចរាល់'),'Ready for service']] as $status=>$label): ?>
      <section class="kitchen-column column-<?= e($status) ?>">
        <div class="kitchen-column-head"><div><h2><?= e($label[0]) ?></h2><p><?= e($label[1]) ?></p></div><strong data-kitchen-count="<?= e($status) ?>">0</strong></div>
        <div class="kitchen-column-tickets" data-kitchen-column="<?= e($status) ?>"><p class="service-empty"><?= e(staffT("កំពុងទាញទិន្នន័យ...")) ?></p></div>
      </section>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>
</main>
<div class="service-toast" id="toast" role="status" hidden></div>

<dialog class="staff-modal" id="menuAvailModal" aria-labelledby="menuAvailTitle">
  <div class="staff-modal-head">
    <div><h2 id="menuAvailTitle"><?= e(staffT("បិទ/បើកមុខទំនិញ")) ?></h2><p><?= e(staffT("ចុចបិទភ្លាមៗពេលមុខទំនិញអស់បណ្ដោះអាសន្ន")) ?></p></div>
    <button type="button" class="staff-modal-close" data-close-modal="menuAvailModal" data-ui-icon="x" aria-label="<?= e(staffT("បិទ")) ?>"></button>
  </div>
  <div class="staff-modal-toolbar">
    <input type="search" id="availSearch" class="staff-modal-input" placeholder="<?= e(staffT("ស្វែងរកមុខទំនិញ...")) ?>" autocomplete="off">
    <div class="staff-modal-tabs" id="availFilterTabs">
      <button type="button" class="active" data-avail-filter="ALL"><?= e(staffT("ទាំងអស់")) ?></button>
      <button type="button" data-avail-filter="OUT"><?= e(staffT("អស់ស្តុក")) ?></button>
    </div>
  </div>
  <div class="staff-modal-body" id="availList"><p class="service-empty"><?= e(staffT("កំពុងទាញទិន្នន័យ...")) ?></p></div>
</dialog>

<?php if (!$kitchen): ?>
<dialog class="staff-modal staff-modal-wide" id="staffOrderModal" aria-labelledby="staffOrderTitle">
  <div class="staff-modal-head">
    <div><h2 id="staffOrderTitle"><?= e(staffT("កម្ម៉ង់ឱ្យតុ")) ?></h2><p><?= e(staffT("ជួយកត់ Order ជូនភ្ញៀវផ្ទាល់")) ?></p></div>
    <button type="button" class="staff-modal-close" data-close-modal="staffOrderModal" data-ui-icon="x" aria-label="<?= e(staffT("បិទ")) ?>"></button>
  </div>
  <div class="staff-modal-toolbar staff-order-toolbar">
    <label class="staff-table-picker"><span><?= e(staffT("តុ")) ?></span><select id="staffOrderTable" class="staff-modal-input"></select></label>
    <input type="search" id="staffOrderSearch" class="staff-modal-input" placeholder="<?= e(staffT("ស្វែងរកមុខទំនិញ...")) ?>" autocomplete="off">
  </div>
  <div class="staff-category-strip" id="staffOrderCategories"></div>
  <div class="staff-modal-body staff-order-body">
    <div class="staff-menu-list" id="staffOrderMenu"><p class="service-empty"><?= e(staffT("កំពុងទាញទិន្នន័យ...")) ?></p></div>
    <aside class="staff-cart-panel">
      <div class="staff-cart-head"><strong><?= e(staffT("បញ្ជីកម្ម៉ង់")) ?></strong><span id="staffCartCount">0</span></div>
      <div class="staff-cart-items" id="staffCartItems"><p class="service-empty"><?= e(staffT("មិនទាន់មានមុខទំនិញទេ")) ?></p></div>
      <div class="staff-order-extras">
        <label class="staff-takeaway-check"><input type="checkbox" id="staffOrderTakeaway"> <span><?= e(staffT("ខ្ចប់ទៅផ្ទះ (Takeaway)")) ?></span></label>
        <input type="text" id="staffOrderNote" class="staff-modal-input" maxlength="480" placeholder="<?= e(staffT("កំណត់ចំណាំ Order (ស្រេចចិត្ត)...")) ?>">
      </div>
    </aside>
  </div>
  <div class="staff-modal-foot">
    <div class="staff-order-total"><span><?= e(staffT("សរុប")) ?></span><strong id="staffCartTotal">$0.00</strong></div>
    <div class="staff-modal-foot-actions">
      <button type="button" class="service-control" data-close-modal="staffOrderModal"><?= e(staffT("បោះបង់")) ?></button>
      <button type="button" class="service-control service-control-primary" id="staffSubmitOrderBtn" disabled data-ui-icon="check"><?= e(staffT("បញ្ជូន Order")) ?></button>
    </div>
  </div>
</dialog>
<?php endif; ?>

<script>
window.SERVICE_CONFIG = <?= json_encode(['currency'=>APP_CURRENCY,'csrfToken'=>csrfToken(),'mode'=>$kitchen?'kitchen':'service'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<?php if (!$kitchen): ?>
<script src="../assets/js/floor3d-engine.js?v=<?= filemtime($assets . 'js/floor3d-engine.js') ?>" defer></script>
<?php endif; ?>
<script src="../assets/js/service.js?v=<?= filemtime($assets . 'js/service.js') ?>" defer></script>
</body>
</html>
