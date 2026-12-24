<?php
/** Quraşdırıcı: config.php olmayanda işləyir, bitəndə özünü bağlayır. */
declare(strict_types=1);
final class Installer {
    static function needs(): array {
        $o = []; $o['PHP 8.2+ ('.PHP_VERSION.')'] = PHP_VERSION_ID >= 80200; foreach (['pdo_mysql','mbstring','gd','fileinfo','dom','sodium','curl','zip'] as $x) $o[$x] = extension_loaded($x);
        $o['GD: WebP'] = function_exists('imagewebp'); $o['storage/ yazıla bilir'] = is_writable(ROOT.'/storage'); $o['əsas qovluq yazıla bilir (config.php üçün)'] = is_writable(ROOT); return $o;
    }
    static function run(array $db, array $admin, callable $say, array $extra = []): void {
        if (is_file(ROOT.'/config.php')) throw new RuntimeException('Sayt artıq quraşdırılıb (config.php var)');
        if (!filter_var($admin['email'],FILTER_VALIDATE_EMAIL) || trim($admin['name']) === '') throw new RuntimeException('Administratorun adını və e-poçtunu düzgün yazın'); if ($e = Auth::checkPass($admin['pass'])) throw new RuntimeException($e);
        set_time_limit(0); ignore_user_abort(true); $cfg = $db+$extra+['key'=>bin2hex(random_bytes(32)),'timezone'=>'Asia/Baku']; App::$cfg = $cfg; date_default_timezone_set($cfg['timezone']); mb_internal_encoding('UTF-8');
        try { DB::connect($cfg); } catch (PDOException $x) { throw new RuntimeException('Bazaya qoşulmaq olmadı: '.$x->getMessage()); }
        if (DB::val('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')) throw new RuntimeException('Baza boş deyil. Boş baza yaradın və ya mövcud cədvəlləri silin.');
        foreach (['cache/pages','cache/img','logs','files','backups','sessions'] as $d) if (!is_dir(storage($d))) mkdir(storage($d),0770,true);
        try {
            $say('Cədvəllər'); foreach (preg_split('/;\s*\n/',preg_replace('/^--.*$/m','',file_get_contents(ROOT.'/db/schema.sql'))) as $s) if (trim($s) !== '') DB::$pdo->exec(rtrim(trim($s),';').(str_starts_with(trim($s),'CREATE') ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
            load_dict(); DB::tx(function () use ($say,$admin) { Seed::run($say); $id = DB::ins('users',['email'=>mb_strtolower(trim($admin['email'])),'name'=>trim($admin['name']),'role'=>'s','pass'=>Auth::hash($admin['pass'])]); audit('Sayt quraşdırıldı','v'.VERSION,['id'=>$id,'name'=>$admin['name']]); });
            if (file_put_contents(ROOT.'/config.php',"<?php\n// Quraşdırıcı tərəfindən yaradılıb. Bu faylı heç kimlə paylaşmayın.\nreturn ".var_export($cfg,true).";\n") === false) throw new RuntimeException('config.php yazılmadı'); chmod(ROOT.'/config.php',0640); if (function_exists('opcache_invalidate')) @opcache_invalidate(ROOT.'/config.php',true);
        } catch (Throwable $x) { DB::$pdo->exec('SET FOREIGN_KEY_CHECKS=0'); foreach (DB::col('SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE()') as $t) DB::$pdo->exec("DROP TABLE `$t`"); throw $x; }
    }
    static function web(): void {
        App::$cfg = []; header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); $err = null; $done = false; $needs = self::needs(); $p = fn($k,$d = '')=>is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : $d;
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && !in_array(false,$needs,true)) try {
            if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin') throw new RuntimeException('Formanı birbaşa bu səhifədən göndərin');
            $x = []; if ($p('old_uploads') !== '') { if (!is_dir($p('old_uploads'))) throw new RuntimeException('Köhnə uploads qovluğu tapılmadı. Bilmirsinizsə boş saxlayın.'); $x['old_uploads'] = $p('old_uploads'); }
            self::run(['db_host'=>$p('db_host','localhost'),'db_port'=>(int)$p('db_port','3306'),'db_name'=>$p('db_name'),'db_user'=>$p('db_user'),'db_pass'=>(string)($_POST['db_pass'] ?? '')],['name'=>$p('name'),'email'=>$p('email'),'pass'=>(string)($_POST['pass'] ?? '')],fn()=>null,$x); $done = true;
        } catch (Throwable $x) { $err = $x->getMessage(); @file_put_contents(ROOT.'/storage/install-error.log',date('c')." $x\n",FILE_APPEND); }
        $f = fn($l,$n,$d = '',$t = 'text',$r = true,$h = '')=>'<label class="f"><span>'.$l.'</span><input name="'.$n.'" type="'.$t.'" value="'.($t === 'password' ? '' : e($p($n,$d))).'"'.($r ? ' required' : '').'>'.($h ? "<small>$h</small>" : '').'</label>';
        echo '<!DOCTYPE html><html lang="az"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Quraşdırma</title><link rel="stylesheet" href="'.App::$base.'/assets/site.css"><style>:root{--p:#11599b;--sun:#f5bb35}body{background:#f4f7fa}.b{max-width:640px;margin:40px auto;padding:34px;background:#fff;border:1px solid var(--line);border-radius:6px}.b h2{font-size:21px;margin:26px 0 12px}</style></head><body><main class="b"><h1 style="font-size:32px">Saytın quraşdırılması</h1>';
        if ($done) echo '<p class="msg">Hazırdır. Bütün məzmun bazaya yazıldı.</p><p>Panelə daxil olub “Fayllar” bölməsindən böyük PDF-ləri köhnə saytdan köçürün. Domeni bu serverə yönəltməzdən əvvəl bunu bitirin.</p><a class="btn" href="'.cp().'">Panelə keç</a> <a class="btn o" href="'.App::$base.'/">Sayta bax</a>';
        elseif ($bad = array_keys(array_filter($needs,fn($x)=>!$x))) echo '<p class="msg bad">Serverdə bunlar çatışmır: '.e(implode(', ',$bad)).'. Hostinqin panelindən aktiv edin və səhifəni yeniləyin.</p>';
        else echo ($err ? '<p class="msg bad">'.e($err).'</p>' : '').'<form method="post"><h2>MySQL bazası</h2><div class="g2">'.$f('Server','db_host','localhost').$f('Port','db_port','3306','number').$f('Bazanın adı','db_name').$f('İstifadəçi','db_user').'</div>'.$f('Parol','db_pass','','password',false).'<h2>Super admin</h2><div class="g2">'.$f('Ad, soyad','name').$f('E-poçt','email','','email').'</div>'.$f('Parol','pass','','password',true,'Ən azı 10 simvol').'<h2>Köhnə sayt (istəyə görə)</h2>'.$f('Köhnə wp-content/uploads qovluğunun tam yolu','old_uploads','','text',false,'Yeni sayt köhnə WordPress ilə eyni serverdədirsə yazın. Boş qalsa, fayllar internetlə köçürüləcək.').'<button class="btn">Quraşdır</button><p class="mute sm">Bir dəqiqəyə qədər çəkə bilər, səhifəni bağlamayın.</p></form>';
        echo '</main></body></html>';
    }
}
