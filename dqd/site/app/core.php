<?php
/** Ümumi köməkçilər: baza, dil, ünvan, sessiya, parametrlər. */
declare(strict_types=1);
const ROOT = __DIR__.'/..';
const VERSION = '1.0.0';
const LANG_LOCALE = ['az'=>'az_AZ','en'=>'en_US','ru'=>'ru_RU','tr'=>'tr_TR'];

final class HttpError extends RuntimeException {}

final class DB {
    public static ?PDO $pdo = null;
    static function connect(array $c): PDO {
        return self::$pdo = new PDO("mysql:host={$c['db_host']};port=".($c['db_port'] ?? 3306).";dbname={$c['db_name']};charset=utf8mb4", $c['db_user'], $c['db_pass'], [
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false,
            PDO::MYSQL_ATTR_INIT_COMMAND=>"SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone='".date('P')."', sql_mode='STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'"]);
    }
    static function q(string $sql, array $a = []): PDOStatement { $s = self::$pdo->prepare($sql); $s->execute(array_values($a)); return $s; }
    static function all(string $sql, array $a = []): array { return self::q($sql,$a)->fetchAll(); }
    static function row(string $sql, array $a = []): ?array { return self::q($sql,$a)->fetch() ?: null; }
    static function val(string $sql, array $a = []): mixed { $v = self::q($sql,$a)->fetchColumn(); return $v === false ? null : $v; }
    static function col(string $sql, array $a = []): array { return self::q($sql,$a)->fetchAll(PDO::FETCH_COLUMN); }
    static function pairs(string $sql, array $a = []): array { return self::q($sql,$a)->fetchAll(PDO::FETCH_KEY_PAIR); }
    /** Cədvəl və sütun adları yalnız koddan gəlir, istifadəçidən yox. */
    static function ins(string $t, array $d): int {
        self::q("INSERT INTO `$t`(`".implode('`,`',array_keys($d)).'`) VALUES('.implode(',',array_fill(0,count($d),'?')).')',$d); return (int)self::$pdo->lastInsertId();
    }
    static function upd(string $t, array $d, int $id): void { self::q("UPDATE `$t` SET ".implode(',',array_map(fn($k)=>"`$k`=?",array_keys($d))).' WHERE id=?',[...array_values($d),$id]); }
    /** Əsas açar üzrə varsa yenilə, yoxdursa əlavə et. */
    static function put(string $t, array $key, array $d): void {
        $all = $key+$d; self::q("INSERT INTO `$t`(`".implode('`,`',array_keys($all)).'`) VALUES('.implode(',',array_fill(0,count($all),'?')).') ON DUPLICATE KEY UPDATE '.implode(',',array_map(fn($k)=>"`$k`=VALUES(`$k`)",array_keys($d ?: $key))),$all);
    }
    static function tx(callable $f): mixed { self::$pdo->beginTransaction(); try { $r = $f(); self::$pdo->commit(); return $r; } catch (Throwable $e) { if (self::$pdo->inTransaction()) self::$pdo->rollBack(); throw $e; } }
}

/** İstək üzrə vəziyyət. */
final class App {
    public static array $cfg = [], $set = [], $langs = [], $on = [], $journal = [], $strings = [], $dict = [];
    public static string $lang = 'az', $def = 'az', $base = '', $path = '';
    public static ?array $user = null;
}

