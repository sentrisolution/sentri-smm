"""data3.json (extract_langs.py) -> data.json: hər məqalədə tr={dil:{t,abs,kw}}. İstifadə: python3 merge_langs.py <qovluq>"""
import json,sys
W=sys.argv[1]; D=json.load(open(W+'/data3.json'))
# tam BÖYÜK hərfli başlıqların adi yazılışı
C={'6-9-29en':'Punctuation in written communication','6-8-7ru':'Его деяния – есть зерцало','6-8-7en':'Work is a his mirror','6-8-15en':'“Allah hofu: superstitions and truths”','6-8-15ru':'“Аллах хофу: суеверия и истины”',
'6-8-20en':"Folklore motives in Azerbaijan children's literature (Based on minor genres of oral folk literature)",'6-8-20ru':'Фольклорные мотивы в детской литературе Азербайджана (На основе малых жанров устной народной литературы)',
'6-8-24ru':'Функциональная семантика образа Тепегёза и мировой эпос','6-8-24en':'Functional semantics of the image of Tapagöz and world epic','6-8-29ru':'Поэтические фигуры в «Китаби-Деде Горгуд»','6-8-29en':'Poetic figures in “Kitabi-Dede Gorgud”',
'6-8-34ru':'Сравнительное исследование сказания Песнь о том, как Басат убил Тепегёза в мировой литературе','6-8-34en':'A comparative study of the chapter How Basat killed Tepegoz in world literature','6-8-38en':'Political culture: systematic review of types and components',
'6-8-46ru':'Литературный герой: личность и историческая реальность (По сюжетам романов Али Кафкасяли)','6-8-46en':'The literary hero: personality and historical reality (Based on the novels by Ali Kafkasiali)',
'6-8-51ru':'Образ учителя в художественной прозе Исмаила Шихлы в рамках национально-исторической среды','6-8-51en':'The image of the teacher in the artistic prose of Ismail Shikhli within the framework of the national-historical environment',
'6-8-56ru':'Карабахские воспоминания на основе повести Эльчина Эфендиева «Байрактар»','6-8-56en':'Karabakh memories based on the story of Elchin Efendiev «Bayraktar»'}
n={'en':0,'ru':0,'tr':0}
for a in D['arts']:
    tr=a.pop('tr',{}); en=a.pop('en',None)
    if en: tr['en']={**en,**({} if en['abs'] else {k:v for k,v in tr.get('en',{}).items() if k!='t'})}
    for l,x in tr.items():
        x['t']=C.get(a['id']+l,x['t'])
        if len(x['abs'])<300 or x['abs'].rstrip()[-1:] not in '.!?…”"»': x['abs']=''   # yarımçıq çıxarılmış xülasə göstərilmir
    a['tr']=tr
    for l in n: n[l]+= l in tr or a['lang']==l
json.dump(D,open(W+'/data.json','w'),ensure_ascii=False); print(n,[ (a['id'],l) for a in D['arts'] for l,x in a['tr'].items() if not x['abs']])
