<?php
declare(strict_types=1);

const DEFAULT_EXCHANGE_RATE = 4000; // Editable per checkout; no external rate feed.
const MAX_PAYMENT_CENTS = 999999999999;

// USD and percentages are represented in hundredths, KHR in whole riel.
function paymentMinor($value, bool $whole = false): int
{
    if (!is_string($value)) throw new DomainException('សូមបញ្ចូលចំនួនទឹកប្រាក់ត្រឹមត្រូវ។');
    $value = trim($value);
    if ($whole) {
        if (!preg_match('/^\\d{1,15}$/D', $value)) throw new DomainException('ចំនួនប្រាក់រៀលត្រូវតែជាចំនួនគត់។');
        return (int)$value;
    }
    if (!preg_match('/^\\d{1,10}(?:\\.\\d{1,2})?$/D', $value)) throw new DomainException('ចំនួនទឹកប្រាក់មិនត្រឹមត្រូវ។');
    $parts = explode('.', $value, 2);
    return (int)$parts[0]*100 + (int)str_pad($parts[1] ?? '', 2, '0');
}

function usdCents(int $cents): string
{
    return '$' . number_format($cents/100, 2, '.', ',');
}

function tenderAmount(int $minor, string $currency): string
{
    return $currency === 'USD' ? usdCents($minor) : number_format($minor) . ' ៛';
}

function rielFromCents(int $cents, int $rate): int
{
    return intdiv($cents*$rate + 50, 100);
}

