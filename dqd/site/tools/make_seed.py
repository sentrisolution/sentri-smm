"""Köhnə WordPress məzmunundan quraşdırma paketi: seed/seed.json + seed/files/.
İstifadə: python3 tools/make_seed.py <yığılmış-məzmun-qovluğu>   (data.json, posts-1.json, pages-1.json, media-*.json, orig/, ap/)"""
import sys,json,re,html,glob,os,shutil,base64,urllib.parse as up
from concurrent.futures import ThreadPoolExecutor
from html.parser import HTMLParser
from PIL import Image,ImageOps
W=sys.argv[1].rstrip('/'); H=os.path.join(os.path.dirname(os.path.abspath(__file__)),'..','seed'); F=H+'/files'; U='https://dqd.az/wp-content/uploads/'
L=lambda n:json.load(open(f'{W}/{n}')); D=L('data.json'); P={x['id']:x for x in L('posts-1.json')}; PG={x['id']:x for x in L('pages-1.json')}
M=[x for f in sorted(glob.glob(W+'/media-*.json')) for x in json.load(open(f))]
for d in('img','art','cover','ui'): shutil.rmtree(f'{F}/{d}',ignore_errors=True); os.makedirs(f'{F}/{d}')
files={}   # açar -> {path, name, src}
def add(k,path=None,name=None,src=None,alias=None): files[k]=dict(path=path,name=name,src=src,alias=alias or [])
# ---- şəkillər
imgs=[x for x in M if x['mime_type'].startswith('image')]
def conv(x):
    im=ImageOps.exif_transpose(Image.open(f"{W}/orig/{x['id']}")); im=im.convert('RGBA' if 'A' in im.getbands() else 'RGB'); im.thumbnail((1400,1400),Image.LANCZOS); im.save(f"{F}/img/{x['id']}.webp",'WEBP',quality=74,method=5)
with ThreadPoolExecutor(4) as ex: list(ex.map(conv,imgs))
norm=lambda u:re.sub(r'(-\d+x\d+|-scaled)(?=\.\w+$)','',up.unquote(u).split('?')[0])
byurl={}
for x in imgs:
    k=f"img{x['id']}"; n=up.unquote(x['source_url']).split('/')[-1]; add(k,f"img/{x['id']}.webp",re.sub(r'\.\w+$','.webp',n),None,[up.unquote(x['source_url'])]); byurl[norm(x['source_url'])]=k
# ---- PDF və sənədlər: quraşdırmadan sonra köhnə saytdan (və ya diskdən) köçürülür
def fetch(k,url,name=None,alias=()): url=up.unquote(url); add(k,None,name or url.split('/')[-1],url,[url,*alias]); byurl[url]=k
for i in D['issues']: fetch('issue'+i['id'],i['pdf'],f"DQD-{i['id']}.pdf")
for n,s in enumerate(D['special']): fetch(f'special{n}',s['pdf'])
A=lambda k,*u:files[k]['alias'].extend(U+x for x in u)
A('issue8-1','2026/06/Dədə-Qorqud-dunyasi-8.1.pdf','2026/06/DQ-8.1-.pdf'); A('issue6-8','2025/02/Dede-Qorqud-jurnali-8-ci-say.pdf','2025/02/Dede-Qorqud-jurnali-6.8-sayt-ucun.pdf')
A('issue7-1','2025/11/DQ-7.1.pdf','2025/11/DQ-7.1-1.pdf'); A('issue7-2','2025/12/Dede-Qorqud-dunyasi-7.2.pdf','2025/12/Dede-Qorqud-dunyasi.pdf'); A('issuen3','2026/04/3.pdf')
A('special0',*[f'2025/02/beynəlxalq-Dədə-Qorqud-1325-konfransi{x}.pdf' for x in('','-1','-3-1')],'2025/02/Beynəlxalq-Dədə-Qorqud-1325-konfransi.pdf','2025/03/Beynəlxalq-Dədə-Qorqud-1325-konfransi.pdf','2025/02/beynəlxalq-Dədə-Qorqud-1325-konfransin-dərgisi-2-1.pdf')
base=lambda u:re.sub(r'-\d$','',up.unquote(u).split('/')[-1][:-4])
certs=[]
for n,(nm,u) in enumerate(D['certs']): fetch(f'cert{n}',u); certs.append(dict(t=nm,file=f'cert{n}'))
cb={base(c[1]):f'cert{n}' for n,c in enumerate(D['certs'])}; cb.update({'Sevinc-Nuriyeva-Məmmədova':cb.get('Sevinc-Nuriyeva'),'Гилазова-Гузалия-Сайфулловна':cb.get('Гилазова-Гузалия')})
known={a for f in files.values() for a in f['alias']}; rest=[]
for x in M:
    u=up.unquote(x['source_url'])
    if x['mime_type'].startswith('image') or u in known: continue
    k=cb.get(base(u))
    if k: files[k]['alias'].append(u)
    else: fetch(f"doc{x['id']}",u); rest.append(u)
