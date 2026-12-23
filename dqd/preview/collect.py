"""dqd.az ictimai məzmunundan önizləmə üçün data.json + şəkillər yığır, sonra tək HTML fayl yaradır.
İstifadə: python3 build.py <yığılmış-məzmun-qovluğu>"""
import sys,json,re,html,glob,base64,io,os,subprocess
from PIL import Image,ImageOps
W=sys.argv[1]; H=os.path.dirname(os.path.abspath(__file__)); U='https://dqd.az/wp-content/uploads/'
def b64(im,w,q):
    im=ImageOps.exif_transpose(im).convert('RGB')
    if im.width>w: im=im.resize((w,round(im.height*w/im.width)),Image.LANCZOS)
    b=io.BytesIO(); im.save(b,'WEBP',quality=q,method=6); return 'data:image/webp;base64,'+base64.b64encode(b.getvalue()).decode()
def openi(p): return Image.open(p)
def paras(s):
    s=re.sub(r'<(script|style|form|noscript).*?</\1>','',s,flags=re.S)
    s=re.sub(r'</(p|div|h\d|li|tr|blockquote|figure)>|<br\s*/?>','\n',s); s=html.unescape(re.sub(r'<[^>]+>','',s)).replace('\xad','').replace('\xa0',' ')
    return [re.sub(r'\s+',' ',x).strip() for x in s.split('\n') if len(x.strip())>1]
# ---- məqalələr
T={ '8-1-31':'Seyid Əzim Şirvaninin pedaqoji görüşləri: Elmdən başqa nə varsa, hamısı qüssə və kədərdir...',
# köhnə saylarda başlıqlar tam BÖYÜK hərflədir; yalnız yazılışı normallaşdırılıb
'7-1-9':'“Dədə Qorqud” dastanlarında oğuz səlcuq izləri','7-1-20':'“Kitabi-Dədə Qorqud” eposunun “repressiyası” və dastanın “yasaq” dövrü',
'7-1-28':'Toplumsal baskılar karşısında kadınlarda dil kullanım alışkanlıkları ve sessiz direniş','7-1-34':'Философско-мистические основы тариката Ходжагон',
'7-1-41':'Füzuli ədəbi-pedaqoji irsində sağlam yaşam tərzi düşüncələri','7-1-52':'Professor Qara Namazovun ömür yoluna elmi-publisistik baxış',
'7-1-57':'Совершенствование методики развития прагматических компетенций будущих учителей английского языка с помощью медиаматериалов',
'7-1-64':'“Kitabi-Dədə Qorqud” dastanında Naxçıvan toponimləri','7-1-70':'Əlfi Qasımovun mənsur şeirləri','7-1-75':'Heydər Əliyev və Azərbaycan folkloru',
'7-1-79':'Addım-addım müstəqilliyə doğru','7-1-84':'“Kitabi-Dədə Qorqud” eposunda sosial-siyasi motivlər','6-9-8':'El və elm fədaisi',
'6-9-14':'“Kitabi-Dədə Qorqud” dastanı dünya tədqiqatlarında','6-9-21':'“Koroğlu” eposunda musiqi zəfər amili kimi','6-9-29':'Yazılı kommunikasiyada durğu işarələri',
'6-9-37':'Türk dillərində əvəzlik kateqoriyası və onun adlandırılması','6-9-44':'Türk dillərində dil və mədəniyyətin qarşılıqlı əlaqəsi',
'6-9-49':'Azərbaycan-türk dil əlaqələri: “Kitabi-Dədə Qorqud”un lüğəvi mirası','6-9-54':'Gözəlliyin kontrastları: çirkinliyin estetikası','6-9-60':'Qadın bəşəriyyətin anasıdır',
'6-8-5':'“Dədə Qorqud” elmi-tədqiqat laboratoriyasının 25 illik fəaliyyəti','6-8-7':'Ayinəsi işdir kişinin','6-8-15':'“Allah xofu: inanclar və həqiqətlər”',
'6-8-20':'Azərbaycan uşaq ədəbiyyatında folklor motivləri (Şifahi xalq ədəbiyyatının kiçik janrları əsasında)','6-8-24':'Təpəgöz obrazının funksional semantikası və dünya eposu',
'6-8-29':'“Kitabi-Dədə Qorqud”da poetik fiqurlar','6-8-34':'Dünya ədəbiyyatında Basatın Təpəgözü öldürdüyü boyun müqayisəli təhlili',
'6-8-38':'Политическая культура: систематический обзор типов и компонентов','6-8-46':'Ədəbi qəhrəman: şəxsiyyət və tarixi gerçəklik (Ali Kafkasyalının romanları əsasında)',
'6-8-51':'İsmayıl Şıxlı bədii nəsrində müəllim obrazı milli-tarixi mühit çərçivəsində','6-8-56':'Elçin Əfəndiyevin “Bayraqdar” povesti əsasında Qarabağ xatirələri'}
PDF={'8-1':('2026/06/DQ-8.1-1.pdf','DQ-8.1-1'),'7-2':('2025/12/DQD-7.2.pdf','DQD-7.2'),'7-1':('2025/12/DQD-7.1.pdf','DQD-7.1'),'6-9':('2025/06/dedekorkud_umumi_.pdf','dedekorkud_umumi_'),'6-8':('2025/02/Dede-Qorqud-jurnali-6.8-sayt-ucun.pdf','Dede-Qorqud-jurnali-6.8-sayt-ucun')}
arts=[]
for o in json.load(open(W+'/pdf/meta.json')):
    en=o.get('en') or {}
    if not re.match('abstract',en.get('h') or '',re.I): en={}
    lang='ru' if o['h'].startswith('Рез') else 'tr' if o['h'].startswith('Öz') else 'az'
    et=en.get('t','')
    if et.isupper(): et=et.capitalize()
    et=re.sub(r'\b(korkut|korkud|koroghlu|dede|turkic|turkish)\b',lambda m:m[0].title(),et) if en.get('t','').isupper() else et
    tmp=f"/tmp/_pg"; subprocess.run(['pdftoppm','-r','75','-f',str(o['pdfpage']),'-l',str(o['pdfpage']),'-png','-singlefile',f"{W}/pdf/{PDF[o['iss']][1]}.pdf",tmp],check=True,stderr=subprocess.DEVNULL)
    for a in o['au']:
        a['aff']=[x for x in a['aff'] if not re.match(r'https',x)]
        if a['orcid'] and not re.match(r'^\d{4}-\d{4}-\d{4}-\d{3}[\dX]$',a['orcid']): a['orcid']=None
    o['kw']=re.sub(r'\s+Adila Mammadli.*','',o['kw'])
    arts.append(dict(id=o['id'],iss=o['iss'],p=o['p'],lang=lang,doi=o['doi'],t=T.get(o['id'],o['t']),abs=o['abs'],kw=[k.strip(' .') for k in re.split('[,;]',re.sub(r'^\s*\w{0,3}\s*:\s*','',o['kw'])) if k.strip(' .')] if len(o['kw'])<260 else [],
      en=dict(t=et,abs=en['abs'] if len(en['abs'])>300 else '',kw=[k.strip(' .') for k in re.split('[,;]',en['kw']) if k.strip(' .')] if len(en['kw'])<260 else []) if en else None,
      au=o['au'],refs=o['refs'],hist=(o.get('hist') or ''),pdf=U+PDF[o['iss']][0]+f"#page={o['pdfpage']}",thumb=b64(openi(tmp+'.png'),560,42),st='pub'))
