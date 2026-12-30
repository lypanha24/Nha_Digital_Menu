<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';

requireServiceAuth(true);
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

verifyCsrf(true);
$input = getJsonInput();
$itemId = filter_var($input['item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$available = $input['is_available'] ?? null;

if ($itemId === false || !is_bool($available)) {
    jsonResponse(['success' => false, 'message' => staffT('ទិន្នន័យមិនត្រឹមត្រូវ')], 400);
}

$pdo = getDB();
$stmt = $pdo->prepare('SELECT id, name_km, name_en FROM menu_items WHERE id = ? LIMIT 1');
$stmt->execute([$itemId]);
$item = $stmt->fetch();
if (!$item) {
    jsonResponse(['success' => false, 'message' => staffT('រកមិនឃើញមុខទំនិញ')], 404);
}

$update = $pdo->prepare('UPDATE menu_items SET is_available = ? WHERE id = ?');
$update->execute([$available ? 1 : 0, $itemId]);

jsonResponse([
    'success'      => true,
    'item_id'      => (int)$item['id'],
    'is_available' => $available ? 1 : 0,
    'message'      => staffName($item['name_km'], $item['name_en']) . ' — ' . ($available ? staffT('មានលក់') : staffT('អស់ស្តុក')),
]);