print('ayrıca sənədlər:',rest)
# ---- HTML təmizləmə
byurl.update({a:k for k,f in files.items() for a in f['alias']})
OK={'p','strong','em','ul','ol','li','h2','h3','h4','a','br','table','tbody','thead','tr','td','th','blockquote','sup','sub','u'}; AL={'b':'strong','i':'em','h1':'h2','h5':'h4','h6':'h4','div':'p'}; miss=set()
class C(HTMLParser):
    def __init__(s): super().__init__(convert_charrefs=True); s.o=[]; s.skip=0; s.a=[]
    def handle_starttag(s,t,at):
        at=dict(at); t=AL.get(t,t)
        if t in('script','style','form','noscript','iframe'): s.skip+=t!='iframe'; return
        if s.skip: return
        if t=='img':
            k=byurl.get(norm(at.get('src','')))
            if at.get('src','').startswith('data:image/'):
                import hashlib,io; raw=base64.b64decode(at['src'].split(',')[1]+'==='); k='inl'+hashlib.md5(raw).hexdigest()[:8]; im=Image.open(io.BytesIO(raw)).convert('RGB'); im.thumbnail((1400,1400)); im.save(f'{F}/img/{k}.webp','WEBP',quality=74); add(k,f'img/{k}.webp',k+'.webp')
            if k: s.o.append(f'<img src="{{{{{k}}}}}" alt="">')
            else: miss.add(at.get('src','')[:120])
        elif t=='a':
            h=up.unquote(at.get('href','')); k=byurl.get(h) or byurl.get(norm(h)); ok=h.startswith(('http','mailto:','/')) and not re.search(r'\.(jpe?g|png|webp)$',h,re.I)
            if h and 'uploads' in h and not k: miss.add(h)
            s.a.append(ok); s.o.append(f'<a href="{html.escape("{{"+k+"}}" if k else h)}">' if ok else '')
        elif t in OK: s.o.append(f'<{t}>')
    def handle_endtag(s,t):
        t=AL.get(t,t)
        if t in('script','style','form','noscript'): s.skip=max(0,s.skip-1); return
        if s.skip or t in('img','br'): return
        if t=='a': s.o.append('</a>' if s.a and s.a.pop() else ''); return
        if t in OK: s.o.append(f'</{t}>')
    def handle_data(s,d):
        if not s.skip: s.o.append(html.escape(d.replace('\xad','').replace('\xa0',' '),quote=False))
def clean(h):
    c=C(); c.feed(h); x=re.sub(r'[ \t\r\n]+',' ',''.join(c.o))
    for _ in range(5):
        x=re.sub(r'<(strong|em|u|p|h2|h3|h4|li|a|sup|sub)(?: [^>]*)?>\s*(?:<br>\s*)*</\1>',' ',x); x=re.sub(r'</(strong|em|u)>(\s*)<\1>',r'\2',x)
    x=re.sub(r'\s+',' ',x); x=re.sub(r'<p>\s*(<p>)+','<p>',x); x=re.sub(r'(</p>\s*)+</p>','</p>',x); x=re.sub(r'<(strong|em|u)>\s*((?:<img[^>]*>\s*)+)</\1>',r'\2',x)
    # ardıcıl şəkillər qalereya olur
    x=re.sub(r'<p>\s*((?:<img[^>]*>\s*(?:<br>)?\s*)+)</p>',lambda m:re.sub('<br>','',m[1]),x); x=re.sub(r'(<img[^>]*>)((?:\s*\1)+)',r'\1',x)
    def gal(m): s=list(dict.fromkeys(re.findall(r'<img[^>]*>',m[0]))); return f'<div class="gal">{"".join(s)}</div>' if len(s)>1 else f'<p>{s[0]}</p>'
    x=re.sub(r'(?:<img[^>]*>\s*){1,}(?=<(?!img|/p|/li|/td)|$)',gal,x)
    return re.sub(r'\s*(</?(?:p|ul|ol|li|h\d|table|tbody|tr|td|div)[^>]*>)\s*',r'\1',x).replace('<p><div','<div').replace('</div></p>','</div>').replace('</p>','</p>\n').strip()
