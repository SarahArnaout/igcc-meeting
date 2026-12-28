<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Damascus');
ini_set('display_errors','0'); ini_set('log_errors','1');
ini_set('error_log',ROOT.'/storage/logs/php.log');
ini_set('session.use_strict_mode','1');
session_name('MEETINGSESSID');
session_set_cookie_params(['path'=>'/meeting/','httponly'=>true,'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off','samesite'=>'Lax']);
session_start();
header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: DENY'); header('Cache-Control: no-store'); header('Referrer-Policy: same-origin');
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
// The idle heartbeat has no request token to resolve. Release the PHP session
// lock before opening PDO so it cannot unnecessarily block a concurrent POST.
if (defined('PAGE') && PAGE==='public' && $_SERVER['REQUEST_METHOD']==='GET' && isset($_GET['connection']) && !isset($_GET['request_key'])) session_write_close();
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
$config=require ROOT.'/config/database.php';
try { $db=new PDO('mysql:host='.$config['host'].';dbname='.$config['name'].';charset=utf8mb4',$config['user'],$config['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>5]); } catch(Throwable $e){
 if (defined('PAGE') && PAGE==='public' && (isset($_GET['connection']) || ($_GET['booking_submit']??'')==='1' || ($_SERVER['HTTP_X_BOOKING_REQUEST']??'')==='1')) {
  require_once ROOT.'/app/Core/BookingRequest.php';
  bookingJson(bookingFailure($e,'database_connect'),503);
 }
 error_log($e->getMessage());http_response_code(503);exit('الخدمة غير متاحة حالياً. تحقق من إعدادات قاعدة البيانات.');
}
