<?php
/* Gündəlik iş: baza nüsxəsi (30 gün saxlanır), həftədə bir fayl nüsxəsi, köhnə qeydlərin təmizlənməsi.
   cPanel > Cron Jobs: 30 3 * * * php /tam/yol/bin/cron.php */
require __DIR__.'/_cli.php'; start(); $bad = 0;
try { echo Backup::db()."\n"; } catch (Throwable $x) { log_error($x); fwrite(STDERR,$x->getMessage()."\n"); $bad = 1; }
if ((Backup::last('files') ?? 0) < time()-6.9*86400) try { echo Backup::files()."\n"; } catch (Throwable $x) { log_error($x); fwrite(STDERR,$x->getMessage()."\n"); $bad = 1; }
DB::q('DELETE FROM login_attempts WHERE at < NOW() - INTERVAL 30 DAY'); DB::q('DELETE FROM password_resets WHERE expires < NOW()'); foreach (glob(storage('logs/*.log')) ?: [] as $f) if (filemtime($f) < time()-180*86400) unlink($f); exit($bad);