# ---- saylar
cov=lambda f:b64(openi(f'{W}/pdf/{f}.png'),420,72)
for f,n in(('5','A'),('8','B'),('dedekorkud_umumi_','C'),('DQ-8.1-1','D')): subprocess.run(['pdftoppm','-r','70','-f','1','-l','1','-png','-singlefile',f'{W}/pdf/{f}.pdf',f'{W}/pdf/cv{n}'],check=True,stderr=subprocess.DEVNULL)
covers={n:cov('cv'+n) for n in 'ABCD'}
I=lambda id,c,s,y,cv,pg,f,lab=None:dict(id=id,j='dqd',c=c,s=s,y=y,cover=cv,pages=pg,pdf=U+f,label=lab,st='pub')
issues=[I('8-1',8,1,2026,'D',77,PDF['8-1'][0]),I('7-2',7,2,2025,'D',66,PDF['7-2'][0]),I('7-1',7,1,2025,'D',98,PDF['7-1'][0]),I('6-9',6,9,2024,'C',73,PDF['6-9'][0]),I('6-8',6,8,2024,'B',63,'2025/02/8.pdf'),
 I('n7',None,None,2023,'A',88,'2025/02/7.pdf','№1(7)'),I('n6',None,None,2023,'A',208,'2025/02/6.pdf','№1(6)'),I('n5',None,None,2022,'A',130,'2025/02/5.pdf','№1(5)'),I('n4',None,None,2022,'A',146,'2025/02/4.pdf','№1(4)'),I('n3',None,None,2021,'A',170,'2025/02/3.pdf','№1(3)')]
