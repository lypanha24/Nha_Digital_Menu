<?php
declare(strict_types=1);

/**
 * Security Helpers:
 *  - Brute-Force Login Rate Limiting (5 failed attempts in 15 min -> 15 min IP lockout)
 *  - Persistent Owner Audit Log (Login, Failed Login, Lockout, Password, Cancel/Void, Discount, Move Table, Settings)
 */

const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_WINDOW_MINUTES = 15;

function ensureSecurityTables(PDO $pdo): void
{
    static $ready = false;
    if ($ready) return;
    $ready = true;
    try {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS login_attempts (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                ip_address VARCHAR(64) NOT NULL,
                username VARCHAR(64) NOT NULL DEFAULT "",
                attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_login_ip_time (ip_address, attempted_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS audit_logs (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                event_type VARCHAR(40) NOT NULL,
                actor_name VARCHAR(120) NOT NULL DEFAULT "",
                actor_role VARCHAR(30) NOT NULL DEFAULT "",
                target_ref VARCHAR(120) NOT NULL DEFAULT "",
                summary VARCHAR(500) NOT NULL DEFAULT "",
                ip_address VARCHAR(64) NOT NULL DEFAULT "",
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_audit_type_time (event_type, created_at),
                INDEX idx_audit_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    } catch (Throwable $e) {
        error_log('ensureSecurityTables failed: ' . $e->getMessage());
    }
}

function clientIpAddress(): string
{
    $ip = trim((string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    if ($ip === '::1' || $ip === '0:0:0:0:0:0:0:1') $ip = '127.0.0.1';
    return mb_substr($ip, 0, 64);
}

function formatDisplayIp(string $ip): string
{
    $clean = trim($ip);
    if ($clean === '::1' || $clean === '0:0:0:0:0:0:0:1' || $clean === '127.0.0.1') {
        return '127.0.0.1 (Local)';
    }
    return $clean !== '' ? $clean : '—';
}

/**
 * Returns remaining lockout seconds if IP is currently locked out, or 0 if allowed.
 */
function loginLockoutSeconds(PDO $pdo, ?string $ip = null): int
{
    try {
        ensureSecurityTables($pdo);
        $addr = $ip ?? clientIpAddress();
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) AS cnt, MAX(UNIX_TIMESTAMP(attempted_at)) AS last_ts
             FROM login_attempts
             WHERE ip_address = ? AND attempted_at >= (NOW() - INTERVAL ' . LOGIN_WINDOW_MINUTES . ' MINUTE)'
        );
        $stmt->execute([$addr]);
        $row = $stmt->fetch();
        $cnt = (int)($row['cnt'] ?? 0);
        if ($cnt >= LOGIN_MAX_ATTEMPTS) {
            $lastTs = (int)($row['last_ts'] ?? time());
            $unlockAt = $lastTs + (LOGIN_WINDOW_MINUTES * 60);
            return max(1, $unlockAt - time());
        }
    } catch (Throwable $e) {
        error_log('loginLockoutSeconds failed: ' . $e->getMessage());
    }
    return 0;
}

/**
 * Records a failed login attempt and returns the updated attempt count in the window.
 */
function recordFailedLogin(PDO $pdo, string $username, ?string $ip = null): int
{
    try {
        ensureSecurityTables($pdo);
        $addr = $ip ?? clientIpAddress();
        // Periodically prune stale rows (> 24 hours)
        $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');
        $ins = $pdo->prepare('INSERT INTO login_attempts (ip_address, username, attempted_at) VALUES (?, ?, NOW())');
        $ins->execute([$addr, mb_substr($username, 0, 64)]);

        $cntStmt = $pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE ip_address = ? AND attempted_at >= (NOW() - INTERVAL ' . LOGIN_WINDOW_MINUTES . ' MINUTE)'
        );
        $cntStmt->execute([$addr]);
        return (int)$cntStmt->fetchColumn();
    } catch (Throwable $e) {
        error_log('recordFailedLogin failed: ' . $e->getMessage());
        return 1;
    }
}

function clearLoginAttempts(PDO $pdo, ?string $ip = null): void
{
    try {
        ensureSecurityTables($pdo);
        $addr = $ip ?? clientIpAddress();
        $pdo->prepare('DELETE FROM login_attempts WHERE ip_address = ?')->execute([$addr]);
    } catch (Throwable $e) {
        error_log('clearLoginAttempts failed: ' . $e->getMessage());
    }
}

function auditLog(
    PDO $pdo,
    string $eventType,
    string $targetRef,
    string $summary,
    ?string $actorName = null,
    ?string $actorRole = null
): void {
    try {
        ensureSecurityTables($pdo);
        $actor = $actorName ?? (string)($_SESSION['admin_name'] ?? 'Guest');
        $role = $actorRole ?? (string)($_SESSION['admin_role'] ?? '');
        $stmt = $pdo->prepare(
            'INSERT INTO audit_logs (event_type, actor_name, actor_role, target_ref, summary, ip_address)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            mb_substr($eventType, 0, 40),
            mb_substr($actor, 0, 120),
            mb_substr($role, 0, 30),
            mb_substr($targetRef, 0, 120),
            mb_substr($summary, 0, 500),
            clientIpAddress(),
        ]);
    } catch (Throwable $e) {
        error_log('auditLog failed: ' . $e->getMessage());
    }
}
