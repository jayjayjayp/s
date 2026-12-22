import json,re,numpy as np,sys,os
from scipy import ndimage as nd
from scipy.spatial import cKDTree, ConvexHull
from skimage import measure
D='/tmp/mh/mh/makehuman/data/'
V=[];F=[];FG=[];g=''
for l in open(D+'3dobjs/base.obj'):
    if l.startswith('v '): V.append([float(x) for x in l.split()[1:4]])
    elif l.startswith('g '): g=l[2:].strip()
    elif l.startswith('f '):
        F.append([int(t.split('/')[0])-1 for t in l.split()[1:]]); FG.append(g)
V=np.array(V); body=[f for f,g in zip(F,FG) if g=='body']; T=np.array([t for f in body for t in ([f[:3]]+([[f[0],f[2],f[3]]] if len(f)==4 else []))]); used=np.unique(T)
sk=json.load(open(D+'rigs/default.mhskel')); wt=json.load(open(D+'rigs/default_weights.mhw'))['weights']
def tgt(name,w):
    d=np.zeros_like(V)
    for l in open(D+'targets/'+name+'.target'):
        if l[0] in '#\n': continue
        a=l.split(); d[int(a[0])]=[float(x) for x in a[1:4]]
    return d*w
BN=['pelvis','spine','chest','neck','head','uarmL','larmL','handL','uarmR','larmR','handR','ulegL','llegL','footL','ulegR','llegR','footR']; BI={b:i for i,b in enumerate(BN)}; PAR=[-1,0,1,2,3,2,5,6,2,8,9,0,11,12,0,14,15]
def red(b):
    s='L' if b.endswith('.L') else 'R'
    if re.match('upperarm',b): return 'uarm'+s
    if re.match('lowerarm',b): return 'larm'+s
    if re.match('(wrist|finger|metacarp)',b): return 'hand'+s
    if re.match('upperleg',b): return 'uleg'+s
    if re.match('lowerleg',b): return 'lleg'+s
    if re.match('(foot|toe)',b): return 'foot'+s
    if re.match('neck',b): return 'neck'
    if re.match('(root|pelvis|spine05)',b): return 'pelvis'
    if re.match('(spine04|spine03)',b): return 'spine'
    if re.match('(spine|clavicle|shoulder|breast)',b): return 'chest'
    return 'head'
W0=np.zeros((len(V),17))
for b,l in wt.items():
    if l: a=np.array(l); W0[a[:,0].astype(int),BI[red(b)]]+=a[:,1]
W0/=np.maximum(W0.sum(1,keepdims=True),1e-6)
def rotto(a,b):
    a=a/np.linalg.norm(a); b=b/np.linalg.norm(b); v=np.cross(a,b); c=a@b; K=np.array([[0,-v[2],v[1]],[v[2],0,-v[0]],[-v[1],v[0],0]]); return np.eye(3)+K+K@K/(1+c)
def rot(ax,deg):
    a=np.radians(deg); K={'x':np.array([[0,0,0],[0,0,-1],[0,1,0]]),'y':np.array([[0,0,1],[0,0,0],[-1,0,0]]),'z':np.array([[0,-1,0],[1,0,0],[0,0,0]])}[ax].astype(float); return np.eye(3)+np.sin(a)*K+(1-np.cos(a))*K@K
