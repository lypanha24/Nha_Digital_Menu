<?php
$showAdminSidebarToggle = true;
$staffWorkspace = basename($_SERVER['PHP_SELF']) === 'sales.php' ? 'sales' : 'admin';
include __DIR__ . '/../config/staff_header.php';