ti=lambda x:re.sub(r'\s+',' ',html.unescape(re.sub('<[^>]+>','',x['title']['rendered']))).strip()
# ---- yazılar
posts=[]
for p in D['posts']:
    x=P[p['id']]; fm=x['featured_media']; posts.append(dict(id=p['id'],type=p['ty'],date=p['d'],t=ti(x),body=clean(x['content']['rendered']),img=f'img{fm}' if f'img{fm}' in files else None,featured=p['id'] in(2114,),old=up.unquote(x['link'])))
# ---- məqalələr
FULL={'6-9-44':1915,'6-9-54':1912,'6-9-21':1909,'6-9-29':1906,'6-9-49':1903,'6-9-8':1899,'6-9-14':1896,'6-9-37':1893,'6-9-60':1890,'6-8-34':1178,'6-8-5':1107,'6-8-29':1,'6-8-24':191,'6-8-20':150}
def full(i):
    h=clean(P[i]['content']['rendered'])
    if i in(191,150): # mövzunun nümunə (lorem) mətni yazının sonunda qalıb
        ps=re.findall(r'<(?:p|ul|ol|h\d|div|blockquote|table).*?</(?:p|ul|ol|h\d|div|blockquote|table)>',h,re.S); bad=re.compile(r'hashtag|kale chips|craft beer|tilde|lorem|hoodie|Brooklyn|selvage|gluten|hella|mustache|artisan|vegan|umami|tote bag|YOLO|VHS|beard|raw denim|typewriter|Bushwick|Pinterest|ennui|biodiesel',re.I)
        n=len(ps); ps=[z for z in ps if not bad.search(z)]; print(i,'nümunə abzas silindi:',n-len(ps)); h='\n'.join(ps)
    return h
arts=[]
for a in D['arts']:
    shutil.copy(f"{W}/ap/{a['id']}.pdf",f"{F}/art/{a['id']}.pdf"); k='art'+a['id']; add(k,f"art/{a['id']}.pdf",f"DQD-{a['id']}.pdf")
    open(f"{F}/art/{a['id']}.webp",'wb').write(base64.b64decode(a['thumb'].split(',')[1])); add('th'+a['id'],f"art/{a['id']}.webp",a['id']+'.webp')
    tr={l:dict(t=x['t'],abs=x.get('abs',''),kw=x.get('kw',[])) for l,x in a['tr'].items()}; tr[a['lang']]=dict(t=a['t'],abs=a['abs'],kw=a['kw'])
    if a['id'] in FULL: tr[a['lang']]['body']=full(FULL[a['id']])
    d=re.search(r'(\d\d)\.(\d\d)\.(\d{4})',a['hist']); arts.append(dict(id=a['id'],issue=a['iss'],p=[int(a['id'].split('-')[2]),0] if 0 else a['p'],lang=a['lang'],doi=a['doi'],received=f'{d[3]}-{d[2]}-{d[1]}' if d else None,refs=a['refs'],au=a['au'],tr=tr,pdf=k,thumb='th'+a['id'],old=[up.unquote(P[FULL[a['id']]]['link'])] if a['id'] in FULL else []))
next(a for a in arts if a['id']=='6-8-5')['old'].append(up.unquote(P[1523]['link']))
uri=lambda k,fn,s:(open(f'{F}/{fn}','wb').write(base64.b64decode(s.split(',')[1])),add(k,fn,fn.split('/')[-1]))
for k,s in D['covers'].items(): uri('cover'+k,f'cover/{k}.webp',s)
for k,s in D['img'].items(): uri('ui_'+k,f"ui/{k}.{'png' if k=='logo' else 'webp'}",s)
issues=[dict(id=i['id'],c=i['c'],s=i['s'],y=i['y'],pages=i['pages'],label=i['label'],cover='cover'+i['cover'],pdf='issue'+i['id']) for i in D['issues']]
ank=[k for k,f in files.items() if f['name'].endswith('.docx')]
seed=dict(files=files,issues=issues,arts=arts,posts=posts,certs=certs,special=[dict(t=s['t'],y=s['y'],pages=s['pages'],file=f'special{n}') for n,s in enumerate(D['special'])],
  board=[dict(az=a,en=b) for a,b in zip(D['board'],D['boardEn'])],about=clean(P[1512]['content']['rendered']),rules=clean(P[2118]['content']['rendered']),anketfiles=ank,
  pages_old={str(i):up.unquote(x['link']) for i,x in PG.items()},posts_old={str(i):up.unquote(x['link']) for i,x in P.items()})
json.dump(seed,open(H+'/seed.json','w'),ensure_ascii=False,indent=0,separators=(',',':'))
print(len(files),'fayl;',len(posts),'yazı;',len(arts),'məqalə; tapılmayan:',miss)
