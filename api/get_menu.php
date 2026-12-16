<?php
/**
 * GET /api/get_menu.php?table=T01
 * ទាញបញ្ជីប្រភេទ មុខទំនិញ និងព័ត៌មានតុ
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';

$pdo = getDB();
$tableCode = trim((string)($_GET['table'] ?? 'T01'));

$tableStmt = $pdo->prepare('SELECT table_code, table_name, seats FROM dining_tables WHERE table_code = ? AND is_active = 1 LIMIT 1');
$tableStmt->execute([$tableCode]);
$table = $tableStmt->fetch();

if (!$table) {
    $table = [
        'table_code' => $tableCode ?: 'WALK-IN',
        'table_name' => $tableCode ? ('តុ ' . $tableCode) : 'ភ្ញៀវទូទៅ (Walk-in)',
        'seats'      => 4,
    ];
}

$categories = $pdo->query(
    'SELECT id, name_km, name_en, icon, sort_order FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, id ASC'
)->fetchAll();

$items = $pdo->query(
    'SELECT id, category_id, name_km, name_en, description_km, description_en, price, image_url, is_available, is_popular
     FROM menu_items
     ORDER BY is_popular DESC, id ASC'
)->fetchAll();

jsonResponse([
    'success'    => true,
    'table'      => $table,
    'categories' => $categories,
    'items'      => $items,
]);
