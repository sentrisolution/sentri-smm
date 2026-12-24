<?php
/** İdarəetmə paneli: giriş, rollar, marşrut, ümumi forma elementləri. Modullar app/cp/ qovluğundadır. */
declare(strict_types=1);
final class Cp {
    /** açar, ad, giriş rolları, (null - ayırıcı) */
    const MOD = [['','Ana panel','srkb'],['meqaleler','Məqalələr','srb'],['saylar','Saylar','srb'],['muellifler','Müəlliflər','srb'],['gelen','Gələn məqalələr','sr'],['mesajlar','Mesajlar və anketlər','sr'],['yazilar','Xəbər və elanlar','srk'],['sehifeler','Səhifələr','sr'],['heyet','Redaksiya heyəti','sr'],null,
        ['jurnallar','Jurnallar','s'],['bolmeler','Bölmələr','sr'],['gorunus','Ana səhifə və dizayn','s'],['menyu','Menyu','s'],['diller','Dillər','s'],['tercumeler','Tərcümələr','s'],['parametr','Parametrlər','s'],null,
        ['fayllar','Fayllar','s'],['yonlendirme','Köhnə ünvanlar','s'],['users','İstifadəçilər','s'],['nusxe','Ehtiyat nüsxə','s'],['zibil','Zibil qutusu','s'],['audit','Dəyişiklik tarixçəsi','s']];
    const ST = ['qar'=>['Qaralama',''],'bax'=>['Baxışda','y'],'qeb'=>['Qəbul edilib','y'],'pub'=>['Dərc olunub','g'],'arx'=>['Arxivlənib',''],'red'=>['Rədd edilib','r']];
    const LOCALE = ['az'=>'Azərbaycan','en'=>'English','ru'=>'Русский','tr'=>'Türkçe'];
    static string $mod = '';

