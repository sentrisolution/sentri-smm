<?php
/** İctimai saytın marşrutları. */
declare(strict_types=1);
final class Site {
    static bool $cache = true;
    static function run(string $path): void {
        $s = $path === '' ? [] : explode('/',$path);
        App::$lang = App::$def;
        if ($s && isset(App::$langs[$s[0]])) { $l = array_shift($s); if ($l === App::$def) redirect(u(implode('/',$s),App::$def,['is_default'=>1]),301); if (!in_array($l,App::$on,true)) redirect(u('',App::$def,['is_default'=>1]),302); App::$lang = $l; }
        load_strings(); $js = C::journals(); App::$journal = $js[0] ?? throw new HttpError('',404);
        foreach ($js as $j) if ($s && !$j['is_default'] && $s[0] === $j['slug']) { App::$journal = $j; array_shift($s); break; }
        $r = $s[0] ?? ''; $a = $s[1] ?? null; if (count($s) > 2) throw new HttpError('',404);
        $list = array_search($r,C::TYPES,true);
        echo match (true) {
            $r === '' => self::home(),
            $r === 'arxiv' && !$a => self::archive(),
            $r === 'sayi' && $a !== null => self::issue($a),
            $r === 'meqale' && $a !== null => self::article($a),
            $r === 'meqaleler' && !$a, $r === 'axtar' && !$a => self::search($r),
            $r === 'muellif' && $a !== null => self::author($a),
            $r === 'xeber' && $a !== null => self::post($a),
            $r === 'sertifikatlar' && !$a => self::certs(),
            $list && !$a => self::posts($list),
            $r === 'redaksiya-heyeti' && !$a => self::board(),
            $r === 'elaqe' && !$a => self::contact(),
            $r === 'meqale-gonder' && !$a => self::submit(),
            $r === 'anket' && !$a => self::survey(),
            $r !== '' && !$a => self::page($r),
            default => throw new HttpError('',404) };
    }
    /** $alt: dil => ünvan (hreflang və dil düymələri). Boş olsa eyni yol istifadə olunur. */
    static function out(string $tpl, array $d, string $title, array $o = []): string {
        $route = $o['route'] ?? ''; $alt = $o['alt'] ?? array_combine(App::$on,array_map(fn($l)=>u($route,$l),App::$on));
        return view('layout',['main'=>view($tpl,$d),'title'=>$title,'desc'=>plain($o['desc'] ?? setting('meta_desc',App::$lang) ?: App::$journal['description'],160),'alt'=>$alt,'canon'=>$o['canon'] ?? ($alt[App::$lang] ?? u($route)),'img'=>$o['img'] ?? '','head'=>$o['head'] ?? '','route'=>$route,'noindex'=>$o['noindex'] ?? false,'cls'=>$o['cls'] ?? '']);
    }
    static function home(): string {
        $i = C::issues(); $cur = $i[0] ?? null; $b = json_decode(setting('blocks'),true) ?: [];
        return self::out('home',['blocks'=>array_keys(array_filter($b)),'issues'=>$i,'cur'=>$cur,'arts'=>$cur ? C::articles('a.issue_id=?',[$cur['id']]) : []],App::$journal['is_default'] && setting('site_title',App::$lang) ? setting('site_title',App::$lang) : App::$journal['name'],['img'=>Files::img((int)setting('hero_img'),1400)]);
    }
    static function archive(): string { return self::out('archive',['issues'=>C::issues(),'special'=>C::posts('xususi')],t('Arxiv'),['route'=>'arxiv']); }
    static function issue(string $slug): string {
        foreach (C::issues() as $i) if ($i['slug'] === $slug) return self::out('issue',['i'=>$i,'arts'=>C::articles('a.issue_id=?',[$i['id']]),'any'=>(bool)DB::val('SELECT 1 FROM articles WHERE issue_id=? AND status="pub" AND deleted_at IS NULL LIMIT 1',[$i['id']])],C::name($i).', '.$i['year'],['route'=>'sayi/'.$slug,'img'=>Files::img($i['cover_id'],800)]);
        throw new HttpError('',404);
    }
    static function article(string $slug): string {
        $l = App::$lang; $ext = null; if (preg_match('/^(.+)\.(bib|ris|enw)$/',$slug,$m)) [,$slug,$ext] = $m;
        $a = C::articles('COALESCE(t.slug,o.slug)=?',[$slug])[0] ?? null;
        if (!$a) { // başqa jurnalın məqaləsidirsə düzgün ünvana göndər
            foreach (C::journals() as $j) if ($j['id'] !== App::$journal['id']) { $k = App::$journal; App::$journal = $j; if (C::articles('COALESCE(t.slug,o.slug)=?',[$slug])) redirect(u('meqale/'.$slug),301); App::$journal = $k; }
            throw new HttpError('',404);
        }
        $j = App::$journal; if ($ext) { [$m,$x] = Cite::export($ext,$a,$j['name'],$j['issn'] ?: $j['eissn']); header("Content-Type: $m; charset=utf-8"); header('Content-Disposition: attachment; filename="'.$slug.'.'.$ext.'"'); return $x; }
        $tr = array_column(DB::all('SELECT * FROM article_translations WHERE article_id=?',[$a['id']]),null,'lang'); $o = $tr[$l] ?? $tr[$a['lang']];
        $alt = []; foreach (App::$on as $x) if (isset($tr[$x])) $alt[$x] = u('meqale/'.$tr[$x]['slug'],$x); elseif ($x === App::$def) $alt[$x] = u('meqale/'.$tr[$a['lang']]['slug'],$x);
        $pdf = $o['pdf_id'] ? $o['lang'] : ($tr[$a['lang']]['pdf_id'] ?? null ? $a['lang'] : null); $pdfUrl = $pdf ? App::$base."/meqale-pdf/{$a['id']}-$pdf.pdf" : '';
        $lic = $a['license'] ?: setting('license'); $date = $a['pub_date'] ? str_replace('-','/',$a['pub_date']) : (string)$a['year'];
        $m = [['citation_title',$o['title']]]; foreach ($a['authors'] as $x) { $m[] = ['citation_author',$x['last_name'].($x['first_name'] !== '' ? ', '.$x['first_name'] : '')]; if ($x['affiliation']) $m[] = ['citation_author_institution',$x['affiliation']]; if ($x['orcid']) $m[] = ['citation_author_orcid','https://orcid.org/'.$x['orcid']]; }
        array_push($m,['citation_publication_date',$date],['citation_journal_title',$j['name']],['citation_issn',$j['issn']],['citation_issn',$j['eissn']],['citation_volume',$a['volume']],['citation_issue',$a['number'] ?? $a['label']],['citation_firstpage',$a['page_from']],['citation_lastpage',$a['page_to']],['citation_pdf_url',$pdfUrl ? abs_url($pdfUrl) : ''],['citation_doi',$a['doi']],['citation_language',$a['lang']],['citation_abstract_html_url',abs_url($alt[$l] ?? C::artUrl($a))],['citation_keywords',implode('; ',C::kw($o['keywords']))],['DC.title',$o['title']],['DC.identifier',$a['doi'] ? 'doi:'.$a['doi'] : ''],['DC.language',$a['lang']],['DC.rights',C::licUrl($lic)]);
        $h = ''; foreach ($m as [$k,$v]) if ((string)$v !== '') $h .= '<meta name="'.$k.'" content="'.e($v).'">'."\n";
        $ld = array_filter(['@context'=>'https://schema.org','@type'=>'ScholarlyArticle','headline'=>$o['title'],'name'=>$o['title'],'inLanguage'=>$a['lang'],'datePublished'=>$a['pub_date'] ?: (string)$a['year'],'author'=>array_map(fn($x)=>array_filter(['@type'=>'Person','name'=>C::full($x),'affiliation'=>$x['affiliation'],'sameAs'=>$x['orcid'] ? 'https://orcid.org/'.$x['orcid'] : null]),$a['authors']),'abstract'=>$o['abstract'],'keywords'=>$o['keywords'],'pagination'=>C::pages($a),'sameAs'=>$a['doi'] ? 'https://doi.org/'.$a['doi'] : null,'license'=>C::licUrl($lic) ?: null,'isPartOf'=>array_filter(['@type'=>'PublicationIssue','issueNumber'=>$a['number'] ?? $a['label'],'isPartOf'=>array_filter(['@type'=>['Periodical','PublicationVolume'],'name'=>$j['name'],'volumeNumber'=>$a['volume'],'issn'=>array_values(array_filter([$j['issn'],$j['eissn']]))])])]);
        $h .= '<script type="application/ld+json">'.json_encode($ld,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP).'</script>';
        return self::out('article',['a'=>$a,'o'=>$o,'tr'=>$tr,'pdf'=>$pdfUrl,'lic'=>$lic,'cite'=>Cite::all($a,$j['name'])],$o['title'],['alt'=>$alt,'route'=>'meqale','desc'=>$o['abstract'] ?: $o['title'],'head'=>$h,'img'=>$a['thumb_id'] ? Files::img($a['thumb_id'],800) : '','canon'=>$alt[$l] ?? null]);
    }
    static function search(string $r): string {
        $g = fn($k)=>trim(is_string($_GET[$k] ?? null) ? mb_substr($_GET[$k],0,120) : ''); $q = $g('q'); $iss = $g('say'); $y = (int)$g('il'); $sec = (int)$g('bolme'); $w = ['1']; $p = [];
        foreach (array_slice(array_filter(explode(' ',fold($q)),'strlen'),0,8) as $x) { $w[] = 'a.search LIKE ?'; $p[] = '%'.$x.'%'; }
        if ($iss !== '') { $w[] = 'i.slug=?'; $p[] = $iss; } if ($y) { $w[] = 'i.year=?'; $p[] = $y; } if ($sec) { $w[] = 'a.section_id=?'; $p[] = $sec; }
        $l = C::articles(implode(' AND ',$w),$p); $f = $q !== '' || $iss !== '' || $y || $sec;
        $has = DB::col('SELECT DISTINCT a.issue_id FROM articles a WHERE a.status="pub" AND a.deleted_at IS NULL'); $is = array_filter(C::issues(),fn($i)=>in_array($i['id'],$has));
        return self::out('search',compact('q','iss','y','sec','l','is')+['route'=>$r,'secs'=>array_filter(C::sections(App::$journal['id']),fn($s)=>DB::val('SELECT 1 FROM articles WHERE section_id=? AND status="pub" AND deleted_at IS NULL LIMIT 1',[$s['id']]))],$q !== '' ? t('Axtarış').': '.$q : t('Məqalələr'),['route'=>'meqaleler','noindex'=>$f]);
    }
    static function author(string $slug): string {
        $x = DB::row('SELECT * FROM authors WHERE slug=? AND deleted_at IS NULL',[$slug]); $l = $x ? C::articles('EXISTS(SELECT 1 FROM article_authors z WHERE z.article_id=a.id AND z.author_id=?)',[$x['id']]) : []; if (!$l) throw new HttpError('',404);
        return self::out('author',['x'=>$x,'l'=>$l],C::full($x),['route'=>'muellif/'.$slug]);
    }
    static function posts(string $type): string {
        $n = C::countPosts($type); if (!$n) throw new HttpError('',404); $pp = 24; $p = max(1,(int)($_GET['s'] ?? 1)); if ($p > ceil($n/$pp)) throw new HttpError('',404);
        $h = ['xeber'=>'Xəbərlər','elan'=>'Elanlar','kose'=>'Köşə yazıları','kitab'=>'Kitablar'][$type]; return self::out('posts',['h'=>t($h),'l'=>C::posts($type,$pp,($p-1)*$pp),'p'=>$p,'last'=>(int)ceil($n/$pp),'route'=>C::TYPES[$type]],t($h),['route'=>C::TYPES[$type],'canon'=>u(C::TYPES[$type]).($p > 1 ? "?s=$p" : '')]);
    }
    static function post(string $slug): string {
        $p = DB::row('SELECT p.*,t.title,t.slug,t.body FROM posts p JOIN post_translations t ON t.post_id=p.id AND t.lang=? WHERE t.slug=? AND p.journal_id=? AND p.status="pub" AND p.deleted_at IS NULL',[App::$lang,$slug,App::$journal['id']]) ?? throw new HttpError('',404);
        $alt = []; foreach (DB::pairs('SELECT lang,slug FROM post_translations WHERE post_id=?',[$p['id']]) as $l=>$s) if (in_array($l,App::$on,true)) $alt[$l] = u("xeber/$s",$l);
        return self::out('post',['p'=>$p],$p['title'],['alt'=>$alt,'route'=>'xeber','desc'=>$p['body'],'img'=>Files::img($p['img_id'],1400)]);
    }
    static function certs(): string { if (!C::countPosts('sertifikat')) throw new HttpError('',404); return self::out('certs',['l'=>C::posts('sertifikat')],t('Sertifikatlar'),['route'=>'sertifikatlar']); }
    static function board(): string { if (!$g = C::board()) throw new HttpError('',404); return self::out('board',['g'=>$g],t('Redaksiya heyəti'),['route'=>'redaksiya-heyeti']); }
    static function page(string $slug): string {
        $p = C::page('t.slug=?',[$slug]) ?? throw new HttpError('',404); $alt = [];
        foreach (DB::pairs('SELECT lang,slug FROM page_translations WHERE page_id=? AND body<>""',[$p['id']]) as $l=>$s) if (in_array($l,App::$on,true)) $alt[$l] = u($s,$l);
        return self::out('page',['p'=>$p],$p['title'],['alt'=>$alt,'route'=>$slug,'desc'=>$p['body']]);
    }

