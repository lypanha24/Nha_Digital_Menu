<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/menu_options.php';
require_once __DIR__ . '/../config/payment.php';
require_once __DIR__ . '/../config/security.php';
requireAdminAuth();
header('Cache-Control: no-store');

$pdo = getDB();
ensureSecurityTables($pdo);
$notice = $_SESSION['notice'] ?? '';
unset($_SESSION['notice']);

$today = (string)$pdo->query('SELECT CURDATE()')->fetchColumn();
$todayDt = new DateTimeImmutable($today);
$todayEnd = $todayDt->modify('+1 day')->format('Y-m-d');
$yesterday = $todayDt->modify('-1 day')->format('Y-m-d');
$sevenDaysAgo = $todayDt->modify('-6 days')->format('Y-m-d');
$rate = shopExchangeRate($pdo);

// Core KPIs: Today vs Yesterday
$todaySummary = salesSummary($pdo, $today, $todayEnd);
$yestSummary = salesSummary($pdo, $yesterday, $today);
$todayRevenue = (int)$todaySummary['net'];
$yestRevenue = (int)$yestSummary['net'];

$todayOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE DATE(created_at) = CURDATE() AND status != 'CANCELLED'")->fetchColumn();
$yestOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE DATE(created_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY) AND status != 'CANCELLED'")->fetchColumn();
$activeOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('PENDING','PREPARING','READY')")->fetchColumn();
$openAlerts = (int)$pdo->query("SELECT COUNT(*) FROM service_alerts WHERE status = 'OPEN'")->fetchColumn();

// Menu & Categories health
$menuStats = $pdo->query("SELECT COUNT(*) AS total, SUM(CASE WHEN is_available = 1 THEN 1 ELSE 0 END) AS avail FROM menu_items")->fetch();
$totalItems = (int)($menuStats['total'] ?? 0);
$availItems = (int)($menuStats['avail'] ?? 0);
$unavailItems = max(0, $totalItems - $availItems);
$totalCats = (int)$pdo->query("SELECT COUNT(*) FROM categories WHERE is_active = 1")->fetchColumn();

// Live Dining Tables Pulse
$tables = $pdo->query(
    "SELECT t.table_code, t.table_name, t.seats, t.occupied_since,
            (SELECT COUNT(*) FROM orders o WHERE o.table_code = t.table_code AND o.status IN ('PENDING','PREPARING','READY','SERVED')) AS open_orders,
            (SELECT COUNT(*) FROM service_alerts a WHERE a.table_code = t.table_code AND a.status = 'OPEN') AS open_alerts
     FROM dining_tables t
     WHERE t.is_active = 1
     ORDER BY t.id ASC"
)->fetchAll();
$occupiedTables = 0;
foreach ($tables as $t) {
    if (!empty($t['occupied_since']) || (int)$t['open_orders'] > 0) $occupiedTables++;
}

// 7-Day Revenue Trend (fill all 7 dates even if 0)
$ledgerSql = "SELECT net_cents, paid_at FROM payments WHERE paid_at>=? AND paid_at<?
 UNION ALL SELECT ROUND(o.total_amount*100), o.paid_at FROM orders o LEFT JOIN payment_orders po ON po.order_id=o.id WHERE o.status='PAID' AND po.order_id IS NULL AND o.paid_at>=? AND o.paid_at<?";
$trendStmt = $pdo->prepare("SELECT DATE(paid_at) AS d, SUM(net_cents) AS net, COUNT(*) AS cnt FROM ($ledgerSql) l GROUP BY DATE(paid_at)");
$trendStmt->execute([$sevenDaysAgo, $todayEnd, $sevenDaysAgo, $todayEnd]);
$trendMap = [];
foreach ($trendStmt->fetchAll() as $tr) {
    $trendMap[$tr['d']] = ['net' => (int)$tr['net'], 'cnt' => (int)$tr['cnt']];
}
$weekDaysKm = ['អា', 'ច', 'អ', 'ព', 'ព្រ', 'សុ', 'ស'];
$weekDaysEn = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
$chartDays = [];
$weekTotalCents = 0;
$maxDayCents = 1;
for ($i = 6; $i >= 0; $i--) {
    $dObj = $todayDt->modify("-{$i} days");
    $iso = $dObj->format('Y-m-d');
    $wIdx = (int)$dObj->format('w');
    $net = (int)($trendMap[$iso]['net'] ?? 0);
    $cnt = (int)($trendMap[$iso]['cnt'] ?? 0);
    $weekTotalCents += $net;
    if ($net > $maxDayCents) $maxDayCents = $net;
    $chartDays[] = [
        'iso' => $iso,
        'label' => staffLanguage() === 'en' ? $weekDaysEn[$wIdx] : $weekDaysKm[$wIdx],
        'md' => $dObj->format('d/m'),
        'net' => $net,
        'cnt' => $cnt,
        'isToday' => $iso === $today,
    ];
}
$weekAvgCents = (int)round($weekTotalCents / 7);

// Top 5 Best Sellers (Last 7 Days)
$topStmt = $pdo->prepare(
    "SELECT i.item_name_km, i.item_name_en, SUM(i.quantity) AS qty, ROUND(SUM(i.subtotal)*100) AS gross_c
     FROM order_items i
     JOIN orders o ON o.id = i.order_id
     WHERE o.status = 'PAID' AND o.paid_at >= ? AND o.paid_at < ?
     GROUP BY i.item_name_km, i.item_name_en
     ORDER BY qty DESC, gross_c DESC
     LIMIT 5"
);
$topStmt->execute([$sevenDaysAgo, $todayEnd]);
$topItems = $topStmt->fetchAll();
$maxTopQty = max([1, ...array_map(static fn($x) => (int)$x['qty'], $topItems)]);

// Recent Security / Audit Logs (Latest 5)
$recentAudits = [];
try {
    $recentAudits = $pdo->query(
        'SELECT id, event_type, actor_name, target_ref, summary, ip_address, created_at
         FROM audit_logs ORDER BY id DESC LIMIT 5'
    )->fetchAll();
} catch (Throwable $e) {
    $recentAudits = [];
}

