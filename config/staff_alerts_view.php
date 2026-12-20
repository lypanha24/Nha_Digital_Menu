<?php
declare(strict_types=1);

function staffAlertAssets(string $mode = 'poll'): void
{
    if (empty($_SESSION['admin_id']) || !empty($_SESSION['must_change_password']) ||
        !in_array($_SESSION['admin_role'] ?? '', ['owner','staff'], true)) return;
    $assets = dirname(__DIR__) . '/assets/';
    ?>
    <link rel="stylesheet" href="../assets/css/staff-alerts.css?v=<?= filemtime($assets . 'css/staff-alerts.css') ?>">
    <script src="../assets/js/staff-alerts.js?v=<?= filemtime($assets . 'js/staff-alerts.js') ?>" data-alert-mode="<?= e($mode) ?>" defer></script>
    <?php
}
