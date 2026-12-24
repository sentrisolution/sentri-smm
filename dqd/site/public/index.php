<?php
declare(strict_types=1);
/* PHP daxili serverində (yoxlama üçün) statik faylları birbaşa ver */
if (PHP_SAPI === 'cli-server' && preg_match('~^/assets/[\w./-]+$~',$p = parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)) && !str_contains($p,'..') && is_file(__DIR__.$p)) return false;
$root = dirname(__DIR__); require $root.'/vendor/autoload.php';
foreach (['files','content','site','feeds','auth','mail','write','backup','kernel'] as $f) require "$root/app/$f.php";
Kernel::handle();
