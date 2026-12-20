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
      <button type="button" class="service-control" id="soundToggleBtn" aria-pressed="false" data-ui-icon="volume-x"><?= e(staffT("បើកសំឡេង")) ?></button>
      <button type="button" class="service-control" id="testSoundBtn" data-ui-icon="play"><?= e(staffT("សាកសំឡេង")) ?></button>
      <button type="button" class="service-control" id="refreshBtn" data-ui-icon="refresh-cw"><?= e(staffL("ធ្វើបច្ចុប្បន្នភាព", "Refresh")) ?></button>
    </div>
  </div>
  <div id="offlineBanner" class="offline-banner" role="alert" hidden><?= e(staffT("បាត់ការតភ្ជាប់ Server។ កំពុងព្យាយាមភ្ជាប់ម្ដងទៀត។ ទិន្នន័យខាងក្រោមជាព័ត៌មានចុងក្រោយដែលបានទទួល។")) ?></div>
  <div id="soundBanner" class="sound-banner" role="status" hidden><?= e(staffT("មានកម្ម៉ង់ ឬសំណើកំពុងរង់ចាំ។ សូមចុចបើកសំឡេងដើម្បីទទួលការជូនដំណឹង។")) ?></div>

  <?php if (!$kitchen): ?>
  <section class="service-metrics" aria-label="<?= e(staffT("ស្ថានភាពសរុប")) ?>">
    <div class="service-metric"><span><?= e(staffT("តុទំនេរ")) ?></span><strong id="countFreeTables">—</strong><small class="metric-free">● Available</small></div>
    <div class="service-metric"><span><?= e(staffT("តុកំពុងប្រើ")) ?></span><strong id="countOccupiedTables">—</strong><small class="metric-busy">● Occupied</small></div>
    <div class="service-metric"><span><?= e(staffT("កម្ម៉ង់រង់ចាំ")) ?></span><strong id="metricPending">—</strong><small class="metric-pending">● Pending</small></div>
    <div class="service-metric"><span><?= e(staffT("សំណើភ្ញៀវ")) ?></span><strong id="metricAlerts">—</strong><small class="metric-alert">● Service requests</small></div>
  </section>

  <section id="alertsSection" class="service-section" hidden>
    <div class="section-heading"><h2><?= e(staffT("សំណើពីភ្ញៀវ")) ?></h2><span class="section-count" id="alertCount">0</span></div>
    <div class="alert-banner-list" id="alertsList"></div>
  </section>

  <div class="service-workspace">
  <section class="service-section service-tables">
    <div class="section-heading"><h2><?= e(staffT("ស្ថានភាពតុ")) ?></h2><button type="button" class="service-control compact" id="showAllTables" aria-pressed="true" data-ui-icon="layout-dashboard"><?= e(staffT("មើលតុទាំងអស់")) ?></button></div>
    <div class="table-board" id="tableBoard"><p class="service-empty"><?= e(staffT("កំពុងទាញទិន្នន័យ...")) ?></p></div>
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
<script>
window.SERVICE_CONFIG = <?= json_encode(['currency'=>APP_CURRENCY,'csrfToken'=>csrfToken(),'mode'=>$kitchen?'kitchen':'service'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<script src="../assets/js/service.js?v=<?= filemtime($assets . 'js/service.js') ?>" defer></script>
</body>
</html>
