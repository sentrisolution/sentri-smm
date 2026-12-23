import re,json
d=json.load(open('arts.json')); 
HDR=re.compile(r'^\s*(Dədə Qorqud Dünyası|DƏDƏ QORQUD DÜNYASI|The World Of Dede|THE WORLD OF|WORLD OF DEDE|DOI|https?://doi)',re.I)
ABS=r'(Xülasə|XÜLASƏ|Abstract|ABSTRACT|Резюме|РЕЗЮМЕ|Аннотация|АННОТАЦИЯ|Özet|ÖZET|ÖZ|Summary)'
KW=r'(Açar sözlər|AÇAR SÖZLƏR|Keywords?|Key words|KEYWORDS|Ключевые слова|Anahtar (?:k|K)elimeler)'
src={'8-1':'a','7-2':'b','7-1':'c','6-9':'d','6-8':'e'}
def clean(t):
  t=re.sub(r'(\w)[-\u00ad]\n\s*(?=[a-zəğıöüşçа-я])',r'\1',t); return re.sub(r'\s+',' ',t).strip()
def head(ls):
  k=max([i for i,l in enumerate(ls) if re.search(r'@|orcid|mail\.(com|ru)',l,re.I)],default=None)
  if k is None: k=1
  au=[];blk=[]
  for i,l in enumerate(ls[:k+1]):
    idl=re.search(r'@|orcid|mail\.(com|ru)',l,re.I)
    if blk and not idl and any(re.search(r'@|orcid|mail\.(com|ru)',b,re.I) for b in blk): au.append(blk);blk=[]
    blk.append(l)
  if blk: au.append(blk)
  A=[]
  for b in au:
    t=' '.join(b); o=re.search(r'(\d{3,4}-\s?\d{4}-\d{4}-\d{3}[\dX])',t); e=next((re.sub(r'\s','',x) for x in b if '@' in x),None)
    A.append(dict(n=b[0].rstrip(','),aff=[x.rstrip(',') for x in b[1:] if not re.search(r'@|orcid|mail\.(com|ru)',x,re.I)],orcid=o and o[1].replace(' ',''),email=e))
  return A,' '.join(ls[k+1:])
def split(p):
  res=[]
  p='\n'.join(l for l in p.split('\n') if not HDR.match(l) and 'ISSN' not in l and not re.match(r'^\s*\d+\s*$',l))
  m=re.search(r'^\s*'+ABS+r'\s*[:.]?\s*$',p,re.M)
  if not m: 
    m=re.search(r'^\s*'+ABS+r'\b\s*[:.]?',p,re.M)
  if not m: return None
  h=[l.strip() for l in p[:m.start()].split('\n') if l.strip()]
  rest=p[m.end():]; k=re.search(KW+r'\s*:?',rest)
  ab=rest[:k.start()] if k else rest[:1500]; kw=''
  if k:
    kw=re.split(r'\n\s*\n|\n\s*(?:Giriş|Introduction|Введение)|\f',rest[k.end():].lstrip())[0]
  return h,clean(ab),clean(kw),m[1], (rest[k.end():] if k else '')
out=[]
for iss,v in d.items():
  full=open(src[iss]+'.txt').read().split('\f')
  for a in v:
    r=a['r']; s=split(a['first']); 
    if not s: s=([l.strip() for l in a['first'].split('\n') if l.strip() and not HDR.match(l) and 'ISSN' not in l][:9],'','','','')
    A,t=head(s[0]); o=dict(id=f"{iss}-{r[0]}",iss=iss,p=r,pdfpage=a['pdfpage'],doi=a['doi'],au=A,t=t,abs=s[1],kw=s[2],h=s[3])
    s2=split(a['second']) or split(a['first'][a['first'].find(s[2][-20:]) if s[2] else 0:])
    if s2:
      A2,t2=head(s2[0]) if s2[0] else ([], ''); o['en']=dict(t=t2,abs=s2[1],kw=s2[2],h=s2[3],au=[x['n'] for x in A2])
    body='\n'.join(x for x in full[a['pdfpage']-1:a['pdfpage']-1+a['n']])
    body='\n'.join(l for l in body.split('\n') if not HDR.match(l) and 'ISSN' not in l and not re.match(r'^\s*\d+\s*$',l))
    ms=list(re.finditer(r'^\s*(Ədəbiyyat(?: siyahısı)?|ƏDƏBİYYAT(?: SİYAHISI)?|References|REFERENCES|Литература|ЛИТЕРАТУРА|KAYNAKÇA|Kaynakça|Kaynaklar|Mənbələr)\s*:?\s*$',body,re.M))
    refs=[]
    if ms:
      x=body[ms[-1].end():]; x=re.split(r'(Daxil oldu|Received|Göndərilib|Məqalə tarixçəsi|Redaksiyaya)',x)[0]
      refs=[clean(q) for q in re.split(r'\n\s*(?=\d{1,2}\s*\.\s)',x) if len(clean(q))>15]
      refs=[re.sub(r'^\d{1,2}\s*\.\s*','',q) for q in refs]
      tail=re.search(r'(Daxil oldu|Received|Qəbul edildi)[^\n]*',body)
      o['hist']=tail and tail[0]
    o['refs']=refs; out.append(o)
json.dump(out,open('meta.json','w'),ensure_ascii=False,indent=1)
for o in out: print(o['id'],'|',o['t'][:110],'|',[x['n'] for x in o['au']],o['h'],len(o['abs']),len(o['kw']),'| EN',o.get('en',{}).get('h'),o.get('en',{}).get('t','')[:120],len(o.get('en',{}).get('abs','')),'refs',len(o['refs']),o.get('hist'))
