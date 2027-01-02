<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/payment.php';
require_once __DIR__ . '/../config/menu_options.php';
require_once __DIR__ . '/../config/security.php';
requireAdminAuth();
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

function rptValidDate(string $date): bool
{
    if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date)) return false;
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

function rptCsvSafe(string $val): string
{
    if ($val !== '' && preg_match('/^[=+@\-\t\r]/', $val)) {
        return "'" . $val;
    }
    return $val;
}

$pdo = getDB();
ensureMenuBadgeColumn($pdo);
ensureTableQrTokens($pdo);
ensureSecurityTables($pdo);

$today = (string)$pdo->query('SELECT CURDATE()')->fetchColumn();
$reqFrom = is_string($_GET['from'] ?? null) ? trim($_GET['from']) : '';
$reqTo = is_string($_GET['to'] ?? null) ? trim($_GET['to']) : '';
if (rptValidDate($reqFrom) && rptValidDate($reqTo) && $reqFrom <= $reqTo) {
    $from = $reqFrom;
    $to = $reqTo;
} else {
    $from = $today;
    $to = $today;
}
$end = (new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d');
$periodLabel = $from === $to ? $from : ($from . ' → ' . $to);
$rate = shopExchangeRate($pdo);

$type = is_string($_GET['type'] ?? null) ? trim($_GET['type']) : 'menu_catalog';
$format = (is_string($_GET['format'] ?? null) && $_GET['format'] === 'print') ? 'print' : 'csv';

$ledgerSql = "SELECT receipt_code AS reference,table_code,cashier_name,method,currency,gross_cents,discount_cents,net_cents,paid_at FROM payments WHERE paid_at>=? AND paid_at<?
 UNION ALL SELECT o.order_code,o.table_code,'Legacy','LEGACY','',ROUND(o.total_amount*100),0,ROUND(o.total_amount*100),o.paid_at FROM orders o LEFT JOIN payment_orders po ON po.order_id=o.id WHERE o.status='PAID' AND po.order_id IS NULL AND o.paid_at>=? AND o.paid_at<?";

$title = '';
$subtitle = '';
$fileSlug = $type;
$usesPeriod = true;
$headers = [];
$rows = [];
$numCols = []; // 0-based column indices to right-align in print view
$totalsRow = [];
$showSignoff = false;

switch ($type) {
    case 'menu_catalog':
        $usesPeriod = false;
        $title = staffL('បញ្ជីមុខទំនិញ និងតម្លៃទាំងអស់ (Full Menu Catalog)', 'Full Menu & Price List');
        $subtitle = staffL('បញ្ជីទំនិញទាំងអស់ក្នុងប្រព័ន្ធ រួមទាំងតម្លៃ USD/KHR ប្រភេទ ស្លាក និងស្ថានភាព', 'Complete catalog of all menu items, prices, badges, and availability');
        $fileSlug = 'menu-catalog-' . $today;
        $headers = [
            '#',
            staffL('ប្រភេទ (Category)', 'Category'),
            staffL('ឈ្មោះខ្មែរ', 'Name (KM)'),
            staffL('ឈ្មោះអង់គ្លេស', 'Name (EN)'),
            'Price USD',
            'Price KHR',
            staffL('ស្លាកពិសេស', 'Badge'),
            staffL('ជម្រើសភេសជ្ជៈ', 'Options'),
            staffL('ស្ថានភាព', 'Status'),
            staffL('ការពិពណ៌នា', 'Description'),
        ];
        $numCols = [0, 4, 5];
        $badgeLabels = [
            '' => '—',
            'best' => 'Best Seller',
            'new' => 'New',
            'promo' => 'Promo',
            'rec' => 'Recommended',
        ];
        $items = $pdo->query(
            'SELECT m.*, c.name_km AS cat_km, c.name_en AS cat_en
             FROM menu_items m
             LEFT JOIN categories c ON c.id = m.category_id
             ORDER BY COALESCE(c.sort_order, 9999) ASC, c.id ASC, m.id ASC'
        )->fetchAll();
        $availCnt = 0;
        $unavailCnt = 0;
        foreach ($items as $idx => $it) {
            $cents = (int)round((float)$it['price'] * 100);
            $khr = rielFromCents($cents, $rate);
            $opt = customizationConfig($it['customization_json'] ?? null);
            $optText = '—';
            if (!empty($opt)) {
                $sDelta = (int)($opt['small_delta_cents'] ?? 0);
                $lDelta = (int)($opt['large_delta_cents'] ?? 0);
                $optText = 'S(' . ($sDelta >= 0 ? '+' : '-') . '$' . number_format(abs($sDelta) / 100, 2) . ') / M / L(' . ($lDelta >= 0 ? '+' : '-') . '$' . number_format(abs($lDelta) / 100, 2) . ')';
            }
            $isAvail = (int)$it['is_available'] === 1;
            if ($isAvail) $availCnt++; else $unavailCnt++;
            $badge = $badgeLabels[(string)($it['badge_type'] ?? '')] ?? (string)($it['badge_type'] ?? '');
            if ($badge === '—' && !empty($it['is_popular'])) $badge = 'Popular';
            $rows[] = [
                (string)($idx + 1),
                staffName((string)($it['cat_km'] ?? 'ផ្សេងៗ'), (string)($it['cat_en'] ?? 'Other')),
                (string)$it['name_km'],
                (string)$it['name_en'],
                number_format($cents / 100, 2, '.', ''),
                number_format($khr),
                $badge,
                $optText,
                $isAvail ? staffL('មានលក់ (Available)', 'Available') : staffL('អស់ / បិទ (Out)', 'Unavailable'),
                trim((string)($it['description_km'] ?: $it['description_en'] ?: '')),
            ];
        }
        $totalsRow = [
            '',
            staffL('សរុបមុខទំនិញ', 'Total Items') . ': ' . count($items),
            staffL('មានលក់', 'Available') . ': ' . $availCnt,
            staffL('អស់ / បិទ', 'Unavailable') . ': ' . $unavailCnt,
            '', '', '', '', '', '',
        ];
        break;

    case 'categories_list':
        $usesPeriod = false;
        $title = staffL('បញ្ជីប្រភេទមុខទំនិញ (Categories Directory)', 'Menu Categories Directory');
        $subtitle = staffL('សង្ខេបប្រភេទមុខទំនិញ ចំនួនទំនិញ និងចន្លោះតម្លៃក្នុងប្រភេទនីមួយៗ', 'Summary of categories, item counts, and price ranges');
        $fileSlug = 'categories-list-' . $today;
        $headers = [
            staffL('លំដាប់', 'Order'),
            staffL('ឈ្មោះខ្មែរ', 'Category (KM)'),
            staffL('ឈ្មោះអង់គ្លេស', 'Category (EN)'),
            staffL('ទំនិញសរុប', 'Total Items'),
            staffL('មានលក់', 'Available'),
            staffL('អស់ / បិទ', 'Unavailable'),
            'Min USD',
            'Max USD',
            staffL('ស្ថានភាព', 'Status'),
        ];
        $numCols = [0, 3, 4, 5, 6, 7];
        $cats = $pdo->query(
            'SELECT c.sort_order, c.name_km, c.name_en, c.is_active,
                    COUNT(m.id) AS total_items,
                    SUM(CASE WHEN m.is_available = 1 THEN 1 ELSE 0 END) AS avail_items,
                    SUM(CASE WHEN m.is_available = 0 THEN 1 ELSE 0 END) AS unavail_items,
                    MIN(m.price) AS min_price,
                    MAX(m.price) AS max_price
             FROM categories c
             LEFT JOIN menu_items m ON m.category_id = c.id
             GROUP BY c.id
             ORDER BY c.sort_order ASC, c.id ASC'
        )->fetchAll();
        $sumAll = 0; $sumAv = 0; $sumUn = 0;
        foreach ($cats as $c) {
            $t = (int)$c['total_items']; $a = (int)$c['avail_items']; $u = (int)$c['unavail_items'];
            $sumAll += $t; $sumAv += $a; $sumUn += $u;
            $rows[] = [
                (string)$c['sort_order'],
                (string)$c['name_km'],
                (string)$c['name_en'],
                (string)$t,
                (string)$a,
                (string)$u,
                $c['min_price'] !== null ? number_format((float)$c['min_price'], 2, '.', '') : '—',
                $c['max_price'] !== null ? number_format((float)$c['max_price'], 2, '.', '') : '—',
                (int)$c['is_active'] === 1 ? staffL('កំពុងប្រើ', 'Active') : staffL('បានបិទ', 'Disabled'),
            ];
        }
        $totalsRow = ['', staffL('សរុប', 'Total') . ' (' . count($cats) . ')', '', (string)$sumAll, (string)$sumAv, (string)$sumUn, '', '', ''];
        break;

    case 'tables_directory':
        $usesPeriod = false;
        $title = staffL('បញ្ជីតុ កៅអី និង QR Menu Links (Tables Directory)', 'Dining Tables, Seats & QR Links');
        $subtitle = staffL('បញ្ជីតុទាំងអស់ ចំនួនកៅអី ស្ថានភាពបច្ចុប្បន្ន និងលីង QR សម្រាប់ភ្ញៀវស្កេន', 'Complete table layout directory with seat capacities and direct QR links');
        $fileSlug = 'tables-directory-' . $today;
        $headers = [
            staffL('កូដតុ', 'Table Code'),
            staffL('ឈ្មោះតុ', 'Table Name'),
            staffL('កៅអី', 'Seats'),
            staffL('ស្ថានភាព QR', 'QR Active'),
            staffL('ស្ថានភាពតុបច្ចុប្បន្ន', 'Live Status'),
            'QR Menu URL',
            staffL('ថ្ងៃបង្កើត', 'Created At'),
        ];
        $numCols = [2];
        $baseUrl = getBaseUrl();
        $tbls = $pdo->query('SELECT * FROM dining_tables ORDER BY is_active DESC, id ASC')->fetchAll();
        $totalSeats = 0; $activeTbls = 0;
        foreach ($tbls as $tb) {
            $seats = (int)$tb['seats'];
            if ((int)$tb['is_active'] === 1) { $activeTbls++; $totalSeats += $seats; }
            $qrUrl = (int)$tb['is_active'] === 1 ? ($baseUrl . '/menu?' . tableQrQuery($tb)) : '—';
            $rows[] = [
                (string)$tb['table_code'],
                (string)$tb['table_name'],
                (string)$seats,
                (int)$tb['is_active'] === 1 ? staffL('បើកប្រើ', 'Active') : staffL('បានបិទ', 'Disabled'),
                !empty($tb['occupied_since']) ? staffL('មានភ្ញៀវ', 'Occupied') : staffL('ទំនេរ', 'Available'),
                $qrUrl,
                (string)($tb['created_at'] ?? ''),
            ];
        }
        $totalsRow = [
            staffL('សរុប', 'Total') . ': ' . count($tbls),
            staffL('តុបើកប្រើ', 'Active') . ': ' . $activeTbls,
            (string)$totalSeats,
            '', '', '', '',
        ];
        break;

    case 'staff_directory':
        $usesPeriod = false;
        $title = staffL('បញ្ជីគណនីបុគ្គលិក (Staff & Admin Accounts)', 'Staff & Admin Accounts Directory');
        $subtitle = staffL('បញ្ជីគណនីប្រើប្រាស់ប្រព័ន្ធ តួនាទី និងស្ថានភាពសុវត្ថិភាព', 'System user accounts, roles, and active status');
        $fileSlug = 'staff-directory-' . $today;
        $headers = [
            '#',
            staffL('ឈ្មោះពេញ', 'Full Name'),
            staffL('គណនី (Username)', 'Username'),
            staffL('តួនាទី', 'Role'),
            staffL('ស្ថានភាព', 'Status'),
            staffL('សុវត្ថិភាពពាក្យសម្ងាត់', 'Password State'),
            staffL('ថ្ងៃបង្កើត', 'Created At'),
        ];
        $numCols = [0];
        $users = $pdo->query('SELECT id, username, full_name, role, is_active, change_required, created_at FROM admins ORDER BY is_active DESC, role ASC, username ASC')->fetchAll();
        foreach ($users as $i => $u) {
            $rows[] = [
                (string)($i + 1),
                (string)$u['full_name'],
                (string)$u['username'],
                ucfirst((string)$u['role']),
                (int)$u['is_active'] === 1 ? staffL('កំពុងប្រើ', 'Active') : staffL('បានបិទ', 'Disabled'),
                (int)$u['change_required'] === 1 ? staffL('រង់ចាំប្ដូរពាក្យសម្ងាត់', 'Must change password') : staffL('ប្រក្រតី', 'OK'),
                (string)$u['created_at'],
            ];
        }
        $totalsRow = ['', staffL('សរុបគណនី', 'Total Accounts') . ': ' . count($users), '', '', '', '', ''];
        break;

    case 'daily_sales':
        $showSignoff = true;
        $title = staffL('របាយការណ៍លក់ប្រចាំថ្ងៃ (Daily Sales Breakdown)', 'Daily Sales Breakdown Report');
        $subtitle = staffL('ចំណូលលក់តាមថ្ងៃនីមួយៗ បំបែកជា Cash, KHQR, Discount និងមធ្យមក្នុងមួយវិក្កយបត្រ', 'Day-by-day revenue summary split by Cash, KHQR, Discounts, and Average Ticket');
        $fileSlug = 'daily-sales-' . $from . '-to-' . $to;
        $headers = [
            staffL('កាលបរិច្ឆេទ', 'Date'),
            staffL('វិក្កយបត្រ', 'Receipts'),
            'Gross USD',
            'Discount USD',
            'Net USD',
            'Net KHR',
            'Cash USD',
            'KHQR USD',
            'Avg Ticket USD',
        ];
        $numCols = [1, 2, 3, 4, 5, 6, 7, 8];
        $stmt = $pdo->prepare(
            "SELECT DATE(paid_at) AS d,
                    COUNT(*) AS cnt,
                    SUM(gross_cents) AS gross_c,
                    SUM(discount_cents) AS disc_c,
                    SUM(net_cents) AS net_c,
                    SUM(CASE WHEN method='CASH' THEN net_cents ELSE 0 END) AS cash_c,
                    SUM(CASE WHEN method='KHQR' THEN net_cents ELSE 0 END) AS khqr_c
             FROM ($ledgerSql) l
             GROUP BY DATE(paid_at)
             ORDER BY d ASC"
        );
        $stmt->execute([$from, $end, $from, $end]);
        $tCnt = 0; $tGross = 0; $tDisc = 0; $tNet = 0; $tCash = 0; $tKhqr = 0;
        foreach ($stmt->fetchAll() as $r) {
            $cnt = (int)$r['cnt']; $g = (int)$r['gross_c']; $d = (int)$r['disc_c']; $n = (int)$r['net_c'];
            $c = (int)$r['cash_c']; $k = (int)$r['khqr_c'];
            $avg = $cnt > 0 ? (int)round($n / $cnt) : 0;
            $tCnt += $cnt; $tGross += $g; $tDisc += $d; $tNet += $n; $tCash += $c; $tKhqr += $k;
            $rows[] = [
                (string)$r['d'],
                (string)$cnt,
                number_format($g / 100, 2, '.', ''),
                number_format($d / 100, 2, '.', ''),
                number_format($n / 100, 2, '.', ''),
                number_format(rielFromCents($n, $rate)),
                number_format($c / 100, 2, '.', ''),
                number_format($k / 100, 2, '.', ''),
                number_format($avg / 100, 2, '.', ''),
            ];
        }
        $totalsRow = [
            staffL('សរុបរួម', 'Grand Total'),
            (string)$tCnt,
            number_format($tGross / 100, 2, '.', ''),
            number_format($tDisc / 100, 2, '.', ''),
            number_format($tNet / 100, 2, '.', ''),
            number_format(rielFromCents($tNet, $rate)),
            number_format($tCash / 100, 2, '.', ''),
            number_format($tKhqr / 100, 2, '.', ''),
            $tCnt > 0 ? number_format(round($tNet / $tCnt) / 100, 2, '.', '') : '0.00',
        ];
        break;

    case 'sales_by_category':
        $showSignoff = true;
        $title = staffL('របាយការណ៍លក់តាមប្រភេទមុខទំនិញ (Sales by Category)', 'Sales by Category Summary');
        $subtitle = staffL('ចំណូល និងចំនួនលក់តាមប្រភេទនីមួយៗ រួមទាំងភាគរយនៃការលក់សរុប', 'Revenue and unit volume grouped by menu category');
        $fileSlug = 'sales-by-category-' . $from . '-to-' . $to;
        $headers = [
            '#',
            staffL('ប្រភេទ (ខ្មែរ)', 'Category (KM)'),
            staffL('ប្រភេទ (អង់គ្លេស)', 'Category (EN)'),
            staffL('ចំនួនលក់', 'Qty Sold'),
            'Gross USD',
            'Gross KHR',
            '% of Sales',
        ];
        $numCols = [0, 3, 4, 5, 6];
        $stmt = $pdo->prepare(
            "SELECT COALESCE(c.name_km, 'ផ្សេងៗ') AS name_km,
                    COALESCE(c.name_en, 'Other') AS name_en,
                    SUM(i.quantity) AS qty,
                    ROUND(SUM(i.subtotal) * 100) AS gross_c
             FROM order_items i
             JOIN orders o ON o.id = i.order_id
             LEFT JOIN menu_items m ON m.id = i.menu_item_id
             LEFT JOIN categories c ON c.id = m.category_id
             WHERE o.status = 'PAID' AND o.paid_at >= ? AND o.paid_at < ?
             GROUP BY COALESCE(c.id, 0), COALESCE(c.name_km, 'ផ្សេងៗ'), COALESCE(c.name_en, 'Other')
             ORDER BY gross_c DESC, qty DESC"
        );
        $stmt->execute([$from, $end]);
        $data = $stmt->fetchAll();
        $sumQty = 0; $sumGross = 0;
        foreach ($data as $r) { $sumQty += (int)$r['qty']; $sumGross += (int)$r['gross_c']; }
        $div = max(1, $sumGross);
        foreach ($data as $idx => $r) {
            $gc = (int)$r['gross_c'];
            $rows[] = [
                (string)($idx + 1),
                (string)$r['name_km'],
                (string)$r['name_en'],
                (string)(int)$r['qty'],
                number_format($gc / 100, 2, '.', ''),
                number_format(rielFromCents($gc, $rate)),
                $sumGross > 0 ? number_format(($gc / $div) * 100, 1) . '%' : '0.0%',
            ];
        }
        $totalsRow = ['', staffL('សរុបរួម', 'Grand Total'), '', (string)$sumQty, number_format($sumGross / 100, 2, '.', ''), number_format(rielFromCents($sumGross, $rate)), $sumGross > 0 ? '100.0%' : '0.0%'];
        break;

    case 'sales_by_product':
        $showSignoff = true;
        $title = staffL('របាយការណ៍លក់តាមមុខទំនិញទាំងអស់ (Sales by Product & Slow-Moving)', 'Sales by Product & Slow-Moving Report');
        $subtitle = staffL('គ្រប់មុខទំនិញទាំងអស់ — ទាំងមុខទំនិញលក់ដាច់ និងមុខទំនិញលក់បាន 0 ក្នុងរយៈពេលនេះ', 'All menu items including active sellers and zero-sales slow movers');
        $fileSlug = 'sales-by-product-' . $from . '-to-' . $to;
        $headers = [
            '#',
            staffL('ប្រភេទ', 'Category'),
            staffL('ឈ្មោះខ្មែរ', 'Item (KM)'),
            staffL('ឈ្មោះអង់គ្លេស', 'Item (EN)'),
            'Unit USD',
            staffL('ចំនួនលក់', 'Qty Sold'),
            'Sales USD',
            'Sales KHR',
            '% of Sales',
            staffL('ចំណាត់ថ្នាក់', 'Status'),
        ];
        $numCols = [0, 4, 5, 6, 7, 8];
        $stmt = $pdo->prepare(
            "SELECT id, name_km, name_en, price, is_available, cat_km, cat_en, qty, gross_c, is_deleted FROM (
                SELECT m.id, m.name_km, m.name_en, m.price, m.is_available,
                       COALESCE(c.name_km, 'ផ្សេងៗ') AS cat_km,
                       COALESCE(c.name_en, 'Other') AS cat_en,
                       COALESCE(s.qty, 0) AS qty,
                       COALESCE(s.gross_c, 0) AS gross_c,
                       0 AS is_deleted
                FROM menu_items m
                LEFT JOIN categories c ON c.id = m.category_id
                LEFT JOIN (
                    SELECT i.menu_item_id, SUM(i.quantity) AS qty, ROUND(SUM(i.subtotal) * 100) AS gross_c
                    FROM order_items i
                    JOIN orders o ON o.id = i.order_id
                    WHERE o.status = 'PAID' AND o.paid_at >= ? AND o.paid_at < ?
                    GROUP BY i.menu_item_id
                ) s ON s.menu_item_id = m.id
                UNION ALL
                SELECT 0 AS id, i.item_name_km AS name_km, i.item_name_en AS name_en,
                       AVG(i.unit_price) AS price, 0 AS is_available,
                       'ផ្សេងៗ' AS cat_km, 'Archived' AS cat_en,
                       SUM(i.quantity) AS qty, ROUND(SUM(i.subtotal) * 100) AS gross_c,
                       1 AS is_deleted
                FROM order_items i
                JOIN orders o ON o.id = i.order_id
                LEFT JOIN menu_items m ON m.id = i.menu_item_id
                WHERE o.status = 'PAID' AND o.paid_at >= ? AND o.paid_at < ? AND m.id IS NULL
                GROUP BY i.item_name_km, i.item_name_en
            ) combined
            ORDER BY gross_c DESC, qty DESC, id ASC"
        );
        $stmt->execute([$from, $end, $from, $end]);
        $data = $stmt->fetchAll();
        $sumQty = 0; $sumGross = 0;
        foreach ($data as $r) { $sumQty += (int)$r['qty']; $sumGross += (int)$r['gross_c']; }
        $div = max(1, $sumGross);
        foreach ($data as $idx => $r) {
            $q = (int)$r['qty']; $gc = (int)$r['gross_c'];
            $tag = !empty($r['is_deleted'])
                ? staffL('បានលុបពី Menu (Archived)', 'Archived')
                : ($q === 0 ? staffL('លក់បាន 0 (Slow)', 'Zero Sales') : ($idx < 5 ? staffL('លក់ដាច់ (Top)', 'Top Seller') : staffL('លក់ធម្មតា', 'Active')));
            $rows[] = [
                (string)($idx + 1),
                staffName((string)$r['cat_km'], (string)$r['cat_en']),
                (string)$r['name_km'],
                (string)$r['name_en'],
                number_format((float)$r['price'], 2, '.', ''),
                (string)$q,
                number_format($gc / 100, 2, '.', ''),
                number_format(rielFromCents($gc, $rate)),
                $sumGross > 0 ? number_format(($gc / $div) * 100, 1) . '%' : '0.0%',
                $tag,
            ];
        }
        $totalsRow = ['', staffL('សរុបរួម', 'Grand Total') . ' (' . count($data) . ')', '', '', '', (string)$sumQty, number_format($sumGross / 100, 2, '.', ''), number_format(rielFromCents($sumGross, $rate)), $sumGross > 0 ? '100.0%' : '0.0%', ''];
        break;

    case 'sales_by_table':
        $title = staffL('របាយការណ៍លក់តាមតុ (Sales by Table)', 'Sales Performance by Table');
        $subtitle = staffL('ចំនួនដងភ្ញៀវចូលអង្គុយ ការលក់សរុប និងមធ្យមចំណាយក្នុងមួយតុ', 'Visits, gross/net sales, and average check per table');
        $fileSlug = 'sales-by-table-' . $from . '-to-' . $to;
        $headers = [
            '#',
            staffL('កូដតុ', 'Table Code'),
            staffL('ឈ្មោះតុ', 'Table Name'),
            staffL('ចំនួនវិក្កយបត្រ', 'Receipts'),
            'Gross USD',
            'Discount USD',
            'Net USD',
            'Avg Check USD',
        ];
        $numCols = [0, 3, 4, 5, 6, 7];
        $stmt = $pdo->prepare(
            "SELECT l.table_code,
                    COALESCE(t.table_name, l.table_code) AS table_name,
                    COUNT(*) AS visits,
                    SUM(l.gross_cents) AS gross_c,
                    SUM(l.discount_cents) AS disc_c,
                    SUM(l.net_cents) AS net_c
             FROM ($ledgerSql) l
             LEFT JOIN dining_tables t ON t.table_code = l.table_code
             GROUP BY l.table_code, COALESCE(t.table_name, l.table_code)
             ORDER BY net_c DESC, visits DESC"
        );
        $stmt->execute([$from, $end, $from, $end]);
        $tV = 0; $tG = 0; $tD = 0; $tN = 0;
        foreach ($stmt->fetchAll() as $i => $r) {
            $v = (int)$r['visits']; $g = (int)$r['gross_c']; $d = (int)$r['disc_c']; $n = (int)$r['net_c'];
            $tV += $v; $tG += $g; $tD += $d; $tN += $n;
            $rows[] = [
                (string)($i + 1),
                (string)$r['table_code'],
                (string)$r['table_name'],
                (string)$v,
                number_format($g / 100, 2, '.', ''),
                number_format($d / 100, 2, '.', ''),
                number_format($n / 100, 2, '.', ''),
                $v > 0 ? number_format(round($n / $v) / 100, 2, '.', '') : '0.00',
            ];
        }
        $totalsRow = ['', staffL('សរុបរួម', 'Grand Total'), '', (string)$tV, number_format($tG / 100, 2, '.', ''), number_format($tD / 100, 2, '.', ''), number_format($tN / 100, 2, '.', ''), $tV > 0 ? number_format(round($tN / $tV) / 100, 2, '.', '') : '0.00'];
        break;

    case 'cashier_shifts':
        $showSignoff = true;
        $title = staffL('របាយការណ៍វេន Cashier (Cashier Shift Summary)', 'Cashier Shift & Settlement Report');
        $subtitle = staffL('សង្ខេបការប្រមូលសាច់ប្រាក់ Cash & KHQR តាមបុគ្គលិកគិតលុយនីមួយៗ', 'Cash and KHQR settlement totals per cashier for shift handoff');
        $fileSlug = 'cashier-shifts-' . $from . '-to-' . $to;
        $headers = [
            staffL('បុគ្គលិកគិតលុយ (Cashier)', 'Cashier'),
            staffL('វិក្កយបត្រ', 'Receipts'),
            'Cash USD',
            'KHQR USD',
            'Discount USD',
            'Net USD',
            'Net KHR',
        ];
        $numCols = [1, 2, 3, 4, 5, 6];
        $stmt = $pdo->prepare(
            "SELECT cashier_name,
                    COUNT(*) AS receipts,
                    SUM(CASE WHEN method='CASH' THEN net_cents ELSE 0 END) AS cash_c,
                    SUM(CASE WHEN method='KHQR' THEN net_cents ELSE 0 END) AS khqr_c,
                    SUM(discount_cents) AS disc_c,
                    SUM(net_cents) AS net_c
             FROM payments
             WHERE paid_at >= ? AND paid_at < ?
             GROUP BY cashier_name
             ORDER BY net_c DESC"
        );
        $stmt->execute([$from, $end]);
        $tR = 0; $tC = 0; $tK = 0; $tD = 0; $tN = 0;
        foreach ($stmt->fetchAll() as $r) {
            $rc = (int)$r['receipts']; $c = (int)$r['cash_c']; $k = (int)$r['khqr_c']; $d = (int)$r['disc_c']; $n = (int)$r['net_c'];
            $tR += $rc; $tC += $c; $tK += $k; $tD += $d; $tN += $n;
            $rows[] = [
                (string)$r['cashier_name'],
                (string)$rc,
                number_format($c / 100, 2, '.', ''),
                number_format($k / 100, 2, '.', ''),
                number_format($d / 100, 2, '.', ''),
                number_format($n / 100, 2, '.', ''),
                number_format(rielFromCents($n, $rate)),
            ];
        }
        $totalsRow = [staffL('សរុបរួម', 'Grand Total'), (string)$tR, number_format($tC / 100, 2, '.', ''), number_format($tK / 100, 2, '.', ''), number_format($tD / 100, 2, '.', ''), number_format($tN / 100, 2, '.', ''), number_format(rielFromCents($tN, $rate))];
        break;

    case 'discounts_audit':
        $showSignoff = true;
        $title = staffL('របាយការណ៍ត្រួតពិនិត្យការបញ្ចុះតម្លៃ (Discount Audit)', 'Discount Audit Report');
        $subtitle = staffL('រាល់វិក្កយបត្រដែលមានការបញ្ចុះតម្លៃ បង្ហាញ Cashier និងភាគរយបញ្ចុះ', 'All discounted receipts with cashier accountability and discount rate');
        $fileSlug = 'discounts-audit-' . $from . '-to-' . $to;
        $headers = [
            staffL('ពេលវេលា', 'Paid At'),
            staffL('លេខវិក្កយបត្រ', 'Receipt'),
            staffL('តុ', 'Table'),
            'Cashier',
            staffL('វិធីបង់', 'Method'),
            'Gross USD',
            'Discount USD',
            'Discount %',
            'Net USD',
        ];
        $numCols = [5, 6, 7, 8];
        $stmt = $pdo->prepare(
            "SELECT paid_at, receipt_code, table_code, cashier_name, method, gross_cents, discount_cents, net_cents
             FROM payments
             WHERE discount_cents > 0 AND paid_at >= ? AND paid_at < ?
             ORDER BY paid_at DESC"
        );
        $stmt->execute([$from, $end]);
        $tG = 0; $tD = 0; $tN = 0;
        foreach ($stmt->fetchAll() as $r) {
            $g = (int)$r['gross_cents']; $d = (int)$r['discount_cents']; $n = (int)$r['net_cents'];
            $tG += $g; $tD += $d; $tN += $n;
            $pct = $g > 0 ? number_format(($d / $g) * 100, 1) . '%' : '0.0%';
            $rows[] = [
                (string)$r['paid_at'],
                (string)$r['receipt_code'],
                (string)$r['table_code'],
                (string)$r['cashier_name'],
                (string)$r['method'],
                number_format($g / 100, 2, '.', ''),
                number_format($d / 100, 2, '.', ''),
                $pct,
                number_format($n / 100, 2, '.', ''),
            ];
        }
        $totalsRow = [staffL('សរុប', 'Total') . ' (' . count($rows) . ')', '', '', '', '', number_format($tG / 100, 2, '.', ''), number_format($tD / 100, 2, '.', ''), $tG > 0 ? number_format(($tD / $tG) * 100, 1) . '%' : '0.0%', number_format($tN / 100, 2, '.', '')];
        break;

    case 'cancelled_orders':
        $showSignoff = true;
        $title = staffL('របាយការណ៍កម្ម៉ង់ដែលបានបោះបង់ (Cancelled / Voided Orders)', 'Cancelled / Voided Orders Report');
        $subtitle = staffL('បញ្ជីកម្ម៉ង់ដែលត្រូវបានលុបចោល ដើម្បីត្រួតពិនិត្យការបាត់បង់ចំណូល', 'Voided and cancelled orders excluded from net sales');
        $fileSlug = 'cancelled-orders-' . $from . '-to-' . $to;
        $headers = [
            staffL('ពេលវេលា', 'Created At'),
            staffL('លេខកម្ម៉ង់', 'Order Code'),
            staffL('តុ', 'Table'),
            staffL('ចំនួនមុខ', 'Items'),
            staffL('បញ្ជីមុខទំនិញ', 'Items Detail'),
            'Voided USD',
            staffL('កំណត់ចំណាំ', 'Note'),
        ];
        $numCols = [3, 5];
        $stmt = $pdo->prepare(
            "SELECT o.created_at, o.order_code, o.table_code, o.total_amount, o.customer_note,
                    COUNT(i.id) AS item_cnt,
                    GROUP_CONCAT(CONCAT(i.quantity, 'x ', i.item_name_km) SEPARATOR '; ') AS items_text
             FROM orders o
             LEFT JOIN order_items i ON i.order_id = o.id
             WHERE o.status = 'CANCELLED' AND o.created_at >= ? AND o.created_at < ?
             GROUP BY o.id
             ORDER BY o.created_at DESC"
        );
        $stmt->execute([$from, $end]);
        $tLost = 0; $tItems = 0;
        foreach ($stmt->fetchAll() as $r) {
            $lost = (int)round((float)$r['total_amount'] * 100);
            $ic = (int)$r['item_cnt'];
            $tLost += $lost; $tItems += $ic;
            $rows[] = [
                (string)$r['created_at'],
                (string)$r['order_code'],
                (string)$r['table_code'],
                (string)$ic,
                (string)($r['items_text'] ?: '—'),
                number_format($lost / 100, 2, '.', ''),
                (string)($r['customer_note'] ?: '—'),
            ];
        }
        $totalsRow = [staffL('សរុប', 'Total') . ' (' . count($rows) . ')', '', '', (string)$tItems, '', number_format($tLost / 100, 2, '.', ''), ''];
        break;

    case 'security_audit':
        $title = staffL('របាយការណ៍សកម្មភាពសុវត្ថិភាព (Owner Security Audit Log)', 'Owner Security & Activity Audit Log');
        $subtitle = staffL('ប្រវត្តិ Login, ការប្តូរតុ, ការកែ/លុបមុខទំនិញ, Discount និងការកែ Settings ក្នុងរយៈពេលនេះ', 'Audit trail of logins, table moves, voids, discounts, and settings changes');
        $fileSlug = 'security-audit-' . $from . '-to-' . $to;
        $headers = [
            staffL('ពេលវេលា', 'Time'),
            staffL('ប្រភេទសកម្មភាព', 'Event Type'),
            staffL('អ្នកធ្វើ', 'Actor'),
            staffL('តួនាទី', 'Role'),
            staffL('គោលដៅ', 'Target'),
            staffL('ព័ត៌មានលម្អិត', 'Summary'),
            'IP Address',
        ];
        $stmt = $pdo->prepare(
            'SELECT created_at, event_type, actor_name, actor_role, target_ref, summary, ip_address
             FROM audit_logs
             WHERE created_at >= ? AND created_at < ?
             ORDER BY id DESC
             LIMIT 2000'
        );
        $stmt->execute([$from, $end]);
        foreach ($stmt->fetchAll() as $r) {
            $rows[] = [
                (string)$r['created_at'],
                (string)$r['event_type'],
                (string)$r['actor_name'],
                (string)$r['actor_role'],
                (string)$r['target_ref'],
                (string)$r['summary'],
                formatDisplayIp((string)$r['ip_address']),
            ];
        }
        $totalsRow = [staffL('សរុបកំណត់ត្រា', 'Total Logs') . ': ' . count($rows), '', '', '', '', '', ''];
        break;

    default:
        http_response_code(400);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Unknown report type.';
        exit;
}

