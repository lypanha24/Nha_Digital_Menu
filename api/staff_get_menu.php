<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/menu_options.php';

requireServiceAuth(true);
header('Cache-Control: no-store');
session_write_close();

$pdo = getDB();

$categories = $pdo->query(
    'SELECT id, name_km, name_en, icon, sort_order FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, id ASC'
)->fetchAll();

$items = $pdo->query(
    'SELECT m.id, m.category_id, m.name_km, m.name_en, m.price, m.image_url, m.is_available, m.is_popular, m.customization_json,
            c.name_km AS category_name_km, c.name_en AS category_name_en
     FROM menu_items m
     JOIN categories c ON c.id = m.category_id AND c.is_active = 1
     ORDER BY c.sort_order ASC, c.id ASC, m.is_popular DESC, m.id ASC'
)->fetchAll();

foreach ($items as &$item) {
    $item['options'] = menuOptionGroups($item['customization_json']);
    unset($item['customization_json']);
}
unset($item);

jsonResponse([
    'success'          => true,
    'hide_unavailable' => hideUnavailableItems(),
    'categories'       => $categories,
    'items'            => $items,
]);
