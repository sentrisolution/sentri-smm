<?php
/** İstəyin qəbulu: keş, təhlükəsizlik başlıqları, marşrut, xətalar. */
declare(strict_types=1);
final class Kernel {
    static function headers(): void {
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self'; font-src 'self'; frame-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
        header('X-Frame-Options: SAMEORIGIN'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: strict-origin-when-cross-origin'); header('Permissions-Policy: camera=(), microphone=(), geolocation=()'); header_remove('X-Powered-By');
        if (is_https()) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
    static function handle(): void {
        ini_set('display_errors','0'); error_reporting(E_ALL); set_error_handler(function ($n,$m,$f,$l) { if (!(error_reporting() & $n)) return false; throw new ErrorException($m,0,$n,$f,$l); });
        $dir = rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'])),'/'); App::$base = PHP_SAPI === 'cli-server' ? '' : preg_replace('~/public$~','',$dir);
        $path = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)); if (App::$base !== '' && str_starts_with($path,App::$base)) $path = substr($path,strlen(App::$base)); App::$path = $p = trim($path,'/');
        self::headers(); $cf = ROOT.'/config.php';
        if (!is_file($cf)) { require __DIR__.'/seed.php'; require __DIR__.'/install.php'; Installer::web(); return; }
        App::$cfg = require $cf;
        try {
            if (cfg('force_https',false) && !is_https() && PHP_SAPI !== 'cli-server') redirect('https://'.preg_replace('/[^A-Za-z0-9.:-]/','',$_SERVER['HTTP_HOST']).$_SERVER['REQUEST_URI'],301);
            $get = $_SERVER['REQUEST_METHOD'] === 'GET'; $can = $get && empty($_GET) && empty($_COOKIE['dqd']) && !str_starts_with($p,'cp') && cfg('cache',true); $file = $can ? cache_file() : '';
            if ($can && is_file($file) && filemtime($file) > time()-3600) { header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-cache'); header('X-Cache: HIT'); self::page((string)file_get_contents($file)); return; }
            boot(App::$cfg);
            if (!$get && $_SERVER['REQUEST_METHOD'] !== 'HEAD' && $_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); return; }
            if ($p === 'cp' || str_starts_with($p,'cp/')) { require __DIR__.'/cp.php'; Cp::run(substr($p,3) ?: ''); return; }
            if (self::special($p)) return;
            // köhnə ünvanların sonundakı / işarəsi
            if ($get && $p !== '' && str_ends_with($path,'/') && !self::old($p)) redirect(App::$base.'/'.implode('/',array_map('rawurlencode',explode('/',$p))).(($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?'.$_SERVER['QUERY_STRING'] : ''),301);
            if ($p === '' && is_string($_GET['p'] ?? null) && ctype_digit($_GET['p']) && ($n = DB::val('SELECT new_url FROM redirects WHERE h=?',[old_key('?p='.$_GET['p'])]))) redirect(App::$base.$n,301);
            header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-cache');
            ob_start(); Site::run($p); $h = ob_get_clean();
            if ($can && Site::$cache && is_dir(dirname($file)) && count(glob(dirname($file).'/*') ?: []) < 5000) { $t = $file.'.'.getmypid(); if (@file_put_contents($t,$h) !== false) rename($t,$file); }
            self::page($h);
        } catch (HttpError $x) { while (ob_get_level()) ob_end_clean(); if ($x->getCode() === 404) { self::old($p); if ($get && DB::val('SELECT 1 FROM redirects r JOIN page_translations t ON t.slug=? JOIN pages p ON p.id=t.page_id WHERE r.new_url=? AND p.deleted_at IS NULL LIMIT 1',[$p,'/'.$p])) redirect(App::$base.'/',302); /* köhnə səhifə idi, mətni hələ yazılmayıb */ } self::error($x->getCode() ?: 400,$x->getMessage()); }
        catch (Throwable $x) { while (ob_get_level()) ob_end_clean(); log_error($x); self::error(500,cfg('debug') ? $x->getMessage().' @ '.basename($x->getFile()).':'.$x->getLine() : ''); }
    }
    static function page(string $h): void {
        $tag = '"'.md5($h).'"'; header("ETag: $tag"); header('Vary: Accept-Encoding, Cookie'); if (trim(str_replace('W/','',$_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $tag && $_SERVER['REQUEST_METHOD'] === 'GET') { http_response_code(304); return; }
        if (str_contains($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '','gzip') && !ini_get('zlib.output_compression') && function_exists('gzencode')) { header('Content-Encoding: gzip'); $h = gzencode($h,5); } echo $h;
    }
    /** Köhnə ünvan cədvəli və köhnə uploads faylları. Tapılsa 301 verir. */
    static function old(string $p): bool {
        if (preg_match('~^wp-content/uploads/~',$p)) {
            foreach ([$p,preg_replace('~(-\d+x\d+|-scaled)(?=\.\w+$)~','',$p)] as $x) if ($id = DB::val('SELECT file_id FROM file_aliases WHERE h=?',[old_key($x)])) { $f = Files::get((int)$id); redirect(str_starts_with((string)$f['mime'],'image/') ? Files::img($f['id'],1400) : Files::url($f['id']),301); } return false;
        }
        foreach ([$p,preg_replace('~/(page/\d+|feed|amp)$~','',$p)] as $x) if ($r = DB::row('SELECT id,new_url,code FROM redirects WHERE h=?',[old_key($x)])) {
            if (old_key($r['new_url']) === old_key($p)) return false; // yalnız sondakı / fərqlidir
            DB::q('UPDATE redirects SET hits=hits+1 WHERE id=?',[$r['id']]); redirect(preg_match('~^https?://~',$r['new_url']) ? $r['new_url'] : App::$base.$r['new_url'],(int)$r['code']);
        }
        return false;
    }
    static function special(string $p): bool {
        if ($p === 'robots.txt') { echo Feeds::robots(); return true; } if ($p === 'sitemap.xml') { echo Feeds::sitemap(); return true; } if ($p === 'oai') { echo Feeds::oai(); return true; }
        if (preg_match('~^sekil/(\d+)-(\d+)\.webp$~',$p,$m)) Files::serveImg((int)$m[1],(int)$m[2]);
        if (preg_match('~^fayl/(\d+)(?:/|$)~',$p,$m)) { $f = Files::get((int)$m[1]); if (!$f || ($f['access'] !== 'open' && !self::mayOpen($f))) throw new HttpError('',404); Files::serve($f,isset($_GET['yukle']),$f['access'] === 'open' ? 'public, max-age=86400' : 'private, no-store'); }
        if (preg_match('~^meqale-pdf/(\d+)-([a-z]{2})\.pdf$~',$p,$m)) {
            $x = DB::row('SELECT a.id,a.status="pub" AND i.status="pub" AND a.deleted_at IS NULL AND i.deleted_at IS NULL ok,t.pdf_id FROM articles a JOIN issues i ON i.id=a.issue_id JOIN article_translations t ON t.article_id=a.id AND t.lang=? WHERE a.id=?',[$m[2],$m[1]]);
            if (!$x || !$x['pdf_id'] || (!$x['ok'] && !Auth::load())) throw new HttpError('',404);
            if ($x['ok'] && $_SERVER['REQUEST_METHOD'] === 'GET' && !preg_match('/^bytes=[1-9]/',$_SERVER['HTTP_RANGE'] ?? '') && !C::bot()) { DB::q('UPDATE articles SET downloads=downloads+1,updated_at=updated_at WHERE id=?',[$x['id']]); C::hit('pdf',(int)$x['id']); }
            Files::serve(Files::get((int)$x['pdf_id']),isset($_GET['yukle']),$x['ok'] ? 'public, max-age=300' : 'private, no-store');
        }
        // baxış sayğacı: səhifələr keşdən verildiyi üçün brauzer ayrıca bildirir
        if ($p === 'say' && $_SERVER['REQUEST_METHOD'] === 'POST') { $id = (int)($_POST['a'] ?? 0); if (!C::bot() && rate('v'.ip(),60,1)) { C::hit('view'); if ($id && rate("a$id".ip(),1,30) && DB::val('SELECT 1 FROM articles WHERE id=? AND status="pub"',[$id])) { DB::q('UPDATE articles SET views=views+1,updated_at=updated_at WHERE id=?',[$id]); C::hit('art',$id); } } header('Content-Type: application/json'); header('Cache-Control: no-store'); echo json_encode($id ? DB::row('SELECT views,downloads FROM articles WHERE id=? AND status="pub"',[$id]) : null); return true; }
        return false;
    }
    /** Dərc olunmamış məqalənin və ya müraciətin faylı yalnız paneldən açılır. */
    static function mayOpen(array $f): bool { $u = Auth::load(); return $u && ($f['access'] === 'owner' || in_array($u['role'],['s','r'],true)); }
    static function error(int $c, string $m = ''): void {
        http_response_code($c); header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); $h = $c === 404 ? t('Səhifə tapılmadı') : ($c === 419 ? t('Səhifənin vaxtı bitib') : t('Xəta baş verdi'));
        try { App::$journal = App::$journal ?: C::journals()[0]; echo Site::out('error',['m'=>$c === 404 && $m === '' ? t('Axtardığınız səhifə yoxdur və ya bu dildə mövcud deyil.') : $m],$h,['noindex'=>true]); }
        catch (Throwable) { echo '<!doctype html><meta charset="utf-8"><title>'.e($h).'</title><h1>'.e($h).'</h1><p>'.e($m).'</p>'; }
    }
}
