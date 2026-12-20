<?php
$cashierPage = basename($_SERVER['PHP_SELF']);
$assetRoot = dirname(__DIR__) . '/assets/';
?>
<link rel="icon" href="<?= e(brandIconUrl('../')) ?>">
<link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime($assetRoot . 'css/style.css') ?>">
<link rel="stylesheet" href="../assets/vendor/sweetalert2/sweetalert2-11.26.28.min.css">
<link rel="stylesheet" href="../assets/css/cashier.css?v=<?= filemtime($assetRoot . 'css/cashier.css') ?>">
<script src="../assets/vendor/sweetalert2/sweetalert2-11.26.28.min.js" defer></script>

<?php require_once __DIR__ . '/../config/staff_alerts_view.php'; staffAlertAssets(); ?>

<?php shopThemeAssets('../'); ?>
