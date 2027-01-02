<?php
/**
 * POST /api/place_order.php
 * ទទួល Order ពីភ្ញៀវ និងគណនាតម្លៃពី Database ផ្ទាល់ (សុវត្ថិភាព)
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/menu_options.php';
require_once __DIR__ . '/../config/telegram.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

verifyCsrf(true);
$input = getJsonInput();
if (!is_string($input['table_code'] ?? '') || !is_string($input['customer_note'] ?? '')) {
    jsonResponse(['success' => false, 'message' => 'Invalid order data'], 400);
}
$tableCode = trim($input['table_code'] ?? '');
$customerNote = trim($input['customer_note'] ?? '');
$cartItems = $input['items'] ?? [];
$requestKey = $input['request_key'] ?? '';
if (!is_string($requestKey) || !preg_match('/^[a-f0-9]{32}$/', $requestKey)) jsonResponse(['success' => false, 'message' => 'Invalid request key'], 400);
$requestHash = hash('sha256', json_encode([$tableCode, $customerNote, $cartItems]));

if ($tableCode === '') {
    jsonResponse(['success' => false, 'message' => 'សូមបញ្ជាក់លេខតុ (Table Code)'], 400);
}

if (!is_array($cartItems) || count($cartItems) === 0 || count($cartItems) > 100) {
    jsonResponse(['success' => false, 'message' => 'កន្ត្រកទំនិញទទេ សូមជ្រើសរើសមុខទំនិញជាមុនសិន'], 400);
}

$pdo = getDB();
$customerRef = customerRef();

try {
    $pdo->beginTransaction();
    $table = authorizedCustomerTable($pdo, $tableCode, true);
    if (!$table) { $pdo->rollBack(); denyCustomerTable(); }
    $tableCode = $table['table_code'];
    $retry = $pdo->prepare('SELECT id, order_code, total_amount, request_hash, customer_ref FROM orders WHERE request_key = ?');
    $retry->execute([$requestKey]);
    if ($existing = $retry->fetch()) {
        $pdo->commit();
        if (!is_string($existing['customer_ref']) || !hash_equals($existing['customer_ref'], $customerRef) || !hash_equals($existing['request_hash'], $requestHash)) jsonResponse(['success' => false, 'message' => 'Request key already used'], 409);
        jsonResponse(['success' => true, 'order_id' => (int)$existing['id'], 'order_code' => $existing['order_code'], 'total_amount' => (float)$existing['total_amount']]);
    }

    $itemStmt = $pdo->prepare('SELECT m.id, m.name_km, m.name_en, m.price, m.is_available, m.customization_json FROM menu_items m JOIN categories c ON c.id = m.category_id AND c.is_active = 1 WHERE m.id = ? LIMIT 1 FOR UPDATE');
    $validatedItems = [];
    $totalCents = 0;

    foreach ($cartItems as $cartRow) {
        if (!is_array($cartRow)) throw new RuntimeException('Invalid item');
        $itemId = filter_var($cartRow['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $qty = filter_var($cartRow['qty'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 99]]);
        if ($qty === false) throw new RuntimeException('ចំនួនទំនិញមិនត្រឹមត្រូវ');
        if (!is_string($cartRow['note'] ?? '')) throw new RuntimeException('Invalid item note');
        $itemNote = trim($cartRow['note'] ?? '');

        if ($itemId <= 0) {
            throw new RuntimeException('Invalid item ID');
        }

        $itemStmt->execute([$itemId]);
        $dbItem = $itemStmt->fetch();

        if (!$dbItem) {
            throw new RuntimeException('រកមិនឃើញមុខទំនិញលេខ #' . $itemId);
        }
        if ((int)$dbItem['is_available'] !== 1) {
            throw new RuntimeException('មុខទំនិញ "' . $dbItem['name_km'] . '" អស់ស្តុកបណ្តោះអាសន្នហើយ');
        }

        $options = resolveMenuOptions(menuOptionGroups($dbItem['customization_json']), $cartRow['options'] ?? []);
        $unitCents = (int)round((float)$dbItem['price'] * 100) + $options['extra_cents'];
        if ($unitCents < 0 || $unitCents > 9999999999) throw new RuntimeException('Invalid item price');
        if (isset($cartRow['price']) && (!is_numeric($cartRow['price']) || !is_finite((float)$cartRow['price']) || (int)round((float)$cartRow['price'] * 100) !== $unitCents)) {
            throw new RuntimeException('តម្លៃបានផ្លាស់ប្ដូរ សូម Refresh Menu មុនកុម្ម៉ង់');
        }
        $subtotalCents = $unitCents * $qty;
        $totalCents += $subtotalCents;
        if ($totalCents > 9999999999) throw new RuntimeException('Order total too large');
        $unitPrice = $unitCents / 100;
        $subtotal = $subtotalCents / 100;

        $validatedItems[] = [
            'menu_item_id' => (int)$dbItem['id'],
            'item_name_km' => $dbItem['name_km'],
            'item_name_en' => $dbItem['name_en'],
            'unit_price'   => $unitPrice,
            'quantity'     => $qty,
            'item_note'    => mb_substr($itemNote, 0, 200),
            'options_json' => json_encode($options['snapshot'], JSON_UNESCAPED_UNICODE),
            'subtotal'     => $subtotal,
        ];
    }

    if (count($validatedItems) === 0) {
        throw new RuntimeException('គ្មានមុខទំនិញត្រឹមត្រូវក្នុងកន្ត្រកទេ');
    }

    $totalAmount = $totalCents / 100;
    $orderCode = generateOrderCode();
    $orderStmt = $pdo->prepare(
        'INSERT INTO orders (order_code, table_code, customer_note, total_amount, status, request_key, request_hash, customer_ref)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $orderStmt->execute([
        $orderCode,
        mb_substr($tableCode, 0, 30),
        mb_substr($customerNote, 0, 500),
        $totalAmount,
        'PENDING',
        $requestKey,
        $requestHash,
        $customerRef,
    ]);

    $orderId = (int)$pdo->lastInsertId();

    $insertItemStmt = $pdo->prepare(
        'INSERT INTO order_items (order_id, menu_item_id, item_name_km, item_name_en, unit_price, quantity, item_note, options_json, subtotal)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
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
            $vItem['options_json'],
            $vItem['subtotal'],
        ]);
    }

    markTableOccupied($pdo, $tableCode);
    $pdo->commit();
    telegramNotifyOrder($pdo, $orderCode, $tableCode, $validatedItems, $totalAmount, $customerNote, false);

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
    if ($e instanceof PDOException) error_log($e->getMessage());
    jsonResponse([
        'success' => false,
        'message' => $e instanceof PDOException ? 'Database error. Please retry.' : $e->getMessage(),
    ], $e instanceof PDOException ? 500 : 400);
}
