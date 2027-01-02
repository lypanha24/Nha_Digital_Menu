<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/payment.php';
requireAdminAuth();
header('Cache-Control: no-store');

function validReportDate(string $date): bool
{
    if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date)) return false;
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

function acctMoney(int $cents, bool $negative = false): string
{
    $abs = number_format(abs($cents) / 100, 2);
    if ($negative && $cents > 0) return '($' . $abs . ')';
    return ($cents < 0 ? '($' . $abs . ')' : '$' . $abs);
}

$pdo = getDB();
$today = (string)$pdo->query('SELECT CURDATE()')->fetchColumn();
$todayDt = new DateTimeImmutable($today);
$yesterday = $todayDt->modify('-1 day')->format('Y-m-d');
$sevenDaysAgo = $todayDt->modify('-6 days')->format('Y-m-d');
$monthStart = substr($today, 0, 7) . '-01';

$preset = is_string($_GET['preset'] ?? null) ? trim($_GET['preset']) : '';
$reqFrom = is_string($_GET['from'] ?? null) ? trim($_GET['from']) : '';
$reqTo = is_string($_GET['to'] ?? null) ? trim($_GET['to']) : '';

if ($preset === 'today') {
    $from = $today;
    $to = $today;
} elseif ($preset === 'yesterday') {
    $from = $yesterday;
    $to = $yesterday;
} elseif ($preset === '7d') {
    $from = $sevenDaysAgo;
    $to = $today;
} elseif ($preset === 'month') {
    $from = $monthStart;
    $to = $today;
} elseif (validReportDate($reqFrom) && validReportDate($reqTo) && $reqFrom <= $reqTo) {
    $from = $reqFrom;
    $to = $reqTo;
} else {
    $from = $today;
    $to = $today;
    $preset = 'today';
}

if ($from === $today && $to === $today) $activePreset = 'today';
elseif ($from === $yesterday && $to === $yesterday) $activePreset = 'yesterday';
elseif ($from === $sevenDaysAgo && $to === $today) $activePreset = '7d';
elseif ($from === $monthStart && $to === $today) $activePreset = 'month';
else $activePreset = 'custom';

$fromDt = new DateTimeImmutable($from);
$toDt = new DateTimeImmutable($to);
$end = $toDt->modify('+1 day')->format('Y-m-d');
$spanDays = max(1, (int)$fromDt->diff($toDt)->days + 1);
$prevEnd = $from;
$prevFrom = $fromDt->modify('-' . $spanDays . ' days')->format('Y-m-d');

$pdo->beginTransaction();
$summary = salesSummary($pdo, $from, $end);
$prevSummary = salesSummary($pdo, $prevFrom, $prevEnd);
$rate = shopExchangeRate($pdo);

$ledger = "SELECT receipt_code AS reference,table_code,cashier_name,method,currency,gross_cents,discount_cents,net_cents,paid_at FROM payments WHERE paid_at>=? AND paid_at<?
 UNION ALL SELECT o.order_code,o.table_code,'Legacy','LEGACY','',ROUND(o.total_amount*100),0,ROUND(o.total_amount*100),o.paid_at FROM orders o LEFT JOIN payment_orders po ON po.order_id=o.id WHERE o.status='PAID' AND po.order_id IS NULL AND o.paid_at>=? AND o.paid_at<?";

$export = is_string($_GET['export'] ?? null) ? $_GET['export'] : '';

