<?php
/** İctimai məzmun: yalnız dərc olunmuş və seçilmiş dildə mövcud olan qeydlər. */
declare(strict_types=1);
final class C {
    static function journals(): array {
        static $c = []; $l = App::$lang;
        return $c[$l] ??= DB::all('SELECT j.*,COALESCE(t.name,d.name) name,COALESCE(t.description,d.description) description,COALESCE(NULLIF(t.freq,""),d.freq) freq FROM journals j LEFT JOIN journal_translations t ON t.journal_id=j.id AND t.lang=? LEFT JOIN journal_translations d ON d.journal_id=j.id AND d.lang=? WHERE j.active=1 ORDER BY j.is_default DESC,j.sort,j.id',[$l,App::$def]);
    }
    static function name(array $i): string { return $i['label'] ?: t('Cild #, say #',$i['volume'],$i['number']); }
    static function issueUrl(array $i, ?string $l = null): string { return u('sayi/'.$i['slug'],$l); }
    static function issues(): array { return DB::all('SELECT i.* FROM issues i WHERE i.journal_id=? AND i.status="pub" AND i.deleted_at IS NULL ORDER BY i.year DESC,i.volume DESC,i.number DESC,i.label DESC',[App::$journal['id']]); }

    /** Məqalə siyahısı. Əsas dildə hamısı, digər dillərdə yalnız tərcüməsi olanlar. */
    static function articles(string $where = '1', array $args = [], string $order = 'i.year DESC,i.volume DESC,i.number DESC,a.page_from', bool $all = false): array {
        $r = DB::all('SELECT a.*,COALESCE(t.title,o.title) title,COALESCE(t.slug,o.slug) slug,COALESCE(t.lang,o.lang) tlang,i.volume,i.number,i.label,i.year,i.pub_date,i.slug islug,i.journal_id FROM articles a JOIN issues i ON i.id=a.issue_id LEFT JOIN article_translations t ON t.article_id=a.id AND t.lang=? LEFT JOIN article_translations o ON o.article_id=a.id AND o.lang=a.lang
            WHERE '.($all ? '' : 'a.status="pub" AND i.status="pub" AND i.journal_id='.(int)App::$journal['id'].' AND ').'a.deleted_at IS NULL AND i.deleted_at IS NULL AND '.(App::$lang === App::$def ? 'o.lang IS NOT NULL' : 't.lang IS NOT NULL')." AND ($where) ORDER BY $order",[App::$lang,...$args]);
        return self::withAuthors($r);
    }
    static function withAuthors(array $r): array {
        if (!$r) return []; $ids = array_column($r,'id'); $by = [];
        foreach (DB::all('SELECT aa.article_id,aa.corresponding,aa.affiliation aff,u.* FROM article_authors aa JOIN authors u ON u.id=aa.author_id WHERE aa.article_id IN('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY aa.sort',$ids) as $x) $by[$x['article_id']][] = $x;
        foreach ($r as &$a) $a['authors'] = $by[$a['id']] ?? []; return $r;
    }
    static function full(array $u): string { return trim($u['first_name'].' '.$u['last_name']); }
    static function artUrl(array $a, ?string $l = null): string { return u('meqale/'.$a['slug'],$l); }

    /** Yazılar. Sertifikatlar şəxs adıdır, bütün dillərdə görünür. */
    static function posts(string $type, int $limit = 0, int $off = 0, bool $featured = false): array {
        $any = $type === 'sertifikat';
        return DB::all('SELECT p.*,COALESCE(t.title'.($any ? ',d.title' : '').') title,t.slug,t.body FROM posts p LEFT JOIN post_translations t ON t.post_id=p.id AND t.lang=? LEFT JOIN post_translations d ON d.post_id=p.id AND d.lang=? WHERE p.type=? AND p.journal_id=? AND p.status="pub" AND p.deleted_at IS NULL'.($any ? '' : ' AND t.lang IS NOT NULL').' ORDER BY '.($featured ? 'p.featured DESC,' : '').($any ? 'p.sort,p.id' : 'p.pub_date DESC,p.id DESC').($limit ? " LIMIT $off,$limit" : ''),[App::$lang,App::$def,$type,App::$journal['id']]);
    }
    static function countPosts(string $type): int {
        static $c = null; $c ??= DB::pairs('SELECT p.type,COUNT(*) FROM posts p WHERE p.journal_id=? AND p.status="pub" AND p.deleted_at IS NULL AND (p.type="sertifikat" OR EXISTS(SELECT 1 FROM post_translations t WHERE t.post_id=p.id AND t.lang=?)) GROUP BY p.type',[App::$journal['id'],App::$lang]); return (int)($c[$type] ?? 0);
    }
    static function board(): array {
        $g = DB::all('SELECT g.id,t.name FROM board_groups g JOIN board_group_translations t ON t.group_id=g.id AND t.lang=? WHERE g.journal_id=? ORDER BY g.sort,g.id',[App::$lang,App::$journal['id']]);
        foreach ($g as &$x) $x['m'] = DB::all('SELECT m.orcid,t.* FROM board_members m JOIN board_member_translations t ON t.member_id=m.id AND t.lang=? WHERE m.group_id=? ORDER BY m.sort,m.id',[App::$lang,$x['id']]);
        return array_values(array_filter($g,fn($x)=>$x['m']));
    }
    /** Mətni olmayan səhifə saytda yoxdur. */
    static function page(string $w, array $a): ?array { return DB::row('SELECT p.*,t.title,t.slug,t.body FROM pages p JOIN page_translations t ON t.page_id=p.id AND t.lang=? WHERE p.status="pub" AND p.deleted_at IS NULL AND t.body<>"" AND (p.journal_id IS NULL OR p.journal_id=?) AND '.$w,[App::$lang,App::$journal['id'],...$a]); }
    const TYPES = ['xeber'=>'xeberler','elan'=>'elanlar','kose'=>'kose-yazilari','kitab'=>'kitablar','sertifikat'=>'sertifikatlar'];
    static function menu(string $loc): array {
        static $all = null; $o = [];
        $all ??= DB::all('SELECT m.*,t.label FROM menu_items m JOIN menu_translations t ON t.item_id=m.id AND t.lang=? WHERE m.visible=1 AND t.label<>"" ORDER BY m.sort,m.id',[App::$lang]);
        foreach ($all as $m) if ($m['loc'] === $loc && ($h = self::target($m['target'])) !== null) $o[] = ['url'=>$h,'label'=>$m['label']]; return $o;
    }
    static function target(string $t): ?string {
        if (preg_match('~^(https?://|mailto:)~',$t)) return $t;
        if (str_starts_with($t,'page:')) { $p = self::page('p.id=?',[(int)substr($t,5)]); return $p ? u($p['slug']) : null; }
        if ($k = array_search($t,self::TYPES,true)) return self::countPosts($k) ? u($t) : null;
        if ($t === 'redaksiya-heyeti') return self::hasBoard() ? u($t) : null;
        return u($t);
    }
    static function hasBoard(): bool { static $h = null; return $h ??= (bool)DB::val('SELECT 1 FROM board_members m JOIN board_groups g ON g.id=m.group_id JOIN board_member_translations t ON t.member_id=m.id AND t.lang=? JOIN board_group_translations gt ON gt.group_id=g.id AND gt.lang=? WHERE g.journal_id=? LIMIT 1',[App::$lang,App::$lang,App::$journal['id']]); }
    static function sections(int $j): array { return DB::all('SELECT s.*,COALESCE(t.name,d.name) name FROM sections s LEFT JOIN section_translations t ON t.section_id=s.id AND t.lang=? LEFT JOIN section_translations d ON d.section_id=s.id AND d.lang=? WHERE s.journal_id=? ORDER BY s.sort,s.id',[App::$lang,App::$def,$j]); }
    const LIC = ['CC BY 4.0'=>'by/4.0','CC BY-SA 4.0'=>'by-sa/4.0','CC BY-NC 4.0'=>'by-nc/4.0','CC BY-ND 4.0'=>'by-nd/4.0','CC BY-NC-SA 4.0'=>'by-nc-sa/4.0','CC BY-NC-ND 4.0'=>'by-nc-nd/4.0'];
    static function licUrl(string $l): string { return isset(self::LIC[$l]) ? 'https://creativecommons.org/licenses/'.self::LIC[$l].'/' : ''; }
    static function kw(?string $s): array { return array_values(array_filter(array_map('trim',preg_split('/[,;\n]+/u',(string)$s)))); }
    static function pages(array $a): string { return $a['page_from'] ? $a['page_from'].($a['page_to'] && $a['page_to'] != $a['page_from'] ? '–'.$a['page_to'] : '') : ''; }
    static function hit(string $kind, int $obj = 0): void { DB::q('INSERT INTO stats VALUES(CURDATE(),?,?,1) ON DUPLICATE KEY UPDATE n=n+1',[$kind,$obj]); }
    static function bot(): bool { return !($a = $_SERVER['HTTP_USER_AGENT'] ?? '') || preg_match('/bot|crawl|spider|slurp|preview|monitor|curl|wget|python|headlesschrome\/0/i',$a); }
}

final class Cite {
    static function dot(string $s): string { return preg_match('/[.?!…]$/u',$s) ? $s : $s.'.'; }
    static function ini(array $u): string { return implode(' ',array_map(fn($x)=>mb_substr($x,0,1).'.',preg_split('/[\s]+/u',$u['first_name'],-1,PREG_SPLIT_NO_EMPTY))); }
    static function all(array $a, string $j): array {
        $au = $a['authors']; $y = $a['year']; $v = $a['volume']; $n = $a['number']; $p = C::pages($a); $d = $a['doi'] ? ' https://doi.org/'.$a['doi'] : ''; $ti = self::dot($a['title']); $x = $au[0] ?? null;
        $vn = $v ? "$v($n)" : (string)$a['label']; $lf = fn($u)=>$u['last_name'].($u['first_name'] !== '' ? ', '.$u['first_name'] : ''); $apa = array_map(fn($u)=>rtrim($u['last_name'].', '.self::ini($u),', '),$au); $l = array_pop($apa);
        return ['APA'=>trim(($apa ? implode(', ',$apa).', & ' : '').$l)." ($y). $ti $j, $vn".($p ? ", $p" : '').".$d",
            'MLA'=>($x ? self::dot($lf($x).(count($au) > 2 ? ', et al' : (isset($au[1]) ? ', '.t('və').' '.C::full($au[1]) : ''))).' ' : '')."“{$ti}” $j, ".($v ? t('cild #, say #',$v,$n) : $a['label']).", $y".($p ? ', '.t('s. #',$p) : '').".$d",
            'Chicago'=>($x ? self::dot($lf($x).implode('',array_map(fn($u)=>', '.C::full($u),array_slice($au,1)))).' ' : '')."“{$ti}” $j ".($v ? "$v, no. $n" : $a['label'])." ($y)".($p ? ": $p" : '').".$d"];
    }
    static function export(string $f, array $a, string $j, string $issn): array {
        $au = array_map(fn($u)=>$u['last_name'].($u['first_name'] !== '' ? ', '.$u['first_name'] : ''),$a['authors']); $id = 'dqd'.$a['id']; $url = abs_url(C::artUrl($a)); $b = fn($s)=>str_replace(['\\','{','}','%','&','#','_','$'],['','','','\%','\&','\#','\_','\$'],$s);
        if ($f === 'bib') return ['application/x-bibtex',"@article{{$id},\n".implode(",\n",array_map(fn($k,$v)=>"  $k = {{$v}}",array_keys($r = array_filter(['title'=>$b($a['title']),'author'=>$b(implode(' and ',$au)),'journal'=>$b($j),'year'=>$a['year'],'volume'=>$a['volume'],'number'=>$a['number'] ?? $a['label'],'pages'=>str_replace('–','--',C::pages($a)),'issn'=>$issn,'doi'=>$a['doi'],'url'=>$url])),$r))."\n}\n"];
        if ($f === 'ris') $r = [['TY','JOUR'],['TI',$a['title']],...array_map(fn($x)=>['AU',$x],$au),['JO',$j],['PY',$a['year']],['VL',$a['volume']],['IS',$a['number'] ?? $a['label']],['SP',$a['page_from']],['EP',$a['page_to']],['SN',$issn],['DO',$a['doi']],['UR',$url],['ER','']];
        else $r = [['%0','Journal Article'],['%T',$a['title']],...array_map(fn($x)=>['%A',$x],$au),['%J',$j],['%D',$a['year']],['%V',$a['volume']],['%N',$a['number'] ?? $a['label']],['%P',C::pages($a)],['%@',$issn],['%R',$a['doi']],['%U',$url]];
        $o = ''; foreach ($r as [$k,$v]) if ((string)$v !== '' || $k === 'ER') $o .= $f === 'ris' ? "$k  - $v\r\n" : "$k $v\r\n"; return [$f === 'ris' ? 'application/x-research-info-systems' : 'application/x-endnote-refer',$o];
    }
}
