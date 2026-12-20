<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/payment.php';
requireAdminAuth();
header('Cache-Control: no-store');
$pdo=getDB();
$today=$pdo->query('SELECT CURDATE()')->fetchColumn();
$date=is_string($_GET['date'] ?? null)?$_GET['date']:$today;
$month=is_string($_GET['month'] ?? null)?$_GET['month']:substr($today,0,7);
function validReportDate(string $date): bool {
    if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$date)) return false;
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
    return $d && $d->format('Y-m-d')===$date;
}
if (!validReportDate($date)) $date=$today;
if (!validReportDate($month.'-01')) $month=substr($today,0,7);
$dayEnd=(new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d');
$monthStart=$month.'-01';
$monthEnd=(new DateTimeImmutable($monthStart))->modify('+1 month')->format('Y-m-d');
$from=is_string($_GET['from']??null)?$_GET['from']:$monthStart;
$to=is_string($_GET['to']??null)?$_GET['to']:$today;
if(!validReportDate($from)||!validReportDate($to)||$from>$to) {$from=$monthStart;$to=$today;}
$end=(new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d');
$pdo->beginTransaction();
$range=salesSummary($pdo,$from,$end);
$ledger="SELECT receipt_code AS reference,table_code,method,currency,gross_cents,discount_cents,net_cents,paid_at FROM payments WHERE paid_at>=? AND paid_at<?
 UNION ALL SELECT o.order_code,o.table_code,'LEGACY','',ROUND(o.total_amount*100),0,ROUND(o.total_amount*100),o.paid_at FROM orders o LEFT JOIN payment_orders po ON po.order_id=o.id WHERE o.status='PAID' AND po.order_id IS NULL AND o.paid_at>=? AND o.paid_at<?";
if(($_GET['export']??'')==='csv'){
    $query=$pdo->prepare($ledger.' ORDER BY paid_at,reference');
    $query->execute([$from,$end,$from,$end]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sales-'.$from.'-'.$to.'.csv"');
    $out=fopen('php://output','wb');fwrite($out,chr(239).chr(187).chr(191));
    fputcsv($out,['Reference','Table','Method','Currency','Gross USD','Discount USD','Net USD','Paid at']);
    while($row=$query->fetch()){
        foreach(['reference','table_code'] as $key) if(preg_match('/^[=+@\\-\\t\\r]/',$row[$key])) $row[$key]="'".$row[$key];
        foreach(['gross_cents','discount_cents','net_cents'] as $key) $row[$key]=number_format($row[$key]/100,2,'.','');
        fputcsv($out,array_values($row));
    }
    $pdo->commit();fclose($out);exit;
}
$query=$pdo->prepare("SELECT DATE(paid_at) AS day,SUM(net_cents) AS net FROM ($ledger) ledger GROUP BY DATE(paid_at) ORDER BY day DESC LIMIT 31");
$query->execute([$from,$end,$from,$end]);$trend=array_reverse($query->fetchAll());
$query=$pdo->prepare("SELECT i.item_name_km,i.item_name_en,SUM(i.quantity) AS qty,SUM(i.subtotal) AS gross FROM order_items i JOIN orders o ON o.id=i.order_id WHERE o.status='PAID' AND o.paid_at>=? AND o.paid_at<? GROUP BY i.item_name_km,i.item_name_en ORDER BY qty DESC,gross DESC LIMIT 10");
$query->execute([$from,$end]);$top=$query->fetchAll();

$day=salesSummary($pdo,$date,$dayEnd);
$monthly=salesSummary($pdo,$monthStart,$monthEnd);
$stmt=$pdo->prepare('SELECT receipt_code,table_code,cashier_name,method,currency,gross_cents,discount_cents,net_cents,paid_at
    FROM payments WHERE paid_at>=? AND paid_at<? ORDER BY paid_at DESC,id DESC LIMIT 100');
$stmt->execute([$date,$dayEnd]);
$payments=$stmt->fetchAll();
$pdo->commit();
?>
<!doctype html>
<html lang="km">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sales Report — <?= e(shopName()) ?></title>
<?php include __DIR__ . '/_styles.php'; ?>
<style>
.sales-filter{display:flex;align-items:end;flex-wrap:wrap;gap:12px;margin:0 0 18px}.sales-filter label{display:grid;gap:5px;font-size:13px;font-weight:700}.sales-filter input{min-width:150px}.sales-period{margin-bottom:17px}.sales-period h2{font-size:17px;font-weight:800;margin:0 0 12px}.sales-sub{color:var(--muted);font-size:12px;margin-top:5px}.sales-breakdown{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:12px 0 0}.sales-breakdown>div{background:#f4f2ee;padding:12px;border-radius:12px;overflow-wrap:anywhere}.sales-breakdown span,.sales-breakdown strong{display:block}.sales-breakdown span{font-size:12px;color:var(--muted)}.sales-breakdown strong{font-size:17px;color:#284733;margin-top:3px}.sales-table-wrap{overflow-x:auto}@media(max-width:600px){.sales-breakdown{grid-template-columns:1fr 1fr}}
</style>
</head>
<body class="admin-app"><?php include __DIR__ . "/_toolbar.php"; ?>
<div class="admin-layout">
<?php include __DIR__ . '/_sidebar.php'; ?>
<main class="admin-content">

<h1 style="font-size:22px;font-weight:800;margin-bottom:15px;"><?= e(staffT("របាយការណ៍លក់")) ?></h1>
<form class="sales-filter" method="get"><label><?= e(staffT("ប្រចាំថ្ងៃ")) ?><input class="form-control" type="date" name="date" value="<?= e($date) ?>"></label><label><?= e(staffT("ប្រចាំខែ")) ?><input class="form-control" type="month" name="month" value="<?= e($month) ?>"></label><button type="submit" class="btn btn-primary" style="width:auto;" data-ui-icon="eye"><?= e(staffT("មើលរបាយការណ៍")) ?></button></form>
<section class="panel-card sales-period"><h2><?= e(staffT("របាយការណ៍តាមរយៈពេល")) ?></h2>
<form class="sales-filter" method="get"><input type="hidden" name="date" value="<?= e($date) ?>"><input type="hidden" name="month" value="<?= e($month) ?>"><label><?= e(staffT("ចាប់ពី")) ?><input type="date" class="form-control" name="from" value="<?= e($from) ?>"></label><label><?= e(staffT("ដល់")) ?><input type="date" class="form-control" name="to" value="<?= e($to) ?>"></label><button class="btn btn-primary" style="width:auto" data-ui-icon="eye"><?= e(staffT("មើល")) ?></button><button class="btn btn-outline-primary" name="export" value="csv" data-ui-icon="download">CSV</button></form>
<div class="stat-grid"><div class="stat-card"><div class="stat-label"><?= e(staffT("ចំណូលសុទ្ធ")) ?></div><div class="stat-value"><?= usdCents($range['net']) ?></div></div><div class="stat-card"><div class="stat-label"><?= e(staffL("ចំណូលសរុប", "Gross")) ?></div><div class="stat-value"><?= usdCents($range['gross']) ?></div></div><div class="stat-card"><div class="stat-label"><?= e(staffL("បញ្ចុះតម្លៃ", "Discount")) ?></div><div class="stat-value"><?= usdCents($range['discount']) ?></div></div><div class="stat-card"><div class="stat-label"><?= e(staffL("វិក្កយបត្រ", "Receipts")) ?></div><div class="stat-value"><?= $range['receipts'] ?></div></div></div>
<h3 style="font-size:15px;margin-top:20px"><?= e(staffT("ចំណូលតាមថ្ងៃ (31 ថ្ងៃមានទិន្នន័យចុងក្រោយ)")) ?></h3>
<?php $max=max([1,...array_map(static fn($v)=>(int)$v['net'],$trend)]); foreach($trend as $point): ?>
<div style="display:grid;grid-template-columns:105px 1fr 95px;gap:8px;align-items:center;margin:8px 0;font-size:12px"><span><?= e($point['day']) ?></span><div style="background:#edf0f5;border-radius:5px;height:14px"><div style="height:14px;border-radius:5px;background:var(--admin-primary,#2563eb);width:<?= 100*(int)$point['net']/$max ?>%"></div></div><strong><?= usdCents((int)$point['net']) ?></strong></div>
<?php endforeach; if(!$trend): ?><p><?= e(staffT("មិនមានទិន្នន័យ")) ?></p><?php endif; ?>
<h3 style="font-size:15px;margin-top:20px"><?= e(staffT("មុខទំនិញលក់ដាច់ (មុន Discount)")) ?></h3><div class="sales-table-wrap"><table class="table data-table"><thead><tr><th><?= e(staffT("មុខទំនិញ")) ?></th><th><?= e(staffT("ចំនួន")) ?></th><th><?= e(staffL("ចំណូលសរុប USD", "Gross USD")) ?></th></tr></thead><tbody><?php foreach($top as $item): ?><tr><td><?= e(staffName($item['item_name_km'], $item['item_name_en'])) ?></td><td><?= (int)$item['qty'] ?></td><td><?= formatPrice($item['gross']) ?></td></tr><?php endforeach; if(!$top): ?><tr><td colspan="3"><?= e(staffT("មិនមានទិន្នន័យ")) ?></td></tr><?php endif; ?></tbody></table></div></section>
<?php foreach ([['title'=>staffT('លក់ប្រចាំថ្ងៃ · ').$date,'data'=>$day],['title'=>staffT('លក់ប្រចាំខែ · ').$month,'data'=>$monthly]] as $period): $data=$period['data']; ?>
<section class="panel-card sales-period">
<h2><?= e($period['title']) ?></h2>
<div class="stat-grid">
  <div class="stat-card"><div class="stat-label"><?= e(staffT("ចំណូលសុទ្ធ (USD)")) ?></div><div class="stat-value" style="color:var(--success)"><?= usdCents($data['net']) ?></div></div>
  <div class="stat-card"><div class="stat-label"><?= e(staffT("លក់សរុបមុន Discount")) ?></div><div class="stat-value"><?= usdCents($data['gross']) ?></div></div>
  <div class="stat-card"><div class="stat-label"><?= e(staffT("Discount សរុប")) ?></div><div class="stat-value"><?= usdCents($data['discount']) ?></div></div>
  <div class="stat-card"><div class="stat-label"><?= e(staffT("វិក្កយបត្រ Cashier")) ?></div><div class="stat-value"><?= $data['receipts'] ?></div><div class="sales-sub"><?= $data['legacy_orders'] ?> <?= e(staffT("Order ចាស់")) ?></div></div>
</div>
<div class="sales-breakdown">
<div><span>Cash (USD equivalent)</span><strong><?= usdCents($data['cash']) ?></strong></div>
<div><span>KHQR (USD equivalent)</span><strong><?= usdCents($data['khqr']) ?></strong></div>
<div><span><?= e(staffT("Order ចាស់ (មុន Cashier)")) ?></span><strong><?= usdCents($data['legacy']) ?></strong></div>
<div><span><?= e(staffT("ប្រាក់ទទួលសុទ្ធជា USD")) ?></span><strong><?= usdCents($data['usd']) ?></strong></div>
<div><span><?= e(staffT("ប្រាក់ទទួលសុទ្ធជា KHR")) ?></span><strong><?= tenderAmount($data['khr'],'KHR') ?></strong></div>
</div>
</section>
<?php endforeach; ?>
<section class="panel-card"><h2 style="font-size:17px;font-weight:800;margin-bottom:12px"><?= e(staffT("វិក្កយបត្រ")) ?> <?= e($date) ?> <?= e(staffT("(100 ចុងក្រោយ)")) ?></h2>
<div class="sales-table-wrap"><table class="table align-middle data-table"><thead><tr><th><?= e(staffT("លេខវិក្កយបត្រ")) ?></th><th><?= e(staffT("តុ")) ?></th><th><?= e(staffL("គិតលុយ", "Cashier")) ?></th><th><?= e(staffT("វិធី")) ?></th><th><?= e(staffL("បញ្ចុះតម្លៃ", "Discount")) ?></th><th><?= e(staffT("សុទ្ធ")) ?></th><th><?= e(staffT("ពេលវេលា")) ?></th><th></th></tr></thead><tbody>
<?php foreach ($payments as $payment): ?><tr><td><?= e($payment['receipt_code']) ?></td><td><?= e($payment['table_code']) ?></td><td><?= e($payment['cashier_name']) ?></td><td><?= e($payment['method'].' / '.$payment['currency']) ?></td><td><?= usdCents((int)$payment['discount_cents']) ?></td><td><?= usdCents((int)$payment['net_cents']) ?></td><td><?= e($payment['paid_at']) ?></td><td><a class="edit-link" href="../cashier/receipt?code=<?= rawurlencode($payment['receipt_code']) ?>" data-ui-icon="eye"><?= e(staffT("មើល")) ?></a></td></tr><?php endforeach; ?>
<?php if (!$payments): ?><tr><td colspan="8" style="text-align:center;"><?= e(staffT("មិនមានវិក្កយបត្រ")) ?></td></tr><?php endif; ?>
</tbody></table></div></section>
</main></div></body></html>
