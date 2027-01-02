<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
requireServiceAuth(true);
header('Cache-Control: no-store');

function ensureFloorLayoutTable(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS floor_layouts (
            id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            layout_json LONGTEXT NOT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function clampCoord($v, float $min = 4.0, float $max = 96.0): float
{
    $n = is_numeric($v) ? (float)$v : 50.0;
    return round(max($min, min($max, $n)), 2);
}

function sanitizeFloor(array $rawFloor, int $idx): array
{
    $allowedThemes = ['wood', 'slate', 'marble', 'terrazzo'];
    $allowedShapes = ['round', 'square', 'wide'];
    $allowedFixtureTypes = ['bar', 'entrance', 'plant', 'window', 'cashier', 'zone'];

    $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($rawFloor['id'] ?? 'floor_' . ($idx + 1)));
    if ($id === '') $id = 'floor_' . ($idx + 1);
    $name = trim(mb_substr((string)($rawFloor['name'] ?? ($idx === 0 ? 'Main Floor' : 'Floor ' . ($idx + 1))), 0, 32));
    if ($name === '') $name = 'Floor ' . ($idx + 1);
    $theme = in_array($rawFloor['theme'] ?? '', $allowedThemes, true) ? $rawFloor['theme'] : 'wood';

    $cleanTables = [];
    if (isset($rawFloor['tables']) && is_array($rawFloor['tables'])) {
        foreach ($rawFloor['tables'] as $code => $item) {
            if (!is_string($code) || $code === '' || strlen($code) > 32 || !is_array($item)) continue;
            $shape = in_array($item['shape'] ?? '', $allowedShapes, true) ? $item['shape'] : 'square';
            $rot = ((int)($item['rot'] ?? 0) === 90) ? 90 : 0;
            $entry = [
                'x'     => clampCoord($item['x'] ?? 50),
                'y'     => clampCoord($item['y'] ?? 50),
                'shape' => $shape,
                'rot'   => $rot,
            ];
            if (isset($item['chairs']) && is_numeric($item['chairs'])) {
                $entry['chairs'] = max(0, min(8, (int)$item['chairs']));
            }
            $cleanTables[$code] = $entry;
        }
    }

    $cleanFixtures = [];
    if (isset($rawFloor['fixtures']) && is_array($rawFloor['fixtures'])) {
        $count = 0;
        foreach ($rawFloor['fixtures'] as $fx) {
            if ($count >= 30 || !is_array($fx)) continue;
            $type = in_array($fx['type'] ?? '', $allowedFixtureTypes, true) ? $fx['type'] : 'plant';
            $fxId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($fx['id'] ?? 'fx_' . ($count + 1)));
            if ($fxId === '') $fxId = 'fx_' . ($count + 1);
            $label = trim(mb_substr((string)($fx['label'] ?? ''), 0, 32));
            $rot = ((int)($fx['rot'] ?? 0) === 90) ? 90 : 0;
            $cleanFixtures[] = [
                'id'    => $fxId,
                'type'  => $type,
                'label' => $label,
                'x'     => clampCoord($fx['x'] ?? 50, 2.0, 98.0),
                'y'     => clampCoord($fx['y'] ?? 50, 2.0, 98.0),
                'rot'   => $rot,
            ];
            $count++;
        }
    }

    return [
        'id'       => $id,
        'name'     => $name,
        'theme'    => $theme,
        'tables'   => $cleanTables,
        'fixtures' => $cleanFixtures,
    ];
}

$pdo = getDB();
try {
    ensureFloorLayoutTable($pdo);
} catch (Throwable $e) {
    error_log($e->getMessage());
    jsonResponse(['success' => false, 'message' => staffT('មិនអាចរក្សាទុកប្លង់ហាងបាន')], 500);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    session_write_close();
    $row = $pdo->query('SELECT layout_json, updated_at FROM floor_layouts WHERE id = 1')->fetch();
    $layout = null;
    if ($row && is_string($row['layout_json'])) {
        $decoded = json_decode($row['layout_json'], true);
        if (is_array($decoded)) $layout = $decoded;
    }
    jsonResponse([
        'success'    => true,
        'layout'     => $layout,
        'updated_at' => $row['updated_at'] ?? null,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

verifyCsrf(true);
$input = getJsonInput();
$raw = $input['layout'] ?? null;

if ($raw === null) {
    $pdo->exec('DELETE FROM floor_layouts WHERE id = 1');
    jsonResponse(['success' => true, 'layout' => null, 'message' => staffT('បានកំណត់ប្លង់ហាងឡើងវិញ')]);
}

if (!is_array($raw)) {
    jsonResponse(['success' => false, 'message' => staffT('ទិន្នន័យប្លង់មិនត្រឹមត្រូវ')], 400);
}

$cleanFloors = [];
if (isset($raw['floors']) && is_array($raw['floors']) && count($raw['floors']) > 0) {
    $idx = 0;
    $seenIds = [];
    foreach ($raw['floors'] as $fl) {
        if ($idx >= 6 || !is_array($fl)) continue;
        $san = sanitizeFloor($fl, $idx);
        if (isset($seenIds[$san['id']])) $san['id'] .= '_' . ($idx + 1);
        $seenIds[$san['id']] = true;
        $cleanFloors[] = $san;
        $idx++;
    }
}
if (!$cleanFloors) {
    $cleanFloors[] = sanitizeFloor([
        'id'       => 'main',
        'name'     => 'Main Floor',
        'theme'    => $raw['theme'] ?? 'wood',
        'tables'   => $raw['tables'] ?? [],
        'fixtures' => $raw['fixtures'] ?? [],
    ], 0);
}

$activeFloor = (string)($raw['activeFloor'] ?? $cleanFloors[0]['id']);
$validIds = array_column($cleanFloors, 'id');
if (!in_array($activeFloor, $validIds, true)) $activeFloor = $cleanFloors[0]['id'];

$cleanLayout = [
    'version'     => 2,
    'activeFloor' => $activeFloor,
    'floors'      => $cleanFloors,
];

$json = json_encode($cleanLayout, JSON_UNESCAPED_UNICODE);
if ($json === false) {
    jsonResponse(['success' => false, 'message' => staffT('មិនអាចរក្សាទុកប្លង់ហាងបាន')], 500);
}

$stmt = $pdo->prepare(
    'INSERT INTO floor_layouts (id, layout_json) VALUES (1, ?)
     ON DUPLICATE KEY UPDATE layout_json = VALUES(layout_json)'
);
$stmt->execute([$json]);

jsonResponse([
    'success' => true,
    'layout'  => $cleanLayout,
    'message' => staffT('បានរក្សាទុកប្លង់ហាង 3D រួចរាល់'),
]);
