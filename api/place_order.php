<?php
/**
 * POST /api/place_order.php
 * ទទួល Order ពីភ្ញៀវ និងគណនាតម្លៃពី Database ផ្ទាល់ (សុវត្ថិភាព)
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

$input = getJsonInput();
$tableCode = trim((string)($input['table_code'] ?? ''));
$customerNote = trim((string)($input['customer_note'] ?? ''));
$cartItems = $input['items'] ?? [];

if ($tableCode === '') {
    jsonResponse(['success' => false, 'message' => 'សូមបញ្ជាក់លេខតុ (Table Code)'], 400);
}

if (!is_array($cartItems) || count($cartItems) === 0) {
    jsonResponse(['success' => false, 'message' => 'កន្ត្រកទំនិញទទេ សូមជ្រើសរើសមុខទំនិញជាមុនសិន'], 400);
}

$pdo = getDB();

try {
    $pdo->beginTransaction();

    $itemStmt = $pdo->prepare('SELECT id, name_km, name_en, price, is_available FROM menu_items WHERE id = ? LIMIT 1');
    $validatedItems = [];
    $totalAmount = 0.0;

    foreach ($cartItems as $cartRow) {
        $itemId = (int)($cartRow['id'] ?? 0);
        $qty = max(1, min(99, (int)($cartRow['qty'] ?? 1)));
        $itemNote = trim((string)($cartRow['note'] ?? ''));

        if ($itemId <= 0) {
            continue;
        }

        $itemStmt->execute([$itemId]);
        $dbItem = $itemStmt->fetch();

        if (!$dbItem) {
            throw new RuntimeException('រកមិនឃើញមុខទំនិញលេខ #' . $itemId);
        }
        if ((int)$dbItem['is_available'] !== 1) {
            throw new RuntimeException('មុខទំនិញ "' . $dbItem['name_km'] . '" អស់ស្តុកបណ្តោះអាសន្នហើយ');
        }

        $unitPrice = (float)$dbItem['price'];
        $subtotal = round($unitPrice * $qty, 2);
        $totalAmount = round($totalAmount + $subtotal, 2);

        $validatedItems[] = [
            'menu_item_id' => (int)$dbItem['id'],
            'item_name_km' => $dbItem['name_km'],
            'item_name_en' => $dbItem['name_en'],
            'unit_price'   => $unitPrice,
            'quantity'     => $qty,
            'item_note'    => mb_substr($itemNote, 0, 200),
            'subtotal'     => $subtotal,
        ];
    }

    if (count($validatedItems) === 0) {
        throw new RuntimeException('គ្មានមុខទំនិញត្រឹមត្រូវក្នុងកន្ត្រកទេ');
    }

    $orderCode = generateOrderCode();
    $orderStmt = $pdo->prepare(
        'INSERT INTO orders (order_code, table_code, customer_note, total_amount, status)
         VALUES (?, ?, ?, ?, ?)'
    );
    $orderStmt->execute([
        $orderCode,
        mb_substr($tableCode, 0, 30),
        mb_substr($customerNote, 0, 500),
        $totalAmount,
        'PENDING',
    ]);

    $orderId = (int)$pdo->lastInsertId();

    $insertItemStmt = $pdo->prepare(
        'INSERT INTO order_items (order_id, menu_item_id, item_name_km, item_name_en, unit_price, quantity, item_note, subtotal)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );

    foreach ($validatedItems as $vItem) {
        $insertItemStmt->execute([
            $orderId,
            $vItem['menu_item_id'],
            $vItem['item_name_km'],
            $vItem['item_name_en'],
            $vItem['unit_price'],
            $vItem['quantity'],
            $vItem['item_note'],
            $vItem['subtotal'],
        ]);
    }

    $pdo->commit();

    jsonResponse([
        'success'      => true,
        'message'      => 'ការកុម្ម៉ង់ត្រូវបានបញ្ជូនទៅខាង Service រួចរាល់!',
        'order_id'     => $orderId,
        'order_code'   => $orderCode,
        'total_amount' => $totalAmount,
    ], 201);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    jsonResponse([
        'success' => false,
        'message' => $e->getMessage(),
    ], 400);
}
