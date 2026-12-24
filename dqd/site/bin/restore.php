<?php
/* php bin/restore.php storage/backups/db-....sql.gz --beli   (cari bazanın yerinə yazır) */
define('RESTORE',1); /* baza boş və ya zədəli ola bilər */ require __DIR__.'/_cli.php'; start(); $f = $argv[1] ?? ''; if (!is_file($f) || !in_array('--beli',$argv,true)) { fwrite(STDERR,"İstifadə: php bin/restore.php nüsxə.sql.gz --beli\nDiqqət: cari baza nüsxə ilə əvəz olunacaq.\n"); exit(1); }
echo Backup::restore($f)," əmr icra olundu, baza bərpa edildi\n";
