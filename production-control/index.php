<?php
require __DIR__ . '/inc/bootstrap.php';

if (!user()) redirect('login.php');
csrf_check();

const PAGES = [
    'dashboard'  => 'Dashboard',
    'plan'       => 'Təmizlik Planı',
    'execution'  => 'Təmizlik İcrası',
    'reviews'    => 'Təmizlik Yoxlamaları',
    'hygiene'    => 'İşçi Gigiyenası',
    'areacheck'  => 'Sahə Yoxlaması',
    'env'        => 'Temperatur və Rütubət',
    'chemicals'  => 'Kimyəvi Vasitələr',
    'nc'         => 'Uyğunsuzluqlar',
    'reports'    => 'Hesabatlar',
    'master'     => 'İşçilər və Sahələr',
    'users'      => 'İstifadəçilər',
    'profile'    => 'Profil',
];

$page = get('p', 'dashboard');
if (!isset(PAGES[$page])) $page = 'dashboard';
$title = PAGES[$page];

// Səhifə faylı POST əməliyyatlarını emal edir və $content-i (HTML) yaradır
ob_start();
require __DIR__ . "/pages/$page.php";
$content = ob_get_clean();

require __DIR__ . '/inc/layout.php';
