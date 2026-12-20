<?php
declare(strict_types=1);
require_once __DIR__.'/config/db.php';
$row=getDB()->query('SELECT logo_path,logo_mime FROM system_settings WHERE id=1')->fetch();
$mime=$row['logo_mime']??'';
$path=$row['logo_path']??'';
if (!preg_match('~^uploads/brand_[a-f0-9]{32}\\.(png|jpg|webp)$~D',$path) || !in_array($mime,['image/png','image/jpeg','image/webp'],true) || !is_file(__DIR__.'/'.$path)) {
    $mime='image/png';$path='assets/images/brand_icon.png';
}
header('Content-Type: '.$mime);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-cache');
readfile(__DIR__.'/'.$path);
