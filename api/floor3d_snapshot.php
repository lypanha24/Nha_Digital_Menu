<?php
/**
 * GET /api/floor3d_snapshot.php
 * Authenticated LSP Live Order 3D Kit v0.4 JSON contract adapter.
 * Maps real dining_tables, active orders/items, service_alerts, and custom floor_layouts.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
requireServiceAuth(true);
header('Cache-Control: no-store');
session_write_close();

$pdo = getDB();
$pdo->beginTransaction();

$diningTables = $pdo->query(
    'SELECT id, table_code, table_name, seats, is_active, occupied_since
     FROM dining_tables
     WHERE is_active = 1 OR occupied_since IS NOT NULL
     ORDER BY table_code ASC'
)->fetchAll();

$orders = $pdo->query(
    "SELECT id, order_code, table_code, total_amount, status, UNIX_TIMESTAMP(updated_at) AS updated_ts
     FROM orders
     WHERE status IN ('PENDING', 'PREPARING', 'READY', 'SERVED')
     ORDER BY FIELD(status, 'PENDING', 'PREPARING', 'READY', 'SERVED'), created_at ASC, id ASC"
)->fetchAll();

$itemsByOrder = [];
if (count($orders) > 0) {
    $orderIds = array_column($orders, 'id');
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $stmt = $pdo->prepare(
        "SELECT order_id, item_name_km, item_name_en, unit_price, quantity
         FROM order_items
         WHERE order_id IN ($placeholders)
         ORDER BY id ASC"
    );
    $stmt->execute($orderIds);
    foreach ($stmt->fetchAll() as $row) {
        $itemsByOrder[(int)$row['order_id']][] = $row;
    }
}

$alerts = $pdo->query(
    "SELECT id, table_code, alert_type, UNIX_TIMESTAMP(created_at) AS created_ts
     FROM service_alerts
     WHERE status = 'OPEN'
     ORDER BY created_at ASC, id ASC"
)->fetchAll();

$savedLayout = null;
try {
    $hasFloorTable = (bool)$pdo->query("SHOW TABLES LIKE 'floor_layouts'")->fetchColumn();
    if ($hasFloorTable) {
        $rawJson = $pdo->query('SELECT layout_json FROM floor_layouts WHERE id = 1')->fetchColumn();
        if (is_string($rawJson)) {
            $decoded = json_decode($rawJson, true);
            if (is_array($decoded)) $savedLayout = $decoded;
        }
    }
} catch (Throwable $e) {
    error_log($e->getMessage());
}

$pdo->commit();

$ordersByTable = [];
foreach ($orders as $order) {
    $ordersByTable[$order['table_code']][] = $order;
}
$alertsByTable = [];
foreach ($alerts as $alert) {
    $alertsByTable[$alert['table_code']][] = $alert;
}

$lang = staffLanguage();
$layoutOut = [];
$tablesOut = [];
$count = count($diningTables);
$cols = $count <= 4 ? 2 : ($count <= 9 ? 3 : 4);
$rows = max(1, (int)ceil($count / max(1, $cols)));

$savedTablesMap = [];
if (is_array($savedLayout)) {
    if (!empty($savedLayout['floors']) && is_array($savedLayout['floors'])) {
        $activeFloorId = (string)($savedLayout['activeFloor'] ?? '');
        foreach ($savedLayout['floors'] as $fl) {
            if (!is_array($fl) || empty($fl['tables']) || !is_array($fl['tables'])) continue;
            $isActiveFl = $activeFloorId !== '' && (string)($fl['id'] ?? '') === $activeFloorId;
            foreach ($fl['tables'] as $tCode => $tCfg) {
                if (!is_array($tCfg)) continue;
                if ($isActiveFl || !isset($savedTablesMap[$tCode])) {
                    $savedTablesMap[$tCode] = $tCfg;
                }
            }
        }
    } elseif (!empty($savedLayout['tables']) && is_array($savedLayout['tables'])) {
        $savedTablesMap = $savedLayout['tables'];
    }
}

foreach ($diningTables as $idx => $tbl) {
    $id = (int)$tbl['id'];
    $code = (string)$tbl['table_code'];
    $seats = max(1, (int)($tbl['seats'] ?? 4));
    $tblOrders = $ordersByTable[$code] ?? [];
    $tblAlerts = $alertsByTable[$code] ?? [];

    // Resolve coordinates from saved floor_layouts (v2 multi-floor or v1) or auto-grid
    if (isset($savedTablesMap[$code]) && is_array($savedTablesMap[$code])) {
        $pctX = (float)($savedTablesMap[$code]['x'] ?? 50.0);
        $pctY = (float)($savedTablesMap[$code]['y'] ?? 50.0);
        $round = ($savedTablesMap[$code]['shape'] ?? '') === 'round';
    } else {
        $r = intdiv($idx, $cols);
        $c = $idx % $cols;
        $inRow = min($cols, $count - $r * $cols);
        $pctX = (($c + 1) / ($inRow + 1)) * 100.0;
        $pctY = $rows > 1 ? (28.0 + ($r / ($rows - 1)) * 50.0) : 50.0;
        $round = $seats <= 2;
    }

    $wx = round(max(-7.85, min(7.85, (($pctX - 50.0) / 50.0) * 7.4)), 2);
    $wz = round(max(-5.5, min(5.5, (($pctY - 50.0) / 50.0) * 4.7)), 2);
    $layoutOut[] = [
        'id'    => $id,
        'name'  => $code,
        'x'     => $wx,
        'z'     => $wz,
        'round' => $round,
    ];

    // Map real Sauber statuses to LSP v0.4 normalized statuses: available, new, preparing, served, payment
    $hasBillRequest = false;
    foreach ($tblAlerts as $al) {
        if ($al['alert_type'] === 'REQUEST_BILL') {
            $hasBillRequest = true;
            break;
        }
    }

    $hasPending = false;
    $hasPreparing = false;
    $hasReadyOrServed = false;
    $aggregatedItems = [];
    $totalAmount = 0.0;
    $refs = [];

    foreach ($tblOrders as $ord) {
        $refs[] = $ord['order_code'];
        $totalAmount += (float)$ord['total_amount'];
        if ($ord['status'] === 'PENDING') $hasPending = true;
        elseif ($ord['status'] === 'PREPARING') $hasPreparing = true;
        else $hasReadyOrServed = true;

        foreach ($itemsByOrder[(int)$ord['id']] ?? [] as $it) {
            $name = $lang === 'en'
                ? ($it['item_name_en'] ?: $it['item_name_km'])
                : ($it['item_name_km'] ?: $it['item_name_en']);
            $aggregatedItems[] = [
                'name'  => (string)$name,
                'qty'   => (int)$it['quantity'],
                'price' => round((float)$it['unit_price'], 2),
            ];
        }
    }

    if ($hasBillRequest) {
        $lspStatus = 'payment';
    } elseif ($hasPending) {
        $lspStatus = 'new';
    } elseif ($hasPreparing) {
        $lspStatus = 'preparing';
    } elseif ($hasReadyOrServed) {
        $lspStatus = 'served';
    } elseif (!empty($tblAlerts)) {
        $lspStatus = 'new';
    } elseif (!empty($tbl['occupied_since'])) {
        $lspStatus = 'served';
    } else {
        $lspStatus = 'available';
    }

    $occupied = $lspStatus !== 'available';
    $tablesOut[] = [
        'id'       => $id,
        'code'     => $code,
        'status'   => $lspStatus,
        'guests'   => $occupied ? $seats : 0,
        'orderRef' => implode(', ', $refs),
        'items'    => $aggregatedItems,
        'total'    => round($totalAmount, 2),
    ];
}

$versionHash = substr(sha1(json_encode([$layoutOut, $tablesOut], JSON_UNESCAPED_UNICODE) ?: ''), 0, 12);

jsonResponse([
    'success' => true,
    'version' => $versionHash,
    'layout'  => $layoutOut,
    'tables'  => $tablesOut,
]);