HB={'pelvis':'spine05','spine':'spine04','chest':'spine02','neck':'neck01','head':'head','uarm':'upperarm01','larm':'lowerarm01','hand':'wrist','uleg':'upperleg01','lleg':'lowerleg01','foot':'foot'}
ss=lambda a,b,x:(lambda t:t*t*(3-2*t))(np.clip((x-a)/(b-a),0,1))
def smin(a,b,k): h=np.clip(.5+.5*(b-a)/k,0,1); return b*(1-h)+a*h-k*h*(1-h)
VX=.009
def person(P):
    v=V.copy()
    for n,w in P['t']: v=v+tgt(n,w)
    def J(b,end='head'): return v[sk['joints'][sk['bones'][b][end]]].mean(0)
    ys=v[used,1]; sc=P['h']/(ys.max()-ys.min()); y0=ys.min(); f=lambda q:(q-np.array([0,y0,0]))*sc
    jt=np.zeros((17,3))
    for i,b in enumerate(BN):
        s=b[-1] if b[-1] in 'LR' else ''; k=b[:-1] if s else b; jt[i]=f(J(HB[k]+('.'+s if s else '')))
    v=f(v); R=[None]*17; pos=np.zeros((17,3)); dl=P['pose']
    tip={5:6,6:7,8:9,9:10,11:12,12:13,14:15,15:16}
    for i,b in enumerate(BN):
        p=PAR[i]; base=np.eye(3) if p<0 else R[p]; pos[i]=jt[i]+np.array(P.get('shift',[0,0,0])) if p<0 else pos[p]+R[p]@(jt[i]-jt[p]); q=dl.get(b)
        if isinstance(q,tuple): d=np.array(q[:3],float); cur=base@(jt[tip[i]]-jt[i]); R[i]=rotto(cur,d)@base
        elif q is not None:
            M=np.eye(3)
            for ax,a in q: M=rot(ax,a)@M
            R[i]=M@(np.eye(3) if b.startswith('foot') else base)
        else: R[i]=base if not b.startswith('foot') else np.eye(3)
        if b.startswith('hand') and q is None: R[i]=base
    pv=np.zeros_like(v)
    for i in range(17): pv+=W0[:,i:i+1]*((v-jt[i])@R[i].T+pos[i])
    # feet on the ground
    pv[:,1]-=pv[used,1].min(); 
    lo=[pv[used][W0[used][:,k]>.6][:,1].min() for k in (13,16)]; print(P['name'],'feet',[round(float(a),3) for a in lo]); off=pv[used,1].min()
    pos[:,1]-= (pos*0)[:,1]
    dy=(np.zeros(3)); 
    lab=np.array([W0[i].argmax() for i in range(len(V))])
    base_y=None
    # joints lowered by the same amount as the mesh
    raw=np.zeros_like(v)
    for i in range(17): raw+=W0[:,i:i+1]*((v-jt[i])@R[i].T+pos[i])
    pos[:,1]-=raw[used,1].min()
    pv-= np.array([pos[0,0],0,pos[0,2]]); pos-=np.array([pos[0,0],0,pos[0,2]])
    lo_,hi_=np.array([-.62,-.03,-.46]),np.array([.62,P['h']+.12,.46]); n=np.ceil((hi_-lo_)/VX).astype(int)
    tri=pv[T]; e=np.linalg.norm(tri[:,1]-tri[:,0],axis=1)+np.linalg.norm(tri[:,2]-tri[:,0],axis=1); m=int(np.ceil(e.max()/VX))+1
    occ=np.zeros(n,bool); 
    for a in np.linspace(0,1,m+2):
        for b in np.linspace(0,1-a,max(2,int((m+2)*(1-a)))):
            q=((tri[:,0]*(1-a-b)+tri[:,1]*a+tri[:,2]*b-lo_)/VX).astype(int); occ[q[:,0],q[:,1],q[:,2]]=True
    occ=nd.binary_fill_holes(occ); idx=np.argwhere(occ); tree=cKDTree(pv[used]); _,k=tree.query(idx*VX+lo_+VX/2); L=np.full(n,-1); L[tuple(idx.T)]=lab[used][k]
    X,Y,Z=[ (np.arange(n[i])*VX+lo_[i]+VX/2) for i in range(3)]; gx,gy,gz=np.meshgrid(X,Y,Z,indexing='ij')
    def sdf(ids): M=np.isin(L,ids); return (nd.distance_transform_edt(~M)-nd.distance_transform_edt(M))*VX
    B=lambda *a:[BI[x] for x in a]
    tors=sdf(B('pelvis','spine','chest')); hd=sdf(B('head','neck'))
    def fall(a,y1,y2,dec):              # cloth falls from what holds it: each slice keeps the one above, a little narrower
        c=a.copy(); j1=int((y1-lo_[1])/VX); j2=int((y2-lo_[1])/VX)
        for j in range(j1-1,max(j2,0)-1,-1): c[:,j,:]=np.minimum(a[:,j,:],c[:,j+1,:]+dec)
        return c
    def hullslices(ids,y1,y2):
        M=np.isin(L,ids); out=np.full(n,9.)
        for j in range(max(0,int((y2-lo_[1])/VX)),int((y1-lo_[1])/VX)):
            p=np.argwhere(M[:,j,:]); 
            if len(p)<4: continue
            hl=ConvexHull(p); xx,zz=np.meshgrid(np.arange(n[0]),np.arange(n[2]),indexing='ij'); q=np.max(hl.equations[:,0,None,None]*xx+hl.equations[:,1,None,None]*zz+hl.equations[:,2,None,None],axis=0); out[:,j,:]=q*VX
        return out
    rng=np.random.default_rng(P['seed'])
    def noise(sx,sy,sz): a=nd.gaussian_filter(rng.standard_normal(n),(sx/VX,sy/VX,sz/VX)); return a/a.std()
    H=P['h']; hip=pos[0,1]; waist=pos[1,1]+.03; sh=pos[5,1]
    # trousers
    parts=[]
    for s in 'LR':
        u=sdf(B('uleg'+s)); lw=sdf(B('lleg'+s)); leg=smin(u-P['trou'][0],lw-P['trou'][1],.03); kn=pos[BI['lleg'+s],1]; leg=fall(leg,kn+.18,.035,P['trou'][2]*VX); ankle=.045+.0*H; leg=np.maximum(leg,ankle-gy+.015*np.sin(gx*20)); parts.append(leg)
    tr=np.minimum(parts[0],parts[1]); low=np.maximum(tors-.012,gy-(waist+.02)); tr=smin(tr,low,.025); tr=nd.gaussian_filter(tr,1.1)+.0032*noise(.03,.012,.03)*ss(.02,.12,gy)
    # jacket or coat
    hem=P['hem']; hl=hullslices(B('pelvis','spine','chest','ulegL','ulegR'),waist+.10,hem-.02); t=P['jac']; bodyj=tors-t[0]; bodyj=np.minimum(bodyj,hl-t[0]*1.1); bodyj=np.where(gy<hem-.03,9,bodyj); bodyj=fall(bodyj,sh-.12,hem,t[1]*VX); bodyj=nd.gaussian_filter(bodyj,(1.6,1.2,1.6)); bodyj=np.maximum(bodyj,hem-gy+.004*np.sin(gx*31)+.006*np.sin(gz*23))
    arms=9*np.ones(n)
    for s in 'LR':
        a=smin(sdf(B('uarm'+s))-t[2],sdf(B('larm'+s))-t[3],.035); a=nd.gaussian_filter(a,1.3); arms=np.minimum(arms,a)
    top=pos[3,1]+t[4]; jac=smin(bodyj,arms,.022); jac=np.maximum(jac,gy-(top+.25*np.maximum(0,-gz)))+.0036*noise(.028,.014,.028)*ss(top,top-.12,gy)
    # skin, hands, shoes
    hands=sdf(B('handL','handR')) if not P.get('pockets') else np.full(n,9.); sk_=np.minimum(nd.gaussian_filter(hd,.8),nd.gaussian_filter(hands,.6)-.001)
    ft=sdf(B('footL','footR')); ft=np.minimum(ft,sdf(B('llegL','llegR'))+ (gy-.09).clip(0)*3); sho=nd.gaussian_filter(ft-.0095,1.3); base=ft[:,int((.022-lo_[1])/VX),:][:,None,:]-.010; sho=np.minimum(sho,np.maximum(base,np.abs(gy-.011)-.0115))
    # hair
    hz=pos[4]; topy=(idx[np.isin(L[tuple(idx.T)],B('head'))][:,1].max())*VX+lo_[1]; hc=idx[np.isin(L[tuple(idx.T)],B('head'))]; c=(hc.mean(0)*VX+lo_); eye=topy-.115*H/1.75
    cap=ss(-.03,.03,(gy-eye-.012)+.9*(c[2]+.035-gz)); hair=nd.gaussian_filter(hd,1.2)-(P['hair'][1]*cap+.0-.012*(1-cap)); hair=hair+.0022*noise(.012,.02,.012); k=P['hair'][0]
    if k in('long','bob'):
        end={'long':sh-.10,'bob':pos[3,1]+.045}[k]; src=np.maximum(hair,(gz-(c[2]+.028))); h2=fall(src,eye+.03,end,.0005 if k=='bob' else .0006); h2=np.maximum(h2,gz-(c[2]+.03)); h2=np.maximum(h2,end-gy+.012*np.sin(gx*40)); hair=np.minimum(hair,nd.gaussian_filter(h2,1.2)+.002*noise(.008,.06,.008))
    if k=='bun': hair=smin(hair,np.sqrt((gx-c[0])**2+((gy-(topy-.035))*1.1)**2+(gz-(c[2]-.115))**2)-.042,.012)
    al=[tr,jac,sk_,sho,hair]
    if P.get('bag')=='back':
        by=sh-.23; bz=pos[2,2]-.215; q=np.stack([np.abs(gx-pos[2,0])-.115,np.abs(gy-by)-.185,np.abs(gz-bz)-.05]); box=np.linalg.norm(np.maximum(q,0),axis=0)+np.minimum(q.max(0),0)-.035; al.append(nd.gaussian_filter(box,1.5)+.002*noise(.04,.03,.04))
        for s in (1,-1): 
            st=np.abs(np.hypot((gx-pos[2,0]-s*.115)*1.0,0))-.02; al.append(np.maximum(np.maximum(st,np.abs(jac)-.012),by-.02-gy))
    if P.get('bag')=='tote':
        hx=pos[BI['uarmL']]; q=np.stack([np.abs(gx-(hx[0]+.075))-.03,np.abs(gy-(hip-.02))-.15,np.abs(gz-(hx[2]-.05))-.15]); box=np.linalg.norm(np.maximum(q,0),axis=0)+np.minimum(q.max(0),0)-.018; al.append(nd.gaussian_filter(box,1.6)+.004*noise(.04,.05,.04))
        st=np.maximum(np.maximum(np.abs(gz-(hx[2]-.05+.0))-.018,np.abs(jac)-.012),np.maximum(hip+.10-gy,-(gx-hx[0]+.05))); al.append(st)
    phi=np.minimum.reduce(al); phi=nd.gaussian_filter(np.clip(phi,-.05,.05),.65)
    lb,nl=nd.label(phi<0); 
    if nl>1: z=nd.sum(phi<0,lb,range(1,nl+1)); keep=1+int(np.argmax(z)); phi=np.where((lb!=keep)&(lb>0),.02,phi)
    K=1.6; ph2=nd.zoom(nd.gaussian_filter(phi,.55),1/K,order=1,grid_mode=False,mode='nearest'); stp=[(phi.shape[i]-1)/(ph2.shape[i]-1)*VX for i in range(3)]
    vs,fs,ns,_=measure.marching_cubes(ph2,0,spacing=stp,gradient_direction='ascent'); vs=vs+lo_+VX/2
    gr=np.stack(np.gradient(nd.gaussian_filter(phi,.9)),-1); q=((vs-lo_)/VX-.5); ns=np.stack([nd.map_coordinates(gr[...,i],q.T,order=1) for i in range(3)],-1); ns/=np.linalg.norm(ns,axis=1,keepdims=True)+1e-9
    dd,kk=tree.query(vs,k=6); ww=1/(dd+.008)**2; ww/=ww.sum(1,keepdims=True); WW=(W0[used][kk]*ww[...,None]).sum(1)
    # what hangs below the hips follows the hips, not one leg
    cv=lambda a:nd.map_coordinates(a,q.T,order=1); onj=(cv(jac)<.008)&(cv(jac)<cv(arms)-.004); f1=onj*ss(hip+.05,hip-.06,vs[:,1])*.75; legs=WW[:,11:17].sum(1); mv=f1*legs; WW[:,11:17]*=(1-f1)[:,None]; WW[:,0]+=mv
    if k in('long','bob','bun'): onh=cv(hair)<.006; WW[onh]=0; WW[onh,4]=.75; WW[onh,2]=.25*ss(eye,sh,vs[onh,1]); WW[onh,4]=1-WW[onh,2]
    o=np.argsort(-WW,axis=1)[:,:4]; w4=np.take_along_axis(WW,o,1); w4/=w4.sum(1,keepdims=True)
    print('  ',len(vs),'points',len(fs),'faces'); return dict(v=vs,f=fs,n=ns,j=o,w=w4,b=pos,phi=phi,lo=lo_)
def preview(res,out):
    from PIL import Image
    ims=[]
    for r in res:
        for ax,fl in ((2,0),(2,1),(0,0)):
            occ=r['phi']<0; occ=occ if not fl else occ[:,:,::-1]; dep=np.where(occ.any(ax),occ.argmax(ax) if ax==2 else occ.argmax(ax),0).astype(float); s=occ.any(ax); d=nd.gaussian_filter(dep,.7); gx,gy=np.gradient(d); sh=np.clip(.62-.22*gx+.22*gy,0,1)*s; ims.append((sh if ax==2 else sh.T).T[::-1])
    h=max(i.shape[0] for i in ims); im=np.concatenate([np.pad(i,((h-i.shape[0],0),(0,6))) for i in ims],1); Image.fromarray((im*255).astype('uint8')).resize((int(im.shape[1]*2.2),int(h*2.2))).save(out)