    /* ---- formalar ---- */
    static function captcha(): string { session(); $a = random_int(2,9); $b = random_int(2,9); $_SESSION['cap'] = $a+$b; $_SESSION['capt'] = time(); return "$a + $b"; }
    /** Bot yoxlaması: gizli sahə, vaxt, sadə hesab, saatlıq limit. */
    static function human(string $form, int $max): ?string {
        if (($_POST['veb'] ?? '') !== '') return t('Göndərilmədi. Yenidən yoxlayın.'); $ok = isset($_SESSION['cap']) && (int)($_POST['cap'] ?? -1) === $_SESSION['cap'] && time()-($_SESSION['capt'] ?? time()) >= 2; unset($_SESSION['cap']);
        if (!$ok) return t('Hesab sualının cavabı düzgün deyil'); return rate($form.ip(),$max,60) ? null : t('Çox sayda göndəriş. Bir saat sonra yoxlayın.');
    }
    static function in(string $k, int $max = 190): string { return mb_substr(trim(str_replace("\0",'',is_string($_POST[$k] ?? null) ? $_POST[$k] : '')),0,$max); }
    static function notify(string $subject, string $text, ?string $reply = null): void { send_mail(preg_split('/[\s,;]+/',setting('notify_mail') ?: setting('mail')),$subject,$text,$reply); }
    static function contact(): string {
        self::$cache = false; $err = null; $ok = false;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') { csrf_check(); $n = self::in('n'); $m = self::in('e'); $x = self::in('m',5000);
            $err = $n === '' || $x === '' || !filter_var($m,FILTER_VALIDATE_EMAIL) ? t('Bütün sahələri düzgün doldurun') : self::human('elaqe',5);
            if (!$err) { DB::ins('messages',['kind'=>'elaqe','name'=>$n,'email'=>$m,'data'=>json_encode(['Mesaj'=>$x],JSON_UNESCAPED_UNICODE),'ip'=>ip()]); self::notify('Saytdan mesaj: '.$n,"$n <$m>\n\n$x",$m); $ok = true; } }
        return self::out('contact',['err'=>$err,'ok'=>$ok,'cap'=>$ok ? '' : self::captcha()],t('Əlaqə'),['route'=>'elaqe']);
    }
    static function submit(): string {
        self::$cache = false; $err = null; $done = null; $j = App::$journal; $secs = C::sections($j['id']);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$_POST && !$_FILES) $err = t('Fayl çox böyükdür'); else { csrf_check(); $d = [];
            foreach (['first_name'=>120,'last_name'=>120,'patronymic'=>120,'degree'=>255,'affiliation'=>255,'country'=>190,'orcid'=>60,'email'=>190,'phone'=>60,'title'=>600,'abstract'=>6000,'keywords'=>1000] as $k=>$mx) $d[$k] = self::in($k,$mx);
            $d['orcid'] = norm_orcid($d['orcid']); $s = (int)self::in('section_id'); $d['section_id'] = in_array($s,array_column($secs,'id')) ? $s : null; $miss = array_filter(['first_name','last_name','affiliation','country','email','title','abstract','keywords'],fn($k)=>$d[$k] === '');
            $err = match (true) { (bool)$miss || !filter_var($d['email'],FILTER_VALIDATE_EMAIL) => t('Bütün sahələri düzgün doldurun'), $d['orcid'] !== '' && !valid_orcid($d['orcid']) => t('ORCID düzgün deyil'), count(C::kw($d['keywords'])) < 5 => t('Ən azı 5 açar söz yazın'), empty($_POST['ethics']) => t('Etik bəyannaməni təsdiqləyin'), default => self::human('gonder',5) };
            if (!$err) try { $d['file_id'] = Files::upload($_FILES['file'] ?? [],'doc','gelen/'.date('Y'),'admin',20); } catch (HttpError $x) { $err = $x->getMessage(); }
            if (!$err) { $id = DB::ins('submissions',$d+['journal_id'=>$j['id'],'lang'=>App::$lang,'ip'=>ip()]); audit('Yeni məqalə daxil oldu',$d['title']); $done = $id; $name = $d['first_name'].' '.$d['last_name'];
                send_mail($d['email'],t('Məqaləniz qeydə alındı').': '.$j['name'],t('Hörmətli #,',$name)."\n\n".t('“#” adlı məqaləniz qeydə alındı. Müraciətin nömrəsi: #. Redaksiya sizinlə əlaqə saxlayacaq.',$d['title'],$id)."\n\n".$j['name']."\n".origin().u());
                self::notify("Yeni məqalə №$id: {$d['title']}","$name <{$d['email']}>\n{$d['affiliation']}, {$d['country']}\n\n{$d['title']}\n\n{$d['abstract']}\n\n".origin().cp("gelen/$id"),$d['email']); } }
        }
        return self::out('submit',['err'=>$err,'done'=>$done,'secs'=>$secs,'cap'=>$done ? '' : self::captcha()],t('Məqalə göndər'),['route'=>'meqale-gonder']);
    }
    const SURVEY = ['ad_az'=>'Ad, soyad (Azərbaycan dilində tam şəkildə)','ad_en'=>'Ad, soyad (İngilis dilində tam şəkildə)','olke'=>'Ölkə, şəhər','is'=>'İş yeri və ya hazırda təhsil aldığı müəssisə','seher'=>'Hazırda işləmir və ya təhsil almırsa, yaşadığı şəhər','derece'=>'Elmi dərəcə (təhsil davam edirsə: bakalavriat, magistrant, doktorant)','t_az'=>'Məqalənin adı (Azərbaycan dilində)','kw_az'=>'Açar sözlər (Azərbaycan dilində)','t_en'=>'Məqalənin adı (İngilis dilində)','kw_en'=>'Açar sözlər (İngilis dilində)','bolme'=>'Bölmənin adı (Humanitar və ictimai elmlər)','unvan'=>'Yaşadığı ünvan','mob'=>'Mobil telefon','mail'=>'E-poçt'];
    static function survey(): string {
        self::$cache = false; $err = null; $ok = false;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') { csrf_check(); $d = []; foreach (self::SURVEY as $k=>$l) $d[$l] = self::in($k,600);
            $n = self::in('ad_az'); $m = self::in('mail'); $err = $n === '' || self::in('olke') === '' || self::in('t_az') === '' || !filter_var($m,FILTER_VALIDATE_EMAIL) ? t('Bütün sahələri düzgün doldurun') : self::human('anket',5);
            if (!$err) { DB::ins('messages',['kind'=>'anket','name'=>$n,'email'=>$m,'data'=>json_encode(array_filter($d,'strlen'),JSON_UNESCAPED_UNICODE),'ip'=>ip()]); self::notify('Anket: '.$n,implode("\n",array_map(fn($k,$v)=>"$k: $v",array_keys($d),$d)),$m); $ok = true; } }
        return self::out('survey',['err'=>$err,'ok'=>$ok,'cap'=>$ok ? '' : self::captcha(),'files'=>DB::all('SELECT id,name FROM files WHERE name LIKE "%anket%.docx" OR name LIKE "Survey%.docx" ORDER BY id')],t('Müəllif anketi'),['route'=>'anket']);
    }
}
