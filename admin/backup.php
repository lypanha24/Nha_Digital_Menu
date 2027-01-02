<?php
declare(strict_types=1);
require_once __DIR__.'/../config/db.php';
require_once __DIR__.'/../config/helpers.php';
requireAdminAuth();
header('Cache-Control: no-store');
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verifyCsrf();
    session_write_close();
    $path = tempnam(sys_get_temp_dir(),'sauber_sql_');
    $err = tempnam(sys_get_temp_dir(),'sauber_err_');
    try {
        if(!$path||!$err) throw new RuntimeException('Temporary file unavailable');
        $bin = defined('MYSQLDUMP_PATH') ? MYSQLDUMP_PATH : 'C:/xampp/mysql/bin/mysqldump.exe';
        if(!is_file($bin)) throw new RuntimeException('mysqldump unavailable');
        $env=getenv();$env['MYSQL_PWD']=DB_PASS;
        $proc=proc_open([$bin,'--host='.DB_HOST,'--port='.DB_PORT,'--user='.DB_USER,'--single-transaction','--quick','--hex-blob','--skip-lock-tables','--default-character-set=utf8mb4',DB_NAME],[0=>['pipe','r'],1=>['file',$path,'wb'],2=>['file',$err,'wb']],$pipes,null,$env,['bypass_shell'=>true]);
        if(!is_resource($proc)) throw new RuntimeException('Backup failed');
        fclose($pipes[0]);$exit=proc_close($proc);clearstatcache(true,$path);
        if($exit!==0||filesize($path)<100) throw new RuntimeException('Backup command failed');
        header('Content-Type: application/sql');
        header('Content-Disposition: attachment; filename="Sauber-backup-'.date('Ymd-His').'.sql"');
        header('Content-Length: '.filesize($path));
        readfile($path);
        unlink($path);unlink($err);
        exit;
    } catch(Throwable $ex) {
        error_log('Database backup: '.$ex->getMessage());
        $error=staffT('មិនអាចបង្កើត Backup បាន។ សូមពិនិត្យ XAMPP MySQL។');
    } finally {
        if($path&&is_file($path)) unlink($path);
        if($err&&is_file($err)) unlink($err);
    }
}
?>
<!doctype html><html lang="km"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= e(staffL("បម្រុងទុកទិន្នន័យ", "Database Backup")) ?></title><?php include __DIR__.'/_styles.php'; ?></head>
<body class="admin-app"><?php include __DIR__ . "/_toolbar.php"; ?>
<div class="admin-layout"><?php include __DIR__.'/_sidebar.php'; ?><main class="admin-content">
<header class="admin-page-head no-print">
  <div class="admin-page-head-left">
    <div class="admin-page-title-row"><h1><?= e(staffL("បម្រុងទុកទិន្នន័យ", "Database Backup")) ?></h1><span class="admin-count-pill">SQL</span></div>
    <p class="admin-page-sub"><?= e(staffL("ទាញយកឯកសារបម្រុងទុក Database ទាំងមូលដើម្បីសុវត្ថិភាពទិន្នន័យហាង", "Export a complete SQL snapshot of your store database")) ?></p>
  </div>
</header>
<div class="panel-card" style="max-width:740px;padding:22px 24px">
<?php if($error): ?><p class="alert alert-danger"><?= e($error) ?></p><?php endif; ?>
<h2 style="font-size:18px"><?= e(staffT("ទាញយក Backup SQL")) ?></h2><p class="modal-hint"><?= e(staffT("Backup រួមមាន Menu, Order, Payment, QR Key និងការកំណត់។ សូមរក្សាឯកសារក្នុងកន្លែងសុវត្ថិភាព។")) ?></p>
<form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><button class="btn btn-primary" type="submit" data-ui-icon="download">Download Backup (.sql)</button></form>
<p style="margin-top:14px"><?= e(staffT("អាច Import ឯកសារទៅ Database ថ្មីតាម phpMyAdmin ដើម្បីស្ដារទិន្នន័យ។")) ?></p>
</div></main></div></body></html>
