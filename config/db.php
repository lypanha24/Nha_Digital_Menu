<?php
/**
 * Sauber Digital Menu — Database Connection (PDO)
 * កែតម្រូវព័ត៌មាន MySQL របស់បងនៅទីនេះ (Default សម្រាប់ XAMPP / Laragon)
 */

declare(strict_types=1);

define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'sauber_digital_menu');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');
if (is_file(__DIR__ . '/local.php')) require __DIR__ . '/local.php';
if (!defined('PUBLIC_BASE_URL')) define('PUBLIC_BASE_URL', '');

define('APP_NAME', 'Sauber Cafe & Bistro');
define('APP_CURRENCY', '$');

function getDB(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_PORT,
            DB_NAME,
            DB_CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log($e->getMessage());
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'message' => 'មិនអាចភ្ជាប់ Database បានទេ។ សូមពិនិត្យ config/db.php និង Import database/sauber_menu.sql ជាមុនសិន។',

            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    return $pdo;
}