    static function run(string $p): void {
        header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex'); [$m,$id,$act] = array_pad(explode('/',trim($p,'/'),3),3,''); $post = $_SERVER['REQUEST_METHOD'] === 'POST';
        App::$lang = isset(self::LOCALE[$_COOKIE['dqd_al'] ?? '']) ? $_COOKIE['dqd_al'] : 'az'; $u = Auth::load();
        if (in_array($m,['giris','kod','unut','parol'],true) || !$u) { if ($u && $m !== 'parol') redirect(cp()); if (!in_array($m,['giris','kod','unut','parol'],true)) { if ($post) throw new HttpError(t('Sessiya bitib, yenidən daxil olun'),403); if ($p !== '') { session(); $_SESSION['next'] = $p; } redirect(cp('giris')); } self::gate($m,$id,$post); return; }
        App::$lang = isset(self::LOCALE[$u['lang']]) ? $u['lang'] : 'az'; load_strings(); App::$journal = DB::row('SELECT * FROM journals ORDER BY is_default DESC LIMIT 1');
        if ($post) { csrf_check(); if (!$_POST && !$_FILES) throw new HttpError(t('Fayl çox böyükdür'),413); }
        if ($m === 'cixis' && $post) { audit('Çıxış',$u['email']); $_SESSION = []; session_destroy(); setcookie('dqd','',['expires'=>1,'path'=>App::$base.'/']); redirect(cp('giris')); }
        if ($m === 'dil' && $post) { $l = isset(self::LOCALE[$_POST['l'] ?? '']) ? $_POST['l'] : 'az'; DB::upd('users',['lang'=>$l],$u['id']); redirect(self::back()); }
        if ($m === 'yukle' && $post) { if ($u['role'] === 'b') throw new HttpError('',403); self::json(['url'=>Files::img(Files::upload($_FILES['f'] ?? [],'img','sekil/'.date('Y')),800)]); }
        $x = array_values(array_filter(self::MOD,fn($x)=>$x && $x[0] === $m))[0] ?? ($m === 'profil' ? ['profil','Hesabım','srkb'] : null); if (!$x) throw new HttpError('',404); self::$mod = $m;
        if (!str_contains($x[2],$u['role'])) { http_response_code(403); echo self::page(self::h(t('Bu bölmə sizin rola bağlıdır')).'<p>'.t('Bölməni yalnız icazəsi olan rollar görür.').'</p>',''); return; }
        if ($post && $u['role'] === 'b' && $m !== 'profil') throw new HttpError(t('Bu rol yalnız baxa bilər'),403);
        require_once __DIR__.'/cp/'.($m ?: 'ana').'.php'; $f = 'cp_'.($m ?: 'ana');
        try { $out = $f($id,$act,$post); } catch (HttpError $e) { if (!$post || $e->getCode() === 404 || $e->getCode() === 403) throw $e; if (self::ajax()) { http_response_code(422); self::json(['error'=>$e->getMessage()]); } $out = self::again($f,$id,$act,$e->getMessage()); }
        if ($post) cache_clear(); if (is_string($out)) { echo self::page($out,t($x[1])); return; }
    }
    /** Yoxlama xətası: yazılanlar itməsin deyə forma POST məlumatı ilə yenidən göstərilir. */
    static ?string $err = null;
    static function again(string $f, string $id, string $act, string $m): string { http_response_code(422); self::$err = $m; return (string)$f($id,$act === 'saxla' ? '' : $act,false); }
    static function ajax(): bool { return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch'; }
    static function json(array $d): never { header('Content-Type: application/json; charset=utf-8'); echo json_encode($d,JSON_UNESCAPED_UNICODE); exit; }
    static function done(string $msg, string $to): never { cache_clear(); flash($msg); redirect(cp($to)); }
    static function back(): string { $r = $_SERVER['HTTP_REFERER'] ?? ''; $p = parse_url($r); return $r && ($p['host'] ?? '') === parse_url(origin(),PHP_URL_HOST) && str_starts_with($p['path'] ?? '',App::$base.'/cp') ? $p['path'].(isset($p['query']) ? '?'.$p['query'] : '') : cp(); }
    static function can(string $roles): bool { return str_contains($roles,App::$user['role']); }
    static function need(string $roles): void { if (!self::can($roles)) throw new HttpError(t('Bu əməliyyat sizin rola bağlıdır'),403); }

    /* ---- giriş səhifələri ---- */
    static function gate(string $m, string $tok, bool $post): void {
        load_strings(); $err = $ok = null; if ($post) csrf_check(); $v = fn($k)=>is_string($_POST[$k] ?? null) ? $_POST[$k] : ''; $go = function () { $n = $_SESSION['next'] ?? ''; redirect(cp($n)); };
        if ($post && $m === 'giris') { $n = $_SESSION['next'] ?? ''; $r = Auth::login($v('email'),$v('pass')); $_SESSION['next'] = $n; if ($r === 'ok') $go(); if ($r === 'totp') redirect(cp('kod')); $err = $r; }
        if ($post && $m === 'kod') { $n = $_SESSION['next'] ?? ''; $r = Auth::second($v('code')); $_SESSION['next'] = $n; if ($r === 'ok') $go(); $err = $r; }
        if ($post && $m === 'unut') { $e = mb_strtolower(trim($v('email'))); if (!rate('unut'.ip(),5,60)) $err = t('Çox sayda uğursuz cəhd. 15 dəqiqə sonra yoxlayın.'); else { if ($u = DB::row('SELECT * FROM users WHERE email=? AND active=1',[$e])) send_mail($u['email'],t('Parolun yenilənməsi'),t('Yeni parol təyin etmək üçün keçid (1 saat keçərlidir):')."\n".self::reset((int)$u['id'])); $ok = t('Bu e-poçtla hesab varsa, keçid göndərildi.'); } }
        $usr = $m === 'parol' ? DB::row('SELECT u.* FROM password_resets r JOIN users u ON u.id=r.user_id WHERE r.token=? AND r.expires>NOW() AND u.active=1',[hash('sha256',$tok)]) : null;
        if ($m === 'parol' && !$usr) $err = t('Keçidin vaxtı bitib. Yenisini istəyin.'); elseif ($m === 'parol' && $post) { if ($v('pass') !== $v('pass2')) $err = t('Parollar eyni deyil'); elseif (!$err = Auth::checkPass($v('pass'))) { DB::q('UPDATE users SET pass=?,session_ver=session_ver+1 WHERE id=?',[Auth::hash($v('pass')),$usr['id']]); DB::q('DELETE FROM password_resets WHERE user_id=?',[$usr['id']]); audit('Parol yeniləndi',$usr['email'],$usr); $ok = t('Parol dəyişdi. İndi daxil ola bilərsiniz.'); $usr = null; } }
        $in = fn($l,$n,$ty,$x = '')=>'<label class="f"><span>'.t($l).'</span><input name="'.$n.'" type="'.$ty.'" required '.$x.'></label>';
        $f = match ($m) { 'kod'=>'<p class="mute">'.t('Telefonunuzdakı tətbiqdə görünən 6 rəqəmli kodu yazın.').'</p>'.$in('Kod','code','text','inputmode="numeric" autocomplete="one-time-code" autofocus'), 'unut'=>$ok ? '' : $in('E-poçt','email','email','autocomplete="username"'), 'parol'=>$usr ? $in('Yeni parol','pass','password','minlength="10" autocomplete="new-password"').$in('Yeni parol, təkrar','pass2','password','autocomplete="new-password"') : '', default=>$in('E-poçt','email','email','autocomplete="username" autofocus').$in('Parol','pass','password','autocomplete="current-password"') };
        echo self::shell('<main class="login"><img src="'.asset('logo.webp').'" alt="DQD" width="78" height="38"><h1>'.t($m === 'unut' || $m === 'parol' ? 'Parolun yenilənməsi' : 'İdarəetmə').'</h1>'.($err ? '<p class="msg bad" role="alert">'.e($err).'</p>' : '').($ok ? '<p class="msg" role="status">'.e($ok).'</p>' : '').($f ? '<form method="post">'.csrf_field().$f.'<button class="btn" style="width:100%">'.t(['unut'=>'Keçid göndər','parol'=>'Saxla'][$m] ?? 'Daxil ol').'</button></form>' : '').'<p style="margin:18px 0 0"><a href="'.cp($m === 'giris' ? 'unut' : 'giris').'">'.t($m === 'giris' ? 'Parolu unutmusunuz?' : 'Girişə qayıt').'</a></p></main>',t('İdarəetmə'));
    }
    static function reset(int $id): string { $k = bin2hex(random_bytes(24)); DB::q('DELETE FROM password_resets WHERE user_id=?',[$id]); DB::ins('password_resets',['token'=>hash('sha256',$k),'user_id'=>$id,'expires'=>date('Y-m-d H:i:s',time()+3600)]); return origin().cp("parol/$k"); }

    /* ---- çərçivə ---- */
    static function shell(string $b, string $title): string { return '<!DOCTYPE html><html lang="'.App::$lang.'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>'.e($title).'</title><link rel="icon" href="'.asset('logo.webp').'"><link rel="stylesheet" href="'.asset('site.css').'"><link rel="stylesheet" href="'.asset('cp.css').'"><style>:root{--p:'.e(App::$journal['color'] ?? '#11599b').'}</style></head><body data-base="'.e(App::$base).'" data-csrf="'.csrf().'">'.$b.'<div id="toast" role="status"></div><script src="'.asset('cp.js').'" defer></script></body></html>'; }
    static function page(string $main, string $cur): string {
        $u = App::$user; $n = ['gelen'=>(int)DB::val('SELECT COUNT(*) FROM submissions WHERE status="yeni" AND deleted_at IS NULL'),'mesajlar'=>(int)DB::val('SELECT COUNT(*) FROM messages WHERE seen=0 AND deleted_at IS NULL'),'yazilar'=>self::can('sr') ? (int)DB::val('SELECT COUNT(*) FROM posts WHERE status="bax" AND deleted_at IS NULL') : 0]; $nav = ''; $sep = false;
        foreach (self::MOD as $x) { if (!$x) { $sep = true; continue; } if (!str_contains($x[2],$u['role'])) continue; if ($sep) { $nav .= '<hr>'; $sep = false; } $nav .= '<a class="m" href="'.cp($x[0]).'"'.($x[0] === self::$mod ? ' aria-current="page"' : '').'>'.t($x[1]).(!empty($n[$x[0]]) ? '<span class="bd">'.$n[$x[0]].'</span>' : '').'</a>'; }
        $al = ''; foreach (self::LOCALE as $l=>$nm) $al .= '<button name="l" value="'.$l.'" title="'.$nm.'" aria-pressed="'.($l === App::$lang ? 'true' : 'false').'">'.strtoupper($l).'</button>';
        $fl = flash(); $msg = self::$err !== null ? '<p class="msg bad" role="alert">'.e(self::$err).'</p>' : ($fl ? '<p class="msg'.($fl[1] ? ' bad' : '').'" role="status" data-flash>'.e($fl[0]).'</p>' : '');
        return self::shell('<div class="cp"><aside><a class="logo fl" href="'.cp().'"><img src="'.asset('logo.webp').'" alt="DQD" width="62" height="30"><span>'.t('İdarəetmə').'</span></a><button class="mb" type="button">'.t('Bölmələr').': '.($cur ?: '').'</button><form method="post" action="'.cp('dil').'" class="al" role="group" aria-label="'.t('Panelin dili').'">'.csrf_field().$al.'</form><nav aria-label="'.t('Əsas menyu').'">'.$nav.'<hr><a class="m" href="'.u('',App::$def).'" target="_blank" rel="noopener">'.t('Saytı aç').'</a><a class="m" href="'.cp('profil').'"'.(self::$mod === 'profil' ? ' aria-current="page"' : '').'>'.e($u['name']).'</a><form method="post" action="'.cp('cixis').'">'.csrf_field().'<button class="m out">'.t('Çıxış').'</button></form></nav></aside><main'.($u['role'] === 'b' ? ' class="ro"' : '').'>'.$msg.$main.'</main></div>'.(str_contains($main,'data-html') ? '<script type="application/json" id="edl">'.json_encode(['p'=>t('Adi mətn'),'h'=>t('Başlıq'),'h3'=>t('Kiçik başlıq'),'b'=>t('Qalın'),'i'=>t('Maili'),'ul'=>t('Siyahı'),'ol'=>t('Nömrəli siyahı'),'q'=>t('Sitat'),'a'=>t('Keçid'),'url'=>t('Keçidin ünvanı'),'img'=>t('Şəkil əlavə et'),'cl'=>t('Formatı təmizlə'),'src'=>t('HTML kodu')],JSON_HEX_TAG|JSON_UNESCAPED_UNICODE).'</script>' : ''),($cur ? $cur.' | ' : '').t('İdarəetmə'));
    }
    static function h(string $h, string $b = ''): string { return '<div class="cph"><h1>'.e($h).'</h1><div class="act">'.$b.'</div></div>'; }
    static function a(string $to, string $l, string $c = 'btn'): string { return '<a class="'.$c.'" href="'.cp($to).'">'.t($l).'</a>'; }
    /** Bir düymədən ibarət POST forması. */
    static function post(string $to, string $l, array $d = [], string $c = 'btn o s', string $ask = ''): string { $o = '<form method="post" action="'.cp($to).'" class="in"'.($ask ? ' data-ask="'.e($ask).'"' : '').'>'.csrf_field(); foreach ($d as $k=>$v) $o .= '<input type="hidden" name="'.e($k).'" value="'.e($v).'">'; return $o.'<button class="'.$c.'">'.t($l).'</button></form>'; }
    static function tag(string $s): string { $x = self::ST[$s] ?? [$s,'']; return '<span class="tag '.$x[1].'">'.t($x[0]).'</span>'; }
    static function tbl(array $h, array $r, string $empty = 'Hələ heç nə yoxdur.'): string { return $r ? '<div class="box tw"><table><thead><tr>'.implode('',array_map(fn($x)=>'<th>'.($x === '' ? '' : t($x)).'</th>',$h)).'</tr></thead><tbody>'.implode('',$r).'</tbody></table></div>' : '<div class="empty">'.t($empty).'</div>'; }
    static function pager(int $n, int $pp, int $p): string { $l = (int)ceil($n/$pp); if ($l < 2) return ''; $q = $_GET; $o = '<nav class="pager" aria-label="'.t('Səhifələr').'">'; for ($i = 1; $i <= $l; $i++) if ($i === 1 || $i === $l || abs($i-$p) < 4) { $q['s'] = $i; $o .= '<a class="btn s'.($i === $p ? '' : ' o').'" href="?'.e(http_build_query($q)).'"'.($i === $p ? ' aria-current="page"' : '').'>'.$i.'</a>'; } return $o.'</nav>'; }

    /* ---- sahələr: xəta olanda POST-dakı dəyər saxlanılır ---- */
    static function val(string $n, mixed $d): string { if (self::$err !== null) { $v = $_POST; foreach (preg_split('/\[|\]\[?/',$n,-1,PREG_SPLIT_NO_EMPTY) as $k) $v = is_array($v) ? ($v[$k] ?? null) : null; if (is_string($v)) return $v; } return (string)$d; }
    static function f(string $l, string $n, mixed $v = '', array $o = []): string {
        $v = self::val($n,$v); $ty = $o['type'] ?? 'text'; $x = ($o['x'] ?? '').(!empty($o['req']) ? ' required' : '').(self::can('b') ? ' disabled' : ''); $s = '<label class="f"><span>'.t($l).'</span>';
        if (isset($o['opt'])) { $s .= "<select name=\"$n\"$x>"; foreach ($o['opt'] as $k=>$t) $s .= '<option value="'.e($k).'"'.((string)$k === $v ? ' selected' : '').'>'.e($t).'</option>'; $s .= '</select>'; }
        elseif (isset($o['area'])) $s .= '<textarea name="'.$n.'" style="min-height:'.$o['area'].'px"'.(!empty($o['html']) ? ' data-html' : '').$x.'>'.e($v).'</textarea>';
        else $s .= '<input name="'.$n.'" type="'.$ty.'" value="'.e($v).'"'.$x.'>';
        return $s.(isset($o['hint']) ? '<small>'.t($o['hint'],...($o['n'] ?? [])).'</small>' : '').'</label>';
    }
    static function ck(string $l, string $n, bool $on): string { if (self::$err !== null) $on = !empty($_POST[$n]); return '<label class="ck"><input type="checkbox" name="'.$n.'" value="1"'.($on ? ' checked' : '').'><span>'.t($l).'</span></label>'; }
    static function file(string $l, string $n, ?int $id, string $kind = 'img'): string { $f = Files::get($id); return '<div class="f"><label><span>'.t($l).'</span>'.($kind === 'img' ? '<img class="pv" data-pv="'.$n.'" src="'.($f ? Files::img($id,480) : '').'" alt=""'.($f ? '' : ' hidden').'>' : '').'<input type="file" name="'.$n.'" accept="'.['img'=>'image/jpeg,image/png,image/webp,image/gif','pdf'=>'application/pdf,.pdf','doc'=>'.pdf,.doc,.docx'][$kind].'"></label><small>'.($f ? ($kind === 'img' ? '' : t('Hazırkı fayl').': <a href="'.Files::url($id).'" target="_blank" rel="noopener">'.e($f['name']).'</a>'.($f['size'] ? ' ('.self::mb((int)$f['size']).')' : '').'. ').t('Dəyişmək üçün yenisini seçin.').' <label class="rm"><input type="checkbox" name="'.$n.'_sil" value="1"> '.t('Faylı çıxar').'</label>' : t('Fayl seçilməyib.')).'</small></div>'; }
    static function mb(int $b): string { return $b > 1073741824 ? number_format($b/1073741824,1).' GB' : ($b > 1048576 ? number_format($b/1048576,1).' MB' : max(1,(int)round($b/1024)).' KB'); }
    /** Yeni fayl, silinmə və ya köhnə qiymət. */
    static function up(string $n, ?int $old, string $kind, string $dir, string $acc = 'open'): ?int { if (($_FILES[$n]['error'] ?? 4) !== 4) return Files::upload($_FILES[$n],$kind,$dir.'/'.date('Y'),$acc,$kind === 'img' ? 15 : 80); return empty($_POST[$n.'_sil']) ? $old : null; }
    static function s(string $k, int $max = 600): string { return mb_substr(trim(str_replace(["\0","\r"],'',is_string($_POST[$k] ?? null) ? $_POST[$k] : '')),0,$max); }
    static function int(string $k): ?int { $v = self::s($k); return $v === '' ? null : max(0,(int)$v); }
    static function date(string $k): ?string { $v = self::s($k); return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/',$v,$m) && checkdate((int)$m[2],(int)$m[3],(int)$m[1]) ? $v : null; }
    static function tr(string $l): array { $x = $_POST['tr'][$l] ?? []; return is_array($x) ? array_map(fn($v)=>is_string($v) ? trim(str_replace(["\0","\r"],'',$v)) : '',$x) : []; }
    static function langs(string $extra = ''): array { return array_values(array_filter(array_keys(App::$langs),fn($l)=>in_array($l,App::$on,true) || $l === $extra)); }
    /** Dil nişanları: hər dil üçün panel. $f(dil) => html */
    static function tabs(array $langs, callable $f, array $has = []): string { $o = '<div class="tabs lt" role="group" aria-label="'.t('Dil').'">'; foreach ($langs as $i=>$l) $o .= '<button type="button" data-lt="'.$l.'" aria-pressed="'.($i ? 'false' : 'true').'">'.e(App::$langs[$l]).(in_array($l,$has,true) ? ' ✓' : '').'</button>'; $o .= '</div>'; foreach ($langs as $i=>$l) $o .= '<div data-lp="'.$l.'"'.($i ? ' hidden' : '').'>'.$f($l).'</div>'; return $o; }
    static function form(string $to, string $b, bool $multi = true): string { return '<form method="post" action="'.cp($to).'" data-guard'.($multi ? ' enctype="multipart/form-data"' : '').'>'.csrf_field().$b.'</form>'; }
    static function save(string $l = 'Saxla', string $more = ''): string { return '<div class="act bar"><button class="btn">'.t($l).'</button>'.$more.'</div>'; }
    static function journals(): array { return DB::pairs('SELECT j.id,t.name FROM journals j JOIN journal_translations t ON t.journal_id=j.id AND t.lang=? ORDER BY j.is_default DESC,j.sort,j.id',[App::$def]); }
    static function issues(): array { $o = []; $m = count(self::journals()) > 1; foreach (DB::all('SELECT i.*,t.name jn FROM issues i LEFT JOIN journal_translations t ON t.journal_id=i.journal_id AND t.lang=? WHERE i.deleted_at IS NULL ORDER BY i.year DESC,i.volume DESC,i.number DESC,i.label DESC',[App::$def]) as $i) $o[$i['id']] = C::name($i).', '.$i['year'].($m ? ' ('.$i['jn'].')' : ''); return $o; }
    static function journalOf(int $id): array { return DB::row('SELECT * FROM journals WHERE id=?',[$id]) ?? throw new HttpError(t('Jurnal tapılmadı'),422); }
    static function move(string $t, int $id, int $d, string $w, array $a): void { $l = DB::col("SELECT id FROM `$t` WHERE $w ORDER BY sort,id",$a); $i = array_search($id,$l); $j = $i+$d; if ($i === false || $j < 0 || $j >= count($l)) return; [$l[$i],$l[$j]] = [$l[$j],$l[$i]]; foreach ($l as $n=>$x) DB::q("UPDATE `$t` SET sort=? WHERE id=?",[$n,$x]); }
}
