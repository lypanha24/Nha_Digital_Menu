<?php
$staffPages = [
    'service' => ['../service/dashboard', 'សេវាកម្ម', 'Service', 'concierge-bell'],
    'kitchen' => ['../service/kitchen', 'ផ្ទះបាយ', 'Kitchen', 'chef-hat'],
    'cashier' => ['../cashier/dashboard', 'គិតលុយ', 'Cashier', 'wallet'],
];
if (($_SESSION['admin_role'] ?? '') === 'owner') {
    $staffPages['sales'] = ['../admin/sales', 'ការលក់', 'Sales', 'chart-no-axes-combined'];
    $staffPages['admin'] = ['../admin/dashboard', 'អ្នកគ្រប់គ្រង', 'Admin', 'shield-check'];
}
?>
<header class="staff-workspace-header no-print">
  <div class="staff-workspace-brand">
    <?php if (!empty($showAdminSidebarToggle)): ?>
      <button type="button" class="admin-sidebar-toggle staff-mode-toggle" data-admin-sidebar-toggle aria-controls="admin-sidebar" aria-expanded="true" aria-label="<?= e(staffL('បង្រួម Sidebar','Collapse sidebar')) ?>" title="<?= e(staffL('បង្រួម Sidebar','Collapse sidebar')) ?>">
        <?= staffIcon('menu') ?>
      </button>
    <?php endif; ?>
    <img src="<?= e(brandIconUrl('../')) ?>" alt="" width="44" height="44">
    <div><strong><?= e(shopName()) ?></strong><span><?= e($_SESSION['admin_name'] ?? '') ?></span></div>
  </div>
  <nav class="staff-workspace-nav" aria-label="<?= e(staffT('ផ្នែកការងារ')) ?>">
    <?php foreach ($staffPages as $key => [$href, $km, $en, $icon]): ?>
      <a href="<?= e($href) ?>" <?= $key === $staffWorkspace ? 'aria-current="page"' : '' ?>><?= staffIcon($icon) ?><span><?= e(staffL($km, $en)) ?></span></a>
    <?php endforeach; ?>
  </nav>
  <div class="staff-workspace-actions">
    <button type="button" class="staff-mode-toggle" data-staff-mode-toggle aria-label="Toggle display mode"><?= staffIcon('moon','staff-mode-moon') ?><?= staffIcon('sun','staff-mode-sun') ?><span data-mode-label><?= e(staffL('របៀបងងឹត','Dark Mode')) ?></span></button>
    <button type="button" class="staff-mode-toggle" data-staff-lang-toggle><?= staffIcon('languages') ?><span data-lang-label>English</span></button>
    <a class="staff-workspace-link" href="../admin/password"><?= staffIcon("key-round") ?><?= e(staffT('ប្ដូរពាក្យសម្ងាត់')) ?></a>
    <form method="post" action="../admin/logout"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><button class="staff-workspace-link staff-sign-out" type="submit"><?= staffIcon("log-out") ?><?= e(staffT('ចាកចេញ')) ?></button></form>
  </div>
</header>
