<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
requireServiceAuth(true);
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonResponse(['success'=>false,'message'=>'Method not allowed'], 405);
verifyCsrf(true);
$input = getJsonInput();
$id = filter_var($input['table_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$occupied = $input['occupied'] ?? null;
if (!$id || !is_bool($occupied)) jsonResponse(['success'=>false,'message'=>'Invalid table data'], 400);

$pdo = getDB();
try {
    $pdo->beginTransaction();
    // New customer orders and service requests acquire this same table lock.
    $stmt = $pdo->prepare('SELECT id,table_code,is_active FROM dining_tables WHERE id=? FOR UPDATE');
    $stmt->execute([$id]);
    $table = $stmt->fetch();
    if (!$table) {
        $pdo->rollBack();
        jsonResponse(['success'=>false,'message'=>staffT('រកមិនឃើញតុ')], 404);
    }

    if ($occupied) {
        if (!(int)$table['is_active']) {
            $pdo->rollBack();
            jsonResponse(['success'=>false,'message'=>staffT('តុនេះត្រូវបានបិទ')], 409);
        }
        $stmt = $pdo->prepare('UPDATE dining_tables SET occupied_since=COALESCE(occupied_since,NOW()) WHERE id=?');
        $stmt->execute([$id]);
    } else {
        $check = $pdo->prepare("SELECT EXISTS(SELECT 1 FROM orders WHERE table_code=? AND status IN ('PENDING','PREPARING','READY','SERVED'))
            OR EXISTS(SELECT 1 FROM service_alerts WHERE table_code=? AND status='OPEN')");
        $check->execute([$table['table_code'], $table['table_code']]);
        if ((int)$check->fetchColumn()) {
            $pdo->rollBack();
            jsonResponse(['success'=>false,'message'=>staffT('សូមបញ្ចប់ Order និងសំណើសេវាកម្មមុនសម្គាល់តុទំនេរ។')], 409);
        }
        $stmt = $pdo->prepare('UPDATE dining_tables SET qr_session_version=qr_session_version+IF(occupied_since IS NOT NULL,1,0), occupied_since=NULL WHERE id=?');
        $stmt->execute([$id]);
    }
    $pdo->commit();
    jsonResponse(['success'=>true,'message'=>$occupied ? staffT('បានសម្គាល់តុកំពុងប្រើប្រាស់') : staffT('បានសម្គាល់តុទំនេរ')]);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log($error->getMessage());
    jsonResponse(['success'=>false,'message'=>staffT('មិនអាចរក្សាទុកស្ថានភាពតុបាន')], 500);
}