function cfg(string $k, mixed $d = null): mixed { return App::$cfg[$k] ?? $d; }
function e(mixed $s): string { return htmlspecialchars((string)$s, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
function storage(string $p = ''): string { return rtrim(cfg('storage', ROOT.'/storage'),'/').($p !== '' ? "/$p" : ''); }

/* ---- dil ---- */
function load_dict(): void {
    foreach (explode("\n", file_get_contents(__DIR__.'/lang.txt')) as $l) { $p = explode('|',$l); if (count($p) === 4) App::$dict[$p[0]] = ['en'=>$p[1],'ru'=>$p[2],'tr'=>$p[3]]; }
}
/** İnterfeys mətni. Açar azərbaycancadır; # işarələri ardıcıl $n ilə əvəz olunur. */
function t(string $s, int|string ...$n): string {
    $l = App::$lang; $v = App::$strings[$s] ?? ($l === 'az' ? $s : (App::$dict[$s][$l] ?? $s));
    foreach ($n as $x) { $p = strpos($v,'#'); if ($p === false) break; $v = substr_replace($v,(string)$x,$p,1); }
    return $l === 'en' ? preg_replace('/\b1 (article|page|post|certificate)s\b/','1 $1',$v) : $v;
}
function load_strings(): void { App::$strings = DB::pairs('SELECT src,v FROM ui_strings WHERE lang=?',[App::$lang]); }
const MONTHS = ['az'=>'yanvar fevral mart aprel may iyun iyul avqust sentyabr oktyabr noyabr dekabr','en'=>'January February March April May June July August September October November December','ru'=>'января февраля марта апреля мая июня июля августа сентября октября ноября декабря','tr'=>'Ocak Şubat Mart Nisan Mayıs Haziran Temmuz Ağustos Eylül Ekim Kasım Aralık'];
function dt(?string $d): string { if (!$d) return ''; [$y,$m,$g] = explode('-',substr($d,0,10)); return (int)$g.' '.explode(' ',MONTHS[App::$lang] ?? MONTHS['az'])[(int)$m-1].' '.$y; }
function dmy(?string $d): string { return $d ? date(strlen($d) > 10 ? 'd.m.Y H:i' : 'd.m.Y',strtotime($d)) : ''; }

/** ASCII transliterasiya: Azərbaycan, türk, rus hərfləri. */
function slugify(string $s, int $max = 90): string {
    static $m = ['ə'=>'e','ı'=>'i','ö'=>'o','ü'=>'u','ğ'=>'g','ş'=>'s','ç'=>'c','â'=>'a','î'=>'i','û'=>'u','а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'yo','ж'=>'j','з'=>'z','и'=>'i','й'=>'y','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'x','ц'=>'ts','ч'=>'ch','ш'=>'sh','щ'=>'sch','ъ'=>'','ы'=>'y','ь'=>'','э'=>'e','ю'=>'yu','я'=>'ya','ә'=>'e'];
    $s = strtr(mb_strtolower(strtr($s,['İ'=>'i','I'=>'i']),'UTF-8'),$m); $s = preg_replace('/\p{Mn}+/u','',class_exists('Normalizer') ? (Normalizer::normalize($s,Normalizer::FORM_D) ?: $s) : $s);
    $s = trim(preg_replace('/[^a-z0-9]+/','-',$s),'-');
    if (strlen($s) > $max) { $s = substr($s,0,$max+1); $s = trim(substr($s,0,strrpos($s,'-') ?: $max),'-'); }
    return $s;
}
function fold(string $s): string { return str_replace('-',' ',slugify($s,100000)); }

/* ---- parametrlər ---- */
function load_settings(): void {
    foreach (DB::all('SELECT k,lang,v FROM settings') as $r) App::$set[$r['k']][$r['lang']] = $r['v'];
    App::$langs = DB::pairs('SELECT code,name FROM languages ORDER BY sort'); App::$on = DB::col('SELECT code FROM languages WHERE enabled=1 ORDER BY sort');
}
function setting(string $k, string $lang = '', string $d = ''): string { return (string)(App::$set[$k][$lang] ?? $d); }
function set_setting(string $k, ?string $v, string $lang = ''): void { DB::put('settings',['k'=>$k,'lang'=>$lang],['v'=>$v]); App::$set[$k][$lang] = $v; }
function seal(string $s): string { $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES); return base64_encode($n.sodium_crypto_secretbox($s,$n,hash('sha256',cfg('key'),true))); }
function unseal(?string $s): string { if (!$s) return ''; $b = base64_decode($s); $r = sodium_crypto_secretbox_open(substr($b,24),substr($b,0,24),hash('sha256',cfg('key'),true)); return $r === false ? '' : $r; }

/* ---- ünvanlar ---- */
function is_https(): bool { return ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['SERVER_PORT'] ?? '') == 443 || (cfg('behind_proxy') && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'); }
function origin(): string {
    if ($u = cfg('url')) return preg_replace('~^(https?://[^/]+).*~','$1',$u);
    return (is_https() ? 'https://' : 'http://').preg_replace('/[^A-Za-z0-9.:\-\[\]]/','',$_SERVER['HTTP_HOST'] ?? 'localhost');
}
/** Sayt daxili ünvan: dil və jurnal prefiksi ilə. */
function u(string $p = '', ?string $lang = null, ?array $j = null): string {
    $lang ??= App::$lang; $j ??= App::$journal; $x = [];
    if ($lang !== App::$def) $x[] = $lang;
    if ($j && !$j['is_default']) $x[] = $j['slug'];
    if (($p = trim($p,'/')) !== '') $x[] = $p;
    return App::$base.'/'.implode('/',$x);
}
function cp(string $p = ''): string { return App::$base.'/cp'.($p !== '' ? "/$p" : ''); }
function asset(string $p): string { return App::$base.'/assets/'.$p.'?v='.substr(md5((string)@filemtime(ROOT.'/public/assets/'.$p)),0,8); }
function abs_url(string $u): string { return preg_match('~^https?://~',$u) ? $u : origin().$u; }
/** Mətnlərdə fayl ünvanları kökdən yazılır (/fayl/..); sayt alt qovluqdadırsa prefiks əlavə olunur. */
function body(?string $h): string { return App::$base === '' ? (string)$h : preg_replace('~(src|href)="/(?!/)~','$1="'.App::$base.'/',(string)$h); }
function redirect(string $u, int $code = 303): never { header('Location: '.$u,true,$code); exit; }
function ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''),0,45); }

