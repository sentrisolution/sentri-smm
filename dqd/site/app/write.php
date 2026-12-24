<?php
/** Yazma əməliyyatlarının ümumi hissəsi (panel və quraşdırıcı). */
declare(strict_types=1);
final class W {
    /** Eyni dildə təkrarlanmayan slug. $t: article | post | page. */
    static function slug(string $t, string $lang, string $want, int $id = 0): string {
        $b = slugify($want) ?: $t.'-'.($id ?: time()); if ($t === 'page' && in_array($b,self::reserved(),true)) $b .= '-sehife'; $s = $b; $n = 2;
        while (DB::val("SELECT 1 FROM {$t}_translations WHERE lang=? AND slug=? AND {$t}_id<>?",[$lang,$s,$id])) $s = $b.'-'.$n++; return $s;
    }
    static function reserved(): array { return ['cp','say','sayi','arxiv','meqale','meqaleler','axtar','muellif','xeber','sekil','fayl','meqale-pdf','assets','oai','sitemap-xml','robots-txt','redaksiya-heyeti','elaqe','meqale-gonder','anket','storage','wp-content','wp-admin','wp-login',...array_values(C::TYPES),...array_keys(App::$langs)]; }
    /** Tərcümə sətrini yazır; dərc olunmuş yazının slug-ı dəyişəndə köhnə ünvandan 301 qoyur. Başlıq boşdursa tərcümə silinir. */
    static function tr(string $t, int $id, string $lang, array $d, ?array $journal = null, bool $public = true): void {
        $old = DB::row("SELECT * FROM {$t}_translations WHERE {$t}_id=? AND lang=?",[$id,$lang]); $title = trim($d['title'] ?? '');
        if ($title === '') { if ($old) DB::q("DELETE FROM {$t}_translations WHERE {$t}_id=? AND lang=?",[$id,$lang]); return; }
        $d['title'] = $title; $d['slug'] = self::slug($t,$lang,trim($d['slug'] ?? '') ?: ($old['slug'] ?? $title),$id); DB::put("{$t}_translations",["{$t}_id"=>$id,'lang'=>$lang],$d);
        if ($old && $public && $old['slug'] !== $d['slug']) { $p = ['article'=>'meqale/','post'=>'xeber/','page'=>''][$t]; $b = strlen(App::$base); add_redirect(substr(u($p.$old['slug'],$lang,$journal ?? ['is_default'=>1]),$b),substr(u($p.$d['slug'],$lang,$journal ?? ['is_default'=>1]),$b)); }
    }
    static function index(int $a): void {
        $x = DB::col('SELECT CONCAT_WS(" ",title,keywords,abstract) FROM article_translations WHERE article_id=?',[$a]); $x[] = (string)DB::val('SELECT GROUP_CONCAT(CONCAT_WS(" ",u.first_name,u.last_name,u.first_name) SEPARATOR " ") FROM article_authors z JOIN authors u ON u.id=z.author_id WHERE z.article_id=?',[$a]);
        $x[] = (string)DB::val('SELECT doi FROM articles WHERE id=?',[$a]); DB::q('UPDATE articles SET search=?,updated_at=NOW() WHERE id=?',[fold(implode(' ',$x)),$a]);
    }
    /** ORCID, sonra ad üzrə mövcud müəllifi tapır, yoxdursa yaradır. */
    static function author(array $d): int {
        $sl = slugify($d['first_name'].' '.$d['last_name']) ?: 'muellif'; $x = null;
        if (!empty($d['orcid'])) $x = DB::row('SELECT * FROM authors WHERE orcid=? AND deleted_at IS NULL',[$d['orcid']]);
        if (!$x && ($y = DB::row('SELECT * FROM authors WHERE slug=? AND deleted_at IS NULL',[$sl])) && (empty($d['orcid']) || $y['orcid'] === '' || $y['orcid'] === $d['orcid'])) $x = $y; // eyni ad, fərqli ORCID: başqa adamdır
        if ($x) { $up = []; foreach (['orcid','email','degree','affiliation','country'] as $k) if ($x[$k] === '' && !empty($d[$k])) $up[$k] = $d[$k]; if ($up) DB::upd('authors',$up,$x['id']); return (int)$x['id']; }
        $s = $sl; $n = 2; while (DB::val('SELECT 1 FROM authors WHERE slug=?',[$s])) $s = $sl.'-'.$n++; return DB::ins('authors',$d+['slug'=>$s]);
    }
    static function sortNext(string $t, string $w = '1', array $a = []): int { return 1+(int)DB::val("SELECT MAX(sort) FROM `$t` WHERE $w",$a); }
}
