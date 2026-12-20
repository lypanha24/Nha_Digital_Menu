<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
requireAdminAuth();
$pdo = getDB();

function queryAdmin(string $sql, array $params = []): PDOStatement
{
    $stmt = getDB()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function field(string $name, int $limit, bool $required = false): string
{
    $value = $_POST[$name] ?? '';
    if (!is_string($value) || mb_strlen(trim($value)) > $limit || ($required && trim($value) === '')) {
        throw new DomainException(staffT('សូមពិនិត្យទិន្នន័យដែលបានបញ្ចូល។'));
    }
    return trim($value);
}

function numberField(string $name, int $min, int $max): int
{
    $value = filter_var($_POST[$name] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => $min, 'max_range' => $max]
    ]);
    if ($value === false) throw new DomainException(staffT('ចំនួនមិនត្រឹមត្រូវ។'));
    return $value;
}

function valueOf(string $key, string $default = ''): string
{
    global $record;
    return e((string)($record[$key] ?? $default));
}

function manage(string $table, callable $save): void
{
    global $pdo, $record, $flash, $editing, $flashType;
    $flash = $_SESSION['notice'] ?? '';
    $flashType = 'success';
    unset($_SESSION['notice']);
    $posting = $_SERVER['REQUEST_METHOD'] === 'POST';
    if ($posting) verifyCsrf();
    $id = filter_var($posting ? ($_POST['id'] ?? 0) : ($_GET['edit'] ?? 0), FILTER_VALIDATE_INT);
    if ($id === false || $id < 0) {
        http_response_code(400);
        exit('Invalid ID');
    }
    $editing = $id > 0;
    $record = [];
    try {
        if ($posting) {
            $pdo->beginTransaction();
            if ($table === 'admins') {
                // Lock all owners in the same order to serialize concurrent role changes.
                $owners = queryAdmin("SELECT id FROM admins WHERE role='owner' AND is_active=1 ORDER BY id FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
                if (!in_array($_SESSION['admin_id'], $owners)) throw new DomainException(staffT('សិទ្ធិបានផ្លាស់ប្ដូរ។'));
            }
        }
        if ($editing) {
            // Table names are constants supplied by the page.
            $record = queryAdmin("SELECT * FROM $table WHERE id = ?" . ($posting ? ' FOR UPDATE' : ''), [$id])->fetch();
            if (!$record) {
                if ($posting) $pdo->rollBack();
                http_response_code(404);
                exit('រកមិនឃើញទិន្នន័យ');
            }
        }
        if (!$posting) return;
        $action = field('action', 32, true);
        $save($action, $id, $record);
        $pdo->commit();
        $_SESSION['notice'] = staffT('បានរក្សាទុកដោយជោគជ័យ។');
        header('Location: ' . str_replace('_', '-', pathinfo($_SERVER['SCRIPT_NAME'], PATHINFO_FILENAME)), true, 303);
        exit;
    } catch (Throwable $error) {
        $flashType = 'error';
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($error instanceof DomainException) {
            $flash = $error->getMessage();
        } else {
            error_log($error->getMessage());
            $flash = $error instanceof PDOException && ($error->errorInfo[1] ?? 0) === 1062
                ? staffT('ឈ្មោះគណនី ឬកូដតុនេះមានរួចហើយ។') : staffT('មិនអាចរក្សាទុកបាន។');
        }
        foreach ($_POST as $key => $value) {
            if (is_string($value) && !in_array($key, ['password', 'csrf_token', 'id'], true)) $record[$key] = $value;
        }
    }
}