/* ---- şablon ---- */
function view(string $f, array $d = []): string { extract($d,EXTR_SKIP); ob_start(); try { require ROOT."/templates/$f.php"; } catch (Throwable $x) { ob_end_clean(); throw $x; } return ob_get_clean(); }

/* ---- təmiz HTML ---- */
function purify(string $h): string {
    static $p = null;
    if (!$p) {
        $c = HTMLPurifier_Config::createDefault(); $d = storage('cache/purifier'); if (!is_dir($d)) mkdir($d,0770,true);
        $c->set('Cache.SerializerPath',$d); $c->set('HTML.Allowed','p,br,strong,em,u,sub,sup,h2,h3,h4,ul,ol,li,blockquote,a[href|title],img[src|alt|width|height],table,thead,tbody,tr,th[colspan|rowspan],td[colspan|rowspan],div[class]');
        $c->set('Attr.AllowedClasses',['gal']); $c->set('AutoFormat.RemoveEmpty',true); $c->set('URI.AllowedSchemes',['http'=>true,'https'=>true,'mailto'=>true,'tel'=>true]); $c->set('HTML.TargetBlank',false);
        $p = new HTMLPurifier($c);
    }
    $h = strtr($h,['<b>'=>'<strong>','</b>'=>'</strong>','<i>'=>'<em>','</i>'=>'</em>']);
    if (App::$base !== '') $h = str_replace(['src="'.App::$base.'/','href="'.App::$base.'/'],['src="/','href="/'],$h);
    return trim($p->purify($h));
}
function plain(?string $h, int $n = 0): string { $s = trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags(str_replace(['</p>','<br>','</li>'],' ',(string)$h)),ENT_QUOTES|ENT_HTML5,'UTF-8'))); return $n && mb_strlen($s) > $n ? rtrim(mb_substr($s,0,mb_strrpos(mb_substr($s,0,$n),' ') ?: $n),' ,.;:').'…' : $s; }

/* ---- keş ---- */
function cache_file(): string { return storage('cache/pages/'.md5(origin().'|'.$_SERVER['REQUEST_URI']).'.html'); }
function cache_clear(): void { foreach (glob(storage('cache/pages/*.html')) ?: [] as $f) @unlink($f); }

