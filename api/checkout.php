<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/payment.php';
require_once __DIR__ . '/../config/telegram.php';
require_once __DIR__ . '/../config/security.php';
requireServiceAuth(true);
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonResponse(['success'=>false,'message'=>'Method not allowed'],405);
verifyCsrf(true);
try {
    $input = checkoutInput(getJsonInput());
} catch (DomainException $error) {
    jsonResponse(['success'=>false,'message'=>$error->getMessage()],400);
}
$cashierId = (int)$_SESSION['admin_id'];
$cashierName = $_SESSION['admin_name'];
$hash = hash('sha256',json_encode([$cashierId,$input], JSON_UNESCAPED_UNICODE));
$pdo = getDB();
try {
    $pdo->beginTransaction();
    // The same table row is locked during ordering, payment and table release.
    $tableStmt = $pdo->prepare('SELECT table_code,table_name FROM dining_tables WHERE table_code=? FOR UPDATE');
    $tableStmt->execute([$input['table']]);
    $table = $tableStmt->fetch();
    $tableCode = $table['table_code'] ?? $input['table'];
    $retry = $pdo->prepare('SELECT receipt_code,request_hash FROM payments WHERE request_key=?');
    $retry->execute([$input['key']]);
    if ($existing = $retry->fetch()) {
        $pdo->commit();
        if (!hash_equals($existing['request_hash'],$hash)) jsonResponse(['success'=>false,'message'=>'Payment request key already used'],409);
        jsonResponse(['success'=>true,'receipt_code'=>$existing['receipt_code']]);
    }
    $orders = unpaidOrders($pdo,$tableCode,true);
    $ids = array_map('intval',array_column($orders,'id'));
    if ($ids !== $input['ids'] || !$orders || paymentGross($orders) !== $input['expected']) {
        throw new RuntimeException('វិក្កយបត្របានផ្លាស់ប្ដូរ។ សូម Refresh មុនទូទាត់។',409);
    }
    foreach ($orders as $order) {
        if ($order['status'] !== 'SERVED') throw new RuntimeException('សូមបម្រើ Order ទាំងអស់ជាមុនសិន។',409);
    }
    $gross = paymentGross($orders);
    $totals = checkoutTotals($input,$gross);
    $receipt = 'RC-' . strtoupper(bin2hex(random_bytes(12)));
    $stmt = $pdo->prepare('INSERT INTO payments
        (receipt_code,table_code,table_name,cashier_id,cashier_name,gross_cents,discount_cents,net_cents,discount_type,discount_value,exchange_rate,currency,method,due_minor,received_minor,change_minor,transfer_ref,request_key,request_hash)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $stmt->execute([
        $receipt,$tableCode,$table['table_name'] ?? $tableCode,$cashierId,$cashierName,$gross,$totals['discount'],$totals['net'],
        $input['discount_type'],$input['discount_value'],$input['rate'],$input['currency'],$input['method'],$totals['due'],
        $input['received'],$totals['change'],$input['reference'],$input['key'],$hash
    ]);
    $paymentId = (int)$pdo->lastInsertId();
    $paidTime = $pdo->prepare('SELECT paid_at FROM payments WHERE id=?');
    $paidTime->execute([$paymentId]);
    $paidAt = $paidTime->fetchColumn();
    $link = $pdo->prepare('INSERT INTO payment_orders (payment_id,order_id,gross_cents,discount_cents,net_cents) VALUES (?,?,?,?,?)');
    $paid = $pdo->prepare("UPDATE orders SET status='PAID',paid_at=? WHERE id=? AND status='SERVED'");
    foreach (allocateDiscount($orders,$gross,$totals['discount']) as $part) {
        $link->execute([$paymentId,$part['id'],$part['gross'],$part['discount'],$part['net']]);
        $paid->execute([$paidAt,$part['id']]);
        if ($paid->rowCount() !== 1) throw new RuntimeException('Order status changed. Refresh the bill.',409);
    }
    $alert = $pdo->prepare("UPDATE service_alerts SET status='RESOLVED',resolved_at=? WHERE table_code=? AND alert_type='REQUEST_BILL' AND status='OPEN'");
    $alert->execute([$paidAt,$tableCode]);
    $pdo->commit();
    if ((int)$totals['discount'] > 0) {
        auditLog(
            $pdo,
            'DISCOUNT',
            $receipt,
            'Table ' . $tableCode . ': Discount -$' . number_format((int)$totals['discount'] / 100, 2)
                . ' (Net $' . number_format((int)$totals['net'] / 100, 2) . ', ' . $input['method'] . ')'
        );
    }
    telegramNotifyPayment($pdo, $receipt, $tableCode, (int)$totals['net'], (int)$totals['discount'], (string)$input['method'], (string)$input['currency'], (int)$input['rate'], (string)$cashierName);
    jsonResponse(['success'=>true,'receipt_code'=>$receipt],201);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($error instanceof PDOException && ($error->errorInfo[1] ?? null) === 1062) {
        $retry = $pdo->prepare('SELECT receipt_code,request_hash FROM payments WHERE request_key=?');
        $retry->execute([$input['key']]);
        $existing = $retry->fetch();
        if ($existing && hash_equals($existing['request_hash'],$hash)) jsonResponse(['success'=>true,'receipt_code'=>$existing['receipt_code']]);
        jsonResponse(['success'=>false,'message'=>'លេខយោងការទូទាត់ ឬ Payment request ត្រូវបានប្រើរួចហើយ។'],409);
    }
    if ($error instanceof DomainException) jsonResponse(['success'=>false,'message'=>$error->getMessage()],400);
    if ($error instanceof RuntimeException && $error->getCode()===409) jsonResponse(['success'=>false,'message'=>$error->getMessage()],409);
    error_log($error->getMessage());
    jsonResponse(['success'=>false,'message'=>'មិនអាចរក្សាទុកការទូទាត់បាន។ សូមសាកម្ដងទៀត។'],500);
}
