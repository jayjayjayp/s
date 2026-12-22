
import pickle,json,numpy as np,struct
R=pickle.load(open('/tmp/mh/R.pkl','rb')); names=['man','woman','elder','student']; hs=[1.78,1.66,1.70,1.62]; head=[];blob=b''
def put(a):
    global blob
    while len(blob)%4: blob+=b'\0'
    o=len(blob); blob+=a.tobytes(); return o
for r,nm,h in zip(R,names,hs):
    n=len(r['v']); 
    # vertices in an order that keeps neighbours together
    pos=np.round(r['v']*16000).astype(np.int16); w=np.round(r['w']*255).astype(int); w[:,0]+=255-w.sum(1)
    head.append(dict(name=nm,h=h,n=n,i=int(r['f'].size),p=put(np.c_[pos,np.zeros(n,np.int16)].astype(np.int16)),nm=put(np.c_[np.round(r['n']*127),np.zeros(n)].astype(np.int8)),j=put(r['j'].astype(np.uint8)),w=put(w.astype(np.uint8)),f=put(r['f'][:,::-1].copy().astype(np.uint16)),b=[[round(float(x),4) for x in b] for b in r['b']]))
    assert n<65536
J=json.dumps(head,separators=(',',':')).encode(); J+=b' '*((-len(J))%4)
open('/home/claude/site/visitors.bin','wb').write(struct.pack('<I',len(J))+J+blob); print(len(blob)/1e6,'MB',[h['n'] for h in head])
