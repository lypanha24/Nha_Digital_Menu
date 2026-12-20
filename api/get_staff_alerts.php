<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
requireServiceAuth(true);
header('Cache-Control: no-store');
session_write_close();

$pdo = getDB();
$pdo->beginTransaction();
$orders = $pdo->query("SELECT id,order_code,table_code,created_at FROM orders
    WHERE status='PENDING' ORDER BY created_at,id")->fetchAll();
$alerts = $pdo->query("SELECT id,table_code,alert_type,message,created_at FROM service_alerts
    WHERE status='OPEN' ORDER BY created_at,id")->fetchAll();
$pdo->commit();
jsonResponse(['success'=>true,'orders'=>$orders,'alerts'=>$alerts]);