// Export 1: Standard CSV
if ($export === 'csv') {
    $query = $pdo->prepare($ledger . ' ORDER BY paid_at,reference');
    $query->execute([$from, $end, $from, $end]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sales-' . $from . '-to-' . $to . '.csv"');
    $out = fopen('php://output', 'wb');
    fwrite($out, chr(239) . chr(187) . chr(191));
    fputcsv($out, ['Date', 'Type', 'Num', 'Table', 'Cashier', 'Account', 'Currency', 'Gross USD', 'Discount USD', 'Net USD']);
    while ($row = $query->fetch()) {
        $acct = $row['method'] === 'KHQR' ? '1020 Bank / KHQR' : ($row['method'] === 'CASH' ? '1010 Cash on Hand' : '1015 Legacy Sales');
        $ref = (string)$row['reference'];
        $tbl = (string)$row['table_code'];
        if (preg_match('/^[=+@\\-\\t\\r]/', $ref)) $ref = "'" . $ref;
        if (preg_match('/^[=+@\\-\\t\\r]/', $tbl)) $tbl = "'" . $tbl;
        fputcsv($out, [
            $row['paid_at'], 'Sales Receipt', $ref, $tbl, $row['cashier_name'], $acct, $row['currency'],
            number_format($row['gross_cents'] / 100, 2, '.', ''),
            number_format($row['discount_cents'] / 100, 2, '.', ''),
            number_format($row['net_cents'] / 100, 2, '.', ''),
        ]);
    }
    $pdo->commit();
    fclose($out);
    exit;
}

// Export 2: QuickBooks Online Journal Entry CSV (Balanced Debits = Credits per day)
if ($export === 'qb_csv') {
    $dailyStmt = $pdo->prepare(
        "SELECT DATE(paid_at) AS d,
                SUM(gross_cents) AS gross_c,
                SUM(discount_cents) AS disc_c,
                SUM(CASE WHEN method='CASH' THEN net_cents ELSE 0 END) AS cash_c,
                SUM(CASE WHEN method='KHQR' THEN net_cents ELSE 0 END) AS khqr_c,
                SUM(CASE WHEN method='LEGACY' THEN net_cents ELSE 0 END) AS leg_c
         FROM ($ledger) l GROUP BY DATE(paid_at) ORDER BY d ASC"
    );
    $dailyStmt->execute([$from, $end, $from, $end]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="quickbooks-journal-' . $from . '-to-' . $to . '.csv"');
    $out = fopen('php://output', 'wb');
    fwrite($out, chr(239) . chr(187) . chr(191));
    fputcsv($out, ['JournalNo', 'JournalDate', 'AccountName', 'Debits', 'Credits', 'Description', 'Name']);
    while ($r = $dailyStmt->fetch()) {
        $jNo = 'POS-' . str_replace('-', '', $r['d']);
        $memo = 'Daily POS Sales Summary ' . $r['d'] . ' (' . shopName() . ')';
        if ((int)$r['cash_c'] > 0) fputcsv($out, [$jNo, $r['d'], 'Cash on Hand', number_format($r['cash_c'] / 100, 2, '.', ''), '', $memo, 'POS Customer']);
        if ((int)$r['khqr_c'] > 0) fputcsv($out, [$jNo, $r['d'], 'Bank - KHQR', number_format($r['khqr_c'] / 100, 2, '.', ''), '', $memo, 'POS Customer']);
        if ((int)$r['leg_c'] > 0) fputcsv($out, [$jNo, $r['d'], 'Undeposited Funds', number_format($r['leg_c'] / 100, 2, '.', ''), '', $memo, 'POS Customer']);
        if ((int)$r['disc_c'] > 0) fputcsv($out, [$jNo, $r['d'], 'Sales Discounts', number_format($r['disc_c'] / 100, 2, '.', ''), '', $memo, 'POS Customer']);
        if ((int)$r['gross_c'] > 0) fputcsv($out, [$jNo, $r['d'], 'Sales Revenue', '', number_format($r['gross_c'] / 100, 2, '.', ''), $memo, 'POS Customer']);
    }
    $pdo->commit();
    fclose($out);
    exit;
}

// Export 3: QuickBooks Desktop IIF (Balanced GENERAL JOURNAL TRNS/SPL/ENDTRNS)
if ($export === 'qb_iif') {
    $dailyStmt = $pdo->prepare(
        "SELECT DATE(paid_at) AS d,
                SUM(gross_cents) AS gross_c,
                SUM(discount_cents) AS disc_c,
                SUM(CASE WHEN method='CASH' THEN net_cents ELSE 0 END) AS cash_c,
                SUM(CASE WHEN method='KHQR' THEN net_cents ELSE 0 END) AS khqr_c,
                SUM(CASE WHEN method='LEGACY' THEN net_cents ELSE 0 END) AS leg_c
         FROM ($ledger) l GROUP BY DATE(paid_at) ORDER BY d ASC"
    );
    $dailyStmt->execute([$from, $end, $from, $end]);
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="quickbooks-sales-' . $from . '-to-' . $to . '.iif"');
    echo "!TRNS\tTRNSTYPE\tDATE\tACCNT\tNAME\tAMOUNT\tDOCNUM\tMEMO\r\n";
    echo "!SPL\tTRNSTYPE\tDATE\tACCNT\tNAME\tAMOUNT\tDOCNUM\tMEMO\r\n";
    echo "!ENDTRNS\r\n";
    while ($r = $dailyStmt->fetch()) {
        $gross = (int)$r['gross_c'];
        if ($gross <= 0) continue;
        $qbDate = date('m/d/Y', strtotime($r['d']));
        $doc = 'POS-' . str_replace('-', '', $r['d']);
        $memo = 'Daily POS Sales ' . $r['d'];
        // Credit Sales Revenue (negative in IIF)
        echo "TRNS\tGENERAL JOURNAL\t{$qbDate}\tSales Revenue\tPOS Customer\t-" . number_format($gross / 100, 2, '.', '') . "\t{$doc}\t{$memo}\r\n";
        if ((int)$r['cash_c'] > 0) {
            echo "SPL\tGENERAL JOURNAL\t{$qbDate}\tCash on Hand\tPOS Customer\t" . number_format($r['cash_c'] / 100, 2, '.', '') . "\t{$doc}\t{$memo}\r\n";
        }
        if ((int)$r['khqr_c'] > 0) {
            echo "SPL\tGENERAL JOURNAL\t{$qbDate}\tBank - KHQR\tPOS Customer\t" . number_format($r['khqr_c'] / 100, 2, '.', '') . "\t{$doc}\t{$memo}\r\n";
        }
        if ((int)$r['leg_c'] > 0) {
            echo "SPL\tGENERAL JOURNAL\t{$qbDate}\tUndeposited Funds\tPOS Customer\t" . number_format($r['leg_c'] / 100, 2, '.', '') . "\t{$doc}\t{$memo}\r\n";
        }
        if ((int)$r['disc_c'] > 0) {
            echo "SPL\tGENERAL JOURNAL\t{$qbDate}\tSales Discounts\tPOS Customer\t" . number_format($r['disc_c'] / 100, 2, '.', '') . "\t{$doc}\t{$memo}\r\n";
        }
        echo "ENDTRNS\r\n";
    }
    $pdo->commit();
    exit;
}

// 1. Daily Revenue Trend
$trendFrom = $from === $to ? $sevenDaysAgo : $from;
$trendEnd = $from === $to ? $todayDt->modify('+1 day')->format('Y-m-d') : $end;
$trendQuery = $pdo->prepare("SELECT DATE(paid_at) AS day, SUM(net_cents) AS net, COUNT(*) AS cnt FROM ($ledger) ledger GROUP BY DATE(paid_at) ORDER BY day DESC LIMIT 31");
$trendQuery->execute([$trendFrom, $trendEnd, $trendFrom, $trendEnd]);
$trend = array_reverse($trendQuery->fetchAll());

// 2. Peak Hours Breakdown
$hourQuery = $pdo->prepare("SELECT HOUR(paid_at) AS hr, SUM(net_cents) AS net, COUNT(*) AS cnt FROM ($ledger) ledger GROUP BY HOUR(paid_at) ORDER BY hr ASC");
$hourQuery->execute([$from, $end, $from, $end]);
$hourRows = $hourQuery->fetchAll();

// 3. Sales by Category (for QuickBooks Income Statement lines)
$catQuery = $pdo->prepare(
    "SELECT COALESCE(c.id, 0) AS cat_id,
            COALESCE(c.name_km, 'ផ្សេងៗ') AS name_km,
            COALESCE(c.name_en, 'Other') AS name_en,
            SUM(i.quantity) AS qty,
            ROUND(SUM(i.subtotal) * 100) AS gross_cents
     FROM order_items i
     JOIN orders o ON o.id = i.order_id
     LEFT JOIN menu_items m ON m.id = i.menu_item_id
     LEFT JOIN categories c ON c.id = m.category_id
     WHERE o.status = 'PAID' AND o.paid_at >= ? AND o.paid_at < ?
     GROUP BY COALESCE(c.id, 0), COALESCE(c.name_km, 'ផ្សេងៗ'), COALESCE(c.name_en, 'Other')
     ORDER BY gross_cents DESC, qty DESC"
);
$catQuery->execute([$from, $end]);
$byCategory = $catQuery->fetchAll();

// 4. Sales by Product / Service Detail (QuickBooks Product Summary Table)
$prodQuery = $pdo->prepare(
    "SELECT COALESCE(c.name_km, 'ផ្សេងៗ') AS cat_km,
            COALESCE(c.name_en, 'Other') AS cat_en,
            i.item_name_km, i.item_name_en,
            SUM(i.quantity) AS qty,
            ROUND(SUM(i.subtotal) * 100) AS gross_cents
     FROM order_items i
     JOIN orders o ON o.id = i.order_id
     LEFT JOIN menu_items m ON m.id = i.menu_item_id
     LEFT JOIN categories c ON c.id = m.category_id
     WHERE o.status = 'PAID' AND o.paid_at >= ? AND o.paid_at < ?
     GROUP BY COALESCE(c.name_km, 'ផ្សេងៗ'), COALESCE(c.name_en, 'Other'), i.item_name_km, i.item_name_en
     ORDER BY cat_km ASC, gross_cents DESC, qty DESC"
);
$prodQuery->execute([$from, $end]);
$byProduct = $prodQuery->fetchAll();

// 5. Top Tables Performance
$tableQuery = $pdo->prepare(
    "SELECT table_code, COUNT(*) AS visits, SUM(net_cents) AS net
     FROM ($ledger) ledger
     GROUP BY table_code
     ORDER BY net DESC, visits DESC LIMIT 12"
);
$tableQuery->execute([$from, $end, $from, $end]);
$byTable = $tableQuery->fetchAll();

// 6. Cashier Staff Shift Summary
$cashierQuery = $pdo->prepare(
    "SELECT cashier_name,
            COUNT(*) AS receipts,
            SUM(CASE WHEN method = 'CASH' THEN net_cents ELSE 0 END) AS cash_cents,
            SUM(CASE WHEN method = 'KHQR' THEN net_cents ELSE 0 END) AS khqr_cents,
            SUM(discount_cents) AS discount_cents,
            SUM(net_cents) AS net_cents
     FROM payments
     WHERE paid_at >= ? AND paid_at < ?
     GROUP BY cashier_name
     ORDER BY net_cents DESC"
);
$cashierQuery->execute([$from, $end]);
$byCashier = $cashierQuery->fetchAll();

// 7. Cancelled Orders Leakage Summary
$cancelStmt = $pdo->prepare(
    "SELECT COUNT(*) AS cnt, ROUND(COALESCE(SUM(total_amount), 0) * 100) AS total_cents
     FROM orders
     WHERE status = 'CANCELLED' AND created_at >= ? AND created_at < ?"
);
$cancelStmt->execute([$from, $end]);
$cancelled = $cancelStmt->fetch() ?: ['cnt' => 0, 'total_cents' => 0];

$cancelListStmt = $pdo->prepare(
    "SELECT order_code, table_code, total_amount, customer_note, created_at
     FROM orders
     WHERE status = 'CANCELLED' AND created_at >= ? AND created_at < ?
     ORDER BY id DESC LIMIT 30"
);
$cancelListStmt->execute([$from, $end]);
$cancelledList = $cancelListStmt->fetchAll();

// 8. Transaction Detail Ledger (chronological for Running Balance, displayed newest or chronological)
$ledgerStmt = $pdo->prepare($ledger . ' ORDER BY paid_at ASC, reference ASC LIMIT 300');
$ledgerStmt->execute([$from, $end, $from, $end]);
$ledgerRows = $ledgerStmt->fetchAll();
$running = 0;
foreach ($ledgerRows as &$lr) {
    $running += (int)$lr['net_cents'];
    $lr['running_cents'] = $running;
}
unset($lr);
$ledgerDisplay = array_reverse($ledgerRows);

// 9. Day-of-Week Performance (Mon..Sun)
$dowQuery = $pdo->prepare(
    "SELECT DAYOFWEEK(paid_at) AS dow, COUNT(*) AS cnt, SUM(net_cents) AS net
     FROM ($ledger) l
     GROUP BY DAYOFWEEK(paid_at)"
);
$dowQuery->execute([$from, $end, $from, $end]);
$dowRaw = [];
foreach ($dowQuery->fetchAll() as $dr) {
    $dowRaw[(int)$dr['dow']] = ['cnt' => (int)$dr['cnt'], 'net' => (int)$dr['net']];
}
$dowOrder = [
    2 => ['km' => 'ចន្ទ', 'en' => 'Mon'],
    3 => ['km' => 'អង្គារ', 'en' => 'Tue'],
    4 => ['km' => 'ពុធ', 'en' => 'Wed'],
    5 => ['km' => 'ព្រហ', 'en' => 'Thu'],
    6 => ['km' => 'សុក្រ', 'en' => 'Fri'],
    7 => ['km' => 'សៅរ៍', 'en' => 'Sat'],
    1 => ['km' => 'អាទិត្យ', 'en' => 'Sun'],
];
$dowData = [];
$maxDowNet = 1;
$bestDowKey = 0;
$bestDowVal = 0;
foreach ($dowOrder as $dKey => $dNames) {
    $val = $dowRaw[$dKey] ?? ['cnt' => 0, 'net' => 0];
    $dowData[$dKey] = ['km' => $dNames['km'], 'en' => $dNames['en'], 'cnt' => $val['cnt'], 'net' => $val['net']];
    if ($val['net'] > $maxDowNet) $maxDowNet = $val['net'];
    if ($val['net'] > $bestDowVal) { $bestDowVal = $val['net']; $bestDowKey = $dKey; }
}

// 10. Dine-in vs Takeaway Split
$modeStmt = $pdo->prepare(
    "SELECT CASE WHEN customer_note LIKE '[TAKEAWAY]%' THEN 'TAKEAWAY' ELSE 'DINE_IN' END AS mode_type,
            COUNT(*) AS cnt,
            ROUND(COALESCE(SUM(total_amount), 0) * 100) AS total_cents
     FROM orders
     WHERE status = 'PAID' AND paid_at >= ? AND paid_at < ?
     GROUP BY mode_type"
);
$modeStmt->execute([$from, $end]);
$dineIn = ['cnt' => 0, 'cents' => 0];
$takeaway = ['cnt' => 0, 'cents' => 0];
foreach ($modeStmt->fetchAll() as $mr) {
    if ($mr['mode_type'] === 'TAKEAWAY') $takeaway = ['cnt' => (int)$mr['cnt'], 'cents' => (int)$mr['total_cents']];
    else $dineIn = ['cnt' => (int)$mr['cnt'], 'cents' => (int)$mr['total_cents']];
}
$modeTotalCnt = $dineIn['cnt'] + $takeaway['cnt'];
$dineInPct = $modeTotalCnt > 0 ? (int)round(($dineIn['cnt'] / $modeTotalCnt) * 100) : 0;
$takeawayPct = $modeTotalCnt > 0 ? (100 - $dineInPct) : 0;

// 11. Drink Customization Preferences (Sizes, Sugar, Toppings)
$optStmt = $pdo->prepare(
    "SELECT i.quantity, i.options_json
     FROM order_items i JOIN orders o ON o.id = i.order_id
     WHERE o.status = 'PAID' AND o.paid_at >= ? AND o.paid_at < ?
       AND i.options_json IS NOT NULL AND i.options_json <> '' AND i.options_json <> '[]'"
);
$optStmt->execute([$from, $end]);
$optStats = ['size' => [], 'sugar' => [], 'toppings' => []];
foreach ($optStmt->fetchAll() as $or) {
    $decoded = json_decode((string)$or['options_json'], true);
    if (!is_array($decoded)) continue;
    $qty = max(1, (int)$or['quantity']);
    foreach ($decoded as $o) {
        $gEn = strtolower((string)($o['group_en'] ?? ''));
        $label = staffName((string)($o['name_km'] ?? ''), (string)($o['name_en'] ?? ''));
        if ($label === '') continue;
        if ($gEn === 'size') $optStats['size'][$label] = ($optStats['size'][$label] ?? 0) + $qty;
        elseif ($gEn === 'sugar') $optStats['sugar'][$label] = ($optStats['sugar'][$label] ?? 0) + $qty;
        elseif ($gEn === 'toppings') $optStats['toppings'][$label] = ($optStats['toppings'][$label] ?? 0) + $qty;
    }
}
foreach ($optStats as &$bucket) arsort($bucket);
unset($bucket);

// 12. Slow-Moving & Zero-Sales Active Menu Items
$slowStmt = $pdo->prepare(
    "SELECT m.id, m.name_km, m.name_en, m.price,
            COALESCE(c.name_km, 'ផ្សេងៗ') AS cat_km,
            COALESCE(c.name_en, 'Other') AS cat_en,
            COALESCE(SUM(CASE WHEN o.id IS NOT NULL THEN i.quantity ELSE 0 END), 0) AS sold_qty
     FROM menu_items m
     LEFT JOIN categories c ON c.id = m.category_id
     LEFT JOIN order_items i ON i.menu_item_id = m.id
     LEFT JOIN orders o ON o.id = i.order_id AND o.status = 'PAID' AND o.paid_at >= ? AND o.paid_at < ?
     WHERE m.is_available = 1
     GROUP BY m.id, m.name_km, m.name_en, m.price, c.name_km, c.name_en
     ORDER BY sold_qty ASC, m.id ASC
     LIMIT 15"
);
$slowStmt->execute([$from, $end]);
$slowItems = $slowStmt->fetchAll();
$zeroSoldCount = count(array_filter($slowItems, static fn($x) => (int)$x['sold_qty'] === 0));

// 13. Discount Audit Detail Report
$discStmt = $pdo->prepare(
    "SELECT receipt_code, table_code, cashier_name, discount_type, discount_value,
            gross_cents, discount_cents, net_cents, paid_at
     FROM payments
     WHERE paid_at >= ? AND paid_at < ? AND discount_cents > 0
     ORDER BY discount_cents DESC, paid_at DESC
     LIMIT 100"
);
$discStmt->execute([$from, $end]);
$discountRows = $discStmt->fetchAll();

// Live Directory Counts for Report Library
$cntMenuItems = (int)$pdo->query('SELECT COUNT(*) FROM menu_items')->fetchColumn();
$cntCategories = (int)$pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
$cntTables = (int)$pdo->query('SELECT COUNT(*) FROM dining_tables')->fetchColumn();
$cntAdmins = (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
$cntAuditLogs = 0;
try {
    $audCntStmt = $pdo->prepare('SELECT COUNT(*) FROM audit_logs WHERE created_at >= ? AND created_at < ?');
    $audCntStmt->execute([$from, $end]);
    $cntAuditLogs = (int)$audCntStmt->fetchColumn();
} catch (Throwable $e) {
    $cntAuditLogs = 0;
}
$pdo->commit();

// Reconciliation & KPI math
$totalTx = (int)$summary['receipts'] + (int)$summary['legacy_orders'];
$prevTx = (int)$prevSummary['receipts'] + (int)$prevSummary['legacy_orders'];
$avgCents = $totalTx > 0 ? (int)round($summary['net'] / $totalTx) : 0;
$methodTotal = max(1, (int)$summary['cash'] + (int)$summary['khqr']);
$cashPct = ((int)$summary['cash'] + (int)$summary['khqr']) > 0 ? (int)round(((int)$summary['cash'] / $methodTotal) * 100) : 0;
$khqrPct = ((int)$summary['cash'] + (int)$summary['khqr']) > 0 ? (100 - $cashPct) : 0;

$catSumCents = array_sum(array_map(static fn($c) => (int)$c['gross_cents'], $byCategory));
$grossDiffCents = (int)$summary['gross'] - $catSumCents;
$settledCents = (int)$summary['cash'] + (int)$summary['khqr'] + (int)$summary['legacy'];
$isBalanced = $settledCents === (int)$summary['net'];

function growthBadge(int $cur, int $prev): array
{
    if ($prev === 0 && $cur === 0) return ['text' => '0%', 'cls' => 'is-flat'];
    if ($prev === 0) return ['text' => '▲ +100%', 'cls' => 'is-up'];
    $pct = round((($cur - $prev) / $prev) * 100, 1);
    if ($pct > 0) return ['text' => '▲ +' . $pct . '%', 'cls' => 'is-up'];
    if ($pct < 0) return ['text' => '▼ ' . $pct . '%', 'cls' => 'is-down'];
    return ['text' => '0%', 'cls' => 'is-flat'];
}
$revGrowth = growthBadge((int)$summary['net'], (int)$prevSummary['net']);
$txGrowth = growthBadge($totalTx, $prevTx);

$periodLabel = $from === $to ? $from : ($from . ' → ' . $to);
$maxTrend = max([1, ...array_map(static fn($v) => (int)$v['net'], $trend)]);
$maxHourNet = max([1, ...array_map(static fn($v) => (int)$v['net'], $hourRows)]);
$peakHourRow = null;
foreach ($hourRows as $hr) {
    if (!$peakHourRow || (int)$hr['net'] > (int)$peakHourRow['net']) $peakHourRow = $hr;
}
$maxTableNet = max([1, ...array_map(static fn($t) => (int)$t['net'], $byTable)]);
$grossDivisor = max(1, (int)$summary['gross']);
$netDivisor = max(1, (int)$summary['net']);

function srIcon(string $name, int $size = 16): string
{
    $safe = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    return '<svg class="sr-svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><use href="../assets/vendor/lucide/catalog.svg#' . $safe . '"></use></svg>';
}

// Group products by category for QuickBooks Sales by Product/Service Detail
$productsGrouped = [];
foreach ($byProduct as $pr) {
    $cKey = staffName($pr['cat_km'], $pr['cat_en']);
    $productsGrouped[$cKey][] = $pr;
}
?>
<!doctype html>
<html lang="km">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e(staffL("របាយការណ៍លក់", "Sales Report")) ?> — <?= e(shopName()) ?></title>
  <?php include __DIR__ . '/_styles.php'; ?>
  <style>
    .sr-svg { display: inline-block; vertical-align: -0.18em; flex: 0 0 auto; }

    /* Executive Page Header */
    .sales-head {
      display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between;
      gap: 14px; margin-bottom: 18px;
    }
    .sales-head-title { display: grid; gap: 4px; }
    .sales-head-row { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
    .sales-head-title h1 { margin: 0; font-size: 23px; font-weight: 800; letter-spacing: -.025em; }
    .sales-head-sub { margin: 0; font-size: 13px; color: var(--admin-muted, #64748b); }
    .sales-range-pill {
      display: inline-flex; align-items: center; gap: 6px;
      padding: 4px 10px; border-radius: 7px; font-size: 12px; font-weight: 700;
      border: 1px solid var(--admin-border, #dbe3ed);
      background: var(--admin-surface, #f8fafc); color: var(--admin-text, #172033);
      font-variant-numeric: tabular-nums;
    }
    html[data-shop-mode="dark"] .sales-range-pill { background: #141f33; border-color: #26354d; }
    .sales-head-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    .sales-head-actions .btn {
      display: inline-flex; align-items: center; gap: 7px;
      min-height: 38px; padding: 7px 14px; font-size: 13px; font-weight: 650; border-radius: 9px;
    }

    /* Export dropdown */
    .qb-export-wrap { position: relative; }
    .qb-export-menu {
      position: absolute; top: calc(100% + 6px); right: 0; z-index: 70;
      min-width: 250px; padding: 6px; border-radius: 12px;
      border: 1px solid var(--admin-border, #dbe3ed); background: #fff;
      box-shadow: 0 18px 44px rgba(15, 23, 42, .18); display: grid; gap: 2px;
    }
    .qb-export-menu[hidden] { display: none; }
    html[data-shop-mode="dark"] .qb-export-menu { background: #141f33; border-color: #2b3b55; box-shadow: 0 22px 54px rgba(0, 0, 0, .5); }
    .qb-export-menu a {
      display: flex; align-items: flex-start; gap: 10px; padding: 9px 11px; border-radius: 8px;
      text-decoration: none; color: var(--admin-text, #172033); font-size: 13px; font-weight: 650;
    }
    .qb-export-menu a .qb-exp-ico {
      width: 28px; height: 28px; border-radius: 7px; display: grid; place-items: center; flex: 0 0 28px;
      background: color-mix(in srgb, var(--admin-primary, #2563eb) 11%, transparent); color: var(--admin-primary, #2563eb);
    }
    .qb-export-menu a span { display: block; line-height: 1.25; }
    .qb-export-menu a small { display: block; font-size: 11px; font-weight: 500; color: var(--admin-muted, #64748b); margin-top: 2px; }
    .qb-export-menu a:hover { background: color-mix(in srgb, var(--admin-primary, #2563eb) 10%, transparent); }

    /* Unified Period Bar (Segmented Control + Modern Picker) */
    .sales-toolbar {
      display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between;
      gap: 12px; padding: 8px 10px; margin-bottom: 18px;
      border-radius: 12px; border: 1px solid var(--admin-border, #e2e8f0);
      background: var(--admin-surface, #f8fafc);
    }
    html[data-shop-mode="dark"] .sales-toolbar { background: #10192b; border-color: #223049; }
    .sales-presets {
      display: inline-flex; flex-wrap: wrap; gap: 3px; padding: 3px;
      border-radius: 9px; background: color-mix(in srgb, var(--admin-border, #cbd5e1) 35%, transparent);
    }
    html[data-shop-mode="dark"] .sales-presets { background: #0a101d; }
    .sales-preset-btn {
      padding: 6px 13px; border-radius: 7px; font-size: 12.5px; font-weight: 650;
      text-decoration: none; border: 0; color: var(--admin-muted, #64748b);
      background: transparent; transition: all .14s;
    }
    .sales-preset-btn:hover { color: var(--admin-text, #172033); }
    .sales-preset-btn.active {
      background: #fff; color: var(--admin-text, #0f172a);
      box-shadow: 0 1px 3px rgba(15, 23, 42, .12), 0 0 0 1px rgba(15, 23, 42, .04);
    }
    html[data-shop-mode="dark"] .sales-preset-btn.active {
      background: #1e2d47; color: #f8fafc; box-shadow: 0 1px 4px rgba(0, 0, 0, .35);
    }

    /* Modern Custom Date Range Picker */
    .sales-custom-form { position: relative; display: flex; align-items: center; gap: 8px; }
    .drp-trigger {
      display: inline-flex; align-items: center; gap: 8px;
      padding: 7px 13px; border-radius: 9px; cursor: pointer;
      border: 1px solid var(--admin-border, #cbd5e1);
      background: #fff; color: var(--admin-text, #172033);
      font-size: 12.5px; font-weight: 650; font-variant-numeric: tabular-nums;
      transition: border-color .15s, box-shadow .15s;
    }
    html[data-shop-mode="dark"] .drp-trigger { background: #141f33; border-color: #293954; }
    .drp-trigger:hover, .drp-trigger[aria-expanded="true"] {
      border-color: var(--admin-primary, #2563eb);
      box-shadow: 0 0 0 3px color-mix(in srgb, var(--admin-primary, #2563eb) 16%, transparent);
    }
    .drp-trigger .drp-caret { font-size: 10px; opacity: .65; transition: transform .16s; }
    .drp-trigger[aria-expanded="true"] .drp-caret { transform: rotate(180deg); }
    .drp-popover {
      position: absolute; top: calc(100% + 8px); right: 0; z-index: 80;
      width: min(500px, calc(100vw - 32px));
      border-radius: 14px; border: 1px solid var(--admin-border, #dbe3ed);
      background: #fff; color: var(--admin-text, #172033);
      box-shadow: 0 24px 60px rgba(15, 23, 42, .22);
      display: grid; grid-template-columns: 155px 1fr; overflow: hidden;
      animation: drpPop .16s cubic-bezier(.22,1,.36,1);
    }
    .drp-popover[hidden] { display: none; }
    html[data-shop-mode="dark"] .drp-popover { background: #141f33; border-color: #2b3b55; box-shadow: 0 28px 70px rgba(0, 0, 0, .55); }
    @keyframes drpPop { from { opacity: 0; transform: translateY(-5px) scale(.985); } to { opacity: 1; transform: none; } }
    .drp-side {
      padding: 10px 8px; border-right: 1px solid var(--admin-border, #e2e8f0);
      background: var(--admin-surface, #f8fafc); display: flex; flex-direction: column; gap: 2px;
    }
    html[data-shop-mode="dark"] .drp-side { background: #0f172a; border-color: #25344d; }
    .drp-side button {
      text-align: left; border: 0; background: transparent; border-radius: 7px;
      padding: 7px 10px; font-size: 12.5px; font-weight: 600; cursor: pointer; color: var(--admin-text, #172033);
    }
    .drp-side button:hover { background: color-mix(in srgb, var(--admin-primary, #2563eb) 12%, transparent); color: var(--admin-primary, #2563eb); }
    .drp-cal { padding: 14px; display: grid; gap: 10px; }
    .drp-cal-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
    .drp-cal-head strong { font-size: 13.5px; font-weight: 750; }
    .drp-nav-btn {
      width: 28px; height: 28px; border-radius: 7px; cursor: pointer;
      border: 1px solid var(--admin-border, #dbe3ed); background: transparent;
      color: var(--admin-text, #172033); font-size: 15px; font-weight: 700; display: grid; place-items: center;
    }
    .drp-weekdays, .drp-days { display: grid; grid-template-columns: repeat(7, 1fr); gap: 3px; text-align: center; }
    .drp-weekdays span { font-size: 11px; font-weight: 700; color: var(--admin-muted, #64748b); padding: 4px 0; }
    .drp-day {
      height: 32px; border: 0; border-radius: 7px; background: transparent;
      color: var(--admin-text, #172033); font-size: 12.5px; font-weight: 600; cursor: pointer; position: relative;
    }
    .drp-day:hover { background: color-mix(in srgb, var(--admin-primary, #2563eb) 14%, transparent); }
    .drp-day.is-muted { opacity: .3; }
    .drp-day.is-today::after {
      content: ''; position: absolute; bottom: 3px; left: 50%; transform: translateX(-50%);
      width: 4px; height: 4px; border-radius: 50%; background: var(--admin-primary, #2563eb);
    }
    .drp-day.in-range { background: color-mix(in srgb, var(--admin-primary, #2563eb) 16%, transparent); border-radius: 5px; }
    .drp-day.is-edge { background: var(--admin-primary, #2563eb) !important; color: #fff !important; border-radius: 7px !important; }
    .drp-day.is-edge.is-today::after { background: #fff; }
    .drp-foot {
      display: flex; align-items: center; justify-content: space-between; gap: 8px;
      padding-top: 8px; border-top: 1px solid var(--admin-border, #e2e8f0); font-size: 12px;
    }
    html[data-shop-mode="dark"] .drp-foot { border-color: #25344d; }
    .drp-foot-preview { font-weight: 650; color: var(--admin-muted, #64748b); font-variant-numeric: tabular-nums; }

    /* Executive KPI Metric Strip */
    .sales-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; margin-bottom: 18px; }
    .sales-kpi {
      padding: 18px 20px; border-radius: 13px; border: 1px solid var(--admin-border, #e2e8f0);
      display: flex; flex-direction: column; gap: 6px; position: relative;
      transition: border-color .15s, box-shadow .15s;
    }
    .sales-kpi:hover { border-color: color-mix(in srgb, var(--admin-primary, #2563eb) 40%, var(--admin-border, #cbd5e1)); }
    .sales-kpi-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
    .sales-kpi-label {
      display: inline-flex; align-items: center; gap: 7px;
      font-size: 12px; font-weight: 700; color: var(--admin-muted, #64748b);
      letter-spacing: .01em;
    }
    .kpi-ico {
      width: 26px; height: 26px; border-radius: 7px; display: inline-grid; place-items: center;
      background: color-mix(in srgb, var(--admin-primary, #2563eb) 11%, transparent);
      color: var(--admin-primary, #2563eb);
    }
    .kpi-ico.is-green { background: rgba(16, 185, 129, .14); color: #10b981; }
    .kpi-ico.is-indigo { background: rgba(99, 102, 241, .14); color: #6366f1; }
    .kpi-ico.is-slate { background: rgba(100, 116, 139, .14); color: #64748b; }
    .sales-growth {
      font-size: 11px; font-weight: 750; padding: 2px 7px; border-radius: 6px;
      font-variant-numeric: tabular-nums;
    }
    .sales-growth.is-up { background: rgba(16, 185, 129, .14); color: #10b981; }
    .sales-growth.is-down { background: rgba(239, 68, 68, .14); color: #ef4444; }
    .sales-growth.is-flat { background: color-mix(in srgb, var(--admin-border, #cbd5e1) 40%, transparent); color: var(--admin-muted, #64748b); }
    .sales-kpi-val { font-size: 26px; font-weight: 800; font-variant-numeric: tabular-nums; line-height: 1.15; letter-spacing: -.02em; }
    .sales-kpi-val.is-net { color: #10b981; }
    .sales-kpi-sub { font-size: 12px; color: var(--admin-muted, #64748b); font-weight: 550; font-variant-numeric: tabular-nums; }
    .sales-ratio-track { height: 7px; border-radius: 999px; overflow: hidden; display: flex; background: color-mix(in srgb, var(--admin-border, #cbd5e1) 45%, transparent); margin: 8px 0 4px; }
    .sales-ratio-cash { background: #10b981; height: 100%; }
    .sales-ratio-khqr { background: #6366f1; height: 100%; }
    .sales-ratio-legend { display: flex; justify-content: space-between; gap: 8px; font-size: 11.5px; font-weight: 650; font-variant-numeric: tabular-nums; }
    .legend-dot { width: 7px; height: 7px; border-radius: 50%; display: inline-block; margin-right: 4px; vertical-align: 0.05em; }

    /* Responsive Executive Navigation Tabs (Never Clips on Small Screens) */
    .sales-subtabs {
      display: flex; flex-wrap: wrap; align-items: center; gap: 6px;
      margin-bottom: 18px; padding: 6px; border-radius: 12px;
      border: 1px solid var(--admin-border, #e2e8f0);
      background: var(--admin-surface, #f8fafc);
    }
    html[data-shop-mode="dark"] .sales-subtabs { background: #0e1626; border-color: #223049; }
    .sales-subtab-btn {
      position: relative; flex: 1 1 auto; white-space: nowrap;
      display: inline-flex; align-items: center; justify-content: center; gap: 7px;
      padding: 8px 13px; border: 1px solid transparent; border-radius: 8px;
      background: transparent;
      color: var(--admin-muted, #64748b); font-size: 12.5px; font-weight: 650;
      cursor: pointer; transition: color .14s, border-color .14s, background .14s, box-shadow .14s;
    }
    .sales-subtab-btn:hover {
      color: var(--admin-text, #172033);
      background: color-mix(in srgb, var(--admin-border, #cbd5e1) 28%, transparent);
    }
    .sales-subtab-btn.active {
      background: #fff; color: var(--admin-primary, #2563eb);
      border-color: color-mix(in srgb, var(--admin-primary, #2563eb) 28%, var(--admin-border, #dbe3ed));
      box-shadow: 0 2px 6px rgba(15, 23, 42, .08);
      font-weight: 750;
    }
    html[data-shop-mode="dark"] .sales-subtab-btn.active {
      background: #1b2942; color: #60a5fa; border-color: #31476e;
      box-shadow: 0 2px 8px rgba(0, 0, 0, .35);
    }
    .tab-count {
      font-size: 11px; font-weight: 750; padding: 1px 6px; border-radius: 999px;
      background: color-mix(in srgb, var(--admin-border, #cbd5e1) 45%, transparent);
      color: var(--admin-muted, #64748b);
    }
    .sales-subtab-btn.active .tab-count {
      background: color-mix(in srgb, var(--admin-primary, #2563eb) 18%, transparent);
      color: inherit;
    }
    .sales-subpanel { animation: drpPop .16s ease; }

    /* Authentic QuickBooks Financial Statement Sheet */
    .qb-sheet {
      max-width: 1020px; margin: 0 auto 18px; padding: 30px 36px;
      border-radius: 14px; border: 1px solid var(--admin-border, #dbe3ed);
    }
    .qb-sheet-header {
      text-align: center; padding-bottom: 18px; margin-bottom: 20px;
      border-bottom: 1.5px solid var(--admin-border, #cbd5e1);
    }
    .qb-sheet-header .qb-company { font-size: 20px; font-weight: 800; letter-spacing: -.02em; }
    .qb-sheet-header .qb-report-title { font-size: 14.5px; font-weight: 700; color: var(--admin-primary, #2563eb); margin-top: 3px; text-transform: uppercase; letter-spacing: .04em; }
    .qb-sheet-header .qb-period { font-size: 12.5px; color: var(--admin-muted, #64748b); margin-top: 5px; font-variant-numeric: tabular-nums; }

    .qb-table { width: 100%; border-collapse: collapse; font-size: 13px; font-variant-numeric: tabular-nums; }
    .qb-table th {
      text-align: left; padding: 9px 10px; font-size: 11px; font-weight: 750;
      text-transform: uppercase; letter-spacing: .05em; color: var(--admin-muted, #64748b);
      border-bottom: 1.5px solid var(--admin-border, #cbd5e1);
    }
    .qb-table th.num, .qb-table td.num { text-align: right; white-space: nowrap; }
    .qb-table td { padding: 8px 10px; border-bottom: 1px solid color-mix(in srgb, var(--admin-border, #e2e8f0) 45%, transparent); }
    .qb-table tbody tr:not(.qb-sec-row):not(.qb-grand):hover td { background: color-mix(in srgb, var(--admin-primary, #2563eb) 4%, transparent); }
    .qb-table tr.qb-sec-row td {
      padding-top: 18px; padding-bottom: 6px; font-weight: 800; font-size: 11.5px;
      text-transform: uppercase; letter-spacing: .06em; color: var(--admin-primary, #2563eb);
      border-bottom: 1px solid var(--admin-border, #cbd5e1);
    }
    .qb-table tr.qb-indent td:first-child { padding-left: 26px; }
    .qb-table tr.qb-indent-2 td:first-child { padding-left: 40px; font-size: 12.5px; color: var(--admin-muted, #64748b); }
    .qb-table .qb-acct-code {
      display: inline-block; min-width: 44px; font-family: ui-monospace, Consolas, monospace;
      font-size: 11.5px; color: var(--admin-muted, #64748b);
    }
    .qb-table tr.qb-subtotal td {
      font-weight: 750; border-top: 1px solid var(--admin-muted, #64748b);
      border-bottom: 1px solid var(--admin-border, #cbd5e1); padding-top: 9px; padding-bottom: 9px;
    }
    .qb-table tr.qb-grand td {
      font-weight: 800; font-size: 14.5px;
      border-top: 1.5px solid var(--admin-text, #334155);
      border-bottom: 4px double var(--admin-text, #334155);
      padding-top: 11px; padding-bottom: 11px;
      background: color-mix(in srgb, var(--admin-primary, #2563eb) 5%, transparent);
    }
    .qb-table .qb-neg { color: #ef4444; }
    .qb-table .qb-pos { color: #10b981; }
    .qb-reconcile-pill {
      display: inline-flex; align-items: center; gap: 4px; font-size: 11px; font-weight: 750;
      padding: 2px 8px; border-radius: 6px; background: rgba(16, 185, 129, .14); color: #10b981;
      margin-left: 8px; vertical-align: middle;
    }
    .qb-signoff {
      display: grid; grid-template-columns: repeat(3, 1fr); gap: 28px;
      margin-top: 32px; padding-top: 16px; border-top: 1px dashed var(--admin-border, #cbd5e1);
      text-align: center; font-size: 12px; color: var(--admin-muted, #64748b);
    }
    .qb-sign-line { height: 42px; border-bottom: 1px solid var(--admin-border, #94a3b8); margin-bottom: 6px; }

    /* Analytics Cards */
    .sales-analytics { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; margin-bottom: 16px; align-items: start; }
    .sales-card-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 16px; flex-wrap: wrap; }
    .sales-card-head h2 { display: inline-flex; align-items: center; gap: 8px; margin: 0; font-size: 15px; font-weight: 750; letter-spacing: -.01em; }
    .sales-card-head small { font-size: 12px; color: var(--admin-muted, #64748b); }
    .sr-pill-accent {
      display: inline-flex; align-items: center; gap: 5px; padding: 3px 9px; border-radius: 6px;
      font-size: 11.5px; font-weight: 700; font-variant-numeric: tabular-nums;
      background: rgba(245, 158, 11, .14); color: #f59e0b;
    }
    .trend-list { display: grid; gap: 10px; }
    .trend-row { display: grid; grid-template-columns: 92px 1fr 84px; gap: 10px; align-items: center; font-size: 12.5px; }
    .trend-row.is-today span { font-weight: 750; color: var(--admin-primary, #2563eb); }
    .trend-track { height: 9px; border-radius: 999px; overflow: hidden; background: color-mix(in srgb, var(--admin-border, #cbd5e1) 40%, transparent); }
    .trend-fill { height: 100%; border-radius: 999px; background: linear-gradient(90deg, var(--admin-primary, #2563eb), #6366f1); min-width: 4px; }
    .trend-val { text-align: right; font-variant-numeric: tabular-nums; font-weight: 750; }
    .hours-chart { display: grid; grid-template-columns: repeat(auto-fit, minmax(26px, 1fr)); gap: 6px; align-items: end; min-height: 152px; padding-top: 12px; }
    .hour-col { display: flex; flex-direction: column; align-items: center; gap: 6px; }
    .hour-bar-wrap { width: 100%; height: 116px; display: flex; align-items: flex-end; justify-content: center; border-radius: 7px; background: color-mix(in srgb, var(--admin-border, #cbd5e1) 20%, transparent); padding: 3px; }
    .hour-bar { width: 100%; border-radius: 5px; min-height: 4px; background: linear-gradient(180deg, #60a5fa, var(--admin-primary, #2563eb)); transition: opacity .15s; }
    .hour-col.is-peak .hour-bar { background: linear-gradient(180deg, #fbbf24, #f59e0b); }
    .hour-lbl { font-size: 11px; font-weight: 650; color: var(--admin-muted, #64748b); }
    .hour-col.is-peak .hour-lbl { color: #f59e0b; font-weight: 800; }
    .top-list { display: grid; gap: 10px; }
    .top-item { display: grid; gap: 5px; padding-bottom: 9px; border-bottom: 1px solid color-mix(in srgb, var(--admin-border, #e2e8f0) 55%, transparent); }
    .top-item:last-child { border-bottom: 0; padding-bottom: 0; }
    .top-item-line { display: flex; align-items: center; justify-content: space-between; gap: 8px; font-size: 13px; }
    .top-item-name { display: inline-flex; align-items: center; gap: 8px; font-weight: 650; }
    .top-rank {
      font-size: 11px; font-weight: 800; min-width: 24px; height: 20px; border-radius: 6px;
      display: inline-grid; place-items: center;
      background: color-mix(in srgb, var(--admin-border, #cbd5e1) 45%, transparent);
      color: var(--admin-muted, #64748b);
    }
    .top-item-meta { display: inline-flex; align-items: center; gap: 8px; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .top-bar-track { height: 6px; border-radius: 999px; overflow: hidden; background: color-mix(in srgb, var(--admin-border, #cbd5e1) 35%, transparent); }
    .top-bar-fill { height: 100%; border-radius: 999px; background: linear-gradient(90deg, #10b981, #34d399); }
    .sales-table-wrap { overflow-x: auto; }
    .sr-opt-grid {
      display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px;
      padding-top: 14px; border-top: 1px solid color-mix(in srgb, var(--admin-border, #e2e8f0) 60%, transparent);
    }
    .sr-opt-box {
      padding: 10px 12px; border-radius: 10px;
      border: 1px solid color-mix(in srgb, var(--admin-border, #e2e8f0) 65%, transparent);
      background: color-mix(in srgb, var(--admin-surface, #f8fafc) 60%, transparent);
    }
    html[data-shop-mode="dark"] .sr-opt-box { background: #10192b; border-color: #223049; }

    /* QuickBooks-Style Report Library (Tab #6) */
    .rl-toolbar {
      display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between;
      gap: 12px; margin-bottom: 18px; padding: 12px 14px;
      border-radius: 12px; border: 1px solid var(--admin-border, #e2e8f0);
      background: var(--admin-surface, #f8fafc);
    }
    html[data-shop-mode="dark"] .rl-toolbar { background: #10192b; border-color: #223049; }
    .rl-search-wrap { position: relative; flex: 1 1 260px; max-width: 380px; }
    .rl-search-wrap .sr-svg {
      position: absolute; left: 11px; top: 50%; transform: translateY(-50%);
      color: var(--admin-muted, #64748b); pointer-events: none;
    }
    .rl-search-wrap input { padding-left: 34px !important; width: 100%; }
    .rl-pills { display: flex; flex-wrap: wrap; gap: 6px; }
    .rl-pill {
      padding: 6px 12px; border-radius: 8px; border: 1px solid var(--admin-border, #cbd5e1);
      background: transparent; color: var(--admin-muted, #64748b);
      font-size: 12.5px; font-weight: 650; cursor: pointer; transition: all .14s;
    }
    .rl-pill:hover { color: var(--admin-text, #172033); border-color: var(--admin-primary, #2563eb); }
    .rl-pill.active {
      background: var(--admin-primary, #2563eb); border-color: var(--admin-primary, #2563eb); color: #fff;
    }
    .rl-group { margin-bottom: 22px; }
    .rl-group[hidden] { display: none; }
    .rl-group-head {
      display: flex; align-items: center; justify-content: space-between; gap: 10px;
      margin: 0 0 12px; padding-bottom: 8px;
      border-bottom: 1px solid color-mix(in srgb, var(--admin-border, #e2e8f0) 75%, transparent);
    }
    .rl-group-head h3 {
      margin: 0; font-size: 14px; font-weight: 800; letter-spacing: -.01em;
      display: inline-flex; align-items: center; gap: 8px;
    }
    .rl-group-head small { font-size: 12px; color: var(--admin-muted, #64748b); }
    .rl-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
    .rl-card {
      display: flex; flex-direction: column; justify-content: space-between; gap: 12px;
      padding: 15px 16px; border-radius: 12px;
      border: 1px solid var(--admin-border, #e2e8f0);
      background: var(--admin-card, #fff);
      transition: border-color .15s, box-shadow .15s, transform .15s;
    }
    .rl-card[hidden] { display: none; }
    html[data-shop-mode="dark"] .rl-card { background: #111b2e; border-color: #223049; }
    .rl-card:hover {
      border-color: color-mix(in srgb, var(--admin-primary, #2563eb) 55%, transparent);
      box-shadow: 0 10px 26px rgba(15, 23, 42, .08); transform: translateY(-1px);
    }
    .rl-card-top { display: flex; align-items: flex-start; gap: 11px; }
    .rl-ico {
      width: 34px; height: 34px; border-radius: 9px; flex: 0 0 34px;
      display: grid; place-items: center;
      background: color-mix(in srgb, var(--admin-primary, #2563eb) 11%, transparent);
      color: var(--admin-primary, #2563eb);
    }
    .rl-ico.is-green { background: rgba(16, 185, 129, .13); color: #10b981; }
    .rl-ico.is-amber { background: rgba(245, 158, 11, .14); color: #f59e0b; }
    .rl-ico.is-indigo { background: rgba(99, 102, 241, .13); color: #6366f1; }
    .rl-ico.is-rose { background: rgba(239, 68, 68, .12); color: #ef4444; }
    .rl-card-info { min-width: 0; flex: 1; }
    .rl-card-title-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
    .rl-card-title { margin: 0; font-size: 13.5px; font-weight: 750; line-height: 1.3; }
    .rl-badge {
      padding: 2px 7px; border-radius: 6px; font-size: 11px; font-weight: 700; white-space: nowrap;
      font-variant-numeric: tabular-nums;
      background: color-mix(in srgb, var(--admin-border, #cbd5e1) 42%, transparent);
      color: var(--admin-muted, #64748b);
    }
    .rl-card-desc { margin: 4px 0 0; font-size: 12px; color: var(--admin-muted, #64748b); line-height: 1.45; }
    .rl-actions { display: flex; flex-wrap: wrap; gap: 7px; padding-top: 10px; border-top: 1px solid color-mix(in srgb, var(--admin-border, #e2e8f0) 55%, transparent); }
    .rl-act-btn {
      flex: 1 1 auto; display: inline-flex; align-items: center; justify-content: center; gap: 6px;
      padding: 7px 10px; border-radius: 8px; font-size: 12px; font-weight: 650; text-decoration: none;
      border: 1px solid var(--admin-border, #cbd5e1); color: var(--admin-text, #172033);
      background: transparent; cursor: pointer; transition: all .14s; white-space: nowrap;
    }
    html[data-shop-mode="dark"] .rl-act-btn { border-color: #2b3b55; color: #e2e8f0; }
    .rl-act-btn:hover {
      border-color: var(--admin-primary, #2563eb); color: var(--admin-primary, #2563eb);
      background: color-mix(in srgb, var(--admin-primary, #2563eb) 8%, transparent);
    }
    .rl-act-btn.is-primary {
      background: color-mix(in srgb, var(--admin-primary, #2563eb) 11%, transparent);
      border-color: color-mix(in srgb, var(--admin-primary, #2563eb) 32%, transparent);
      color: var(--admin-primary, #2563eb);
    }
    .rl-act-btn.is-primary:hover {
      background: var(--admin-primary, #2563eb); border-color: var(--admin-primary, #2563eb); color: #fff;
    }
    .qb-export-sep { height: 1px; margin: 4px 6px; background: color-mix(in srgb, var(--admin-border, #e2e8f0) 80%, transparent); }

    @media (max-width: 1180px) { .rl-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 720px) { .rl-grid { grid-template-columns: 1fr; } }

    @media (max-width: 1024px) {
      .sales-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
      .sales-analytics { grid-template-columns: 1fr; }
    }
    @media (max-width: 640px) {
      .sales-kpis, .sr-opt-grid { grid-template-columns: 1fr; }
      .qb-sheet { padding: 18px 14px; }
      .qb-signoff { grid-template-columns: 1fr; gap: 14px; }
      .drp-popover { grid-template-columns: 1fr; right: auto; left: 0; }
      .drp-side { flex-direction: row; flex-wrap: wrap; border-right: 0; border-bottom: 1px solid var(--admin-border, #e2e8f0); }
    }
    @media print {
      body.admin-app { background: #fff !important; color: #111 !important; }
      .admin-content { padding: 0 !important; max-width: none !important; }
      .qb-sheet { border: 0 !important; box-shadow: none !important; padding: 0 !important; background: #fff !important; color: #111 !important; }
      .qb-table th, .qb-table td { color: #111 !important; }
      .sales-kpis, .sales-head, .sales-toolbar, .sales-subtabs { display: none !important; }
    }
  </style>
</head>
<body class="admin-app">
<?php include __DIR__ . '/_toolbar.php'; ?>
<div class="admin-layout">
<?php include __DIR__ . '/_sidebar.php'; ?>
<main class="admin-content">

  <div class="sales-head no-print">
    <div class="sales-head-title">
      <div class="sales-head-row">
        <h1><?= e(staffT("របាយការណ៍លក់")) ?></h1>
        <span class="sales-range-pill"><?= srIcon('calendar', 13) ?> <?= e($periodLabel) ?></span>
      </div>
      <p class="sales-head-sub"><?= e(staffL("របាយការណ៍ហិរញ្ញវត្ថុ សៀវភៅប្រតិបត្តិការ និងការវិភាគលក់បែប QuickBooks", "Financial statements, transaction ledger, and revenue analytics")) ?></p>
    </div>
    <div class="sales-head-actions">
      <button type="button" class="btn btn-primary" id="tgSendPeriodReportBtn" style="width:auto"><?= srIcon('send', 15) ?> <span><?= e(staffT("ផ្ញើរបាយការណ៍នេះទៅ Telegram")) ?></span></button>
      <div class="qb-export-wrap" id="qbExportWrap">
        <button type="button" class="btn btn-outline-primary" id="qbExportBtn" aria-expanded="false"><?= srIcon('download', 15) ?> <span>Export</span> <span style="font-size:10px;opacity:.7">▾</span></button>
        <div class="qb-export-menu" id="qbExportMenu" hidden>
          <a href="sales?from=<?= rawurlencode($from) ?>&to=<?= rawurlencode($to) ?>&export=qb_csv">
            <i class="qb-exp-ico"><?= srIcon('file-spreadsheet', 15) ?></i>
            <div><span>QuickBooks Online (.CSV)</span><small><?= e(staffT("Journal Entry Debits = Credits")) ?></small></div>
          </a>
          <a href="sales?from=<?= rawurlencode($from) ?>&to=<?= rawurlencode($to) ?>&export=qb_iif">
            <i class="qb-exp-ico"><?= srIcon('book-open-text', 15) ?></i>
            <div><span>QuickBooks Desktop (.IIF)</span><small><?= e(staffT("General Journal Import File")) ?></small></div>
          </a>
          <a href="sales?from=<?= rawurlencode($from) ?>&to=<?= rawurlencode($to) ?>&export=csv">
            <i class="qb-exp-ico"><?= srIcon('receipt-text', 15) ?></i>
            <div><span>Excel / Standard (.CSV)</span><small><?= e(staffT("បញ្ជីវិក្កយបត្រលម្អិត")) ?></small></div>
          </a>
          <div class="qb-export-sep"></div>
          <a href="report-export?type=menu_catalog">
            <i class="qb-exp-ico"><?= srIcon('coffee', 15) ?></i>
            <div><span><?= e(staffL("បញ្ជីមុខទំនិញទាំងអស់ (.CSV)", "Full Menu & Price List (.CSV)")) ?></span><small><?= $cntMenuItems ?> <?= e(staffL("មុខទំនិញ", "items")) ?></small></div>
          </a>
          <a href="#report-library" id="qbOpenLibraryLink">
            <i class="qb-exp-ico"><?= srIcon('folder', 15) ?></i>
            <div><span><?= e(staffL("មជ្ឈមណ្ឌលរបាយការណ៍ (15 Reports)", "All Reports Library (15)")) ?></span><small><?= e(staffL("ទំនិញ, តុ, Cashier, Audit, Excel & PDF", "Catalog, Tables, Shifts, Audit & PDF")) ?></small></div>
          </a>
        </div>
      </div>
      <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><?= srIcon('printer', 15) ?> <span><?= e(staffT("បោះពុម្ព")) ?></span></button>
    </div>
  </div>
  <p id="tgReportStatus" style="margin:-6px 0 12px;font-size:13px;font-weight:700" hidden></p>

  <!-- Unified Quick Presets + Modern Custom Date Range Picker -->
  <div class="sales-toolbar no-print">
    <div class="sales-presets">
      <a class="sales-preset-btn<?= $activePreset === 'today' ? ' active' : '' ?>" href="sales?preset=today"><?= e(staffT("ថ្ងៃនេះ")) ?></a>
      <a class="sales-preset-btn<?= $activePreset === 'yesterday' ? ' active' : '' ?>" href="sales?preset=yesterday"><?= e(staffT("ម្សិលមិញ")) ?></a>
      <a class="sales-preset-btn<?= $activePreset === '7d' ? ' active' : '' ?>" href="sales?preset=7d"><?= e(staffT("7 ថ្ងៃ")) ?></a>
      <a class="sales-preset-btn<?= $activePreset === 'month' ? ' active' : '' ?>" href="sales?preset=month"><?= e(staffT("ខែនេះ")) ?></a>
    </div>
    <div class="sales-custom-form" id="dateRangePicker">
      <button type="button" class="drp-trigger" id="drpTrigger" aria-expanded="false" aria-controls="drpPopover">
        <?= srIcon('calendar', 14) ?>
        <span id="drpLabel"><?= e($periodLabel) ?></span>
        <span class="drp-caret">▾</span>
      </button>
      <div class="drp-popover" id="drpPopover" hidden>
        <div class="drp-side">
          <button type="button" data-drp-quick="today"><?= e(staffT("ថ្ងៃនេះ")) ?></button>
          <button type="button" data-drp-quick="yesterday"><?= e(staffT("ម្សិលមិញ")) ?></button>
          <button type="button" data-drp-quick="7d"><?= e(staffT("7 ថ្ងៃចុងក្រោយ")) ?></button>
          <button type="button" data-drp-quick="30d"><?= e(staffT("30 ថ្ងៃចុងក្រោយ")) ?></button>
          <button type="button" data-drp-quick="month"><?= e(staffT("ខែនេះ")) ?></button>
          <button type="button" data-drp-quick="last_month"><?= e(staffT("ខែមុន")) ?></button>
        </div>
        <div class="drp-cal">
          <div class="drp-cal-head">
            <button type="button" class="drp-nav-btn" id="drpPrev" aria-label="Previous month">‹</button>
            <strong id="drpMonthTitle"></strong>
            <button type="button" class="drp-nav-btn" id="drpNext" aria-label="Next month">›</button>
          </div>
          <div class="drp-weekdays" id="drpWeekdays"></div>
          <div class="drp-days" id="drpDays"></div>
          <div class="drp-foot">
            <span class="drp-foot-preview" id="drpPreview"><?= e($periodLabel) ?></span>
            <button type="button" class="btn btn-primary" id="drpApply" style="min-height:32px;padding:4px 14px;font-size:12.5px"><?= e(staffT("អនុវត្ត")) ?></button>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- 4 Executive KPI Cards -->
  <section class="sales-kpis no-print">
    <div class="panel-card sales-kpi">
      <div class="sales-kpi-top">
        <span class="sales-kpi-label"><i class="kpi-ico is-green"><?= srIcon('dollar-sign', 14) ?></i> <?= e(staffT("ចំណូលសុទ្ធ")) ?></span>
        <span class="sales-growth <?= $revGrowth['cls'] ?>" title="<?= e(staffT("ធៀបរយៈពេលមុន")) ?>: <?= e($prevFrom . ' → ' . $fromDt->modify('-1 day')->format('Y-m-d')) ?>"><?= e($revGrowth['text']) ?></span>
      </div>
      <strong class="sales-kpi-val is-net"><?= usdCents($summary['net']) ?></strong>
      <span class="sales-kpi-sub"><?= tenderAmount(rielFromCents($summary['net'], $rate), 'KHR') ?></span>
    </div>
    <div class="panel-card sales-kpi">
      <div class="sales-kpi-top">
        <span class="sales-kpi-label"><i class="kpi-ico is-slate"><?= srIcon('wallet', 14) ?></i> <?= e(staffT("លក់សរុបមុន Discount")) ?></span>
        <?php if ((int)$cancelled['cnt'] > 0): ?>
        <span class="sales-growth is-down"><?= (int)$cancelled['cnt'] ?> <?= e(staffT("បោះបង់")) ?></span>
        <?php endif; ?>
      </div>
      <strong class="sales-kpi-val"><?= usdCents($summary['gross']) ?></strong>
      <span class="sales-kpi-sub"><?= e(staffL("បញ្ចុះតម្លៃ", "Discount")) ?>: −<?= usdCents($summary['discount']) ?></span>
    </div>
    <div class="panel-card sales-kpi">
      <div class="sales-kpi-top">
        <span class="sales-kpi-label"><i class="kpi-ico"><?= srIcon('receipt-text', 14) ?></i> <?= e(staffL("វិក្កយបត្រ", "Receipts")) ?></span>
        <span class="sales-growth <?= $txGrowth['cls'] ?>"><?= e($txGrowth['text']) ?></span>
      </div>
      <strong class="sales-kpi-val"><?= $totalTx ?></strong>
      <span class="sales-kpi-sub"><?= e(staffT("មធ្យម / វិក្កយបត្រ")) ?>: <?= usdCents($avgCents) ?></span>
    </div>
    <div class="panel-card sales-kpi">
      <div class="sales-kpi-top">
        <span class="sales-kpi-label"><i class="kpi-ico is-indigo"><?= srIcon('credit-card', 14) ?></i> Cash vs KHQR</span>
      </div>
      <div class="sales-ratio-track" aria-hidden="true">
        <div class="sales-ratio-cash" style="width:<?= $cashPct ?>%"></div>
        <div class="sales-ratio-khqr" style="width:<?= $khqrPct ?>%"></div>
      </div>
      <div class="sales-ratio-legend">
        <span><i class="legend-dot" style="background:#10b981"></i>Cash <?= $cashPct ?>% (<?= usdCents($summary['cash']) ?>)</span>
        <span><i class="legend-dot" style="background:#6366f1"></i>KHQR <?= $khqrPct ?>% (<?= usdCents($summary['khqr']) ?>)</span>
      </div>
      <span class="sales-kpi-sub"><?= e(staffT("ទទួលផ្ទាល់")) ?>: <?= usdCents($summary['usd']) ?> · <?= tenderAmount($summary['khr'], 'KHR') ?></span>
    </div>
  </section>

  <!-- 6 Responsive Executive Report Tabs -->
  <nav class="sales-subtabs no-print" role="tablist">
    <button type="button" class="sales-subtab-btn active" data-sales-tab="statement" aria-selected="true"><?= srIcon('file-spreadsheet', 15) ?> <span><?= e(staffL("សង្ខេប & Z-Report", "Sales Summary")) ?></span></button>
    <button type="button" class="sales-subtab-btn" data-sales-tab="products" aria-selected="false"><?= srIcon('layers', 15) ?> <span><?= e(staffL("ទំនិញ & ក្រាហ្វ", "Products & Charts")) ?></span></button>
    <button type="button" class="sales-subtab-btn" data-sales-tab="insights" aria-selected="false"><?= srIcon('trending-up', 15) ?> <span><?= e(staffL("វិភាគស៊ីជម្រៅ", "Insights")) ?></span></button>
    <button type="button" class="sales-subtab-btn" data-sales-tab="ledger" aria-selected="false"><?= srIcon('book-open-text', 15) ?> <span><?= e(staffL("វិក្កយបត្រ", "Ledger")) ?></span> <span class="tab-count"><?= count($ledgerDisplay) ?></span></button>
    <button type="button" class="sales-subtab-btn" data-sales-tab="team" aria-selected="false"><?= srIcon('users-round', 15) ?> <span><?= e(staffL("តុ & Cashier", "Tables & Team")) ?></span></button>
    <button type="button" class="sales-subtab-btn" data-sales-tab="library" aria-selected="false"><?= srIcon('folder', 15) ?> <span><?= e(staffL("Export ទាំងអស់", "All Reports")) ?></span> <span class="tab-count">15</span></button>
  </nav>

  <!-- TAB 1: QuickBooks Sales Revenue Summary Statement + Daily Z-Report -->
  <div class="sales-subpanel" data-sales-panel="statement">
    <article class="panel-card qb-sheet">
      <header class="qb-sheet-header">
        <div class="qb-company"><?= e(shopName()) ?></div>
        <div class="qb-report-title"><?= e(staffL("របាយការណ៍សរុបចំណូលលក់ & បិទបញ្ជី (Z-Report)", "Sales Revenue Summary & Closing Statement")) ?></div>
        <div class="qb-period"><?= e(staffT("រយៈពេល")) ?>: <strong><?= e($periodLabel) ?></strong> · <?= e(staffT("អត្រាប្ដូរប្រាក់")) ?>: 1 USD = <?= number_format($rate) ?> ៛ · <?= e(date('Y-m-d H:i')) ?></div>
      </header>

      <div class="sales-table-wrap">
        <table class="qb-table">
          <thead>
            <tr>
              <th><?= e(staffL("គណនី / ប្រភេទចំណូល (Account)", "Account / Category")) ?></th>
              <th class="num"><?= e(staffT("ចំនួន")) ?></th>
              <th class="num">USD</th>
              <th class="num">KHR</th>
              <th class="num">% Sales</th>
            </tr>
          </thead>
          <tbody>
            <tr class="qb-sec-row"><td colspan="5"><?= e(staffL("4000 · ចំណូលលក់ (Income / Sales Revenue)", "4000 · INCOME / SALES REVENUE")) ?></td></tr>
            <?php foreach ($byCategory as $idx => $cat):
              $cCents = (int)$cat['gross_cents'];
              $cPct = (int)$summary['gross'] > 0 ? number_format(($cCents / $grossDivisor) * 100, 1) . '%' : '0.0%';
              $codeNum = 4001 + $idx;
            ?>
            <tr class="qb-indent">
              <td><span class="qb-acct-code"><?= $codeNum ?></span><?= e(staffName($cat['name_km'], $cat['name_en'])) ?></td>
              <td class="num"><?= (int)$cat['qty'] ?></td>
              <td class="num"><?= acctMoney($cCents) ?></td>
              <td class="num"><?= tenderAmount(rielFromCents($cCents, $rate), 'KHR') ?></td>
              <td class="num"><?= $cPct ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$byCategory): ?>
            <tr class="qb-indent"><td colspan="5" style="color:var(--admin-muted,#64748b)"><?= e(staffT("មិនទាន់មានចំណូលលក់ក្នុងរយៈពេលនេះទេ។")) ?></td></tr>
            <?php endif; ?>
            <?php if ($grossDiffCents !== 0): ?>
            <tr class="qb-indent">
              <td><span class="qb-acct-code">4099</span><?= e(staffT("ការកែតម្រូវ / ផ្សេងៗ (Adjustments)")) ?></td>
              <td class="num">—</td>
              <td class="num"><?= acctMoney($grossDiffCents) ?></td>
              <td class="num"><?= tenderAmount(rielFromCents($grossDiffCents, $rate), 'KHR') ?></td>
              <td class="num"><?= number_format(($grossDiffCents / $grossDivisor) * 100, 1) ?>%</td>
            </tr>
            <?php endif; ?>
            <tr class="qb-subtotal">
              <td><?= e(staffL("សរុបចំណូលលក់ដើម (Total Gross Sales)", "Total Gross Sales")) ?></td>
              <td class="num"><?= $totalTx ?></td>
              <td class="num"><?= acctMoney((int)$summary['gross']) ?></td>
              <td class="num"><?= tenderAmount(rielFromCents((int)$summary['gross'], $rate), 'KHR') ?></td>
              <td class="num">100.0%</td>
            </tr>
            <tr class="qb-indent">
              <td><span class="qb-acct-code">4900</span><?= e(staffL("ដក៖ បញ្ចុះតម្លៃ (Less: Sales Discounts)", "Less: Sales Discounts")) ?></td>
              <td class="num">—</td>
              <td class="num <?= (int)$summary['discount'] > 0 ? 'qb-neg' : '' ?>"><?= acctMoney((int)$summary['discount'], true) ?></td>
              <td class="num <?= (int)$summary['discount'] > 0 ? 'qb-neg' : '' ?>"><?= (int)$summary['discount'] > 0 ? ('(' . tenderAmount(rielFromCents((int)$summary['discount'], $rate), 'KHR') . ')') : '0 ៛' ?></td>
              <td class="num"><?= (int)$summary['gross'] > 0 ? number_format(((int)$summary['discount'] / $grossDivisor) * 100, 1) . '%' : '0.0%' ?></td>
            </tr>
            <tr class="qb-grand">
              <td><?= e(staffL("ចំណូលលក់សុទ្ធ (NET SALES REVENUE)", "NET SALES REVENUE")) ?></td>
              <td class="num"><?= $totalTx ?></td>
              <td class="num qb-pos"><?= acctMoney((int)$summary['net']) ?></td>
              <td class="num qb-pos"><?= tenderAmount(rielFromCents((int)$summary['net'], $rate), 'KHR') ?></td>
              <td class="num"><?= (int)$summary['gross'] > 0 ? number_format(((int)$summary['net'] / $grossDivisor) * 100, 1) . '%' : '0.0%' ?></td>
            </tr>

            <tr class="qb-sec-row"><td colspan="5"><?= e(staffL("1000 · ការផ្ទៀងផ្ទាត់សាច់ប្រាក់ & ធនាគារ (Settlement & Deposits)", "1000 · SETTLEMENT & DEPOSIT RECONCILIATION")) ?></td></tr>
            <tr class="qb-indent">
              <td><span class="qb-acct-code">1010</span><?= e(staffL("សាច់ប្រាក់ក្នុងដៃ (Cash on Hand)", "Cash on Hand")) ?></td>
              <td class="num">—</td>
              <td class="num"><?= acctMoney((int)$summary['cash']) ?></td>
              <td class="num"><?= tenderAmount(rielFromCents((int)$summary['cash'], $rate), 'KHR') ?></td>
              <td class="num"><?= (int)$summary['net'] > 0 ? number_format(((int)$summary['cash'] / $netDivisor) * 100, 1) . '%' : '0.0%' ?></td>
            </tr>
            <tr class="qb-indent">
              <td><span class="qb-acct-code">1020</span><?= e(staffL("គណនីធនាគារ / KHQR (Bank Deposits)", "Bank / KHQR Deposits")) ?></td>
              <td class="num">—</td>
              <td class="num"><?= acctMoney((int)$summary['khqr']) ?></td>
              <td class="num"><?= tenderAmount(rielFromCents((int)$summary['khqr'], $rate), 'KHR') ?></td>
              <td class="num"><?= (int)$summary['net'] > 0 ? number_format(((int)$summary['khqr'] / $netDivisor) * 100, 1) . '%' : '0.0%' ?></td>
            </tr>
            <?php if ((int)$summary['legacy'] > 0): ?>
            <tr class="qb-indent">
              <td><span class="qb-acct-code">1015</span><?= e(staffT("Order ចាស់ (មុន Cashier)")) ?></td>
              <td class="num"><?= (int)$summary['legacy_orders'] ?></td>
              <td class="num"><?= acctMoney((int)$summary['legacy']) ?></td>
              <td class="num"><?= tenderAmount(rielFromCents((int)$summary['legacy'], $rate), 'KHR') ?></td>
              <td class="num"><?= number_format(((int)$summary['legacy'] / $netDivisor) * 100, 1) ?>%</td>
            </tr>
            <?php endif; ?>
            <tr class="qb-grand">
              <td>
                <?= e(staffL("សរុបទឹកប្រាក់ទទួលបាន (Total Deposited)", "Total Settled / Deposited")) ?>
                <?php if ($isBalanced): ?><span class="qb-reconcile-pill"><?= srIcon('circle-check', 13) ?> Balanced</span><?php endif; ?>
              </td>
              <td class="num"><?= $totalTx ?></td>
              <td class="num"><?= acctMoney($settledCents) ?></td>
              <td class="num"><?= tenderAmount(rielFromCents($settledCents, $rate), 'KHR') ?></td>
              <td class="num"><?= $settledCents > 0 ? '100.0%' : '0.0%' ?></td>
            </tr>

            <tr class="qb-sec-row"><td colspan="5"><?= e(staffL("កំណត់សម្គាល់បិទបញ្ជី (Closing Z-Report Memo)", "CLOSING SHIFT MEMO (NON-POSTING)")) ?></td></tr>
            <tr class="qb-indent-2">
              <td><?= e(staffT("ប្រាក់ទទួលផ្ទាល់ជាដុល្លារ (Direct USD Tendered)")) ?></td>
              <td class="num">—</td>
              <td class="num"><?= acctMoney((int)$summary['usd']) ?></td>
              <td class="num">—</td>
              <td class="num">—</td>
            </tr>
            <tr class="qb-indent-2">
              <td><?= e(staffT("ប្រាក់ទទួលផ្ទាល់ជារៀល (Direct KHR Tendered)")) ?></td>
              <td class="num">—</td>
              <td class="num">—</td>
              <td class="num"><?= tenderAmount((int)$summary['khr'], 'KHR') ?></td>
              <td class="num">—</td>
            </tr>
            <tr class="qb-indent-2">
              <td><?= e(staffT("កម្ម៉ង់ដែលបានបោះបង់ (Cancelled Orders — Excluded)")) ?></td>
              <td class="num"><?= (int)$cancelled['cnt'] ?></td>
              <td class="num <?= (int)$cancelled['total_cents'] > 0 ? 'qb-neg' : '' ?>"><?= acctMoney((int)$cancelled['total_cents']) ?></td>
              <td class="num"><?= tenderAmount(rielFromCents((int)$cancelled['total_cents'], $rate), 'KHR') ?></td>
              <td class="num">—</td>
            </tr>
          </tbody>
        </table>
      </div>

      <footer class="qb-signoff">
        <div><div class="qb-sign-line"></div><span><?= e(staffL("រៀបចំដោយ (Cashier)", "Prepared by (Cashier)")) ?></span></div>
        <div><div class="qb-sign-line"></div><span><?= e(staffL("ត្រួតពិនិត្យដោយ (Manager)", "Verified by (Manager)")) ?></span></div>
        <div><div class="qb-sign-line"></div><span><?= e(staffL("អនុម័តដោយ (Owner)", "Approved by (Owner)")) ?></span></div>
      </footer>
    </article>
  </div>

  <!-- TAB 2: QuickBooks Sales by Product/Service Summary + Trend & Peak Hours Charts -->
  <div class="sales-subpanel" data-sales-panel="products" hidden>
    <article class="panel-card qb-sheet" style="max-width:none;margin-bottom:16px">
      <div class="sales-card-head">
        <h2><?= srIcon('layers', 16) ?> <?= e(staffL("របាយការណ៍លក់តាមមុខទំនិញ (Sales by Product/Service Summary)", "Sales by Product / Service Summary")) ?></h2>
        <small><?= e($periodLabel) ?> · <?= count($byProduct) ?> <?= e(staffT("មុខទំនិញ")) ?></small>
      </div>
      <div class="sales-table-wrap">
        <table class="qb-table">
          <thead>
            <tr>
              <th><?= e(staffL("ប្រភេទ / មុខទំនិញ (Product / Service)", "Category / Product")) ?></th>
              <th class="num"><?= e(staffT("ចំនួន")) ?></th>
              <th class="num"><?= e(staffT("តម្លៃមធ្យម")) ?></th>
              <th class="num"><?= e(staffT("សរុប (USD)")) ?></th>
              <th class="num">% of Gross</th>
            </tr>
          </thead>
          <tbody>
            <?php
              $grandProdQty = 0;
              $grandProdCents = 0;
              foreach ($productsGrouped as $catName => $catItems):
                $subQty = 0;
                $subCents = 0;
            ?>
            <tr class="qb-sec-row"><td colspan="5"><?= e($catName) ?></td></tr>
            <?php foreach ($catItems as $pr):
              $q = (int)$pr['qty'];
              $c = (int)$pr['gross_cents'];
              $avg = $q > 0 ? (int)round($c / $q) : 0;
              $subQty += $q;
              $subCents += $c;
              $grandProdQty += $q;
              $grandProdCents += $c;
            ?>
            <tr class="qb-indent">
              <td><?= e(staffName($pr['item_name_km'], $pr['item_name_en'])) ?></td>
              <td class="num"><?= $q ?></td>
              <td class="num"><?= acctMoney($avg) ?></td>
              <td class="num"><?= acctMoney($c) ?></td>
              <td class="num"><?= number_format(($c / $grossDivisor) * 100, 1) ?>%</td>
            </tr>
            <?php endforeach; ?>
            <tr class="qb-subtotal">
              <td><?= e(staffT("សរុប")) ?> — <?= e($catName) ?></td>
              <td class="num"><?= $subQty ?></td>
              <td class="num">—</td>
              <td class="num"><?= acctMoney($subCents) ?></td>
              <td class="num"><?= number_format(($subCents / $grossDivisor) * 100, 1) ?>%</td>
            </tr>
            <?php endforeach; ?>
            <?php if ($productsGrouped): ?>
            <tr class="qb-grand">
              <td>TOTAL</td>
              <td class="num"><?= $grandProdQty ?></td>
              <td class="num">—</td>
              <td class="num qb-pos"><?= acctMoney($grandProdCents) ?></td>
              <td class="num">100.0%</td>
            </tr>
            <?php else: ?>
            <tr><td colspan="5" style="text-align:center;padding:20px;color:var(--admin-muted,#64748b)"><?= e(staffT("មិនមានទិន្នន័យ")) ?></td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </article>

    <section class="sales-analytics">
      <div class="panel-card">
        <div class="sales-card-head">
          <h2><?= srIcon('chart-no-axes-combined', 16) ?> <?= e(staffT("ចំណូលតាមថ្ងៃ")) ?></h2>
          <small><?= $from === $to ? e(staffT("7 ថ្ងៃចុងក្រោយ")) : e($periodLabel) ?></small>
        </div>
        <?php if ($trend): ?>
        <div class="trend-list">
          <?php foreach ($trend as $point):
            $pct = max(3, round(100 * (int)$point['net'] / $maxTrend, 1));
            $isSelectedDay = ($from === $to && $point['day'] === $from);
          ?>
          <div class="trend-row<?= $isSelectedDay ? ' is-today' : '' ?>">
            <span><?= e($point['day']) ?></span>
            <div class="trend-track"><div class="trend-fill" style="width:<?= $pct ?>%"></div></div>
            <strong class="trend-val"><?= usdCents((int)$point['net']) ?></strong>
          </div>
          <?php endforeach; ?>
        </div>
        <?php else: ?>
        <p class="modal-hint" style="margin:0"><?= e(staffT("មិនមានទិន្នន័យ")) ?></p>
        <?php endif; ?>
      </div>

      <div class="panel-card">
        <div class="sales-card-head">
          <h2><?= srIcon('clock', 16) ?> <?= e(staffT("ម៉ោងលក់ដាច់បំផុត (Peak Hours)")) ?></h2>
          <?php if ($peakHourRow): ?>
          <span class="sr-pill-accent"><?= srIcon('trending-up', 12) ?> <?= sprintf('%02d:00–%02d:59', (int)$peakHourRow['hr'], (int)$peakHourRow['hr']) ?> · <?= usdCents((int)$peakHourRow['net']) ?></span>
          <?php endif; ?>
        </div>
        <?php if ($hourRows): ?>
        <div class="hours-chart">
          <?php foreach ($hourRows as $hr):
            $hPct = max(6, round(100 * (int)$hr['net'] / $maxHourNet, 1));
            $isPeak = $peakHourRow && (int)$hr['hr'] === (int)$peakHourRow['hr'];
            $hLabel = sprintf('%02d', (int)$hr['hr']);
          ?>
          <div class="hour-col<?= $isPeak ? ' is-peak' : '' ?>" title="<?= e($hLabel . ':00 · ' . usdCents((int)$hr['net']) . ' (' . (int)$hr['cnt'] . ' tx)') ?>">
            <div class="hour-bar-wrap"><div class="hour-bar" style="height:<?= $hPct ?>%"></div></div>
            <span class="hour-lbl"><?= $hLabel ?>h</span>
          </div>
          <?php endforeach; ?>
        </div>
        <?php else: ?>
        <p class="modal-hint" style="margin:0"><?= e(staffT("មិនមានទិន្នន័យ")) ?></p>
        <?php endif; ?>
      </div>
    </section>
  </div>

  <!-- TAB 3: Deep Cafe & Restaurant Insights (Day-of-Week, Dine-in/Takeaway, Drink Options, Slow-Moving) -->
  <div class="sales-subpanel" data-sales-panel="insights" hidden>
    <section class="sales-analytics">
      <!-- Day of Week Performance -->
      <div class="panel-card">
        <div class="sales-card-head">
          <h2><?= srIcon('calendar', 16) ?> <?= e(staffT("ចំណូលតាមថ្ងៃក្នុងសប្ដាហ៍ (ចន្ទ–អាទិត្យ)")) ?></h2>
          <?php if ($bestDowKey): ?>
          <span class="sr-pill-accent"><?= srIcon('award', 12) ?> <?= e(staffName($dowData[$bestDowKey]['km'], $dowData[$bestDowKey]['en'])) ?> · <?= usdCents($bestDowVal) ?></span>
          <?php endif; ?>
        </div>
        <div class="hours-chart">
          <?php foreach ($dowData as $dKey => $dv):
            $dPct = $dv['net'] > 0 ? max(8, round(100 * $dv['net'] / $maxDowNet, 1)) : 3;
            $isBestDay = $bestDowKey === $dKey && $dv['net'] > 0;
          ?>
          <div class="hour-col<?= $isBestDay ? ' is-peak' : '' ?>" title="<?= e(staffName($dv['km'], $dv['en']) . ': ' . usdCents($dv['net']) . ' (' . $dv['cnt'] . ' tx)') ?>">
            <div class="hour-bar-wrap"><div class="hour-bar" style="height:<?= $dPct ?>%;<?= $dv['net'] === 0 ? 'opacity:.22' : '' ?>"></div></div>
            <span class="hour-lbl"><?= e(staffName($dv['km'], $dv['en'])) ?></span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Dine-in vs Takeaway + Drink Customizations -->
      <div class="panel-card">
        <div class="sales-card-head">
          <h2><?= srIcon('utensils', 16) ?> <?= e(staffT("ញ៉ាំនៅហាង vs ខ្ចប់ទៅផ្ទះ & ជម្រើសភេសជ្ជៈ")) ?></h2>
          <small><?= $modeTotalCnt ?> Order</small>
        </div>
        <div style="margin-bottom:14px">
          <div class="sales-ratio-track" style="height:10px">
            <div class="sales-ratio-cash" style="width:<?= $dineInPct ?>%"></div>
            <div class="sales-ratio-khqr" style="width:<?= $takeawayPct ?>%"></div>
          </div>
          <div class="sales-ratio-legend" style="margin-top:7px">
            <span><i class="legend-dot" style="background:#10b981"></i><?= e(staffT("ញ៉ាំនៅហាង")) ?> <?= $dineInPct ?>% (<?= $dineIn['cnt'] ?> · <?= acctMoney($dineIn['cents']) ?>)</span>
            <span><i class="legend-dot" style="background:#6366f1"></i><?= e(staffT("ខ្ចប់ទៅផ្ទះ")) ?> <?= $takeawayPct ?>% (<?= $takeaway['cnt'] ?> · <?= acctMoney($takeaway['cents']) ?>)</span>
          </div>
        </div>
        <div class="sr-opt-grid">
          <?php foreach ([
              'size'     => ['layers', staffT('ទំហំ (Size)')],
              'sugar'    => ['coffee', staffT('កម្រិតស្ករ (Sugar)')],
              'toppings' => ['award', staffT('Toppings ពេញនិយម')],
          ] as $oKey => [$oIcon, $oTitle]): ?>
          <div class="sr-opt-box">
            <strong style="display:flex;align-items:center;gap:5px;font-size:11.5px;color:var(--admin-muted,#64748b);margin-bottom:8px"><?= srIcon($oIcon, 13) ?> <?= e($oTitle) ?></strong>
            <?php if (!empty($optStats[$oKey])): ?>
              <?php foreach (array_slice($optStats[$oKey], 0, 4, true) as $lbl => $cnt): ?>
              <div style="display:flex;justify-content:space-between;font-size:12.5px;padding:2px 0;font-variant-numeric:tabular-nums">
                <span><?= e($lbl) ?></span><strong><?= (int)$cnt ?>×</strong>
              </div>
              <?php endforeach; ?>
            <?php else: ?>
              <small style="color:var(--admin-muted,#64748b)">—</small>
            <?php endif; ?>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <!-- Slow-Moving & Zero-Sales Menu Items -->
    <section class="panel-card" style="margin-bottom:16px">
      <div class="sales-card-head">
        <h2><?= srIcon('shopping-bag', 16) ?> <?= e(staffT("មុខទំនិញលក់មិនសូវដាច់ / គ្មានអ្នកកម្ម៉ង់ (Slow-Moving)")) ?></h2>
        <span class="badge <?= $zeroSoldCount > 0 ? 'bg-warning text-dark' : 'bg-success' ?>"><?= $zeroSoldCount ?> <?= e(staffT("មុខលក់បាន 0")) ?></span>
      </div>
      <div class="sales-table-wrap">
        <table class="qb-table">
          <thead>
            <tr>
              <th><?= e(staffT("មុខទំនិញ")) ?></th>
              <th><?= e(staffT("ប្រភេទ")) ?></th>
              <th class="num"><?= e(staffT("តម្លៃ")) ?></th>
              <th class="num"><?= e(staffT("ចំនួនលក់ក្នុងរយៈពេលនេះ")) ?></th>
              <th><?= e(staffT("ការណែនាំ")) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($slowItems as $si):
              $sq = (int)$si['sold_qty'];
            ?>
            <tr>
              <td><strong><?= e(staffName($si['name_km'], $si['name_en'])) ?></strong></td>
              <td><?= e(staffName($si['cat_km'], $si['cat_en'])) ?></td>
              <td class="num"><?= formatPrice($si['price']) ?></td>
              <td class="num"><span class="badge <?= $sq === 0 ? 'bg-danger' : 'bg-warning text-dark' ?>"><?= $sq ?>×</span></td>
              <td style="font-size:12px;color:var(--admin-muted,#64748b)"><?= $sq === 0 ? e(staffT("គួរដាក់ Promo ឬកែម៉ឺនុយ")) : e(staffT("លក់បានតិច")) ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$slowItems): ?>
            <tr><td colspan="5" style="text-align:center;color:var(--admin-muted,#64748b)"><?= e(staffT("មិនមានទិន្នន័យ")) ?></td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>

  <!-- TAB 4: QuickBooks Transaction Detail Ledger with Running Balance -->
  <div class="sales-subpanel" data-sales-panel="ledger" hidden>
    <section class="panel-card">
      <div class="sales-card-head">
        <h2><?= srIcon('book-open-text', 16) ?> <?= e(staffL("សៀវភៅកត់ត្រាប្រតិបត្តិការ (Transaction Detail Ledger)", "Transaction Detail Ledger")) ?> <span class="tab-count"><?= count($ledgerDisplay) ?></span></h2>
        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center" class="no-print">
          <select id="ledgerMethodFilter" class="form-select" style="width:auto;min-height:36px;padding:5px 30px 5px 10px;font-size:13px">
            <option value=""><?= e(staffT("គណនីទាំងអស់")) ?></option>
            <option value="CASH">1010 · Cash</option>
            <option value="KHQR">1020 · KHQR</option>
          </select>
          <input type="search" id="receiptSearchInput" class="form-control" placeholder="<?= e(staffT("ស្វែងរកវិក្កយបត្រ (កូដ / តុ / Cashier)...")) ?>" style="max-width:250px;min-height:36px;padding:5px 12px;margin:0" autocomplete="off">
        </div>
      </div>
      <div class="sales-table-wrap">
        <table class="qb-table">
          <thead>
            <tr>
              <th><?= e(staffT("ពេលវេលា")) ?></th>
              <th>Type</th>
              <th>Num</th>
              <th><?= e(staffT("តុ")) ?></th>
              <th><?= e(staffL("គិតលុយ", "Cashier")) ?></th>
              <th>Account</th>
              <th class="num"><?= e(staffL("បញ្ចុះតម្លៃ", "Discount")) ?></th>
              <th class="num"><?= e(staffT("សុទ្ធ")) ?></th>
              <th class="num"><?= e(staffT("សមតុល្យ (Balance)")) ?></th>
              <th class="no-print"></th>
            </tr>
          </thead>
          <tbody id="receiptTableBody">
            <?php foreach ($ledgerDisplay as $tx):
              $acctName = $tx['method'] === 'KHQR' ? '1020 · KHQR' : ($tx['method'] === 'CASH' ? '1010 · Cash' : '1015 · Legacy');
              $isLegacy = $tx['method'] === 'LEGACY';
            ?>
            <tr data-receipt-row data-method="<?= e($tx['method']) ?>">
              <td style="white-space:nowrap;font-size:12px"><?= e($tx['paid_at']) ?></td>
              <td><span class="badge bg-secondary" style="font-size:11px">Sales Receipt</span></td>
              <td><code><?= e($tx['reference']) ?></code></td>
              <td><strong><?= e($tx['table_code']) ?></strong></td>
              <td><?= e($tx['cashier_name']) ?></td>
              <td><span class="badge <?= $tx['method'] === 'KHQR' ? 'bg-primary' : ($tx['method'] === 'CASH' ? 'bg-success' : 'bg-secondary') ?>"><?= e($acctName) ?></span></td>
              <td class="num <?= (int)$tx['discount_cents'] > 0 ? 'qb-neg' : '' ?>"><?= (int)$tx['discount_cents'] > 0 ? acctMoney((int)$tx['discount_cents'], true) : '—' ?></td>
              <td class="num"><strong><?= acctMoney((int)$tx['net_cents']) ?></strong></td>
              <td class="num" style="color:var(--admin-primary,#2563eb);font-weight:750"><?= acctMoney((int)$tx['running_cents']) ?></td>
              <td class="no-print">
                <?php if (!$isLegacy): ?>
                <a class="edit-link" href="../cashier/receipt?code=<?= rawurlencode($tx['reference']) ?>" data-ui-icon="eye"><?= e(staffT("មើល")) ?></a>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
            <?php if ($ledgerDisplay): ?>
            <tr class="qb-grand">
              <td colspan="6">TOTAL (<?= count($ledgerDisplay) ?>)</td>
              <td class="num qb-neg"><?= (int)$summary['discount'] > 0 ? acctMoney((int)$summary['discount'], true) : '—' ?></td>
              <td class="num qb-pos"><?= acctMoney((int)$summary['net']) ?></td>
              <td class="num"><?= acctMoney($running) ?></td>
              <td class="no-print"></td>
            </tr>
            <?php else: ?>
            <tr><td colspan="10" style="text-align:center;padding:22px;color:var(--admin-muted,#64748b)"><?= e(staffT("មិនមានវិក្កយបត្រ")) ?></td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>

  <!-- TAB 4: Top Tables, Cashier Shift Performance & Cancelled Orders -->
  <div class="sales-subpanel" data-sales-panel="team" hidden>
    <section class="sales-analytics">
      <div class="panel-card">
        <div class="sales-card-head">
          <h2><?= srIcon('layout-dashboard', 16) ?> <?= e(staffT("ចំណូលតាមតុ (Top Tables)")) ?></h2>
          <small><?= count($byTable) ?> <?= e(staffT("តុ")) ?></small>
        </div>
        <?php if ($byTable): ?>
        <div class="top-list">
          <?php foreach ($byTable as $idx => $tb):
            $tPct = max(4, round(100 * (int)$tb['net'] / $maxTableNet, 1));
          ?>
          <div class="top-item">
            <div class="top-item-line">
              <span class="top-item-name"><span class="top-rank">#<?= $idx + 1 ?></span><?= e(staffT("តុ ") . $tb['table_code']) ?></span>
              <span class="top-item-meta"><span class="badge bg-secondary"><?= (int)$tb['visits'] ?> <?= e(staffT("វិក្កយបត្រ")) ?></span><strong><?= usdCents((int)$tb['net']) ?></strong></span>
            </div>
            <div class="top-bar-track"><div class="top-bar-fill" style="width:<?= $tPct ?>%"></div></div>
          </div>
          <?php endforeach; ?>
        </div>
        <?php else: ?>
        <p class="modal-hint" style="margin:0"><?= e(staffT("មិនមានទិន្នន័យ")) ?></p>
        <?php endif; ?>
      </div>

      <div class="panel-card">
        <div class="sales-card-head">
          <h2><?= srIcon('users-round', 16) ?> <?= e(staffT("សង្ខេបតាមបុគ្គលិកគិតលុយ (Cashier)")) ?></h2>
          <small><?= e($periodLabel) ?></small>
        </div>
        <div class="sales-table-wrap">
          <table class="qb-table">
            <thead>
              <tr>
                <th><?= e(staffL("គិតលុយ", "Cashier")) ?></th>
                <th class="num"><?= e(staffL("វិក្កយបត្រ", "Receipts")) ?></th>
                <th class="num">Cash</th>
                <th class="num">KHQR</th>
                <th class="num"><?= e(staffL("បញ្ចុះតម្លៃ", "Discount")) ?></th>
                <th class="num"><?= e(staffT("សុទ្ធ")) ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($byCashier as $cs): ?>
              <tr>
                <td><strong><?= e($cs['cashier_name']) ?></strong></td>
                <td class="num"><?= (int)$cs['receipts'] ?></td>
                <td class="num"><?= acctMoney((int)$cs['cash_cents']) ?></td>
                <td class="num"><?= acctMoney((int)$cs['khqr_cents']) ?></td>
                <td class="num <?= (int)$cs['discount_cents'] > 0 ? 'qb-neg' : '' ?>"><?= (int)$cs['discount_cents'] > 0 ? acctMoney((int)$cs['discount_cents'], true) : '—' ?></td>
                <td class="num"><strong><?= acctMoney((int)$cs['net_cents']) ?></strong></td>
              </tr>
              <?php endforeach; ?>
              <?php if (!$byCashier): ?>
              <tr><td colspan="6" style="text-align:center;color:var(--admin-muted,#64748b)"><?= e(staffT("មិនមានទិន្នន័យ")) ?></td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <section class="panel-card" style="margin-bottom:16px">
      <div class="sales-card-head">
        <h2><?= srIcon('badge-percent', 16) ?> <?= e(staffT("របាយការណ៍លម្អិតការបញ្ចុះតម្លៃ (Discount Audit)")) ?></h2>
        <span class="badge <?= count($discountRows) > 0 ? 'bg-warning text-dark' : 'bg-secondary' ?>"><?= count($discountRows) ?> <?= e(staffT("វិក្កយបត្រ")) ?> · −<?= usdCents((int)$summary['discount']) ?></span>
      </div>
      <?php if ($discountRows): ?>
      <div class="sales-table-wrap">
        <table class="qb-table">
          <thead>
            <tr>
              <th><?= e(staffT("លេខវិក្កយបត្រ")) ?></th>
              <th><?= e(staffT("តុ")) ?></th>
              <th><?= e(staffL("គិតលុយ", "Cashier")) ?></th>
              <th><?= e(staffT("ប្រភេទ")) ?></th>
              <th class="num"><?= e(staffT("សរុបដើម")) ?></th>
              <th class="num"><?= e(staffL("បញ្ចុះតម្លៃ", "Discount")) ?></th>
              <th class="num"><?= e(staffT("សុទ្ធ")) ?></th>
              <th><?= e(staffT("ពេលវេលា")) ?></th>
              <th class="no-print"></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($discountRows as $dr):
              $dDesc = $dr['discount_type'] === 'PERCENT'
                ? (rtrim(rtrim(number_format((float)$dr['discount_value'], 2), '0'), '.') . '%')
                : ('$' . number_format((float)$dr['discount_value'], 2));
            ?>
            <tr>
              <td><code><?= e($dr['receipt_code']) ?></code></td>
              <td><strong><?= e($dr['table_code']) ?></strong></td>
              <td><?= e($dr['cashier_name']) ?></td>
              <td><span class="badge bg-warning text-dark"><?= e($dr['discount_type'] . ' (' . $dDesc . ')') ?></span></td>
              <td class="num"><?= acctMoney((int)$dr['gross_cents']) ?></td>
              <td class="num qb-neg" style="font-weight:800"><?= acctMoney((int)$dr['discount_cents'], true) ?></td>
              <td class="num"><strong><?= acctMoney((int)$dr['net_cents']) ?></strong></td>
              <td style="white-space:nowrap;font-size:12px"><?= e($dr['paid_at']) ?></td>
              <td class="no-print"><a class="edit-link" href="../cashier/receipt?code=<?= rawurlencode($dr['receipt_code']) ?>" data-ui-icon="eye"><?= e(staffT("មើល")) ?></a></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php else: ?>
      <p class="modal-hint" style="margin:0;display:flex;align-items:center;gap:6px"><?= srIcon('circle-check', 15) ?> <?= e(staffT("មិនមានការបញ្ចុះតម្លៃក្នុងរយៈពេលនេះទេ។")) ?></p>
      <?php endif; ?>
    </section>

    <section class="panel-card">
      <div class="sales-card-head">
        <h2><?= srIcon('ban', 16) ?> <?= e(staffT("កម្ម៉ង់ដែលបានបោះបង់ (Cancelled Orders)")) ?></h2>
        <span class="badge <?= (int)$cancelled['cnt'] > 0 ? 'bg-danger' : 'bg-secondary' ?>"><?= (int)$cancelled['cnt'] ?> Order · <?= acctMoney((int)$cancelled['total_cents']) ?></span>
      </div>
      <?php if ($cancelledList): ?>
      <div class="sales-table-wrap">
        <table class="qb-table">
          <thead>
            <tr>
              <th><?= e(staffT("លេខ Order")) ?></th>
              <th><?= e(staffT("តុ")) ?></th>
              <th class="num"><?= e(staffT("ទឹកប្រាក់ដើម")) ?></th>
              <th><?= e(staffT("កំណត់ចំណាំ")) ?></th>
              <th><?= e(staffT("ពេលវេលា")) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($cancelledList as $co): ?>
            <tr>
              <td><code><?= e($co['order_code']) ?></code></td>
              <td><strong><?= e($co['table_code']) ?></strong></td>
              <td class="num qb-neg" style="font-weight:700"><?= formatPrice($co['total_amount']) ?></td>
              <td><?= e($co['customer_note'] ?: '—') ?></td>
              <td style="white-space:nowrap;font-size:12.5px"><?= e($co['created_at']) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php else: ?>
      <p class="modal-hint" style="margin:0;display:flex;align-items:center;gap:6px"><?= srIcon('circle-check', 15) ?> <?= e(staffT("មិនមានកម្ម៉ង់បោះបង់ក្នុងរយៈពេលនេះទេ។")) ?></p>
      <?php endif; ?>
    </section>
  </div>

  <!-- TAB 6: QuickBooks-Style All Reports Library & Export Center (15 Reports) -->
  <?php
    $pQ = 'from=' . rawurlencode($from) . '&to=' . rawurlencode($to);
    $reportGroups = [
      [
        'key' => 'catalog',
        'icon' => 'coffee',
        'title' => staffL('បញ្ជីទិន្នន័យមូលដ្ឋានក្នុងហាង (Master Lists & Catalog)', 'Master Lists & Store Catalog'),
        'hint' => staffL('ទាញយកទិន្នន័យបច្ចុប្បន្នទាំងអស់ (មិនកំណត់ថ្ងៃ)', 'Live store snapshot — not limited by date range'),
        'items' => [
          [
            'icon' => 'coffee', 'tone' => 'is-amber',
            'title' => staffL('បញ្ជីមុខទំនិញ និងតម្លៃទាំងអស់', 'Full Menu & Price List'),
            'desc' => staffL('គ្រប់មុខទំនិញទាំងអស់៖ ឈ្មោះខ្មែរ/អង់គ្លេស ប្រភេទ តម្លៃ USD/KHR ស្លាក ជម្រើសភេសជ្ជៈ និងស្ថានភាព', 'All items with category, USD/KHR price, badges, drink options, and availability'),
            'badge' => $cntMenuItems . ' ' . staffL('មុខ', 'items'),
            'csv' => 'report-export?type=menu_catalog',
            'print' => 'report-export?type=menu_catalog&format=print',
          ],
          [
            'icon' => 'folder', 'tone' => 'is-indigo',
            'title' => staffL('បញ្ជីប្រភេទមុខទំនិញ (Categories)', 'Categories Directory'),
            'desc' => staffL('ប្រភេទនីមួយៗ ចំនួនទំនិញសរុប ចំនួនមានលក់/អស់ និងតម្លៃទាបបំផុត-ខ្ពស់បំផុត', 'All categories with item counts, availability, and min/max pricing'),
            'badge' => $cntCategories . ' ' . staffL('ប្រភេទ', 'cats'),
            'csv' => 'report-export?type=categories_list',
            'print' => 'report-export?type=categories_list&format=print',
          ],
          [
            'icon' => 'qr-code', 'tone' => '',
            'title' => staffL('បញ្ជីតុ កៅអី និង QR Menu Links', 'Tables, Seats & QR Links'),
            'desc' => staffL('លេខកូដតុ ឈ្មោះតុ ចំនួនកៅអី ស្ថានភាពតុ និងលីង QR Menu ផ្ទាល់របស់តុនីមួយៗ', 'All tables with seat capacities, active status, and direct QR menu URLs'),
            'badge' => $cntTables . ' ' . staffL('តុ', 'tables'),
            'csv' => 'report-export?type=tables_directory',
            'print' => 'report-export?type=tables_directory&format=print',
          ],
          [
            'icon' => 'users-round', 'tone' => 'is-green',
            'title' => staffL('បញ្ជីគណនីបុគ្គលិក (Staff Directory)', 'Staff & Admin Accounts'),
            'desc' => staffL('បញ្ជីអ្នកប្រើប្រាស់ប្រព័ន្ធ តួនាទី (Owner / Staff) និងស្ថានភាពគណនី', 'All staff and owner accounts, roles, and security status'),
            'badge' => $cntAdmins . ' ' . staffL('នាក់', 'users'),
            'csv' => 'report-export?type=staff_directory',
            'print' => 'report-export?type=staff_directory&format=print',
          ],
        ],
      ],
      [
        'key' => 'financial',
        'icon' => 'file-spreadsheet',
        'title' => staffL('របាយការណ៍ហិរញ្ញវត្ថុ និងការលក់ (Financial & Sales)', 'Financial & Sales Reports'),
        'hint' => staffL('គណនាតាមរយៈពេលដែលបានជ្រើស', 'Uses selected period') . ': ' . $periodLabel,
        'items' => [
          [
            'icon' => 'file-spreadsheet', 'tone' => 'is-green',
            'title' => 'QuickBooks Online Journal (.CSV)',
            'desc' => staffL('ឯកសារ Journal Entry មាន Debits = Credits ស្មើគ្នា សម្រាប់ Import ចូល QuickBooks Online', 'Balanced daily Journal Entry (Debits = Credits) ready for QuickBooks Online'),
            'badge' => 'QBO',
            'csv' => 'sales?' . $pQ . '&export=qb_csv',
            'csvLabel' => 'Download QBO (.CSV)',
            'print' => '',
          ],
          [
            'icon' => 'book-open-text', 'tone' => 'is-indigo',
            'title' => 'QuickBooks Desktop (.IIF)',
            'desc' => staffL('ឯកសារ General Journal TRNS/SPL សម្រាប់ Import ចូលកម្មវិធី QuickBooks Desktop', 'General Journal TRNS/SPL import format for QuickBooks Desktop'),
            'badge' => 'QBD',
            'csv' => 'sales?' . $pQ . '&export=qb_iif',
            'csvLabel' => 'Download (.IIF)',
            'print' => '',
          ],
          [
            'icon' => 'receipt-text', 'tone' => '',
            'title' => staffL('បញ្ជីវិក្កយបត្រលម្អិត (Receipts Ledger)', 'Receipts & Transaction Ledger'),
            'desc' => staffL('រាល់វិក្កយបត្រដែលបានគិតលុយ លេខតុ Cashier គណនី Cash/KHQR Gross/Discount/Net', 'Line-by-line paid receipts with table, cashier, payment account, and net USD'),
            'badge' => count($ledgerDisplay) . ' tx',
            'csv' => 'sales?' . $pQ . '&export=csv',
            'print' => '',
          ],
          [
            'icon' => 'calendar', 'tone' => 'is-green',
            'title' => staffL('របាយការណ៍លក់ប្រចាំថ្ងៃ (Daily Sales)', 'Daily Sales Breakdown'),
            'desc' => staffL('សង្ខេបការលក់តាមថ្ងៃនីមួយៗ៖ វិក្កយបត្រ Gross, Discount, Net USD/KHR, Cash & KHQR', 'Day-by-day revenue summary with Cash, KHQR, discounts, and average ticket'),
            'badge' => $spanDays . 'd',
            'csv' => 'report-export?type=daily_sales&' . $pQ,
            'print' => 'report-export?type=daily_sales&format=print&' . $pQ,
          ],
          [
            'icon' => 'layers', 'tone' => 'is-indigo',
            'title' => staffL('របាយការណ៍លក់តាមប្រភេទ (By Category)', 'Sales by Category'),
            'desc' => staffL('ចំនួនលក់ ចំណូល USD/KHR និងភាគរយចំណែកលក់តាមប្រភេទមុខទំនិញនីមួយៗ', 'Units sold, USD/KHR revenue, and % share per menu category'),
            'badge' => count($byCategory) . ' ' . staffL('ប្រភេទ', 'cats'),
            'csv' => 'report-export?type=sales_by_category&' . $pQ,
            'print' => 'report-export?type=sales_by_category&format=print&' . $pQ,
          ],
          [
            'icon' => 'award', 'tone' => 'is-amber',
            'title' => staffL('របាយការណ៍លក់តាមទំនិញ + លក់យឺត', 'Sales by Product & Slow-Moving'),
            'desc' => staffL('រាល់មុខទំនិញទាំងអស់ ទាំងលក់ដាច់ និងលក់បាន 0 ដើម្បីងាយវិភាគ Menu', 'Every menu item including top sellers and zero-sales slow movers'),
            'badge' => $cntMenuItems . ' ' . staffL('មុខ', 'items'),
            'csv' => 'report-export?type=sales_by_product&' . $pQ,
            'print' => 'report-export?type=sales_by_product&format=print&' . $pQ,
          ],
          [
            'icon' => 'layout-dashboard', 'tone' => '',
            'title' => staffL('របាយការណ៍លក់តាមតុ (Sales by Table)', 'Sales by Table'),
            'desc' => staffL('ចំនួនដងភ្ញៀវចូលអង្គុយ ការលក់សរុប និងមធ្យមចំណាយក្នុងមួយតុ', 'Visits, gross/net revenue, and average check per dining table'),
            'badge' => count($byTable) . ' ' . staffL('តុ', 'tables'),
            'csv' => 'report-export?type=sales_by_table&' . $pQ,
            'print' => 'report-export?type=sales_by_table&format=print&' . $pQ,
          ],
          [
            'icon' => 'wallet', 'tone' => 'is-green',
            'title' => staffL('របាយការណ៍វេន Cashier (Shift Report)', 'Cashier Shift & Settlement'),
            'desc' => staffL('ការប្រមូលសាច់ប្រាក់ Cash & KHQR តាមបុគ្គលិកគិតលុយនីមួយៗ + ហត្ថលេខាផ្ទៀងផ្ទាត់', 'Cash & KHQR totals per cashier with printable sign-off sheet'),
            'badge' => count($byCashier) . ' ' . staffL('នាក់', 'staff'),
            'csv' => 'report-export?type=cashier_shifts&' . $pQ,
            'print' => 'report-export?type=cashier_shifts&format=print&' . $pQ,
          ],
        ],
      ],
      [
        'key' => 'audit',
        'icon' => 'shield',
        'title' => staffL('របាយការណ៍ត្រួតពិនិត្យ & សុវត្ថិភាពថៅកែ (Control & Audit)', 'Owner Control & Security Audit'),
        'hint' => staffL('ត្រួតពិនិត្យ Discount, ការលុបកម្ម៉ង់ និងប្រវត្តិសកម្មភាពប្រព័ន្ធ', 'Track discounts, voids, and security activity logs'),
        'items' => [
          [
            'icon' => 'badge-percent', 'tone' => 'is-amber',
            'title' => staffL('របាយការណ៍បញ្ចុះតម្លៃ (Discount Audit)', 'Discount Audit Report'),
            'desc' => staffL('គ្រប់វិក្កយបត្រមាន Discount បង្ហាញអ្នកបញ្ចុះ ចំនួនទឹកប្រាក់ និងភាគរយបញ្ចុះ', 'Every discounted receipt with cashier accountability and discount %'),
            'badge' => count($discountRows) . ' ' . staffL('ដង', 'rows'),
            'csv' => 'report-export?type=discounts_audit&' . $pQ,
            'print' => 'report-export?type=discounts_audit&format=print&' . $pQ,
          ],
          [
            'icon' => 'ban', 'tone' => 'is-rose',
            'title' => staffL('របាយការណ៍កម្ម៉ង់បានបោះបង់ (Voided)', 'Cancelled / Voided Orders'),
            'desc' => staffL('រាល់កម្ម៉ង់ដែលត្រូវបានលុប លម្អិតមុខទំនិញ តម្លៃ និងកំណត់ចំណាំ', 'All cancelled orders with item list, voided USD value, and notes'),
            'badge' => (int)$cancelled['cnt'] . ' ' . staffL('កម្ម៉ង់', 'orders'),
            'csv' => 'report-export?type=cancelled_orders&' . $pQ,
            'print' => 'report-export?type=cancelled_orders&format=print&' . $pQ,
          ],
          [
            'icon' => 'shield', 'tone' => 'is-rose',
            'title' => staffL('កំណត់ត្រាសុវត្ថិភាព (Security Audit Log)', 'Owner Security Audit Log'),
            'desc' => staffL('ប្រវត្តិ Login, ប្តូរតុ, កែ/លុបទំនិញ, ប្តូរ Settings និង IP Address ក្នុងរយៈពេលនេះ', 'Full log of logins, table moves, item edits/voids, settings, and IPs'),
            'badge' => $cntAuditLogs . ' logs',
            'csv' => 'report-export?type=security_audit&' . $pQ,
            'print' => 'report-export?type=security_audit&format=print&' . $pQ,
          ],
        ],
      ],
    ];
  ?>
  <div class="sales-subpanel" data-sales-panel="library" hidden>
    <div class="rl-toolbar">
      <div class="rl-search-wrap">
        <?= srIcon('search', 15) ?>
        <input type="search" id="rlSearchInput" class="note-input" placeholder="<?= e(staffL('ស្វែងរកឈ្មោះរបាយការណ៍ (ឧ. ទំនិញ, តុ, Cashier, QuickBooks)...', 'Find report by name (e.g. menu, table, cashier, audit)...')) ?>">
      </div>
      <div class="rl-pills" role="group">
        <button type="button" class="rl-pill active" data-rl-filter="all"><?= e(staffL('ទាំងអស់ (15)', 'All (15)')) ?></button>
        <button type="button" class="rl-pill" data-rl-filter="catalog"><?= e(staffL('បញ្ជីក្នុងហាង (4)', 'Master Lists (4)')) ?></button>
        <button type="button" class="rl-pill" data-rl-filter="financial"><?= e(staffL('ហិរញ្ញវត្ថុ & លក់ (8)', 'Financial & Sales (8)')) ?></button>
        <button type="button" class="rl-pill" data-rl-filter="audit"><?= e(staffL('ត្រួតពិនិត្យ & សុវត្ថិភាព (3)', 'Control & Audit (3)')) ?></button>
      </div>
    </div>

    <?php foreach ($reportGroups as $grp): ?>
    <section class="rl-group" data-rl-group="<?= e($grp['key']) ?>">
      <div class="rl-group-head">
        <h3><?= srIcon($grp['icon'], 16) ?> <span><?= e($grp['title']) ?></span></h3>
        <small><?= e($grp['hint']) ?></small>
      </div>
      <div class="rl-grid">
        <?php foreach ($grp['items'] as $rpt): ?>
        <article class="rl-card" data-rl-card data-rl-cat="<?= e($grp['key']) ?>">
          <div class="rl-card-top">
            <i class="rl-ico <?= e($rpt['tone']) ?>"><?= srIcon($rpt['icon'], 17) ?></i>
            <div class="rl-card-info">
              <div class="rl-card-title-row">
                <h4 class="rl-card-title"><?= e($rpt['title']) ?></h4>
                <span class="rl-badge"><?= e($rpt['badge']) ?></span>
              </div>
              <p class="rl-card-desc"><?= e($rpt['desc']) ?></p>
            </div>
          </div>
          <div class="rl-actions">
            <a class="rl-act-btn is-primary" href="<?= e($rpt['csv']) ?>"><?= srIcon('download', 13) ?> <span><?= e($rpt['csvLabel'] ?? 'Excel (.CSV)') ?></span></a>
            <?php if (!empty($rpt['print'])): ?>
            <a class="rl-act-btn" href="<?= e($rpt['print']) ?>" target="_blank" rel="noopener"><?= srIcon('printer', 13) ?> <span><?= e(staffL('មើល / Print PDF', 'View / Print')) ?></span></a>
            <?php endif; ?>
          </div>
        </article>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endforeach; ?>
    <p id="rlEmptyMsg" class="modal-hint" style="text-align:center;padding:24px" hidden><?= e(staffL('រកមិនឃើញរបាយការណ៍ដែលត្រូវនឹងពាក្យស្វែងរកទេ។', 'No matching reports found.')) ?></p>
  </div>

</main></div>
<script>
(() => {
  // Export dropdown menu
  const expWrap = document.getElementById('qbExportWrap');
  const expBtn = document.getElementById('qbExportBtn');
  const expMenu = document.getElementById('qbExportMenu');
  expBtn?.addEventListener('click', () => {
    const open = expMenu.hidden;
    expMenu.hidden = !open;
    expBtn.setAttribute('aria-expanded', String(open));
  });
  document.addEventListener('pointerdown', e => {
    if (expMenu && !expMenu.hidden && !expWrap?.contains(e.target)) {
      expMenu.hidden = true;
      expBtn?.setAttribute('aria-expanded', 'false');
    }
  });

  // Smooth Sub-Tabs (Zero Reload!)
  const subBtns = document.querySelectorAll('[data-sales-tab]');
  const subPanels = document.querySelectorAll('[data-sales-panel]');
  function activateSalesTab(target) {
    subBtns.forEach(b => {
      const on = b.dataset.salesTab === target;
      b.classList.toggle('active', on);
      b.setAttribute('aria-selected', String(on));
    });
    subPanels.forEach(p => { p.hidden = p.dataset.salesPanel !== target; });
  }
  subBtns.forEach(btn => {
    btn.addEventListener('click', () => activateSalesTab(btn.dataset.salesTab));
  });
  document.getElementById('qbOpenLibraryLink')?.addEventListener('click', e => {
    e.preventDefault();
    if (expMenu) { expMenu.hidden = true; expBtn?.setAttribute('aria-expanded', 'false'); }
    activateSalesTab('library');
    document.getElementById('rlSearchInput')?.focus();
  });

  // Report Library Instant Search + Category Filter
  const rlSearch = document.getElementById('rlSearchInput');
  const rlPills = document.querySelectorAll('[data-rl-filter]');
  const rlGroups = document.querySelectorAll('[data-rl-group]');
  const rlEmpty = document.getElementById('rlEmptyMsg');
  let rlActiveCat = 'all';
  function filterReportLibrary() {
    const q = (rlSearch?.value || '').trim().toLowerCase();
    let shown = 0;
    rlGroups.forEach(grp => {
      const gKey = grp.dataset.rlGroup;
      let grpShown = 0;
      grp.querySelectorAll('[data-rl-card]').forEach(card => {
        const matchCat = rlActiveCat === 'all' || gKey === rlActiveCat;
        const matchQ = !q || card.textContent.toLowerCase().includes(q);
        const ok = matchCat && matchQ;
        card.hidden = !ok;
        if (ok) { grpShown++; shown++; }
      });
      grp.hidden = grpShown === 0;
    });
    if (rlEmpty) rlEmpty.hidden = shown > 0;
  }
  rlSearch?.addEventListener('input', filterReportLibrary);
  rlPills.forEach(pill => {
    pill.addEventListener('click', () => {
      rlActiveCat = pill.dataset.rlFilter || 'all';
      rlPills.forEach(p => p.classList.toggle('active', p === pill));
      filterReportLibrary();
    });
  });

  // Modern Custom Date Range Picker Popover
  const wrap = document.getElementById('dateRangePicker');
  const trigger = document.getElementById('drpTrigger');
  const popover = document.getElementById('drpPopover');
  const titleEl = document.getElementById('drpMonthTitle');
  const wdEl = document.getElementById('drpWeekdays');
  const daysEl = document.getElementById('drpDays');
  const previewEl = document.getElementById('drpPreview');
  const applyBtn = document.getElementById('drpApply');
  const todayIso = <?= json_encode($today) ?>;
  let pickStart = <?= json_encode($from) ?>;
  let pickEnd = <?= json_encode($to) ?>;
  let hoverIso = '';
  let viewDate = new Date(pickEnd + 'T00:00:00');
  if (Number.isNaN(viewDate.getTime())) viewDate = new Date();

  const isEn = window.staffLanguage === 'en';
  const monthsKm = ['មករា','កុម្ភៈ','មីនា','មេសា','ឧសភា','មិថុនា','កក្កដា','សីហា','កញ្ញា','តុលា','វិច្ឆិកា','ធ្នូ'];
  const monthsEn = ['January','February','March','April','May','June','July','August','September','October','November','December'];
  const wds = isEn ? ['Su','Mo','Tu','We','Th','Fr','Sa'] : ['អា','ច','អ','ព','ព្រ','សុ','ស'];
  if (wdEl) wdEl.replaceChildren(...wds.map(w => { const s = document.createElement('span'); s.textContent = w; return s; }));

  function toIso(d) {
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  }
  function addDays(iso, delta) {
    const d = new Date(iso + 'T00:00:00');
    d.setDate(d.getDate() + delta);
    return toIso(d);
  }
  function goRange(f, t) {
    location.href = 'sales?from=' + encodeURIComponent(f) + '&to=' + encodeURIComponent(t);
  }
  function currentSpan() {
    const a = pickStart;
    const b = pickEnd || hoverIso || pickStart;
    return a <= b ? [a, b] : [b, a];
  }
  function renderCal() {
    if (!daysEl || !titleEl) return;
    const y = viewDate.getFullYear(), m = viewDate.getMonth();
    titleEl.textContent = (isEn ? monthsEn[m] : monthsKm[m]) + ' ' + y;
    const first = new Date(y, m, 1);
    const startGrid = new Date(y, m, 1 - first.getDay());
    const [lo, hi] = currentSpan();
    if (previewEl) previewEl.textContent = lo === hi ? lo : `${lo} → ${hi}`;
    daysEl.replaceChildren();
    for (let i = 0; i < 42; i++) {
      const cur = new Date(startGrid.getFullYear(), startGrid.getMonth(), startGrid.getDate() + i);
      const iso = toIso(cur);
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'drp-day'
        + (cur.getMonth() !== m ? ' is-muted' : '')
        + (iso === todayIso ? ' is-today' : '')
        + (iso === lo || iso === hi ? ' is-edge' : (iso > lo && iso < hi ? ' in-range' : ''));
      btn.textContent = String(cur.getDate());
      btn.addEventListener('mouseenter', () => {
        if (pickStart && !pickEnd && hoverIso !== iso) { hoverIso = iso; renderCal(); }
      });
      btn.addEventListener('click', () => {
        if (!pickStart || (pickStart && pickEnd)) {
          pickStart = iso; pickEnd = ''; hoverIso = iso;
        } else {
          if (iso < pickStart) { pickEnd = pickStart; pickStart = iso; }
          else pickEnd = iso;
          hoverIso = '';
        }
        renderCal();
      });
      daysEl.append(btn);
    }
  }
  function togglePopover(open) {
    if (!popover || !trigger) return;
    const next = open == null ? popover.hidden : open;
    popover.hidden = !next;
    trigger.setAttribute('aria-expanded', String(next));
    if (next) renderCal();
  }
  trigger?.addEventListener('click', () => togglePopover());
  document.getElementById('drpPrev')?.addEventListener('click', () => { viewDate.setMonth(viewDate.getMonth() - 1); renderCal(); });
  document.getElementById('drpNext')?.addEventListener('click', () => { viewDate.setMonth(viewDate.getMonth() + 1); renderCal(); });
  applyBtn?.addEventListener('click', () => { const [lo, hi] = currentSpan(); goRange(lo, hi); });
  popover?.querySelectorAll('[data-drp-quick]').forEach(btn => {
    btn.addEventListener('click', () => {
      const k = btn.dataset.drpQuick;
      const d = new Date(todayIso + 'T00:00:00');
      if (k === 'today') goRange(todayIso, todayIso);
      else if (k === 'yesterday') { const y = addDays(todayIso, -1); goRange(y, y); }
      else if (k === '7d') goRange(addDays(todayIso, -6), todayIso);
      else if (k === '30d') goRange(addDays(todayIso, -29), todayIso);
      else if (k === 'month') goRange(todayIso.slice(0, 8) + '01', todayIso);
      else if (k === 'last_month') {
        const firstLast = new Date(d.getFullYear(), d.getMonth() - 1, 1);
        const endLast = new Date(d.getFullYear(), d.getMonth(), 0);
        goRange(toIso(firstLast), toIso(endLast));
      }
    });
  });
  document.addEventListener('pointerdown', e => {
    if (popover && !popover.hidden && !wrap?.contains(e.target)) togglePopover(false);
  });
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
      if (popover && !popover.hidden) togglePopover(false);
      if (expMenu && !expMenu.hidden) { expMenu.hidden = true; expBtn?.setAttribute('aria-expanded', 'false'); }
    }
  });

  // Instant Ledger Search + Account Filter
  const search = document.getElementById('receiptSearchInput');
  const methodSel = document.getElementById('ledgerMethodFilter');
  const tbody = document.getElementById('receiptTableBody');
  function filterLedger() {
    const q = (search?.value || '').trim().toLowerCase();
    const m = methodSel?.value || '';
    tbody?.querySelectorAll('tr[data-receipt-row]').forEach(tr => {
      const matchM = !m || tr.dataset.method === m;
      const matchQ = !q || tr.textContent.toLowerCase().includes(q);
      tr.hidden = !(matchM && matchQ);
    });
  }
  search?.addEventListener('input', filterLedger);
  methodSel?.addEventListener('change', filterLedger);

  // Send currently viewed sales period to Owner Telegram Group
  const tgBtn = document.getElementById('tgSendPeriodReportBtn');
  const status = document.getElementById('tgReportStatus');
  tgBtn?.addEventListener('click', async () => {
    tgBtn.disabled = true;
    status.hidden = false;
    status.style.color = '';
    status.textContent = <?= json_encode(staffT('កំពុងផ្ញើរបាយការណ៍លក់ទៅ Telegram ថៅកែ...'), JSON_UNESCAPED_UNICODE) ?>;
    try {
      const res = await fetch('../api/send_telegram_report.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': <?= json_encode(csrfToken()) ?> },
        body: JSON.stringify({ period: 'range', from: <?= json_encode($from) ?>, to: <?= json_encode($to) ?> })
      });
      const data = await res.json();
      status.style.color = data.success ? '#16a34a' : '#dc2626';
      status.textContent = data.message || (data.success ? 'OK' : 'Error');
    } catch (e) {
      status.style.color = '#dc2626';
      status.textContent = e.message;
    } finally {
      tgBtn.disabled = false;
    }
  });
})();
</script>
</body>
</html>
