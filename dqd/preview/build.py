"""data.json + src/ -> index.html. İstifadə: python3 build.py <yığılmış-məzmun-qovluğu>"""
import sys,json,glob,base64,os
W=sys.argv[1]; H=os.path.dirname(os.path.abspath(__file__)); D=json.load(open(W+"/data.json"))
def font(p): return 'data:font/woff2;base64,'+base64.b64encode(open(p,'rb').read()).decode()
F=W+'/../fonts/'; css=''
for fam,pk,fs in(('Comm','commissioner',('latin-ext-flar','latin-flar','cyrillic-flar')),('Lit','literata',('latin-ext-wght','latin-wght','cyrillic-wght'))):
    for f in fs:
        r={'latin-ext':'U+0100-02BA,U+1E00-1E9F,U+20A0-20C0','latin':'U+0000-00FF,U+0131,U+02BB-02DC,U+2000-206F,U+2116,U+2190-2193,U+2212','cyrillic':'U+0301,U+0400-045F,U+0490-0491'}[f.rsplit('-',1)[0]]
        css+=f"@font-face{{font-family:{fam};font-weight:200 900;font-display:swap;src:url({font(glob.glob(F+f'fontsource-variable-{pk}-*/package/files/{pk}-{f}-normal.woff2')[0])});unicode-range:{r}}}\n"
S=lambda n:open(f'{H}/src/{n}').read()
out=S('index.html').replace('/*FONTS*/',css).replace('/*CSS*/',S('style.css')).replace('/*DATA*/','const D='+json.dumps(D,ensure_ascii=False).replace('</','<\\/')+';').replace('/*JS*/',S('i18n.js')+'\n'+S('site.js')+'\n'+S('admin.js'))
open(H+'/index.html','w').write(out); print(len(out)//1024,'KB')
