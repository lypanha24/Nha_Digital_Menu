<?php
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<aside class="admin-sidebar no-print">
  <div style="display:flex; align-items:center; gap:10px; padding:6px 8px 16px; border-bottom:1px solid #333;">
    <div class="brand-logo" style="width:36px; height:36px; font-size:16px;">S</div>
    <div>
      <div style="font-weight:800; font-size:15px;">Sauber Admin</div>
      <div style="font-size:11px; color:#A8A29E;"><?= e($_SESSION['admin_name'] ?? 'Admin') ?></div>
    </div>
  </div>

  <a href="index.php" class="admin-nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>">📊 ផ្ទាំងគ្រប់គ្រង</a>
  <a href="menu.php" class="admin-nav-link <?= $currentPage === 'menu.php' ? 'active' : '' ?>">☕ គ្រប់គ្រង Menu</a>
  <a href="categories.php" class="admin-nav-link <?= $currentPage === 'categories.php' ? 'active' : '' ?>">📂 ប្រភេទមុខទំនិញ</a>
  <a href="tables_qr.php" class="admin-nav-link <?= $currentPage === 'tables_qr.php' ? 'active' : '' ?>">📱 តុ &amp; QR Code</a>

  <div style="margin-top:auto; padding-top:14px; border-top:1px solid #333; display:flex; flex-direction:column; gap:6px;">
    <a href="../service/index.php" target="_blank" class="admin-nav-link">🔔 បើក Service Alert</a>
    <a href="../index.php?table=T01" target="_blank" class="admin-nav-link">🍽️ មើល Menu ភ្ញៀវ</a>
    <a href="logout.php" class="admin-nav-link" style="color:#FCA5A5;">🚪 ចាកចេញ</a>
  </div>
</aside>
