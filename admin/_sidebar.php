<?php
$currentPage = basename($_SERVER['PHP_SELF']);
$adminLinks = [
    ['dashboard', 'index.php', 'layout-dashboard', staffL('ផ្ទាំងគ្រប់គ្រង','Dashboard')],
    ['menu', 'menu.php', 'coffee', staffL('គ្រប់គ្រង Menu','Menu Management')],
    ['categories', 'categories.php', 'folder-tree', staffL('ប្រភេទមុខទំនិញ','Categories')],
    ['tables-qr', 'tables_qr.php', 'qr-code', staffL('តុ & QR Code','Tables & QR Code')],
    ['sales', 'sales.php', 'chart-no-axes-combined', staffL('របាយការណ៍លក់','Sales Report')],
    ['audit-log', 'audit_log.php', 'shield', staffL('កំណត់ត្រាសុវត្ថិភាព','Audit Log')],
    ['settings', 'settings.php', 'settings', staffL('ការកំណត់ប្រព័ន្ធ','System Settings')],
    ['backup', 'backup.php', 'database-backup', staffL('បម្រុងទុកទិន្នន័យ','Database Backup')],
    ['users', 'users.php', 'users-round', staffL('គ្រប់គ្រងគណនី','User Management')],
];
?>
<aside class="admin-sidebar no-print" id="admin-sidebar" aria-label="<?= e(staffL('ការគ្រប់គ្រងហាង','Store management')) ?>">
  <div class="admin-sidebar-heading">
    <div class="admin-sidebar-title"><?= e(staffL('ការគ្រប់គ្រងហាង', 'Store management')) ?></div>
    <button type="button" class="admin-sidebar-close" data-admin-sidebar-close aria-label="<?= e(staffL('បិទ Sidebar','Close sidebar')) ?>"><?= staffIcon("x") ?></button>
  </div>
  <?php foreach ($adminLinks as [$url, $script, $icon, $label]): ?>
    <a href="<?= e($url) ?>" class="admin-nav-link<?= $currentPage === $script ? ' active' : '' ?>" <?= $currentPage === $script ? 'aria-current="page"' : '' ?> aria-label="<?= e($label) ?>"><span class="admin-nav-icon" aria-hidden="true"><?= staffIcon($icon) ?></span><span class="admin-nav-label"><?= e($label) ?></span></a>
  <?php endforeach; ?>
  <div class="admin-sidebar-footer">
    <a href="tables-qr#qr-list" class="admin-nav-link" aria-label="<?= e(staffL('មើល Menu តាម QR','View QR Menu')) ?>" ><span class="admin-nav-icon" aria-hidden="true"><?= staffIcon("utensils") ?></span><span class="admin-nav-label"><?= e(staffL('មើល Menu តាម QR','View QR Menu')) ?></span></a>
  </div>
</aside>
<div class="admin-sidebar-overlay no-print" data-admin-sidebar-overlay hidden></div>
