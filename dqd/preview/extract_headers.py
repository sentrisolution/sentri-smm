import re,json,sys
src={'8-1':'a','7-2':'b','7-1':'c','6-9':'d','6-8':'e'}
out={}
for k,f in src.items():
  pages=open(f+'.txt').read().split('\f'); arts={}
  for i,p in enumerate(pages):
    m=re.search(r'Sayı:?\s*\d+\s*/\s*(\d+)\s*-\s*(\d+)',p[:500])
    if not m: continue
    r=(int(m[1]),int(m[2])); arts.setdefault(r,[]).append((i+1,p))
  out[k]=[]
  for r,ps in sorted(arts.items()):
    d=re.search(r'doi\.org/(\S+)',ps[0][1]); out[k].append(dict(r=r,pdfpage=ps[0][0],n=len(ps),doi=d and d[1],first=ps[0][1],second=ps[1][1] if len(ps)>1 else ''))
json.dump(out,open('arts.json','w'),ensure_ascii=False)
for k,v in out.items():
  print('=====',k,len(v))
  for a in v:
    ls=[l.strip() for l in a['first'].split('\n') if l.strip()]
    ls=[l for l in ls if not re.match(r'(Dədə Qorqud Dünyası Bey|The World Of|DOI)',l)]
    j=next((i for i,l in enumerate(ls) if re.match(r'(Xülasə|Abstract|Резюме|Özet|Аннот|Açar)',l)),12)
    print(a['r'],a['pdfpage'],a['n'],a['doi'],'|',' / '.join(ls[:min(j,14)])[:420])
