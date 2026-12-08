import json,re,sys
sys.path.insert(0,'.')
import posts_data as P
cm=json.load(open('credmap.json'))
arts=json.load(open('/home/user/sc/arts.json'))
import html
acap={}
for a in arts:
    fm=a['_embedded']['wp:featuredmedia'][0]
    cap=html.unescape(re.sub(r'<[^>]+>','',fm['caption']['rendered'])).strip()
    acap[fm['source_url'].split('/')[-1]]=cap.replace('Foto: ','')
def base(n): return re.sub(r'(-c)?(-\d+x\d+)?\.(jpg|png|webp)$','',n)
cb={base(k):v for k,v in cm.items()}
def credit(img):
    f=img.split('/')[-1]
    if f in acap: return acap[f]
    a,l=cb[base(f)]
    return f'{a} · {l} · Wikimedia Commons'
plan=[];n=0
dates=sorted(set(x[0] for x in P.M))
Md={x[0]:x for x in P.M};Ed={x[0]:x for x in P.E}
for d in dates:
    for hora,x in (('11:00',Md[d]),('19:00',Ed[d])):
        n+=1
        fecha,lab,tit,img,_,txt,link,tags=x
        t=f"{txt}\n\n👉 {link}\n\n📸 Foto: {credit(img)}\n\n{tags}"
        plan.append(dict(n=n,fecha=fecha,hora=hora,label=lab,title=tit,photo=img,texto=t))
json.dump(plan,open('plan.json','w'),ensure_ascii=False,indent=1)
with open('/mnt/project-files/santcugat-facebook/posts-29-dias.txt','w') as f:
    f.write('Publicaciones de Facebook para la página Santcugat.si\n58 publicaciones, del 9 de diciembre de 2026 al 6 de enero de 2027\n11:00 historia, qué visitar y tradiciones · 19:00 agenda de los próximos días\n\n')
    for p in plan: f.write(f"===== {p['n']:02d} · {p['fecha']} {p['hora']} · {p['label']}\n{p['texto']}\n\n")
print(n, max(len(p['texto']) for p in plan))