function unpaidOrders(PDO $pdo, string $table, bool $lock = false): array
{
    $stmt = $pdo->prepare("SELECT id,order_code,table_code,total_amount,status,created_at,customer_note FROM orders
        WHERE table_code=? AND status IN ('PENDING','PREPARING','READY','SERVED') ORDER BY id" . ($lock ? ' FOR UPDATE' : ''));
    $stmt->execute([$table]);
    return $stmt->fetchAll();
}

function paymentGross(array $orders): int
{
    $gross = array_sum(array_map(static fn($order) => paymentMinor((string)$order['total_amount']), $orders));
    if ($gross > MAX_PAYMENT_CENTS) throw new DomainException('វិក្កយបត្រមានតម្លៃលើសកម្រិត។');
    return $gross;
}

// Allocate discount to orders proportionally, assigning leftover cents to the largest fractions.
function allocateDiscount(array $orders, int $gross, int $discount): array
{
    $parts = [];
    $leftover = $discount;
    foreach ($orders as $order) {
        $amount = paymentMinor((string)$order['total_amount']);
        $product = $discount && $gross ? bcmul((string)$discount, (string)$amount, 0) : '0';
        $share = $gross ? (int)bcdiv($product, (string)$gross, 0) : 0;
        $remainder = $gross ? (int)bcmod($product, (string)$gross) : 0;
        $parts[] = ['id'=>(int)$order['id'], 'gross'=>$amount, 'discount'=>$share, 'remainder'=>$remainder];
        $leftover -= $share;
    }
    usort($parts, static fn($a,$b) => ($b['remainder'] <=> $a['remainder']) ?: ($a['id'] <=> $b['id']));
    for ($i=0; $i<$leftover; $i++) $parts[$i]['discount']++;
    foreach ($parts as &$part) $part['net'] = $part['gross'] - $part['discount'];
    unset($part);
    return $parts;
}

function checkoutInput(array $input): array
{
    $table = $input['table_code'] ?? null;
    $key = $input['request_key'] ?? null;
    $ids = $input['order_ids'] ?? null;
    $expected = $input['expected_gross_cents'] ?? null;
    if (!is_string($table) || trim($table) === '' || mb_strlen($table)>30 || !is_string($key) ||
        !preg_match('/^[a-f0-9]{32}$/D',$key) || !is_array($ids) || !$ids || !array_is_list($ids) ||
        !is_int($expected) || $expected<0 || $expected>MAX_PAYMENT_CENTS) {
        throw new DomainException('ទិន្នន័យវិក្កយបត្រមិនត្រឹមត្រូវ។');
    }
    foreach ($ids as $id) {
        if (!is_int($id) || $id<=0) throw new DomainException('លេខ Order មិនត្រឹមត្រូវ។');
    }
    if (count($ids) !== count(array_unique($ids))) throw new DomainException('Order ស្ទួន។');
    sort($ids, SORT_NUMERIC);
    $discountType = $input['discount_type'] ?? 'NONE';
    $method = $input['method'] ?? '';
    $currency = $input['currency'] ?? '';
    $rate = $input['exchange_rate'] ?? null;
    if (!in_array($discountType,['NONE','FIXED','PERCENT'],true) || !in_array($currency,['USD','KHR'],true) ||
        !in_array($method,['CASH','KHQR'],true) || !is_int($rate) || $rate<1 || $rate>100000) {
        throw new DomainException('វិធីបង់ប្រាក់ ឬអត្រាប្តូរប្រាក់មិនត្រឹមត្រូវ។');
    }
    $discountValue = paymentMinor($input['discount_value'] ?? '0');
    if (($discountType === 'NONE' && $discountValue !== 0) || ($discountType === 'PERCENT' && $discountValue > 10000)) {
        throw new DomainException('ការបញ្ចុះតម្លៃមិនត្រឹមត្រូវ។');
    }
    $reference = $input['transfer_ref'] ?? '';
    if (!is_string($reference) || mb_strlen(trim($reference))>100) throw new DomainException('លេខយោង KHQR មិនត្រឹមត្រូវ។');
    $reference = $method === 'KHQR' ? trim($reference) : null;
    if ($method === 'KHQR' && ($reference === '' || ($input['transfer_confirmed'] ?? false) !== true)) {
        throw new DomainException('សូមបញ្ជាក់ការទទួលប្រាក់ KHQR និងបញ្ចូលលេខយោង។');
    }
    return [
        'table'=>trim($table),'key'=>$key,'ids'=>$ids,'expected'=>$expected,'discount_type'=>$discountType,
        'discount_value'=>$discountValue,'method'=>$method,'currency'=>$currency,'rate'=>$rate,
        'received'=>paymentMinor($input['received'] ?? '', $currency === 'KHR'),'reference'=>$reference,
    ];
}

function checkoutTotals(array $input, int $gross): array
{
    $discount = match($input['discount_type']) {
        'FIXED' => $input['discount_value'],
        'PERCENT' => intdiv($gross*$input['discount_value'] + 5000, 10000),
        default => 0,
    };
    if ($discount > $gross) throw new DomainException('Discount មិនអាចលើសតម្លៃវិក្កយបត្របាន។');
    $net = $gross - $discount;
    $due = $input['currency'] === 'USD' ? $net : rielFromCents($net, $input['rate']);
    if ($input['received'] < $due) throw new DomainException('ប្រាក់ដែលទទួលមិនគ្រប់ចំនួន។');
    if ($input['method'] === 'KHQR' && ($net === 0 || $input['received'] !== $due)) {
        throw new DomainException('ការទូទាត់ KHQR ត្រូវតែស្មើចំនួនទឹកប្រាក់ត្រូវបង់។');
    }
    return ['discount'=>$discount,'net'=>$net,'due'=>$due,'change'=>$input['received']-$due];
}

// Paid legacy orders predate the cashier ledger and are included once at their original amount.
function salesSummary(PDO $pdo, string $start, string $end): array
{
    $stmt = $pdo->prepare('SELECT COUNT(*) AS receipts,COALESCE(SUM(gross_cents),0) AS gross,
        COALESCE(SUM(discount_cents),0) AS discount,COALESCE(SUM(net_cents),0) AS net,
        COALESCE(SUM(CASE WHEN method="CASH" THEN net_cents ELSE 0 END),0) AS cash,
        COALESCE(SUM(CASE WHEN method="KHQR" THEN net_cents ELSE 0 END),0) AS khqr,
        COALESCE(SUM(CASE WHEN currency="USD" THEN due_minor ELSE 0 END),0) AS usd,
        COALESCE(SUM(CASE WHEN currency="KHR" THEN due_minor ELSE 0 END),0) AS khr
        FROM payments WHERE paid_at>=? AND paid_at<?');
    $stmt->execute([$start,$end]);
    $result = array_map('intval',$stmt->fetch());
    $stmt = $pdo->prepare("SELECT COUNT(*) AS legacy_orders,COALESCE(SUM(ROUND(o.total_amount*100)),0) AS legacy
        FROM orders o LEFT JOIN payment_orders po ON po.order_id=o.id
        WHERE o.status='PAID' AND o.paid_at>=? AND o.paid_at<? AND po.order_id IS NULL");
    $stmt->execute([$start,$end]);
    $legacy = array_map('intval',$stmt->fetch());
    $result += $legacy;
    $result['gross'] += $legacy['legacy'];
    $result['net'] += $legacy['legacy'];
    return $result;
}