special=[dict(t='“Dədə Qorqud”-1325. I Beynəlxalq elmi konfrans materialları',y=2024,pages=273,pdf=U+'2025/02/beynəlxalq-Dədə-Qorqud-1325konfransi.pdf'),dict(t='“Dədə Qorqud dünyası”, I kitab',y=2010,pages=190,pdf=U+'2025/02/KDQ-1.pdf')]
# ---- yazılar
cats={x['id']:x['name'] for x in json.load(open(W+'/categories-1.json'))}; media={}
for f in glob.glob(W+'/media-*.json'):
    for x in json.load(open(f)): media[x['id']]=x['source_url']
SKIP={1919,1837,2118,191,150,1178,1,1107,1523,1512}; posts=[]
os.makedirs(W+'/feat',exist_ok=True)
for x in json.load(open(W+'/posts-1.json')):
    c=cats[x['categories'][0]]
    if x['id'] in SKIP or c in('Meqalearxivi','Manşet'): continue
    ty={'Xəbərlər':'xeber','Məqalələr':'xeber','Elanlar':'elan','Kitablar':'kitab','Köşə Yazıları':'kose'}[c]
    im=''; mu=media.get(x['featured_media'])
    if mu:
        p=f"{W}/feat/{x['id']}"
        if not os.path.exists(p): subprocess.run(['curl','-sSL','-m','60',mu,'-o',p],check=True)
        im=b64(openi(p),900 if x['id'] in(2114,2145,2141) else 560,58)
    posts.append(dict(id=x['id'],ty=ty,d=x['date'][:10],t=re.sub(r'\s+',' ',html.unescape(re.sub('<[^>]+>','',x['title']['rendered']))).strip(),b=paras(x['content']['rendered']),img=im,old=x['link'],st='pub'))
wp={x['id']:x for x in json.load(open(W+'/posts-1.json'))}; pg={x['id']:x for x in json.load(open(W+'/pages-1.json'))}
certs=[[html.unescape(re.sub('<[^>]+>','',b)).strip(),a] for a,b in re.findall(r'<a[^>]*href="([^"]+)"[^>]*>(.*?)</a>',pg[1038]['content']['rendered'],re.S) if re.sub('<[^>]+>','',b).strip()]
# ---- redaksiya
tx=open(W+'/pdf/a.txt').read(); bo=tx[tx.index('Təsisçi və baş redaktor'):tx.index('Founder and Editor-in-Chief')]; board=[];g=None
for l in bo.split('\n'):
    l=re.sub(r'\s+',' ',l).strip()
    if not l: continue
    if l in('Təsisçi və baş redaktor','Redaktor','Redaktor köməkçiləri','Dillər üzrə redaktorlar','Elmi sahələr üzrə redaktorlar','REDAKSİYA HEYƏTİ'): g=dict(g='Redaksiya heyəti' if l.isupper() else l,m=[]); board.append(g)
    elif 'orcid' in l: g['m'][-1]['o']=l.split('org/')[1]
    elif re.match(r'^[^@+]+,.*/',l): n,r=l.split(',',1); a,c=r.rsplit('/',1); g['m'].append(dict(n=n.strip(),a=a.strip(),c=c.strip()))
im=lambda f,w,q,box=None:b64((lambda i:i.crop((box[0]*i.width,box[1]*i.height,box[2]*i.width,box[3]*i.height)) if box else i)(openi(f'{W}/img/{f}').convert('RGB')),w,q)
tex=openi(f'{W}/pdf/cvD.png').convert('L'); subprocess.run(['pdftoppm','-r','110','-f','1','-l','1','-png','-singlefile',f'{W}/pdf/DQ-8.1-1.pdf',f'{W}/pdf/tex'],check=True,stderr=subprocess.DEVNULL)
t=openi(f'{W}/pdf/tex.png').convert('L'); t=ImageOps.autocontrast(t.crop((0,int(t.height*.61),t.width,int(t.height*.83))),cutoff=1)
lg=openi(f'{W}/img/logo.png').convert('RGBA'); lg=lg.crop(lg.getbbox()); bb=io.BytesIO(); lg.save(bb,'PNG')
D=dict(arts=arts,issues=issues,special=special,covers=covers,posts=posts,certs=certs,board=board,rules=paras(wp[2118]['content']['rendered']),about=paras(wp[1512]['content']['rendered']),
 img=dict(ozan=im('art1.jpg',978,70,(0.01,0.0,0.985,0.80)),deniz=im('art3.jpg',1031,66),basat=im('art2.jpg',800,64,(0.0,0.0,0.99,.87)),drez=im('drez.jpg',474,72,(0,0,.94,.96)),tex=b64(t,900,45),logo='data:image/png;base64,'+base64.b64encode(bb.getvalue()).decode()))
json.dump(D,open(W+'/data.json','w'),ensure_ascii=False)