if ($format === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $fileSlug) . '.csv"');
    $out = fopen('php://output', 'wb');
    fwrite($out, chr(239) . chr(187) . chr(191)); // UTF-8 BOM for Khmer in Excel
    fputcsv($out, $headers);
    foreach ($rows as $row) {
        fputcsv($out, array_map(static fn($v) => rptCsvSafe((string)$v), $row));
    }
    if ($totalsRow) {
        fputcsv($out, array_map(static fn($v) => rptCsvSafe((string)$v), $totalsRow));
    }
    fclose($out);
    exit;
}

// Executive A4 Printable / PDF View
$csvDownloadUrl = 'report-export?type=' . rawurlencode($type) . ($usesPeriod ? ('&from=' . rawurlencode($from) . '&to=' . rawurlencode($to)) : '');
?>
<!doctype html>
<html lang="km">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?> — <?= e(shopName()) ?></title>
  <style>
    :root { --ink: #0f172a; --muted: #64748b; --line: #cbd5e1; --bg: #f1f5f9; --accent: #2563eb; }
    * { box-sizing: border-box; }
    body {
      margin: 0; padding: 24px 16px 40px;
      font-family: "Kantumruy Pro", "Noto Sans Khmer", "Segoe UI", system-ui, sans-serif;
      background: var(--bg); color: var(--ink); font-size: 13px; line-height: 1.45;
    }
    .rpt-bar {
      max-width: 1080px; margin: 0 auto 16px;
      display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px;
      padding: 10px 14px; border-radius: 12px; background: #fff; border: 1px solid #e2e8f0;
      box-shadow: 0 4px 14px rgba(15, 23, 42, .06);
    }
    .rpt-bar-group { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    .rpt-btn {
      display: inline-flex; align-items: center; gap: 7px; padding: 8px 14px;
      border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; color: var(--ink);
      font: inherit; font-size: 13px; font-weight: 650; text-decoration: none; cursor: pointer;
    }
    .rpt-btn:hover { background: #f8fafc; border-color: #94a3b8; }
    .rpt-btn-primary { background: var(--accent); border-color: var(--accent); color: #fff; }
    .rpt-btn-primary:hover { background: #1d4ed8; border-color: #1d4ed8; }
    .rpt-sheet {
      max-width: 1080px; margin: 0 auto; background: #fff; border: 1px solid #dbe3ed;
      border-radius: 14px; padding: 30px 32px; box-shadow: 0 10px 30px rgba(15, 23, 42, .07);
    }
    .rpt-head {
      display: flex; align-items: flex-start; justify-content: space-between; gap: 16px;
      padding-bottom: 16px; margin-bottom: 18px; border-bottom: 2px solid var(--ink);
    }
    .rpt-brand { display: flex; align-items: center; gap: 12px; }
    .rpt-brand img { width: 44px; height: 44px; border-radius: 10px; object-fit: cover; border: 1px solid #e2e8f0; }
    .rpt-company { font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); }
    .rpt-title { margin: 2px 0 3px; font-size: 20px; font-weight: 800; letter-spacing: -.015em; }
    .rpt-sub { margin: 0; font-size: 12.5px; color: var(--muted); }
    .rpt-meta { text-align: right; font-size: 12px; color: var(--muted); font-variant-numeric: tabular-nums; white-space: nowrap; }
    .rpt-meta strong { color: var(--ink); }
    .rpt-wrap { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; font-size: 12.5px; font-variant-numeric: tabular-nums; }
    thead th {
      text-align: left; padding: 9px 10px; font-size: 11px; font-weight: 750;
      text-transform: uppercase; letter-spacing: .04em; color: #475569;
      background: #f8fafc; border-top: 1px solid #cbd5e1; border-bottom: 1.5px solid #94a3b8;
      white-space: nowrap;
    }
    tbody td { padding: 8px 10px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
    tbody tr:nth-child(even) { background: #fafcff; }
    tfoot td {
      padding: 10px 10px; font-weight: 800; background: #f1f5f9;
      border-top: 1.5px solid var(--ink); border-bottom: 3px double var(--ink);
    }
    .num { text-align: right !important; white-space: nowrap; }
    .rpt-empty { text-align: center; padding: 28px; color: var(--muted); font-style: italic; }
    .rpt-signoff {
      display: grid; grid-template-columns: repeat(3, 1fr); gap: 28px;
      margin-top: 34px; padding-top: 16px; border-top: 1px dashed #cbd5e1;
      text-align: center; font-size: 12px; color: var(--muted);
    }
    .rpt-sign-line { height: 42px; border-bottom: 1px solid #94a3b8; margin-bottom: 6px; }
    @media print {
      body { background: #fff; padding: 0; }
      .rpt-bar { display: none !important; }
      .rpt-sheet { border: 0; box-shadow: none; padding: 0; max-width: none; }
      thead { display: table-header-group; }
      tr { page-break-inside: avoid; }
    }
  </style>
</head>
<body>
  <div class="rpt-bar">
    <div class="rpt-bar-group">
      <a class="rpt-btn" href="sales<?= $usesPeriod ? ('?from=' . rawurlencode($from) . '&to=' . rawurlencode($to)) : '' ?>">← <?= e(staffL('ត្រឡប់ទៅរបាយការណ៍លក់', 'Back to Sales')) ?></a>
      <span style="font-size:12.5px;color:#64748b;font-weight:600"><?= count($rows) ?> <?= e(staffL('ជួរទិន្នន័យ', 'rows')) ?></span>
    </div>
    <div class="rpt-bar-group">
      <a class="rpt-btn" href="<?= e($csvDownloadUrl) ?>"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><use href="../assets/vendor/lucide/catalog.svg#download"></use></svg> <?= e(staffL('ទាញយក Excel (.CSV)', 'Download Excel (.CSV)')) ?></a>
      <button type="button" class="rpt-btn rpt-btn-primary" onclick="window.print()"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><use href="../assets/vendor/lucide/catalog.svg#printer"></use></svg> <?= e(staffL('បោះពុម្ព / រក្សាទុក PDF', 'Print / Save PDF')) ?></button>
    </div>
  </div>

  <article class="rpt-sheet">
    <header class="rpt-head">
      <div class="rpt-brand">
        <img src="<?= e(brandIconUrl('../')) ?>" alt="" width="44" height="44">
        <div>
          <div class="rpt-company"><?= e(shopName()) ?></div>
          <h1 class="rpt-title"><?= e($title) ?></h1>
          <p class="rpt-sub"><?= e($subtitle) ?></p>
        </div>
      </div>
      <div class="rpt-meta">
        <?php if ($usesPeriod): ?>
          <div><?= e(staffT('រយៈពេល')) ?>: <strong><?= e($periodLabel) ?></strong></div>
        <?php else: ?>
          <div><?= e(staffL('កាលបរិច្ឆេទទាញយក', 'Snapshot Date')) ?>: <strong><?= e($today) ?></strong></div>
        <?php endif; ?>
        <div><?= e(staffT('អត្រាប្ដូរប្រាក់')) ?>: 1 USD = <?= number_format($rate) ?> ៛</div>
        <div><?= e(date('Y-m-d H:i')) ?></div>
      </div>
    </header>

    <div class="rpt-wrap">
      <table>
        <thead>
          <tr>
            <?php foreach ($headers as $ci => $h): ?>
              <th<?= in_array($ci, $numCols, true) ? ' class="num"' : '' ?>><?= e($h) ?></th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <?php if ($rows): ?>
            <?php foreach ($rows as $row): ?>
              <tr>
                <?php foreach ($row as $ci => $cell): ?>
                  <td<?= in_array($ci, $numCols, true) ? ' class="num"' : '' ?>><?= e($cell) ?></td>
                <?php endforeach; ?>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr><td colspan="<?= count($headers) ?>" class="rpt-empty"><?= e(staffL('មិនមានទិន្នន័យសម្រាប់របាយការណ៍នេះទេ។', 'No data found for this report.')) ?></td></tr>
          <?php endif; ?>
        </tbody>
        <?php if ($totalsRow && $rows): ?>
        <tfoot>
          <tr>
            <?php foreach ($totalsRow as $ci => $cell): ?>
              <td<?= in_array($ci, $numCols, true) ? ' class="num"' : '' ?>><?= e($cell) ?></td>
            <?php endforeach; ?>
          </tr>
        </tfoot>
        <?php endif; ?>
      </table>
    </div>

    <?php if ($showSignoff): ?>
    <footer class="rpt-signoff">
      <div><div class="rpt-sign-line"></div><span><?= e(staffL('រៀបចំដោយ (Cashier)', 'Prepared by (Cashier)')) ?></span></div>
      <div><div class="rpt-sign-line"></div><span><?= e(staffL('ត្រួតពិនិត្យដោយ (Manager)', 'Verified by (Manager)')) ?></span></div>
      <div><div class="rpt-sign-line"></div><span><?= e(staffL('អនុម័តដោយ (Owner)', 'Approved by (Owner)')) ?></span></div>
    </footer>
    <?php endif; ?>
  </article>
</body>
</html>