// Recent 20 Orders (with item detail for native Detail Modal)
$recentOrders = $pdo->query(
    "SELECT o.id, o.order_code, o.table_code, o.total_amount, o.status, o.created_at, o.updated_at, o.paid_at, o.customer_note,
            po.discount_cents, po.net_cents, p.receipt_code
     FROM orders o LEFT JOIN payment_orders po ON po.order_id=o.id LEFT JOIN payments p ON p.id=po.payment_id
     ORDER BY o.created_at DESC, o.id DESC LIMIT 20"
)->fetchAll();

$itemsByOrder = [];
if ($recentOrders) {
    $ids = array_column($recentOrders, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $itemStatement = $pdo->prepare(
        "SELECT order_id, item_name_km, item_name_en, unit_price, quantity, item_note, options_json, subtotal
         FROM order_items WHERE order_id IN ($placeholders) ORDER BY id"
    );
    $itemStatement->execute($ids);
    foreach ($itemStatement->fetchAll() as $item) {
        $itemsByOrder[$item['order_id']][] = [
            'name' => staffName($item['item_name_km'], $item['item_name_en']),
            'subtitle' => staffLanguage() === 'en' ? '' : $item['item_name_en'],
            'quantity' => (int)$item['quantity'],
            'unit' => formatPrice($item['unit_price']),
            'subtotal' => formatPrice($item['subtotal']),
            'note' => $item['item_note'],
            'options' => orderOptionSnapshot($item['options_json']),
        ];
    }
}

// Helpers
function dashIcon(string $name, int $size = 16): string
{
    $safe = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    return '<svg class="dash-svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><use href="../assets/vendor/lucide/catalog.svg#' . $safe . '"></use></svg>';
}

function dashDelta(int $cur, int $prev): array
{
    if ($prev === 0 && $cur === 0) return ['text' => '0%', 'cls' => 'is-flat'];
    if ($prev === 0) return ['text' => '▲ +100%', 'cls' => 'is-up'];
    $pct = round((($cur - $prev) / $prev) * 100, 1);
    if ($pct > 0) return ['text' => '▲ +' . $pct . '%', 'cls' => 'is-up'];
    if ($pct < 0) return ['text' => '▼ ' . $pct . '%', 'cls' => 'is-down'];
    return ['text' => '0%', 'cls' => 'is-flat'];
}

$revDelta = dashDelta($todayRevenue, $yestRevenue);
$ordDelta = dashDelta($todayOrders, $yestOrders);
$todayTx = (int)$todaySummary['receipts'] + (int)$todaySummary['legacy_orders'];
$avgTicketCents = $todayTx > 0 ? (int)round($todayRevenue / $todayTx) : 0;
$paySum = (int)$todaySummary['cash'] + (int)$todaySummary['khqr'];
$cashPct = $paySum > 0 ? (int)round(((int)$todaySummary['cash'] / $paySum) * 100) : 0;
$khqrPct = $paySum > 0 ? (100 - $cashPct) : 0;

$auditLabels = [
    'LOGIN_OK' => ['lbl' => staffL('ចូលប្រព័ន្ធ', 'Login'), 'cls' => 'is-green'],
    'LOGIN_FAILED' => ['lbl' => staffL('វាយ Password ខុស', 'Login Fail'), 'cls' => 'is-rose'],
    'LOGIN_LOCKOUT' => ['lbl' => staffL('ជាប់សោ IP', 'IP Locked'), 'cls' => 'is-rose'],
    'PASSWORD_CHANGED' => ['lbl' => staffL('ប្ដូរពាក្យសម្ងាត់', 'Password'), 'cls' => 'is-amber'],
    'ORDER_CANCEL' => ['lbl' => staffL('លុបកម្ម៉ង់', 'Void Order'), 'cls' => 'is-rose'],
    'VOID_EDIT' => ['lbl' => staffL('កែ/ដកទំនិញ', 'Edit Item'), 'cls' => 'is-amber'],
    'DISCOUNT' => ['lbl' => staffL('បញ្ចុះតម្លៃ', 'Discount'), 'cls' => 'is-amber'],
    'MOVE_TABLE' => ['lbl' => staffL('ប្តូរតុ', 'Move Table'), 'cls' => 'is-indigo'],
    'SETTINGS' => ['lbl' => staffL('កែ Settings', 'Settings'), 'cls' => 'is-slate'],
];
?>
<!DOCTYPE html>
<html lang="km">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e(staffL("ផ្ទាំងគ្រប់គ្រង", "Admin Dashboard")) ?> — <?= e(shopName()) ?></title>
  <?php include __DIR__ . '/_styles.php'; ?>
  <style>
    .dash-svg { display: inline-block; vertical-align: -0.18em; flex: 0 0 auto; }

    /* Executive Header */
    .dash-head {
      display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between;
      gap: 14px; margin-bottom: 20px;
    }
    .dash-head-left { display: grid; gap: 5px; }
    .dash-title-row { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
    .dash-head-left h1 { margin: 0; font-size: 23px; font-weight: 800; letter-spacing: -.025em; }
    .dash-sub { margin: 0; font-size: 13px; color: var(--admin-muted, #64748b); }
    .dash-meta-pill {
      display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 7px;
      font-size: 12px; font-weight: 700; font-variant-numeric: tabular-nums;
      border: 1px solid var(--admin-border, #dbe3ed);
      background: var(--admin-surface, #f8fafc); color: var(--admin-text, #172033);
    }
    html[data-shop-mode="dark"] .dash-meta-pill { background: #141f33; border-color: #26354d; }
    .dash-live-dot {
      width: 7px; height: 7px; border-radius: 50%; background: #10b981;
      box-shadow: 0 0 0 3px rgba(16, 185, 129, .22);
    }
    .dash-actions { display: flex; flex-wrap: wrap; gap: 8px; }
    .dash-actions .btn {
      display: inline-flex; align-items: center; gap: 7px; width: auto;
      min-height: 38px; padding: 7px 14px; border-radius: 9px; font-size: 13px; font-weight: 650;
    }

    /* 4 Executive KPI Cards */
    .dash-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; margin-bottom: 18px; }
    .dash-kpi {
      padding: 18px 20px; border-radius: 13px; border: 1px solid var(--admin-border, #e2e8f0);
      display: flex; flex-direction: column; gap: 6px;
      transition: border-color .15s, transform .15s, box-shadow .15s;
    }
    .dash-kpi:hover {
      border-color: color-mix(in srgb, var(--admin-primary, #2563eb) 42%, var(--admin-border, #cbd5e1));
      transform: translateY(-1px);
    }
    .dash-kpi-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
    .dash-kpi-label {
      display: inline-flex; align-items: center; gap: 8px;
      font-size: 12px; font-weight: 700; color: var(--admin-muted, #64748b);
    }
    .dash-ico {
      width: 28px; height: 28px; border-radius: 8px; display: inline-grid; place-items: center;
      background: color-mix(in srgb, var(--admin-primary, #2563eb) 11%, transparent);
      color: var(--admin-primary, #2563eb);
    }
    .dash-ico.is-green { background: rgba(16, 185, 129, .14); color: #10b981; }
    .dash-ico.is-amber { background: rgba(245, 158, 11, .14); color: #f59e0b; }
    .dash-ico.is-indigo { background: rgba(99, 102, 241, .14); color: #6366f1; }
    .dash-ico.is-rose { background: rgba(239, 68, 68, .13); color: #ef4444; }
    .dash-delta {
      font-size: 11px; font-weight: 750; padding: 2px 7px; border-radius: 6px;
      font-variant-numeric: tabular-nums; white-space: nowrap;
    }
    .dash-delta.is-up { background: rgba(16, 185, 129, .14); color: #10b981; }
    .dash-delta.is-down { background: rgba(239, 68, 68, .14); color: #ef4444; }
    .dash-delta.is-flat { background: color-mix(in srgb, var(--admin-border, #cbd5e1) 42%, transparent); color: var(--admin-muted, #64748b); }
    .dash-delta.is-warn { background: rgba(245, 158, 11, .16); color: #f59e0b; }
    .dash-kpi-val {
      font-size: 26px; font-weight: 800; line-height: 1.15; letter-spacing: -.02em;
      font-variant-numeric: tabular-nums;
    }
    .dash-kpi-val.is-net { color: #10b981; }
    .dash-kpi-sub {
      font-size: 12px; color: var(--admin-muted, #64748b); font-weight: 550;
      font-variant-numeric: tabular-nums; display: flex; align-items: center; justify-content: space-between; gap: 6px;
    }
    .dash-kpi-sub a { color: var(--admin-primary, #2563eb); font-weight: 700; text-decoration: none; }
    .dash-kpi-sub a:hover { text-decoration: underline; }

    /* Middle & Bottom Executive Grids */
    .dash-grid-mid { display: grid; grid-template-columns: minmax(0, 1.45fr) minmax(0, 1fr); gap: 16px; margin-bottom: 18px; }
    .dash-grid-bot { display: grid; grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr); gap: 16px; align-items: start; }
    .dash-card { padding: 18px 20px; border-radius: 14px; border: 1px solid var(--admin-border, #e2e8f0); }
    .dash-card-head {
      display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between;
      gap: 10px; margin-bottom: 14px;
    }
    .dash-card-head h2 {
      margin: 0; font-size: 15px; font-weight: 750; letter-spacing: -.01em;
      display: inline-flex; align-items: center; gap: 8px;
    }
    .dash-link {
      display: inline-flex; align-items: center; gap: 4px; font-size: 12px; font-weight: 700;
      color: var(--admin-primary, #2563eb); text-decoration: none;
    }
    .dash-link:hover { text-decoration: underline; }

    /* 7-Day Vertical Revenue Chart */
    .dash-chart-summary {
      display: flex; flex-wrap: wrap; gap: 16px; margin-bottom: 14px; padding: 10px 12px;
      border-radius: 10px; background: color-mix(in srgb, var(--admin-surface, #f8fafc) 80%, transparent);
      border: 1px solid color-mix(in srgb, var(--admin-border, #e2e8f0) 65%, transparent);
      font-size: 12px; font-variant-numeric: tabular-nums;
    }
    html[data-shop-mode="dark"] .dash-chart-summary { background: #0e1626; border-color: #223049; }
    .dash-chart-summary strong { font-size: 14px; font-weight: 800; color: var(--admin-text, #0f172a); margin-left: 4px; }
    html[data-shop-mode="dark"] .dash-chart-summary strong { color: #f8fafc; }
    .dash-bars {
      display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 10px;
      align-items: end; height: 172px; padding-top: 22px;
    }
    .dash-bar-col { display: flex; flex-direction: column; align-items: center; gap: 6px; height: 100%; justify-content: flex-end; }
    .dash-bar-amt {
      font-size: 11px; font-weight: 750; font-variant-numeric: tabular-nums;
      color: var(--admin-muted, #64748b); white-space: nowrap;
    }
    .dash-bar-col.is-today .dash-bar-amt { color: #10b981; }
    .dash-bar-track {
      width: 100%; max-width: 44px; flex: 1; display: flex; align-items: flex-end;
      padding: 3px; border-radius: 9px;
      background: color-mix(in srgb, var(--admin-border, #cbd5e1) 24%, transparent);
    }
    .dash-bar-fill {
      width: 100%; border-radius: 6px; min-height: 4px;
      background: linear-gradient(180deg, #60a5fa, var(--admin-primary, #2563eb));
      transition: height .3s ease;
    }
    .dash-bar-col.is-today .dash-bar-fill {
      background: linear-gradient(180deg, #34d399, #10b981);
      box-shadow: 0 4px 12px rgba(16, 185, 129, .28);
    }
    .dash-bar-day { font-size: 12px; font-weight: 700; line-height: 1; }
    .dash-bar-md { font-size: 10.5px; color: var(--admin-muted, #64748b); font-variant-numeric: tabular-nums; }

    /* Live Floor Pulse + Payment Split + Quick Shortcuts */
    .dash-floor-grid {
      display: grid; grid-template-columns: repeat(auto-fill, minmax(76px, 1fr));
      gap: 7px; margin-bottom: 14px;
    }
    .dash-tbl-chip {
      display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2px;
      padding: 8px 6px; border-radius: 9px; text-decoration: none;
      border: 1px solid var(--admin-border, #e2e8f0);
      background: color-mix(in srgb, var(--admin-surface, #f8fafc) 70%, transparent);
      color: var(--admin-text, #172033); transition: all .14s;
    }
    html[data-shop-mode="dark"] .dash-tbl-chip { background: #0e1626; border-color: #223049; }
    .dash-tbl-chip:hover { border-color: var(--admin-primary, #2563eb); transform: translateY(-1px); }
    .dash-tbl-chip strong { font-size: 12.5px; font-weight: 800; }
    .dash-tbl-chip small { font-size: 10.5px; font-weight: 650; color: var(--admin-muted, #64748b); }
    .dash-tbl-chip.is-busy {
      border-color: rgba(245, 158, 11, .45);
      background: rgba(245, 158, 11, .11);
    }
    .dash-tbl-chip.is-busy small { color: #f59e0b; }
    .dash-tbl-chip.is-alert {
      border-color: rgba(239, 68, 68, .55);
      background: rgba(239, 68, 68, .12);
    }
    .dash-tbl-chip.is-alert small { color: #ef4444; }
    .dash-pay-box {
      padding: 11px 12px; border-radius: 10px; margin-bottom: 14px;
      border: 1px solid color-mix(in srgb, var(--admin-border, #e2e8f0) 70%, transparent);
      background: color-mix(in srgb, var(--admin-surface, #f8fafc) 65%, transparent);
    }
    html[data-shop-mode="dark"] .dash-pay-box { background: #0e1626; border-color: #223049; }
    .dash-ratio-track { height: 7px; border-radius: 999px; overflow: hidden; display: flex; background: color-mix(in srgb, var(--admin-border, #cbd5e1) 42%, transparent); margin: 7px 0 6px; }
    .dash-ratio-cash { background: #10b981; height: 100%; }
    .dash-ratio-khqr { background: #6366f1; height: 100%; }
    .dash-ratio-legend { display: flex; justify-content: space-between; gap: 8px; font-size: 11.5px; font-weight: 650; font-variant-numeric: tabular-nums; }
    .dash-dot { width: 7px; height: 7px; border-radius: 50%; display: inline-block; margin-right: 4px; }
    .dash-shortcuts { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
    .dash-shortcut {
      display: flex; align-items: center; gap: 9px; padding: 9px 11px; border-radius: 9px;
      border: 1px solid var(--admin-border, #e2e8f0); text-decoration: none;
      color: var(--admin-text, #172033); font-size: 12.5px; font-weight: 650;
      transition: all .14s;
    }
    html[data-shop-mode="dark"] .dash-shortcut { border-color: #223049; background: #0f182a; }
    .dash-shortcut:hover {
      border-color: var(--admin-primary, #2563eb); color: var(--admin-primary, #2563eb);
      background: color-mix(in srgb, var(--admin-primary, #2563eb) 7%, transparent);
    }

    /* Recent Orders Filter Strip */
    .dash-ord-tools { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    .dash-ord-pills {
      display: inline-flex; gap: 3px; padding: 3px; border-radius: 8px;
      background: color-mix(in srgb, var(--admin-border, #cbd5e1) 35%, transparent);
    }
    html[data-shop-mode="dark"] .dash-ord-pills { background: #0a101d; }
    .dash-ord-pill {
      padding: 4px 10px; border: 0; border-radius: 6px; background: transparent;
      color: var(--admin-muted, #64748b); font-size: 12px; font-weight: 650; cursor: pointer;
    }
    .dash-ord-pill.active {
      background: #fff; color: var(--admin-text, #0f172a);
      box-shadow: 0 1px 3px rgba(15, 23, 42, .12);
    }
    html[data-shop-mode="dark"] .dash-ord-pill.active { background: #1e2d47; color: #f8fafc; }
    .dash-ord-search { position: relative; }
    .dash-ord-search .dash-svg {
      position: absolute; left: 9px; top: 50%; transform: translateY(-50%);
      color: var(--admin-muted, #64748b); pointer-events: none;
    }
    .dash-ord-search input {
      padding: 5px 10px 5px 28px !important; font-size: 12.5px !important;
      min-height: 32px !important; width: 170px;
    }

    /* Right Stack: Top Sellers + Recent Security Audit */
    .dash-stack { display: grid; gap: 16px; }
    .dash-top-list { display: grid; gap: 10px; }
    .dash-top-item { display: grid; gap: 5px; }
    .dash-top-line { display: flex; align-items: center; justify-content: space-between; gap: 8px; font-size: 12.5px; }
    .dash-top-name { display: inline-flex; align-items: center; gap: 7px; font-weight: 650; min-width: 0; }
    .dash-top-name span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .dash-rank {
      min-width: 22px; height: 20px; border-radius: 6px; display: inline-grid; place-items: center;
      font-size: 11px; font-weight: 800;
      background: color-mix(in srgb, var(--admin-border, #cbd5e1) 45%, transparent);
      color: var(--admin-muted, #64748b);
    }
    .dash-top-meta { white-space: nowrap; font-variant-numeric: tabular-nums; font-size: 12px; color: var(--admin-muted, #64748b); }
    .dash-top-meta strong { color: var(--admin-text, #172033); margin-left: 6px; }
    html[data-shop-mode="dark"] .dash-top-meta strong { color: #f8fafc; }
    .dash-top-bar { height: 5px; border-radius: 999px; overflow: hidden; background: color-mix(in srgb, var(--admin-border, #cbd5e1) 35%, transparent); }
    .dash-top-fill { height: 100%; border-radius: 999px; background: linear-gradient(90deg, #10b981, #34d399); }

    .dash-audit-list { display: grid; gap: 8px; }
    .dash-audit-item {
      display: flex; align-items: flex-start; justify-content: space-between; gap: 10px;
      padding-bottom: 8px; border-bottom: 1px solid color-mix(in srgb, var(--admin-border, #e2e8f0) 55%, transparent);
      font-size: 12px;
    }
    .dash-audit-item:last-child { border-bottom: 0; padding-bottom: 0; }
    .dash-audit-tag {
      display: inline-block; padding: 2px 7px; border-radius: 5px; font-size: 10.5px; font-weight: 750;
      background: color-mix(in srgb, var(--admin-border, #cbd5e1) 40%, transparent);
      color: var(--admin-muted, #64748b); margin-right: 5px;
    }
    .dash-audit-tag.is-green { background: rgba(16, 185, 129, .14); color: #10b981; }
    .dash-audit-tag.is-amber { background: rgba(245, 158, 11, .14); color: #f59e0b; }
    .dash-audit-tag.is-indigo { background: rgba(99, 102, 241, .14); color: #6366f1; }
    .dash-audit-tag.is-rose { background: rgba(239, 68, 68, .14); color: #ef4444; }
    .dash-audit-msg { margin: 3px 0 0; color: var(--admin-muted, #64748b); line-height: 1.35; }
    .dash-audit-time { font-size: 11px; color: var(--admin-muted, #64748b); white-space: nowrap; font-variant-numeric: tabular-nums; }

    @media (max-width: 1120px) {
      .dash-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
      .dash-grid-mid, .dash-grid-bot { grid-template-columns: 1fr; }
    }
    @media (max-width: 600px) {
      .dash-kpis, .dash-shortcuts { grid-template-columns: 1fr; }
      .dash-ord-search input { width: 100%; }
    }
  </style>
</head>
<body class="admin-app">
  <?php include __DIR__ . "/_toolbar.php"; ?>
<div class="admin-layout">
    <?php include __DIR__ . '/_sidebar.php'; ?>

    <main class="admin-content">

      <!-- Executive Header -->
      <header class="dash-head">
        <div class="dash-head-left">
          <div class="dash-title-row">
            <h1><?= e(staffT("ផ្ទាំងសង្ខេបប្រចាំថ្ងៃ")) ?></h1>
            <span class="dash-meta-pill"><span class="dash-live-dot" aria-hidden="true"></span><?= e($today) ?></span>
            <span class="dash-meta-pill">1 USD = <?= number_format($rate) ?> ៛</span>
          </div>
          <p class="dash-sub"><?= e(shopName()) ?> · <?= e(staffL("ទិដ្ឋភាពទូទៅនៃការលក់ តុបម្រើសេវាកម្ម និងសកម្មភាពសំខាន់ៗប្រចាំថ្ងៃ", "Real-time overview of daily revenue, floor status, and store activity")) ?></p>
        </div>
        <div class="dash-actions no-print">
          <a class="btn btn-primary" href="sales"><?= dashIcon('trending-up', 15) ?> <span><?= e(staffL("របាយការណ៍លក់", "Sales Reports")) ?></span></a>
          <a class="btn btn-outline-primary" href="../service/dashboard"><?= dashIcon('utensils', 15) ?> <span><?= e(staffL("ផ្ទាំងសេវាកម្ម / 3D", "Service / 3D")) ?></span></a>
          <a class="btn btn-outline-secondary" href="../cashier/dashboard"><?= dashIcon('wallet', 15) ?> <span><?= e(staffL("គិតលុយ", "Cashier")) ?></span></a>
        </div>
      </header>

      <?php if ($notice !== ''): ?>
        <p class="alert alert-success" data-admin-notice="success" role="status"><?= e($notice) ?></p>
      <?php endif; ?>

      <!-- 4 Executive KPI Cards -->
      <section class="dash-kpis">
        <article class="panel-card dash-kpi">
          <div class="dash-kpi-top">
            <span class="dash-kpi-label"><i class="dash-ico is-green"><?= dashIcon('dollar-sign', 14) ?></i> <?= e(staffT("ចំណូលថ្ងៃនេះ")) ?></span>
            <span class="dash-delta <?= $revDelta['cls'] ?>" title="<?= e(staffL('ធៀបម្សិលមិញ', 'vs Yesterday')) ?>: <?= usdCents($yestRevenue) ?>"><?= e($revDelta['text']) ?></span>
          </div>
          <strong class="dash-kpi-val is-net"><?= usdCents($todayRevenue) ?></strong>
          <div class="dash-kpi-sub">
            <span><?= tenderAmount(rielFromCents($todayRevenue, $rate), 'KHR') ?></span>
            <span><?= e(staffL("ម្សិលមិញ", "Yest")) ?>: <?= usdCents($yestRevenue) ?></span>
          </div>
        </article>

        <article class="panel-card dash-kpi">
          <div class="dash-kpi-top">
            <span class="dash-kpi-label"><i class="dash-ico"><?= dashIcon('receipt-text', 14) ?></i> <?= e(staffT("Order ថ្ងៃនេះ")) ?></span>
            <span class="dash-delta <?= $ordDelta['cls'] ?>" title="<?= e(staffL('ធៀបម្សិលមិញ', 'vs Yesterday')) ?>: <?= $yestOrders ?>"><?= e($ordDelta['text']) ?></span>
          </div>
          <strong class="dash-kpi-val"><?= $todayOrders ?></strong>
          <div class="dash-kpi-sub">
            <span><?= e(staffL("មធ្យម / វិក្កយបត្រ", "Avg Ticket")) ?>: <?= usdCents($avgTicketCents) ?></span>
            <span><?= $todayTx ?> <?= e(staffL("វិក្កយបត្រ", "paid")) ?></span>
          </div>
        </article>

        <article class="panel-card dash-kpi">
          <div class="dash-kpi-top">
            <span class="dash-kpi-label"><i class="dash-ico is-amber"><?= dashIcon('activity', 14) ?></i> <?= e(staffT("Order កំពុងរៀបចំ")) ?></span>
            <?php if ($openAlerts > 0): ?>
              <span class="dash-delta is-down"><?= $openAlerts ?> <?= e(staffL("សំណើភ្ញៀវ", "alerts")) ?></span>
            <?php else: ?>
              <span class="dash-delta is-up"><?= $occupiedTables ?>/<?= count($tables) ?> <?= e(staffL("តុ", "tables")) ?></span>
            <?php endif; ?>
          </div>
          <strong class="dash-kpi-val" style="color:<?= $activeOrders > 0 ? '#f59e0b' : 'inherit' ?>"><?= $activeOrders ?></strong>
          <div class="dash-kpi-sub">
            <span><?= e(staffL("តុមានភ្ញៀវ", "Occupied")) ?>: <?= $occupiedTables ?> / <?= count($tables) ?></span>
            <a href="../service/dashboard"><?= e(staffL("បើកផ្ទាំងសេវាកម្ម", "Open Service")) ?> →</a>
          </div>
        </article>

        <article class="panel-card dash-kpi">
          <div class="dash-kpi-top">
            <span class="dash-kpi-label"><i class="dash-ico is-indigo"><?= dashIcon('coffee', 14) ?></i> <?= e(staffT("មុខទំនិញសរុប")) ?></span>
            <?php if ($unavailItems > 0): ?>
              <span class="dash-delta is-warn"><?= $unavailItems ?> <?= e(staffL("បិទលក់", "off")) ?></span>
            <?php else: ?>
              <span class="dash-delta is-up"><?= e(staffL("មានលក់ទាំងអស់", "All Ready")) ?></span>
            <?php endif; ?>
          </div>
          <strong class="dash-kpi-val"><?= $availItems ?><span style="font-size:15px;font-weight:650;color:var(--admin-muted,#64748b)"> / <?= $totalItems ?></span></strong>
          <div class="dash-kpi-sub">
            <span><?= $totalCats ?> <?= e(staffL("ប្រភេទមុខទំនិញ", "categories")) ?></span>
            <a href="menu"><?= e(staffL("គ្រប់គ្រង Menu", "Manage")) ?> →</a>
          </div>
        </article>
      </section>

      <!-- Middle Executive Row: 7-Day Revenue Chart + Live Floor Pulse -->
      <section class="dash-grid-mid">
        <article class="panel-card dash-card">
          <div class="dash-card-head">
            <h2><?= dashIcon('trending-up', 16) ?> <span><?= e(staffL("និន្នាការចំណូល 7 ថ្ងៃចុងក្រោយ", "Last 7 Days Revenue Trend")) ?></span></h2>
            <a class="dash-link" href="sales?preset=7d"><?= e(staffL("មើលរបាយការណ៍លម្អិត", "Full Analytics")) ?> <?= dashIcon('arrow-right', 13) ?></a>
          </div>
          <div class="dash-chart-summary">
            <span><?= e(staffL("សរុប 7 ថ្ងៃ", "7-Day Total")) ?>:<strong><?= usdCents($weekTotalCents) ?></strong></span>
            <span><?= e(staffL("មធ្យម / ថ្ងៃ", "Daily Avg")) ?>:<strong><?= usdCents($weekAvgCents) ?></strong></span>
            <span><?= e(staffL("Discount ថ្ងៃនេះ", "Today Discount")) ?>:<strong><?= usdCents((int)$todaySummary['discount']) ?></strong></span>
          </div>
          <div class="dash-bars">
            <?php foreach ($chartDays as $cd):
              $pct = $cd['net'] > 0 ? max(8, (int)round(($cd['net'] / $maxDayCents) * 100)) : 4;
            ?>
            <div class="dash-bar-col<?= $cd['isToday'] ? ' is-today' : '' ?>" title="<?= e($cd['iso']) ?> · <?= usdCents($cd['net']) ?> (<?= $cd['cnt'] ?> tx)">
              <span class="dash-bar-amt"><?= $cd['net'] > 0 ? usdCents($cd['net']) : '$0' ?></span>
              <div class="dash-bar-track">
                <div class="dash-bar-fill" style="height:<?= $pct ?>%"></div>
              </div>
              <span class="dash-bar-day"><?= e($cd['label']) ?></span>
              <span class="dash-bar-md"><?= e($cd['md']) ?></span>
            </div>
            <?php endforeach; ?>
          </div>
        </article>

        <article class="panel-card dash-card">
          <div class="dash-card-head">
            <h2><?= dashIcon('store', 16) ?> <span><?= e(staffL("ស្ថានភាពតុ & ការទូទាត់ថ្ងៃនេះ", "Live Floor & Payment Mix")) ?></span></h2>
            <a class="dash-link" href="../service/dashboard"><?= e(staffL("មើល 3D Floor", "3D View")) ?> <?= dashIcon('arrow-right', 13) ?></a>
          </div>

          <div class="dash-floor-grid">
            <?php foreach ($tables as $t):
              $hasAlert = (int)$t['open_alerts'] > 0;
              $isBusy = !empty($t['occupied_since']) || (int)$t['open_orders'] > 0;
              $cls = $hasAlert ? 'is-alert' : ($isBusy ? 'is-busy' : '');
              $stText = $hasAlert ? staffL('ហៅបុគ្គលិក', 'Alert') : ($isBusy ? ((int)$t['open_orders'] > 0 ? (int)$t['open_orders'] . ' ord' : staffL('មានភ្ញៀវ', 'Busy')) : staffL('ទំនេរ', 'Free'));
            ?>
            <a class="dash-tbl-chip <?= $cls ?>" href="../service/dashboard" title="<?= e($t['table_name']) ?> (<?= (int)$t['seats'] ?> seats)">
              <strong><?= e($t['table_code']) ?></strong>
              <small><?= e($stText) ?></small>
            </a>
            <?php endforeach; ?>
          </div>

          <div class="dash-pay-box">
            <div style="display:flex;justify-content:space-between;align-items:center;font-size:12px;font-weight:700;color:var(--admin-muted,#64748b)">
              <span><?= dashIcon('credit-card', 13) ?> Cash vs KHQR (<?= e(staffL("ថ្ងៃនេះ", "Today")) ?>)</span>
              <span><?= usdCents($paySum) ?></span>
            </div>
            <div class="dash-ratio-track" aria-hidden="true">
              <div class="dash-ratio-cash" style="width:<?= $cashPct ?>%"></div>
              <div class="dash-ratio-khqr" style="width:<?= $khqrPct ?>%"></div>
            </div>
            <div class="dash-ratio-legend">
              <span><i class="dash-dot" style="background:#10b981"></i>Cash <?= $cashPct ?>% (<?= usdCents((int)$todaySummary['cash']) ?>)</span>
              <span><i class="dash-dot" style="background:#6366f1"></i>KHQR <?= $khqrPct ?>% (<?= usdCents((int)$todaySummary['khqr']) ?>)</span>
            </div>
          </div>

          <div class="dash-shortcuts">
            <a class="dash-shortcut" href="menu?new=1"><?= dashIcon('plus', 15) ?> <span><?= e(staffL("បន្ថែមមុខទំនិញ", "Add Menu Item")) ?></span></a>
            <a class="dash-shortcut" href="report-export?type=menu_catalog"><?= dashIcon('folder', 15) ?> <span><?= e(staffL("Export ទំនិញ CSV", "Export Menu")) ?></span></a>
            <a class="dash-shortcut" href="audit-log"><?= dashIcon('shield', 15) ?> <span><?= e(staffL("ប្រវត្តិសុវត្ថិភាព", "Audit Log")) ?></span></a>
            <a class="dash-shortcut" href="settings"><?= dashIcon('settings', 15) ?> <span><?= e(staffL("ការកំណត់ប្រព័ន្ធ", "Settings")) ?></span></a>
          </div>
        </article>
      </section>

      <!-- Bottom Executive Row: Recent Orders (Filterable) + Top Sellers & Audit Feed -->
      <section class="dash-grid-bot">
        <div class="panel-card detail-list-panel dash-card">
          <div class="dash-card-head">
            <h2><?= dashIcon('receipt-text', 16) ?> <span><?= e(staffT("ប្រវត្តិ Order ថ្មីៗ")) ?></span></h2>
            <div class="dash-ord-tools">
              <div class="dash-ord-pills" role="group">
                <button type="button" class="dash-ord-pill active" data-ord-filter="ALL"><?= e(staffL("ទាំងអស់", "All")) ?></button>
                <button type="button" class="dash-ord-pill" data-ord-filter="ACTIVE"><?= e(staffL("កំពុងធ្វើ", "Active")) ?></button>
                <button type="button" class="dash-ord-pill" data-ord-filter="PAID">PAID</button>
                <button type="button" class="dash-ord-pill" data-ord-filter="CANCELLED"><?= e(staffL("បោះបង់", "Void")) ?></button>
              </div>
              <div class="dash-ord-search">
                <?= dashIcon('search', 13) ?>
                <input type="search" id="dashOrderSearch" class="note-input" placeholder="<?= e(staffL("ស្វែងរកកូដ ឬ តុ...", "Code or table...")) ?>">
              </div>
            </div>
          </div>

          <div style="overflow-x:auto;">
            <table class="table align-middle data-table detail-table order-detail-table">
              <thead>
                <tr>
                  <th><?= e(staffT("លេខកូដ")) ?></th>
                  <th><?= e(staffT("តុ")) ?></th>
                  <th><?= e(staffT("តម្លៃសរុប")) ?></th>
                  <th><?= e(staffT("ស្ថានភាព")) ?></th>
                  <th><?= e(staffT("ម៉ោង")) ?></th>
                  <th class="row-chevron" aria-label="<?= e(staffT("ព័ត៌មានលម្អិត")) ?>"></th>
                </tr>
              </thead>
              <tbody id="dashOrderTbody">
                <?php if (count($recentOrders) === 0): ?>
                  <tr><td colspan="6" style="color:var(--muted); text-align:center;"><?= e(staffT("មិនទាន់មាន Order នៅឡើយទេ")) ?></td></tr>
                <?php else: ?>
                  <?php foreach ($recentOrders as $ord):
                      $detail = [
                          'heading' => staffT('ព័ត៌មាន Order'),
                          'title' => $ord['order_code'],
                          'subtitle' => staffT('តុ ') . $ord['table_code'],
                          'badge' => $ord['status'],
                          'tone' => match ($ord['status']) {
                              'PAID', 'SERVED' => 'success',
                              'CANCELLED' => 'danger',
                              'PREPARING' => 'warning',
                              'READY' => 'info',
                              default => 'neutral',
                          },
                          'fields' => [
                              [staffT('លេខកូដតុ'), $ord['table_code']],
                              [staffT('តម្លៃសរុប'), formatPrice($ord['total_amount'])],
                              [staffT('ពេលកម្ម៉ង់'), $ord['created_at']],
                              [staffT('ពេលទូទាត់'), $ord['paid_at'] ?: '—'],
                              ['Discount', $ord['discount_cents'] !== null ? usdCents((int)$ord['discount_cents']) : '—'],
                              [staffT('ចំនួនទូទាត់'), $ord['net_cents'] !== null ? usdCents((int)$ord['net_cents']) : ($ord['status'] === 'PAID' ? formatPrice($ord['total_amount']) : '—')],
                              [staffT('លេខវិក្កយបត្រ'), $ord['receipt_code'] ?: '—'],
                              [staffT('កែប្រែចុងក្រោយ'), $ord['updated_at']],
                          ],
                          'items' => $itemsByOrder[$ord['id']] ?? [],
                          'notes' => [[staffT('កំណត់ចំណាំអតិថិជន'), $ord['customer_note']]],
                      ];
                  ?>
                    <tr class="detail-row" data-ord-row data-ord-status="<?= e($ord['status']) ?>" data-row-detail="<?= e(json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) ?>">
                      <td class="row-primary"><strong style="font-variant-numeric:tabular-nums"><?= e($ord['order_code']) ?></strong></td>
                      <td class="row-secondary"><span style="font-weight:700"><?= e($ord['table_code']) ?></span></td>
                      <td class="row-price" style="font-weight:750;font-variant-numeric:tabular-nums"><?= formatPrice($ord['total_amount']) ?></td>
                      <td class="row-state"><span class="status-badge badge-<?= e($ord['status']) ?>"><?= e($ord['status']) ?></span></td>
                      <td class="row-meta" style="color:var(--muted); font-size:12.5px; font-variant-numeric:tabular-nums; white-space:nowrap"><?= e($ord['created_at']) ?></td>
                      <td class="row-chevron"><button type="button" class="detail-trigger" data-row-open aria-label="<?= e(staffT("មើលព័ត៌មានលម្អិត")) ?>" data-ui-icon="chevron-right"></button></td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>

        <div class="dash-stack">
          <!-- Top 5 Best Sellers (7 Days) -->
          <article class="panel-card dash-card">
            <div class="dash-card-head">
              <h2><?= dashIcon('award', 16) ?> <span><?= e(staffL("លក់ដាច់បំផុត (7 ថ្ងៃ)", "Top Sellers (7 Days)")) ?></span></h2>
              <a class="dash-link" href="sales?preset=7d"><?= e(staffL("ទាំងអស់", "All")) ?> <?= dashIcon('arrow-right', 13) ?></a>
            </div>
            <?php if ($topItems): ?>
            <div class="dash-top-list">
              <?php foreach ($topItems as $idx => $ti):
                $q = (int)$ti['qty'];
                $pct = max(8, (int)round(($q / $maxTopQty) * 100));
              ?>
              <div class="dash-top-item">
                <div class="dash-top-line">
                  <span class="dash-top-name">
                    <span class="dash-rank">#<?= $idx + 1 ?></span>
                    <span><?= e(staffName($ti['item_name_km'], $ti['item_name_en'])) ?></span>
                  </span>
                  <span class="dash-top-meta"><?= $q ?>×<strong><?= usdCents((int)$ti['gross_c']) ?></strong></span>
                </div>
                <div class="dash-top-bar"><div class="dash-top-fill" style="width:<?= $pct ?>%"></div></div>
              </div>
              <?php endforeach; ?>
            </div>
            <?php else: ?>
              <p class="modal-hint" style="margin:0"><?= e(staffL("មិនទាន់មានទិន្នន័យលក់ក្នុង 7 ថ្ងៃចុងក្រោយទេ។", "No paid sales in the last 7 days yet.")) ?></p>
            <?php endif; ?>
          </article>

          <!-- Latest Security & Activity Feed -->
          <article class="panel-card dash-card">
            <div class="dash-card-head">
              <h2><?= dashIcon('shield', 16) ?> <span><?= e(staffL("សកម្មភាពសុវត្ថិភាពថ្មីៗ", "Recent Activity & Security")) ?></span></h2>
              <a class="dash-link" href="audit-log"><?= e(staffL("មើលទាំងអស់", "View Log")) ?> <?= dashIcon('arrow-right', 13) ?></a>
            </div>
            <?php if ($recentAudits): ?>
            <div class="dash-audit-list">
              <?php foreach ($recentAudits as $au):
                $meta = $auditLabels[$au['event_type']] ?? ['lbl' => $au['event_type'], 'cls' => ''];
              ?>
              <div class="dash-audit-item">
                <div style="min-width:0">
                  <div>
                    <span class="dash-audit-tag <?= e($meta['cls']) ?>"><?= e($meta['lbl']) ?></span>
                    <strong><?= e($au['actor_name'] ?: 'System') ?></strong>
                    <?php if ($au['target_ref'] !== ''): ?>
                      <span style="color:var(--admin-muted,#64748b)">· <?= e($au['target_ref']) ?></span>
                    <?php endif; ?>
                  </div>
                  <p class="dash-audit-msg"><?= e($au['summary']) ?> <span style="opacity:.75">(<?= e(formatDisplayIp((string)$au['ip_address'])) ?>)</span></p>
                </div>
                <span class="dash-audit-time"><?= e(substr((string)$au['created_at'], 11, 5)) ?></span>
              </div>
              <?php endforeach; ?>
            </div>
            <?php else: ?>
              <p class="modal-hint" style="margin:0"><?= e(staffL("មិនទាន់មានកំណត់ត្រាសកម្មភាពនៅឡើយទេ។", "No audit events recorded yet.")) ?></p>
            <?php endif; ?>
          </article>
        </div>
      </section>

    </main>
  </div>
  <script>
  (() => {
    const pills = document.querySelectorAll('[data-ord-filter]');
    const search = document.getElementById('dashOrderSearch');
    const rows = document.querySelectorAll('#dashOrderTbody tr[data-ord-row]');
    let activeStatus = 'ALL';
    function applyFilter() {
      const q = (search?.value || '').trim().toLowerCase();
      rows.forEach(tr => {
        const st = tr.dataset.ordStatus || '';
        const matchSt = activeStatus === 'ALL'
          || (activeStatus === 'ACTIVE' && ['PENDING', 'PREPARING', 'READY', 'SERVED'].includes(st))
          || st === activeStatus;
        const matchQ = !q || tr.textContent.toLowerCase().includes(q);
        tr.hidden = !(matchSt && matchQ);
      });
    }
    pills.forEach(btn => {
      btn.addEventListener('click', () => {
        activeStatus = btn.dataset.ordFilter || 'ALL';
        pills.forEach(p => p.classList.toggle('active', p === btn));
        applyFilter();
      });
    });
    search?.addEventListener('input', applyFilter);
  })();
  </script>
</body>
</html>
