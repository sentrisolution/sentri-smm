<?php
/** sitemap.xml, robots.txt, OAI-PMH 2.0, Crossref XML. */
declare(strict_types=1);
final class Feeds {
    static function x(mixed $s): string { return htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u','',(string)$s),ENT_XML1|ENT_QUOTES,'UTF-8'); }
    static function robots(): string {
        header('Content-Type: text/plain; charset=utf-8'); if (setting('index','','1') !== '1') return "User-agent: *\nDisallow: /\n";
        $b = App::$base; return "User-agent: *\nDisallow: $b/cp\nDisallow: $b/storage/\nDisallow: $b/axtar\nAllow: /\n\nSitemap: ".origin()."$b/sitemap.xml\n";
    }
    static function sitemap(): string {
        header('Content-Type: application/xml; charset=utf-8'); $o = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n";
        $add = function (array $alt, ?string $mod = null) use (&$o) { foreach ($alt as $l=>$url) { $o .= '<url><loc>'.self::x(abs_url($url)).'</loc>'.($mod ? '<lastmod>'.substr($mod,0,10).'</lastmod>' : ''); if (count($alt) > 1) foreach ($alt as $k=>$v) $o .= '<xhtml:link rel="alternate" hreflang="'.$k.'" href="'.self::x(abs_url($v)).'"/>'; $o .= "</url>\n"; } };
        App::$lang = App::$def; $on = array_flip(App::$on); $same = fn($p)=>array_combine(App::$on,array_map(fn($l)=>u($p,$l),App::$on));
        foreach (C::journals() as $j) { App::$journal = $j;
            foreach (['','arxiv','meqaleler','elaqe','meqale-gonder'] as $p) $add($same($p));
            foreach (C::issues() as $i) $add($same('sayi/'.$i['slug']));
            $tr = []; foreach (DB::all('SELECT t.article_id,t.lang,t.slug,a.lang ol,a.updated_at FROM article_translations t JOIN articles a ON a.id=t.article_id JOIN issues i ON i.id=a.issue_id WHERE a.status="pub" AND i.status="pub" AND a.deleted_at IS NULL AND i.deleted_at IS NULL AND i.journal_id=?',[$j['id']]) as $r) $tr[$r['article_id']][$r['lang']] = $r;
            foreach ($tr as $x) { $f = reset($x); $alt = []; if (!isset($x[App::$def])) $alt[App::$def] = u('meqale/'.($x[$f['ol']]['slug'] ?? $f['slug']),App::$def); foreach ($x as $l=>$r) if (isset($on[$l])) $alt[$l] = u('meqale/'.$r['slug'],$l); $add($alt,$f['updated_at']); }
            foreach (DB::all('SELECT DISTINCT u.slug FROM authors u JOIN article_authors z ON z.author_id=u.id JOIN articles a ON a.id=z.article_id JOIN issues i ON i.id=a.issue_id WHERE a.status="pub" AND i.status="pub" AND a.deleted_at IS NULL AND i.deleted_at IS NULL AND i.journal_id=?',[$j['id']]) as $r) $add([App::$def=>u('muellif/'.$r['slug'])]);
            foreach (['post'=>'p.status="pub" AND p.type<>"sertifikat" AND p.type<>"xususi" AND p.journal_id=?','page'=>'p.status="pub" AND t.body<>"" AND (p.journal_id IS NULL OR p.journal_id=?)'] as $k=>$w) { $tr = []; foreach (DB::all("SELECT t.{$k}_id id,t.lang,t.slug FROM {$k}_translations t JOIN {$k}s p ON p.id=t.{$k}_id WHERE p.deleted_at IS NULL AND $w",[$j['id']]) as $r) if (isset($on[$r['lang']])) $tr[$r['id']][$r['lang']] = u(($k === 'post' ? 'xeber/' : '').$r['slug'],$r['lang']); foreach ($tr as $x) $add($x); }
        }
        return $o.'</urlset>';
    }

    /* ---- OAI-PMH ---- */
    static function oai(): string {
        header('Content-Type: text/xml; charset=utf-8'); App::$lang = App::$def; App::$journal = C::journals()[0]; $q = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET; $q = array_filter($q,'is_string');
        $host = preg_replace('/:\d+$/','',(string)parse_url(origin(),PHP_URL_HOST)); $base = origin().App::$base.'/oai'; $v = $q['verb'] ?? ''; $err = null; $b = '';
        $allow = ['Identify'=>[],'ListMetadataFormats'=>['identifier'],'ListSets'=>['resumptionToken'],'GetRecord'=>['identifier','metadataPrefix'],'ListIdentifiers'=>['from','until','set','metadataPrefix','resumptionToken'],'ListRecords'=>['from','until','set','metadataPrefix','resumptionToken']];
        $utc = fn($d)=>gmdate('Y-m-d\TH:i:s\Z',strtotime($d));
        if (!isset($allow[$v])) $err = ['badVerb','Illegal or missing verb'];
        elseif (array_diff(array_keys($q),['verb',...$allow[$v]])) $err = ['badArgument','Illegal argument'];
        elseif ($v === 'Identify') { $min = DB::val('SELECT MIN(updated_at) FROM articles') ?? date('Y-m-d H:i:s'); $b = '<repositoryName>'.self::x(App::$journal['name'])."</repositoryName><baseURL>".self::x($base).'</baseURL><protocolVersion>2.0</protocolVersion><adminEmail>'.self::x(setting('mail')).'</adminEmail><earliestDatestamp>'.$utc($min).'</earliestDatestamp><deletedRecord>transient</deletedRecord><granularity>YYYY-MM-DDThh:mm:ssZ</granularity>'; }
        elseif ($v === 'ListSets') foreach (C::journals() as $j) $b .= '<set><setSpec>'.self::x($j['slug']).'</setSpec><setName>'.self::x($j['name']).'</setName></set>';
        else {
            $w = ['1']; $a = []; $off = 0; $id = null; $idOf = fn($s)=>preg_match('/^oai:'.preg_quote($host,'/').':article\/(\d+)$/',$s,$m) ? (int)$m[1] : 0;
            if (isset($q['identifier'])) { $id = $idOf($q['identifier']); $w[] = 'a.id=?'; $a[] = $id; }
            elseif ($v === 'GetRecord') $err = ['badArgument','identifier is required'];
            if (isset($q['resumptionToken'])) { if (count($q) > 2) $err = ['badArgument','resumptionToken is exclusive']; $tk = json_decode((string)base64_decode($q['resumptionToken']),true); if (!is_array($tk) || !isset($tk['o'])) $err ??= ['badResumptionToken','Invalid token']; else { $off = max(0,(int)$tk['o']); $q = ['verb'=>$v,'metadataPrefix'=>'oai_dc']+array_filter($tk,'is_string'); } }
            if ($v !== 'ListMetadataFormats' && !$err) { if (!isset($q['metadataPrefix'])) $err = ['badArgument','metadataPrefix is required']; elseif ($q['metadataPrefix'] !== 'oai_dc') $err = ['cannotDisseminateFormat','Only oai_dc is supported']; }
            foreach (['from'=>'>=','until'=>'<='] as $k=>$op) if (isset($q[$k]) && !$err) { if (!preg_match('/^\d{4}-\d\d-\d\d(T\d\d:\d\d:\d\dZ)?$/',$q[$k]) || !($ts = strtotime(strlen($q[$k]) === 10 ? $q[$k].($k === 'until' ? 'T23:59:59Z' : 'T00:00:00Z') : $q[$k]))) $err = ['badArgument',"Invalid $k"]; else { $w[] = "a.updated_at $op ?"; $a[] = date('Y-m-d H:i:s',$ts); } }
            if (isset($q['from'],$q['until']) && !$err && strlen($q['from']) !== strlen($q['until'])) $err = ['badArgument','Granularity mismatch'];
            if (isset($q['set'])) { $w[] = 'j.slug=?'; $a[] = $q['set']; }
            if (!$err) {
                $from = 'FROM articles a JOIN issues i ON i.id=a.issue_id JOIN journals j ON j.id=i.journal_id WHERE (a.status="pub" AND i.status="pub" OR a.status="arx" OR a.deleted_at IS NOT NULL) AND '.implode(' AND ',$w); $n = (int)DB::val("SELECT COUNT(*) $from",$a); $pp = 50;
                $r = C::withAuthors(DB::all("SELECT a.*,i.volume,i.number,i.label,i.year,i.pub_date,j.slug jslug,j.issn,j.eissn,j.id jid,(a.status<>'pub' OR a.deleted_at IS NOT NULL OR i.deleted_at IS NOT NULL) del $from ORDER BY a.id LIMIT $off,$pp",$a));
                if (!$r) $err = $id !== null ? ['idDoesNotExist','No such item'] : ['noRecordsMatch','No records match'];
                elseif ($v === 'ListMetadataFormats') $b = '<metadataFormat><metadataPrefix>oai_dc</metadataPrefix><schema>http://www.openarchives.org/OAI/2.0/oai_dc.xsd</schema><metadataNamespace>http://www.openarchives.org/OAI/2.0/oai_dc/</metadataNamespace></metadataFormat>';
                else { foreach ($r as $x) { $hd = '<header'.($x['del'] ? ' status="deleted"' : '').'><identifier>oai:'.$host.':article/'.$x['id'].'</identifier><datestamp>'.$utc($x['updated_at']).'</datestamp><setSpec>'.$x['jslug'].'</setSpec></header>'; $b .= $v === 'ListIdentifiers' ? $hd : "<record>$hd".($x['del'] ? '' : '<metadata>'.self::dc($x).'</metadata>').'</record>'; }
                    if ($off+$pp < $n) $b .= "<resumptionToken completeListSize=\"$n\" cursor=\"$off\">".base64_encode(json_encode(['o'=>$off+$pp]+array_intersect_key($q,['from'=>1,'until'=>1,'set'=>1]))).'</resumptionToken>'; elseif ($off) $b .= "<resumptionToken completeListSize=\"$n\" cursor=\"$off\"/>"; }
            }
        }
        if ($v === 'ListMetadataFormats' && $b === '' && !$err) $err = ['noMetadataFormats','None'];
        $at = !$err || !in_array($err[0],['badVerb','badArgument']) ? implode('',array_map(fn($k,$x)=>' '.$k.'="'.self::x($x).'"',array_keys($q),$q)) : '';
        return '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<OAI-PMH xmlns="http://www.openarchives.org/OAI/2.0/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="http://www.openarchives.org/OAI/2.0/ http://www.openarchives.org/OAI/2.0/OAI-PMH.xsd"><responseDate>'.gmdate('Y-m-d\TH:i:s\Z').'</responseDate><request'.$at.'>'.self::x($base).'</request>'.($err ? "<error code=\"$err[0]\">".self::x($err[1]).'</error>' : "<$v>$b</$v>").'</OAI-PMH>';
    }
    static function dc(array $a): string {
        $j = array_column(C::journals(),null,'id')[$a['jid']] ?? App::$journal; $o = ''; $d = function (string $k, mixed $v, string $l = '') use (&$o) { if ((string)$v !== '') $o .= "<dc:$k".($l ? " xml:lang=\"$l\"" : '').'>'.self::x($v)."</dc:$k>"; };
        $tr = DB::all('SELECT * FROM article_translations WHERE article_id=? ORDER BY lang=? DESC',[$a['id'],$a['lang']]); foreach ($tr as $t) $d('title',$t['title'],$t['lang']);
        foreach ($a['authors'] as $u) $d('creator',$u['last_name'].($u['first_name'] !== '' ? ', '.$u['first_name'] : '')); foreach ($tr as $t) foreach (C::kw($t['keywords']) as $k) $d('subject',$k,$t['lang']); foreach ($tr as $t) $d('description',$t['abstract'],$t['lang']);
        $d('publisher',$j['name']); $d('date',$a['pub_date'] ?: $a['year']); $d('type','info:eu-repo/semantics/article'); $d('format','application/pdf'); $url = abs_url(u('meqale/'.($tr[0]['slug'] ?? ''),App::$def,$j)); foreach ($tr as $t) if ($t['lang'] === App::$def) $url = abs_url(u('meqale/'.$t['slug'],App::$def,$j)); $d('identifier',$url); if ($a['doi']) $d('identifier','https://doi.org/'.$a['doi']);
        $d('source',$j['name'].'; '.($a['volume'] ? "Vol. {$a['volume']} No. {$a['number']}" : $a['label'])." ({$a['year']})".(C::pages($a) ? '; '.C::pages($a) : '')); foreach ([$a['issn'],$a['eissn']] as $s) if ($s) $d('source','ISSN '.$s); $d('language',$a['lang']); $d('rights',C::licUrl($a['license'] ?: setting('license')));
        return '<oai_dc:dc xmlns:oai_dc="http://www.openarchives.org/OAI/2.0/oai_dc/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="http://www.openarchives.org/OAI/2.0/oai_dc/ http://www.openarchives.org/OAI/2.0/oai_dc.xsd">'.$o.'</oai_dc:dc>';
    }

    /** Bir sayın Crossref 5.3.1 faylı. Yalnız DOI-si olan məqalələr daxil edilir. */
    static function crossref(int $issue): string {
        App::$lang = App::$def; $i = DB::row('SELECT * FROM issues WHERE id=?',[$issue]) ?? throw new HttpError('',404); $j = array_column(C::journals(),null,'id')[$i['journal_id']]; App::$journal = $j; $x = self::x(...);
        $en = DB::val('SELECT name FROM journal_translations WHERE journal_id=? AND lang="en"',[$j['id']]) ?: $j['name']; $date = function (string $tag, array $i) { $o = "<$tag media_type=\"online\">"; if ($i['pub_date']) { [$y,$m,$d] = explode('-',$i['pub_date']); $o .= "<month>$m</month><day>$d</day><year>$y</year>"; } else $o .= "<year>{$i['year']}</year>"; return "$o</$tag>"; };
        $b = ''; foreach (C::withAuthors(DB::all('SELECT * FROM articles WHERE issue_id=? AND deleted_at IS NULL AND doi<>"" ORDER BY page_from',[$issue])) as $a) {
            $tr = array_column(DB::all('SELECT * FROM article_translations WHERE article_id=?',[$a['id']]),null,'lang'); $o = $tr[$a['lang']] ?? reset($tr); $url = abs_url(u('meqale/'.($tr[App::$def] ?? $o)['slug'],App::$def));
            $b .= '<journal_article publication_type="full_text" language="'.$a['lang'].'"><titles><title>'.$x($o['title']).'</title>'.(isset($tr['en']) && $a['lang'] !== 'en' ? '</titles><titles><title>'.$x($tr['en']['title']).'</title>' : '').'</titles>';
            if ($a['authors']) { $b .= '<contributors>'; foreach ($a['authors'] as $n=>$u) $b .= '<person_name sequence="'.($n ? 'additional' : 'first').'" contributor_role="author">'.($u['first_name'] !== '' ? '<given_name>'.$x($u['first_name']).'</given_name>' : '').'<surname>'.$x($u['last_name']).'</surname>'.($u['affiliation'] ? '<affiliations><institution><institution_name>'.$x($u['affiliation']).'</institution_name></institution></affiliations>' : '').($u['orcid'] ? '<ORCID>https://orcid.org/'.$u['orcid'].'</ORCID>' : '').'</person_name>'; $b .= '</contributors>'; }
            if ($o['abstract']) $b .= '<jats:abstract xml:lang="'.$a['lang'].'"><jats:p>'.$x($o['abstract']).'</jats:p></jats:abstract>';
            $b .= $date('publication_date',$i); if ($a['page_from']) $b .= '<pages><first_page>'.$a['page_from'].'</first_page>'.($a['page_to'] ? '<last_page>'.$a['page_to'].'</last_page>' : '').'</pages>';
            if ($l = C::licUrl($a['license'] ?: setting('license'))) $b .= '<ai:program name="AccessIndicators"><ai:license_ref>'.$l.'</ai:license_ref></ai:program>';
            $b .= '<doi_data><doi>'.$x($a['doi']).'</doi><resource>'.$x($url).'</resource></doi_data>'; if ($r = array_filter(explode("\n",(string)$a['refs']),'trim')) { $b .= '<citation_list>'; foreach (array_values($r) as $n=>$c) $b .= '<citation key="ref'.($n+1).'"><unstructured_citation>'.$x(trim($c)).'</unstructured_citation></citation>'; $b .= '</citation_list>'; } $b .= '</journal_article>';
        }
        if ($b === '') throw new HttpError(t('Bu sayda DOI-si olan məqalə yoxdur'),404);
        return '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<doi_batch version="5.3.1" xmlns="http://www.crossref.org/schema/5.3.1" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:jats="http://www.ncbi.nlm.nih.gov/JATS1" xmlns:ai="http://www.crossref.org/AccessIndicators.xsd" xsi:schemaLocation="http://www.crossref.org/schema/5.3.1 https://www.crossref.org/schemas/crossref5.3.1.xsd"><head><doi_batch_id>dqd-'.$issue.'-'.date('YmdHis').'</doi_batch_id><timestamp>'.date('YmdHis').'</timestamp><depositor><depositor_name>'.$x(setting('cr_name') ?: $en).'</depositor_name><email_address>'.$x(setting('cr_mail') ?: setting('mail')).'</email_address></depositor><registrant>'.$x($en).'</registrant></head><body><journal><journal_metadata language="'.App::$def.'"><full_title>'.$x($j['name']).'</full_title>'.($j['issn'] ? '<issn media_type="print">'.$j['issn'].'</issn>' : '').($j['eissn'] ? '<issn media_type="electronic">'.$j['eissn'].'</issn>' : '').'</journal_metadata><journal_issue>'.$date('publication_date',$i).($i['volume'] ? '<journal_volume><volume>'.$i['volume'].'</volume></journal_volume>' : '').'<issue>'.$x($i['number'] ?? $i['label']).'</issue></journal_issue>'.$b.'</journal></body></doi_batch>';
    }
}
