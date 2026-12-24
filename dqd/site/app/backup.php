<?php
/** Ehtiyat nüsxə: baza (.sql.gz) və fayllar (.zip). mysqldump tələb etmir. */
declare(strict_types=1);
final class Backup {
    static function db(): string {
        set_time_limit(0); $f = storage('backups/db-'.date('Ymd-His').'-'.bin2hex(random_bytes(3)).'.sql.gz'); $z = gzopen($f.'.tmp','wb6') ?: throw new RuntimeException('Nüsxə faylı açılmadı'); $w = function ($s) use ($z) { if (gzwrite($z,$s."\n") === false) throw new RuntimeException('Diskə yazılmadı'); };
        DB::$pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ'); DB::$pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT'); $w('-- dqd backup '.date('c')); $w("SET NAMES utf8mb4;"); $w('SET FOREIGN_KEY_CHECKS=0;');
        foreach (DB::col('SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type="BASE TABLE" ORDER BY table_name') as $t) {
            $c = DB::row("SHOW CREATE TABLE `$t`"); $w("DROP TABLE IF EXISTS `$t`;"); $w(preg_replace('/\s*\n\s*/',' ',$c['Create Table']).';'); if (in_array($t,['rate_hits','login_attempts','password_resets'],true)) continue;
            $cols = DB::col('SELECT column_name FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND extra NOT LIKE "%GENERATED%" ORDER BY ordinal_position',[$t]); $l = '`'.implode('`,`',$cols).'`'; $b = []; $n = 0; $put = function () use (&$b,&$n,$w,$t,$l) { if ($b) $w("INSERT INTO `$t`($l) VALUES".implode(',',$b).';'); $b = []; $n = 0; };
            foreach (DB::q("SELECT $l FROM `$t`") as $r) { $v = '('.implode(',',array_map(fn($x)=>$x === null ? 'NULL' : (is_int($x) || is_float($x) ? (string)$x : DB::$pdo->quote($x)),$r)).')'; $b[] = $v; if (($n += strlen($v)) > 400000) $put(); } $put();
        }
        $w('SET FOREIGN_KEY_CHECKS=1;'); $w('-- end'); gzclose($z); DB::$pdo->exec('COMMIT'); rename($f.'.tmp',$f); chmod($f,0600);
        foreach (glob(storage('backups/db-*.sql.gz')) as $o) if (filemtime($o) < time()-30*86400) unlink($o); return basename($f);
    }
    static function files(): string {
        set_time_limit(0); $f = storage('backups/files-'.date('Ymd-His').'-'.bin2hex(random_bytes(3)).'.zip'); $src = storage('files'); $sz = 0; $it = fn()=>new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src,FilesystemIterator::SKIP_DOTS)); foreach ($it() as $x) $sz += $x->getSize();
        if (($free = @disk_free_space(storage())) && $free < $sz*1.1) throw new RuntimeException(t('Diskdə yer çatmır: # MB lazımdır',(int)ceil($sz*1.1/1048576)));
        $z = new ZipArchive; if ($z->open($f.'.tmp',ZipArchive::CREATE|ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Nüsxə faylı açılmadı');
        foreach ($it() as $x) { $n = 'files/'.str_replace('\\','/',substr($x->getPathname(),strlen($src)+1)); $z->addFile($x->getPathname(),$n); $z->setCompressionName($n,ZipArchive::CM_STORE); } if (is_file(ROOT.'/config.php')) $z->addFile(ROOT.'/config.php','config.php');
        if (!$z->close()) throw new RuntimeException('Arxiv yazılmadı'); rename($f.'.tmp',$f); chmod($f,0600); $a = glob(storage('backups/files-*.zip')); rsort($a); foreach (array_slice($a,4) as $o) unlink($o); return basename($f);
    }
    static function restore(string $file): int {
        set_time_limit(0); $z = gzopen($file,'rb') ?: throw new RuntimeException('Nüsxə açılmadı'); $n = 0; $last = '';
        // əvvəl bütövlüyü yoxla, sonra bazaya toxun
        while (($l = gzgets($z)) !== false) $last = $l; if (trim($last) !== '-- end') throw new RuntimeException('Nüsxə natamamdır, bərpa edilmədi'); gzrewind($z);
        while (($l = gzgets($z)) !== false) { $l = trim($l); if ($l === '' || str_starts_with($l,'--')) continue; DB::$pdo->exec(rtrim($l,';')); $n++; } gzclose($z); foreach (array_merge(glob(storage('cache/pages/*')) ?: [],glob(storage('cache/img/*')) ?: []) as $c) @unlink($c); return $n;
    }
    static function last(string $k): ?int { $a = glob(storage("backups/$k-*")); $a = array_filter($a,fn($x)=>!str_ends_with($x,'.tmp')); return $a ? max(array_map('filemtime',$a)) : null; }
}
