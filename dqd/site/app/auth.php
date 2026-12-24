<?php
/** Giriş, rollar, iki mərhələli doğrulama. */
declare(strict_types=1);
final class Auth {
    const ROLES = ['s'=>'Super admin','r'=>'Redaktor','k'=>'Kontent','b'=>'Baxış'];
    static function load(): ?array {
        if (empty($_COOKIE['dqd'])) return null; session(); $id = $_SESSION['uid'] ?? 0; if (!$id) return null;
        $u = DB::row('SELECT * FROM users WHERE id=? AND active=1',[$id]);
        if (!$u || $u['session_ver'] != ($_SESSION['ver'] ?? 0) || time()-($_SESSION['seen'] ?? 0) > 14400) { $_SESSION = []; return null; }
        $_SESSION['seen'] = time(); return App::$user = $u;
    }
    static function blocked(string $email): bool {
        return DB::val('SELECT COUNT(*) FROM login_attempts WHERE email=? AND at > NOW() - INTERVAL 15 MINUTE',[$email]) >= 5 || DB::val('SELECT COUNT(*) FROM login_attempts WHERE ip=? AND at > NOW() - INTERVAL 15 MINUTE',[ip()]) >= 20;
    }
    static function fail(string $email): void { DB::ins('login_attempts',['email'=>$email,'ip'=>ip(),'at'=>date('Y-m-d H:i:s')]); audit('Uğursuz giriş',$email); }
    /** Nəticə: 'ok' | 'totp' | xəta mətni. */
    static function login(string $email, string $pass): string {
        $email = mb_substr(mb_strtolower(trim($email)),0,190);
        if (self::blocked($email)) return t('Çox sayda uğursuz cəhd. 15 dəqiqə sonra yoxlayın.');
        $u = DB::row('SELECT * FROM users WHERE email=? AND active=1',[$email]);
        // istifadəçi olmasa da eyni vaxt sərf olunur ki, hesabın varlığı bilinməsin
        $ok = password_verify($pass,$u['pass'] ?? '$2y$12$C6UzMDM.H6dfI/f/IKcEeO7lOZ1ZUxg0JfnTqGXDk4wK0ZxQ4M3bK');
        if (!$u || !$ok) { self::fail($email); return t('E-poçt və ya parol yanlışdır'); }
        if ($u['totp']) { session(); session_regenerate_id(true); $_SESSION['pre'] = ['id'=>$u['id'],'t'=>time()]; return 'totp'; }
        self::enter($u); return 'ok';
    }
    static function second(string $code): string {
        session(); $p = $_SESSION['pre'] ?? null; if (!$p || time()-$p['t'] > 300) return t('Vaxt bitdi, yenidən daxil olun');
        $u = DB::row('SELECT * FROM users WHERE id=? AND active=1',[$p['id']]); if (!$u || self::blocked($u['email'])) return t('Çox sayda uğursuz cəhd. 15 dəqiqə sonra yoxlayın.');
        if (!self::totpOk(unseal($u['totp']),$code,'u'.$u['id'])) { self::fail($u['email']); return t('Kod yanlışdır'); }
        unset($_SESSION['pre']); self::enter($u); return 'ok';
    }
    static function enter(array $u): void {
        session(); session_regenerate_id(true); $_SESSION = ['uid'=>$u['id'],'ver'=>$u['session_ver'],'seen'=>time()];
        if (password_needs_rehash($u['pass'],PASSWORD_BCRYPT,['cost'=>12])) null;
        DB::q('DELETE FROM login_attempts WHERE email=?',[$u['email']]); DB::q('UPDATE users SET last_login=NOW() WHERE id=?',[$u['id']]); App::$user = $u; audit('Giriş',$u['email']);
    }
    static function hash(string $p): string { return password_hash($p,PASSWORD_BCRYPT,['cost'=>12]); }
    static function checkPass(string $p): ?string { return mb_strlen($p) < 10 ? t('Parol ən azı 10 simvol olmalıdır') : (strlen($p) > 72 ? t('Parol çox uzundur') : null); }
    static function secret(): string { $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $s = ''; for ($i = 0; $i < 32; $i++) $s .= $a[random_int(0,31)]; return $s; }
    static function code(string $sec, int $step): string {
        $b = ''; foreach (str_split($sec) as $c) $b .= str_pad(decbin(strpos('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567',$c)),5,'0',STR_PAD_LEFT); $k = ''; foreach (str_split($b,8) as $x) if (strlen($x) === 8) $k .= chr(bindec($x));
        $h = hash_hmac('sha1',pack('J',$step),$k,true); $o = ord($h[19])&15; return str_pad((string)((unpack('N',substr($h,$o,4))[1]&0x7fffffff)%1000000),6,'0',STR_PAD_LEFT);
    }
    /** Hər kod yalnız bir dəfə keçərlidir. */
    static function totpOk(string $sec, string $code, string $who): bool {
        $code = preg_replace('/\D/','',$code); $n = intdiv(time(),30); if ($sec === '' || strlen($code) !== 6) return false;
        foreach ([0,-1,1] as $d) if (hash_equals(self::code($sec,$n+$d),$code)) return rate("totp$who|".($n+$d),1,5);
        return false;
    }
}
