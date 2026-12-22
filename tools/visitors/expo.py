import os,json,base64,struct,numpy as np
from playwright.sync_api import sync_playwright
exec(open('/tmp/lab/line.py').read().split("with sync_playwright")[0].replace('line.out.js','exp.out.js'))
P=[('bob','Female_Adult_05','f_idle_waiting_01',2,40),('slim','Male_Adult_08','m_idle_neutral_04',1,36),('long','Female_Adult_08','f_idle_neutral_05',1,30),('jacket','Male_Adult_03','m_idle_waiting_01',3,40),('coat','Female_Adult_15','f_idle_neutral_04',1,28)]
FPS=10; head=[]; blob=b''
def put(b):
    global blob
    while len(blob)%4: blob+=b'\0'
    o=len(blob); blob+=b; return o
with sync_playwright() as p:
    b=p.chromium.launch(executable_path='/usr/bin/google-chrome'); pg=b.new_page(); pg.on('pageerror',lambda e:print('ERR',str(e)[:300])); pg.route('**/*',h); pg.goto('https://t.test/')
    for nm,av,an,t0,sec in P:
        r=pg.evaluate("a=>exp(...a)",[f'av/{av}.fbx','op/'+ops[av] if av in ops else None,f'an/{an}.max.fbx',t0,sec,FPS,1])
        if 'miss' in r: print(r); break
        sec=min(sec,int(r['dur']-t0)); D=lambda k,t:np.frombuffer(base64.b64decode(r[k]),t)
        m=D('m',np.float32).reshape(-1,22,7).copy(); bind=m[-1]; m=m[:sec*FPS]; B=14   # the last seconds melt into the first
        for i in range(B):
            s=(i+1)/(B+1); s=s*s*(3-2*s); a=m[-B+i]; z=m[0].copy(); sg=np.sign((a[:,3:]*z[:,3:]).sum(1,keepdims=True)); z[:,3:]*=np.where(sg==0,1,sg); a[:]=a*(1-s)+z*s
        m[:,:,3:]/=np.linalg.norm(m[:,:,3:],axis=2,keepdims=True); head_move=np.ptp(m[:,5,:3],axis=0); foot=np.ptp(m[:,16,:3],axis=0)
        q=np.concatenate([np.round(m[:,:,:3]*16000),np.round(m[:,:,3:]*32767)],2).astype(np.int16)
        d=dict(name=nm,h=round(r['h'],3),n=r['n'],body=r['body'],hair=r['hair'],F=len(m),fps=FPS,bind=[[round(float(x),5) for x in b] for b in bind],p=put(D('p',np.uint8).tobytes()),nm=put(D('nm',np.uint8).tobytes()),j=put(D('j',np.uint8).tobytes()),w=put(D('w',np.uint8).tobytes()),uv=put(D('uv',np.uint8).tobytes()),f=put(D('f',np.uint8).tobytes()),m=put(q.tobytes()))
        if r['png']: x=base64.b64decode(r['png']); d['a']=put(x); d['al']=len(x)
        head.append(d); print(nm,av,r['n'],r['body'],r['hair'],'h',round(r['h'],2),'low',round(r['low'],3),'dur',r['dur'],'frames',len(m),'head',head_move.round(3),'foot',foot.round(3),'png',d.get('al'))
    b.close()
J=json.dumps(head,separators=(',',':')).encode(); J+=b' '*((-len(J))%4); open('/home/claude/site/people.bin','wb').write(struct.pack('<I',len(J))+J+blob); print(len(blob)/1e6,'MB')
