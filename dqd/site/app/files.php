<?php
/** Fayllar web kökündən kənarda saxlanılır və yalnız buradan verilir. */
declare(strict_types=1);
final class Files {
    const IMG = ['image/jpeg','image/png','image/webp','image/gif'];
    const DOC = ['application/pdf'=>'pdf','application/msword'=>'doc','application/vnd.openxmlformats-officedocument.wordprocessingml.document'=>'docx'];
    static array $cache = [];
    static function get(?int $id): ?array { return $id ? (self::$cache[$id] ??= DB::row('SELECT * FROM files WHERE id=?',[$id])) : null; }
    static function url(?int $id): string { $f = self::get($id); return $f ? App::$base."/fayl/$id/".rawurlencode($f['name']) : ''; }
    /** Şəkil: verilmiş enə kiçildilmiş WebP. */
    static function img(?int $id, int $w = 800): string { return $id ? App::$base."/sekil/$id-$w.webp" : ''; }
    static function tag(?int $id, string $alt, string $sizes = '100vw', bool $lazy = true, string $cls = ''): string {
        if (!$id) return '';
        return '<img src="'.self::img($id,800).'" srcset="'.implode(', ',array_map(fn($w)=>self::img($id,$w)." {$w}w",[240,480,640,800,1400])).'" sizes="'.$sizes.'" alt="'.e($alt).'"'.($lazy ? ' loading="lazy" decoding="async"' : (str_contains($sizes,'vw') ? ' fetchpriority="high"' : '')).($cls ? ' class="'.$cls.'"' : '').'>';
    }
    static function mime(string $path, string $name): string {
        $m = (new finfo(FILEINFO_MIME_TYPE))->file($path) ?: ''; $x = strtolower(pathinfo($name,PATHINFO_EXTENSION));
        // DOCX bəzi serverlərdə zip, DOC isə ümumi OLE kimi tanınır: məzmunu ayrıca yoxlayırıq
        if ($x === 'docx' && in_array($m,['application/zip','application/octet-stream'],true)) { $z = new ZipArchive; if ($z->open($path) === true) { $ok = $z->locateName('word/document.xml') !== false; $z->close(); if ($ok) return 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'; } }
        if ($x === 'doc' && in_array($m,['application/x-ole-storage','application/CDFV2','application/vnd.ms-office','application/octet-stream'],true) && file_get_contents($path,false,null,0,8) === "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") return 'application/msword';
        return $m;
    }
    /** Yüklənmiş faylı yoxlayıb saxlayır. $kind: img | pdf | doc (pdf, doc, docx). */
    static function upload(array $f, string $kind, string $dir, string $access = 'open', int $maxMb = 60): int {
        if (($f['error'] ?? 4) !== UPLOAD_ERR_OK) throw new HttpError(in_array($f['error'] ?? 0,[1,2]) ? t('Fayl çox böyükdür') : t('Fayl yüklənmədi'),422);
        if (!is_uploaded_file($f['tmp_name'])) throw new HttpError(t('Fayl yüklənmədi'),422);
        if ($f['size'] > $maxMb*1048576) throw new HttpError(t('Fayl # MB-dan böyük olmamalıdır',$maxMb),422);
        $m = self::mime($f['tmp_name'],$f['name']);
        $ext = match ($kind) { 'img'=>in_array($m,self::IMG,true) ? 'webp' : null, 'pdf'=>$m === 'application/pdf' ? 'pdf' : null, 'doc'=>self::DOC[$m] ?? null };
        if (!$ext) throw new HttpError(match ($kind) { 'img'=>t('Yalnız JPG, PNG, WebP və ya GIF şəkli seçin'), 'pdf'=>t('Yalnız PDF faylı seçin'), default=>t('Fayl DOC, DOCX və ya PDF olmalıdır') },422);
        if ($kind === 'pdf' && !str_contains(file_get_contents($f['tmp_name'],false,null,0,1024),'%PDF-')) throw new HttpError(t('Yalnız PDF faylı seçin'),422);
        return self::store($f['tmp_name'],pathinfo($f['name'],PATHINFO_FILENAME).'.'.$ext,$dir,$access,$kind === 'img');
    }
    /** Diskdəki faylı saxlanca köçürür və qeydə alır. $id verilərsə mövcud qeydi doldurur. */
    static function store(string $tmp, string $name, string $dir, string $access = 'open', bool $img = false, ?int $id = null): int {
        $ext = strtolower(pathinfo($name,PATHINFO_EXTENSION)); $dir = trim(preg_replace('~[^a-z0-9/_-]~','',strtolower($dir)),'/');
        $rel = "files/$dir/".bin2hex(random_bytes(10)).".$ext"; $to = storage($rel); if (!is_dir(dirname($to))) mkdir(dirname($to),0770,true);
        if ($img && self::mime($tmp,$name) !== 'image/webp') self::resize($tmp,$to,2000,82); elseif (!copy($tmp,$to)) throw new HttpError(t('Fayl saxlanılmadı. Serverdə yer və icazələri yoxlayın.'),500);
        chmod($to,0640); $d = ['path'=>$rel,'name'=>mb_substr(preg_replace('/[\/\\\\\x00-\x1f"]+/u','-',$name),0,200),'mime'=>self::mime($to,$name),'size'=>filesize($to),'sha1'=>sha1_file($to)];
        if ($id) { DB::upd('files',$d,$id); unset(self::$cache[$id]); return $id; }
        return DB::ins('files',$d+['access'=>$access,'user_id'=>App::$user['id'] ?? null]);
    }
    static function resize(string $from, string $to, int $w, int $q = 76): void {
        [$iw,$ih] = getimagesize($from) ?: throw new HttpError(t('Şəkil oxunmadı'),422);
        if ($iw*$ih > 60e6) throw new HttpError(t('Şəklin ölçüsü çox böyükdür'),422);
        ini_set('memory_limit','512M'); $im = @imagecreatefromstring(file_get_contents($from)) ?: throw new HttpError(t('Şəkil oxunmadı'),422);
        $o = function_exists('exif_read_data') && getimagesize($from)[2] === IMAGETYPE_JPEG ? (@exif_read_data($from)['Orientation'] ?? 1) : 1;
        if ($o === 3) $im = imagerotate($im,180,0); elseif ($o === 6) $im = imagerotate($im,-90,0); elseif ($o === 8) $im = imagerotate($im,90,0);
        if (!imageistruecolor($im)) imagepalettetotruecolor($im); $iw = imagesx($im); $ih = imagesy($im);
        if ($iw > $w) { $n = imagecreatetruecolor($w,$h = max(1,(int)round($ih*$w/$iw))); imagealphablending($n,false); imagesavealpha($n,true); imagecopyresampled($n,$im,0,0,0,0,$w,$h,$iw,$ih); $im = $n; } else { imagealphablending($im,false); imagesavealpha($im,true); }
        if (!imagewebp($im,$to,$q)) throw new HttpError(t('Şəkil oxunmadı'),422);
    }
    static function delete(?int $id): void { if (!$f = self::get($id)) return; if ($f['path']) @unlink(storage($f['path'])); foreach (glob(storage("cache/img/$id-*.webp")) ?: [] as $c) @unlink($c); DB::q('DELETE FROM files WHERE id=?',[$id]); unset(self::$cache[$id]); }

    static function serveImg(int $id, int $w): never {
        $w = in_array($w,[240,480,640,800,1400,2000],true) ? $w : 800; $f = self::get($id);
        if (!$f || $f['access'] !== 'open' || !str_starts_with((string)$f['mime'],'image/')) throw new HttpError('',404);
        $c = storage("cache/img/$id-$w.webp"); $src = storage($f['path']);
        if (!is_file($c)) { if (!is_file($src)) throw new HttpError('',404); if (!is_dir(dirname($c))) mkdir(dirname($c),0770,true); $tmp = $c.'.'.bin2hex(random_bytes(3)); self::resize($src,$tmp,$w); rename($tmp,$c); }
        self::send($c,'image/webp',"$id-$w.webp",'public, max-age=31536000, immutable');
    }
    static function serve(array $f, bool $download = false, string $cache = 'public, max-age=86400'): never {
        if (!$f['path'] || !is_file($p = storage($f['path']))) {
            // hələ köçürülməyib: köhnə sayt başqa ünvandadırsa oraya yönləndir
            if ($f['src'] && parse_url($f['src'],PHP_URL_HOST) !== parse_url(origin(),PHP_URL_HOST)) redirect(preg_replace_callback('/[^\x21-\x7e]/',fn($m)=>rawurlencode($m[0]),$f['src']),302);
            throw new HttpError(t('Fayl hələ köçürülməyib'),404);
        }
        self::send($p,$f['mime'],$f['name'],$cache,$download);
    }
    /** Byte-range dəstəyi ilə ötürmə. */
    static function send(string $p, string $mime, string $name, string $cache, bool $download = false): never {
        $size = filesize($p); $etag = '"'.dechex($size).'-'.dechex(filemtime($p)).'"'; $inline = !$download && ($mime === 'application/pdf' || str_starts_with($mime,'image/'));
        while (ob_get_level()) ob_end_clean(); if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); set_time_limit(0);
        header("Content-Type: $mime"); header("Cache-Control: $cache"); header("ETag: $etag"); header('Last-Modified: '.gmdate('D, d M Y H:i:s',filemtime($p)).' GMT'); header('Accept-Ranges: bytes'); header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: '.($inline ? 'inline' : 'attachment').'; filename="'.(slugify(pathinfo($name,PATHINFO_FILENAME)) ?: 'fayl').'.'.pathinfo($name,PATHINFO_EXTENSION)."\"; filename*=UTF-8''".rawurlencode($name)); header_remove('Pragma'); header_remove('Expires');
        if (trim($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
        $a = 0; $b = $size-1; $r = $_SERVER['HTTP_RANGE'] ?? ''; $ir = $_SERVER['HTTP_IF_RANGE'] ?? '';
        if ($r && (!$ir || $ir === $etag) && preg_match('/^bytes=(\d*)-(\d*)$/',$r,$m) && ($m[1] !== '' || $m[2] !== '')) {
            if ($m[1] === '') $a = max(0,$size-(int)$m[2]); else { $a = (int)$m[1]; if ($m[2] !== '') $b = min($b,(int)$m[2]); }
            if ($a > $b || $a >= $size) { http_response_code(416); header("Content-Range: bytes */$size"); exit; }
            http_response_code(206); header("Content-Range: bytes $a-$b/$size");
        }
        header('Content-Length: '.($b-$a+1)); if ($_SERVER['REQUEST_METHOD'] === 'HEAD') exit;
        $h = fopen($p,'rb'); fseek($h,$a); $n = $b-$a+1; while ($n > 0 && !feof($h) && !connection_aborted()) { $s = fread($h,(int)min(262144,$n)); echo $s; flush(); $n -= strlen($s); } exit;
    }
    /** Köhnə saytdakı faylı gətirir: əvvəl diskdəki uploads qovluğundan, yoxdursa HTTP ilə. */
    static function import(array $f): bool {
        $u = $f['src']; $tmp = tempnam(storage('cache'),'imp'); $ok = false; $local = rtrim((string)cfg('old_uploads',''),'/');
        if ($local && preg_match('~/wp-content/uploads/(.+)$~u',$u,$m) && !str_contains($m[1],'..') && is_file("$local/$m[1]")) $ok = copy("$local/$m[1]",$tmp);
        if (!$ok) {
            $c = curl_init(preg_replace_callback('/[^\x21-\x7e]/',fn($m)=>rawurlencode($m[0]),$u)); $h = fopen($tmp,'wb');
            curl_setopt_array($c,[CURLOPT_FILE=>$h,CURLOPT_FOLLOWLOCATION=>true,CURLOPT_MAXREDIRS=>3,CURLOPT_PROTOCOLS_STR=>'https,http',CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_TIMEOUT=>240,CURLOPT_FAILONERROR=>true]); $ok = curl_exec($c); fclose($h);
        }
        $m = $ok ? self::mime($tmp,$f['name']) : ''; $ok = $ok && (isset(self::DOC[$m]) || in_array($m,self::IMG,true));
        if ($ok) self::store($tmp,$f['name'],'kohne/'.(preg_match('~uploads/(\d{4})/~',$u,$y) ? $y[1] : 'diger'),'open',false,(int)$f['id']); @unlink($tmp); return $ok;
    }
}
