<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';
date_default_timezone_set(APP_TZ);

session_name('pcsess');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => COOKIE_SECURE, 'httponly' => true, 'samesite' => 'Lax']);
session_start();

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

// 2 saat fəaliyyətsizlikdən sonra çıxış
if (!empty($_SESSION['uid']) && time() - ($_SESSION['last_seen'] ?? 0) > 7200) {
    session_unset();
    session_destroy();
    session_start();
    flash('Uzun müddət fəaliyyət olmadığı üçün sistemdən çıxdınız.', 'err');
}
$_SESSION['last_seen'] = time();
