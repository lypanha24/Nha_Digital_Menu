<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/menu_options.php';
require_once __DIR__ . '/../config/telegram.php';

requireServiceAuth(true);
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

verifyCsrf(true);
$input = getJsonInput();
if (!is_string($input['table_code'] ?? '') || !is_string($input['customer_note'] ?? '')) {
    jsonResponse(['success' => false, 'message' => staffT('ទិន្នន័យមិនត្រឹមត្រូវ')], 400);
}

$tableCode = trim($input['table_code'] ?? '');
$customerNote = trim($input['customer_note'] ?? '');
$cartItems = $input['items'] ?? [];
$requestKey = $input['request_key'] ?? '';
if (!is_string($requestKey) || !preg_match('/^[a-f0-9]{32}$/', $requestKey)) {
    jsonResponse(['success' => false, 'message' => 'Invalid request key'], 400);
}

$staffId = (int)$_SESSION['admin_id'];
$requestHash = hash('sha256', json_encode([$staffId, $tableCode, $customerNote, $cartItems]));

if ($tableCode === '') {
    jsonResponse(['success' => false, 'message' => staffT('សូមជ្រើសរើសតុ')], 400);
}
if (!is_array($cartItems) || count($cartItems) === 0 || count($cartItems) > 100) {
    jsonResponse(['success' => false, 'message' => staffT('សូមជ្រើសរើសមុខទំនិញយ៉ាងតិច ១ មុខ')], 400);
}

$pdo = getDB();

try {
    $pdo->beginTransaction();
    $table = activeTable($pdo, $tableCode, true);
    if (!$table) {
        $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => staffT('រកមិនឃើញតុ ឬតុត្រូវបានបិទ')], 404);
    }
    $tableCode = $table['table_code'];

    $retry = $pdo->prepare('SELECT id, order_code, total_amount, request_hash FROM orders WHERE request_key = ?');
    $retry->execute([$requestKey]);
    if ($existing = $retry->fetch()) {
        $pdo->commit();
        if (!is_string($existing['request_hash']) || !hash_equals($existing['request_hash'], $requestHash)) {
            jsonResponse(['success' => false, 'message' => 'Request key already used'], 409);
        }
        jsonResponse([
            'success'      => true,
            'order_id'     => (int)$existing['id'],
            'order_code'   => $existing['order_code'],
            'total_amount' => (float)$existing['total_amount'],
            'message'      => staffT('បានបញ្ជូន Order រួចរាល់'),
        ]);
    }

    $itemStmt = $pdo->prepare(
        'SELECT m.id, m.name_km, m.name_en, m.price, m.is_available, m.customization_json
         FROM menu_items m
         JOIN categories c ON c.id = m.category_id AND c.is_active = 1
         WHERE m.id = ? LIMIT 1 FOR UPDATE'
    );
    $validatedItems = [];
    $totalCents = 0;

    foreach ($cartItems as $cartRow) {
        if (!is_array($cartRow)) throw new RuntimeException(staffT('ទិន្នន័យមិនត្រឹមត្រូវ'));
        $itemId = filter_var($cartRow['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $qty = filter_var($cartRow['qty'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 99]]);
        if ($itemId === false || $qty === false) throw new RuntimeException(staffT('ចំនួនមិនត្រឹមត្រូវ។'));
        if (!is_string($cartRow['note'] ?? '')) throw new RuntimeException(staffT('ទិន្នន័យមិនត្រឹមត្រូវ'));
        $itemNote = trim($cartRow['note'] ?? '');

        $itemStmt->execute([$itemId]);
        $dbItem = $itemStmt->fetch();
        if (!$dbItem) throw new RuntimeException(staffT('រកមិនឃើញមុខទំនិញ'));
        if ((int)$dbItem['is_available'] !== 1) {
            throw new RuntimeException(staffName($dbItem['name_km'], $dbItem['name_en']) . ' — ' . staffT('អស់ស្តុក'));
        }

        $options = resolveMenuOptions(menuOptionGroups($dbItem['customization_json']), $cartRow['options'] ?? []);
        $unitCents = (int)round((float)$dbItem['price'] * 100) + $options['extra_cents'];
        if ($unitCents < 0 || $unitCents > 9999999999) throw new RuntimeException(staffT('តម្លៃមិនត្រឹមត្រូវ។'));
        $subtotalCents = $unitCents * $qty;
        $totalCents += $subtotalCents;
        if ($totalCents > 9999999999) throw new RuntimeException('Order total too large');

        $validatedItems[] = [
            'menu_item_id' => (int)$dbItem['id'],
            'item_name_km' => $dbItem['name_km'],
            'item_name_en' => $dbItem['name_en'],
            'unit_price'   => $unitCents / 100,
            'quantity'     => $qty,
            'item_note'    => mb_substr($itemNote, 0, 200),
            'options_json' => json_encode($options['snapshot'], JSON_UNESCAPED_UNICODE),
            'subtotal'     => $subtotalCents / 100,
        ];
    }

    $totalAmount = $totalCents / 100;
    $orderCode = generateOrderCode();
    $orderStmt = $pdo->prepare(
        'INSERT INTO orders (order_code, table_code, customer_note, total_amount, status, request_key, request_hash, customer_ref)
         VALUES (?, ?, ?, ?, ?, ?, ?, NULL)'
    );
    $orderStmt->execute([
        $orderCode,
        mb_substr($tableCode, 0, 30),
        mb_substr($customerNote, 0, 500),
        $totalAmount,
        'PENDING',
        $requestKey,
        $requestHash,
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
    telegramNotifyOrder($pdo, $orderCode, $tableCode, $validatedItems, $totalAmount, $customerNote, true);

    jsonResponse([
        'success'      => true,
        'message'      => staffT('បានបង្កើត Order ជូនតុ ') . $tableCode,
        'order_id'     => $orderId,
        'order_code'   => $orderCode,
        'total_amount' => $totalAmount,
    ], 201);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($e instanceof PDOException) error_log($e->getMessage());
    jsonResponse([
        'success' => false,
        'message' => $e instanceof PDOException ? staffT('មិនអាចរក្សាទុកបាន។') : $e->getMessage(),
    ], $e instanceof PDOException ? 500 : 400);
}
