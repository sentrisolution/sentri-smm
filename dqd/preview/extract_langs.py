import re,json
s=open('/home/user/sentri-smm/dqd/preview/extract_meta.py').read(); exec(s[:s.index("out=[]\nfor iss")])
D=json.load(open('../data.json')); by={a['id']:a for a in D['arts']}; n={}
for iss,v in d.items():
  full=open(src[iss]+'.txt').read().split('\f')
  for a in v:
    A=by[f"{iss}-{a['r'][0]}"]; A['tr']={}
    for pg in full[a['pdfpage']-1:a['pdfpage']-1+a['n']]:
      for lang,h in(('ru',r'(Резюме|РЕЗЮМЕ|Аннотация|АННОТАЦИЯ)'),('tr',r'(Özet|ÖZET)'),('en',r'(Abstract|ABSTRACT|Summary)')):
        if lang==A['lang'] or lang in A['tr'] or (lang=='en' and A['en'] and A['en']['abs']): continue
        L=[l for l in pg.split('\n') if not HDR.match(l) and 'ISSN' not in l and not re.match(r'^\s*\d+\s*$',l)]; p='\n'.join(L)
        m=re.search(r'^\s*'+h+r'\s*[:.]?\s*$',p,re.M)
        if not m: continue
        hd=[]; 
        for l in reversed(p[:m.start()].rstrip().split('\n')):
          if re.search(r'@|orcid|mail\.',l,re.I) or re.search(KW,l) or (not l.strip() and hd): break
          if l.strip(): hd.insert(0,l.strip())
          if len(hd)>5: break
        rest=p[m.end():]; k=re.search(KW+r'\s*:?',rest); ab=clean(rest[:k.start()] if k else rest); kw=clean(re.split(r'\n\s*\n|\n\s*(?:Giriş|Introduction|Введение)',rest[k.end():].lstrip())[0]) if k else ''
        A['tr'][lang]=dict(t=' '.join(hd),abs=ab,kw=[x.strip(' .') for x in re.split('[,;]',kw) if x.strip(' .')] if len(kw)<260 else [])
        print(A['id'],lang,'|',' '.join(hd)[:150],'|',len(ab),len(kw))
t=open('a.txt').read(); bo=t[t.index('Founder and Editor-in-Chief'):]; bo=bo[:bo.index('Dədə Qorqud Dünyası Beynəlxalq')]; B=[];g=None
for l in bo.split('\n'):
  l=re.sub(r'\s+',' ',l).strip()
  if l in('Founder and Editor-in-Chief','Editor','Editorial Assistants','Language Editors','Section Editors','EDITORIAL BOARD'): g=dict(g='Editorial board' if l.isupper() else l,m=[]);B.append(g)
  elif 'orcid' in l: g['m'][-1]['o']=l.split('org/')[1]
  elif re.match(r'^[^@+]+,.*/',l): nn,r=l.split(',',1);a,c=r.rsplit('/',1);g['m'].append(dict(n=nn.strip(),a=a.strip(),c=c.strip()))
D['boardEn']=B; print([len(x['m']) for x in B]); json.dump(D,open('../data3.json','w'),ensure_ascii=False)