/* ---- sessiya, CSRF, limit ---- */
function session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $d = storage('sessions'); if (!is_dir($d)) mkdir($d,0770,true); session_save_path($d); session_name('dqd');
    ini_set('session.use_strict_mode','1'); ini_set('session.gc_maxlifetime','28800'); ini_set('session.gc_probability','1'); ini_set('session.gc_divisor','100');
    session_set_cookie_params(['lifetime'=>0,'path'=>App::$base.'/','secure'=>is_https(),'httponly'=>true,'samesite'=>'Lax']); session_start();
}
function csrf(): string { session(); return $_SESSION['csrf'] ??= bin2hex(random_bytes(20)); }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="'.csrf().'">'; }
function csrf_check(): void { session(); if (!hash_equals($_SESSION['csrf'] ?? '-',(string)($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? ''))) throw new HttpError(t('Səhifənin vaxtı bitib. Yeniləyib təkrar yoxlayın.'),419); }
/** $min dəqiqədə $max-dan çox cəhd olarsa false. */
function rate(string $key, int $max, int $min): bool {
    $k = sha1($key); DB::q('DELETE FROM rate_hits WHERE at < NOW() - INTERVAL 1 DAY');
    if (DB::val('SELECT COUNT(*) FROM rate_hits WHERE k=? AND at > NOW() - INTERVAL '.$min.' MINUTE',[$k]) >= $max) return false;
    DB::q('INSERT INTO rate_hits VALUES(?,NOW())',[$k]); return true;
}
function flash(?string $m = null, bool $bad = false): ?array { session(); if ($m !== null) { $_SESSION['flash'] = [$m,$bad]; return null; } $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }
function audit(string $action, string $obj = '', ?array $user = null): void { $u = $user ?? App::$user; DB::ins('audit_log',['user_id'=>$u['id'] ?? null,'user_name'=>$u['name'] ?? '','action'=>$action,'object'=>mb_substr($obj,0,400),'ip'=>ip()]); }
function norm_orcid(string $s): string { return strtoupper(preg_replace('~^(https?://)?(www\.)?orcid\.org/~i','',trim($s))); }
function valid_orcid(string $s): bool {
    if (!preg_match('/^\d{4}-\d{4}-\d{4}-\d{3}[\dX]$/',$s)) return false; $t = 0; $d = str_replace('-','',$s);
    for ($i = 0; $i < 15; $i++) $t = ($t+(int)$d[$i])*2; $c = (12-$t%11)%11; return ($c === 10 ? 'X' : (string)$c) === $d[15];
}
function log_error(Throwable $x): void { @file_put_contents(storage('logs/error-'.date('Y-m').'.log'),date('c').' '.($_SERVER['REQUEST_URI'] ?? 'cli').' '.$x::class.': '.$x->getMessage().' @ '.$x->getFile().':'.$x->getLine()."\n",FILE_APPEND); }

/* ---- səhifələmə olmayan sadə yönləndirmə cədvəli ---- */
function old_key(string $p): string { return md5(mb_strtolower(trim(rawurldecode($p),'/'),'UTF-8')); }
function add_redirect(string $old, string $new): void {
    if (trim($old,'/') === trim($new,'/')) return;
    DB::q('DELETE FROM redirects WHERE h=?',[old_key($new)]); // döngü yaranmasın
    DB::q('UPDATE redirects SET new_url=? WHERE new_url=?',[$new,$old]);
    DB::put('redirects',['h'=>old_key($old)],['old_url'=>mb_substr(rawurldecode($old),0,600),'new_url'=>$new]);
}

function boot(array $cfg): void {
    App::$cfg = $cfg; date_default_timezone_set($cfg['timezone'] ?? 'Asia/Baku'); mb_internal_encoding('UTF-8');
    foreach (['cache/pages','logs','files','backups','sessions'] as $d) if (!is_dir(storage($d))) @mkdir(storage($d),0770,true);
    DB::connect($cfg); load_dict(); if (!defined('RESTORE')) load_settings();
}
