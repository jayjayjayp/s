import cv2, numpy as np
P=cv2.imread('/mnt/user-data/uploads/3b0f0d4e-image.jpg'); H,W=P.shape[:2]; print(W,H)
# the wall behind: the photograph above the brush, then its own surface repeated in mirror, above and below
a=P[:, 56:1026]; band=lambda y0,y1,n:np.concatenate([ (a[y0:y1] if (i%2)else a[y0:y1][::-1]) for i in range(n//(y1-y0)+2)])[:n]
top=band(0,105,620)[::-1]; bot=band(730,884,2307-620-884)
wall=np.concatenate([top,a[:884],bot]).astype(np.float32); print(wall.shape)
g=np.linspace(0,1,620)[:,None,None]; wall[:620]*=.35+.65*g; n=len(bot); wall[-n:]*=(1-.35*np.linspace(0,1,n))[:,None,None]
cv2.imwrite('rooms/breath-wall.jpg',cv2.resize(wall.clip(0,255).astype(np.uint8),(606,1440),interpolation=cv2.INTER_AREA),[1,86])
# the object cut out
m=np.full((H,W),cv2.GC_BGD,np.uint8); poly=np.array([[655,884],[666,892],[592,1070],[585,1140],[612,1205],[612,1240],[438,1258],[372,1180],[372,1140],[440,1126],[522,1130],[540,1090],[560,1050]]); cv2.fillPoly(m,[poly],cv2.GC_PR_FGD)
core=np.zeros_like(m); cv2.fillPoly(core,[np.array([[385,1150],[520,1135],[585,1200],[600,1212],[600,1232],[440,1246],[380,1178]])],1); cv2.line(core,(655,892),(582,1052),1,7); cv2.fillPoly(core,[np.array([[556,1075],[580,1075],[572,1150],[545,1168],[526,1150],[535,1100]])],1); m[core>0]=cv2.GC_FGD; cv2.fillPoly(m,[np.array([[573,1130],[590,1130],[591,1206],[560,1172],[569,1158]])],cv2.GC_BGD)
cv2.grabCut(P,m,None,np.zeros((1,65)),np.zeros((1,65)),6,cv2.GC_INIT_WITH_MASK); al=((m==1)|(m==3)).astype(np.uint8)*255; al=cv2.GaussianBlur(al,(3,3),0)
x0,x1,y0,y1=366,672,880,1262; c=np.dstack([P,al])[y0:y1,x0:x1]; cv2.imwrite('rooms/breath-brush.png',c)
# the top of the plinth, straightened, without the object (its shadow stays)
M=cv2.getPerspectiveTransform(np.float32([[322,1133],[765,1133],[848,1297],[272,1297]]),np.float32([[0,0],[384,0],[384,350],[0,350]])); T_=cv2.warpPerspective(P,M,(384,350)); h_=cv2.dilate((cv2.warpPerspective(al,M,(384,350))>20).astype(np.uint8)*255,np.ones((13,13))); cv2.fillPoly(h_,[np.array([[30,60],[60,0],[215,0],[250,60],[240,180],[230,245],[100,285]])],255); cv2.imwrite('rooms/breath-top.jpg',cv2.inpaint(T_,h_,7,cv2.INPAINT_TELEA),[1,86])
S=np.full((1000,1500,3),(60,90,60),np.uint8); w=cv2.imread('rooms/breath-wall.jpg'); w=cv2.resize(w,(420,1000)); S[:,:420]=w; f=al[y0:y1,x0:x1,None]/255.; S[20:20+c.shape[0],460:460+c.shape[1]]=(c[...,:3]*f+S[20:20+c.shape[0],460:460+c.shape[1]]*(1-f)).astype(np.uint8); t=cv2.imread('rooms/breath-top.jpg'); S[500:850,460:844]=t; cv2.imwrite('/tmp/lab/bb.png',S)
