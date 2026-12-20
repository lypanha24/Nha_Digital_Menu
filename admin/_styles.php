<?php
$assetPath = dirname(__DIR__) . '/assets/';
?>
<link rel="icon" href="<?= e(brandIconUrl('../')) ?>">
<link rel="apple-touch-icon" href="<?= e(brandIconUrl('../')) ?>">
<link rel="stylesheet" href="../assets/vendor/bootstrap/bootstrap-5.3.8.min.css">
<link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime($assetPath . 'css/style.css') ?>">
<link rel="stylesheet" href="../assets/vendor/sweetalert2/sweetalert2-11.26.28.min.css">
<link rel="stylesheet" href="../assets/css/admin-modern.css?v=<?= filemtime($assetPath . 'css/admin-modern.css') ?>">
<script src="../assets/vendor/sweetalert2/sweetalert2-11.26.28.min.js" defer></script>
<script src="../assets/js/admin-modals.js?v=<?= filemtime($assetPath . 'js/admin-modals.js') ?>" defer></script>
<script src="../assets/js/admin-details.js?v=<?= filemtime($assetPath . 'js/admin-details.js') ?>" defer></script>

<?php require_once __DIR__ . '/../config/staff_alerts_view.php'; staffAlertAssets(); ?>

<?php shopThemeAssets('../'); ?>

<script>(()=>{try{if(localStorage.getItem('sauber_admin_sidebar')==='collapsed')document.documentElement.dataset.adminSidebar='collapsed';}catch{}})();</script>
<script src="../assets/js/admin-sidebar.js?v=<?= filemtime($assetPath . 'js/admin-sidebar.js') ?>" defer></script>
