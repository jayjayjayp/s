/* jjpo.us, trial: a film unfolded in its installation (three.js).
   Address (hidden): /s/#/space  or  /s/#/space/<Bunny id of the film with its three screens side by side>
   The screens are the only light of the room: the floor and the visitors are lit by the film itself, blurred and shrunk (no real global illumination).
   One line to change for the real room: ROOM.
   Source file. The site loads space.js, built from it:  npm i three@0.180.0 esbuild && npx esbuild src/space.js --bundle --minify --format=esm --outfile=space.js */
import * as THREE from 'three';

export const ROOM = { height: 3.2, lift: 0.0, angle: 90, eye: 1.6 };            /* metres; the width follows the shape of the picture */
/* the visitors (visitors.bin): bodies from MakeHuman (CC0), dressed and posed for this room by tools/visitors.
   x in half-widths of the middle screen, z in widths from it, a = facing in degrees (180 looks at the middle screen) */
const PEOPLE = [ { who:'man', x:-.60, z:.80, a:170, t:0 }, { who:'woman', x:-.30, z:.72, a:184, t:1.7 }, { who:'student', x:.74, z:.62, a:128, t:5.2 }, { who:'elder', x:.40, z:.98, a:172, t:3.1 } ];

const LIGHT = `
uniform sampler2D film; uniform vec3 O[3], U[3], V[3], N[3]; uniform vec2 part[3]; uniform float gain;
vec3 lin(vec3 c){ return pow(max(c,0.),vec3(2.2)); }
vec3 at(int i, vec2 q, float lod){ q=clamp(q,0.,1.); vec2 p=vec2(mix(part[i].x,part[i].y,q.x),q.y); return lin(textureLod(film,p,lod).rgb); }
/* what a small patch of floor or of skin receives: three soft lamps on each screen */
vec3 lamp(int i,int j,out vec3 P){ float u=(float(j)+.5)/3.; P=O[i]+U[i]*u+V[i]*.45; return at(i,vec2(u,.45),6.); }`;

export async function open(opt){
  if(!document.createElement('canvas').getContext('webgl2')) throw new Error('no 3D');   /* before anything is put on the page */
  const box=document.createElement('div'); box.style.cssText='position:fixed;inset:0;z-index:60;background:#000;opacity:0;transition:opacity .8s;touch-action:none;color:#fff;font:14px Georgia,serif';
  const bar=document.createElement('div'); bar.style.cssText='position:absolute;left:0;right:0;bottom:0;padding:0 max(24px,5vw) 26px;display:flex;gap:1.6em;align-items:center;flex-wrap:wrap;pointer-events:none';
  const T=opt.words; const btn=(t,f)=>{ const b=document.createElement('button'); b.textContent=t; b.style.cssText='all:unset;cursor:pointer;pointer-events:auto;padding:10px 0;opacity:.6;transition:opacity .4s'; b.onclick=e=>{ e.stopPropagation(); f(b); }; bar.appendChild(b); return b; };
  const mark=(b,on)=>b.style.opacity=on?1:.55;
  document.body.appendChild(box); box.appendChild(bar);

  /* the film */
  const v=document.createElement('video'); v.crossOrigin='anonymous'; v.playsInline=true; v.loop=true; v.muted=true; let hls=null;
  if(opt.src) v.src=opt.src;
  else if(window.Hls&&Hls.isSupported()){ v.disableRemotePlayback=true; hls=new Hls({maxBufferLength:20}); hls.loadSource(opt.hls); hls.attachMedia(v);
    if(matchMedia('(pointer:coarse)').matches) hls.on(Hls.Events.MANIFEST_PARSED,()=>{ const i=hls.levels.map((l,i)=>[l.width,i]).filter(l=>l[0]<=3840).sort((a,b)=>b[0]-a[0])[0]; if(i) hls.autoLevelCapping=i[1]; }); }   /* phones: never wider than 3840, what they all can read */
  else v.src=opt.mp4;   /* old iPhones: Safari does not give the pixels of its own HLS player to WebGL, the mp4 yes */
  v.addEventListener('loadedmetadata',()=>{ if(opt.from&&v.duration>opt.from) v.currentTime=opt.from; v.play().catch(()=>{}); },{once:true});
  await new Promise((ok,no)=>{ v.addEventListener('loadeddata',ok,{once:true}); v.addEventListener('error',no,{once:true}); setTimeout(ok,15000); });
  const ratio=(v.videoWidth||1920)/(v.videoHeight||1080), strip=ratio>2.8;    /* a wide file holds the three screens; else the same film stands on each, for the trial */
  const H=ROOM.height, W=H*(strip?ratio/3:ratio), parts=strip?[[0,1/3],[1/3,2/3],[2/3,1]]:[[0,1],[0,1],[0,1]];

  const phone=matchMedia('(pointer:coarse)').matches;
  const gl=new THREE.WebGLRenderer({antialias:!phone,powerPreference:'high-performance'}); gl.outputColorSpace=THREE.LinearSRGBColorSpace; gl.toneMapping=THREE.NoToneMapping;
  gl.domElement.style.cssText='position:absolute;inset:0;width:100%;height:100%;display:block'; box.insertBefore(gl.domElement,bar);
  const scene=new THREE.Scene(), cam=new THREE.PerspectiveCamera(50,1,.05,120);
  const tex=new THREE.VideoTexture(v); tex.colorSpace=THREE.NoColorSpace; tex.minFilter=tex.magFilter=THREE.LinearFilter; tex.generateMipmaps=false;

  /* a small copy of the film with all its blurred versions: reflections and light read it */
  const small=new THREE.WebGLRenderTarget(1024,512,{generateMipmaps:true,minFilter:THREE.LinearMipmapLinearFilter,magFilter:THREE.LinearFilter,depthBuffer:false});
  const flat=new THREE.Scene(), fcam=new THREE.OrthographicCamera(-1,1,1,-1,0,1); flat.add(new THREE.Mesh(new THREE.PlaneGeometry(2,2),new THREE.MeshBasicMaterial({map:tex,toneMapped:false,depthTest:false})));

  const S={ film:{value:small.texture}, O:{value:[0,1,2].map(()=>new THREE.Vector3())}, U:{value:[0,1,2].map(()=>new THREE.Vector3())}, V:{value:[0,1,2].map(()=>new THREE.Vector3(0,H,0))}, N:{value:[0,1,2].map(()=>new THREE.Vector3())},
    part:{value:parts.map(p=>new THREE.Vector2(...p))}, gain:{value:1}, who:{value:PEOPLE.map(()=>new THREE.Vector4(0,1,0,0))}, mask:{value:null}, vis:{value:1}, res:{value:new THREE.Vector2()}, wide:{value:W} };

  /* the three screens */
  const screens=parts.map(([a,b])=>{ const g=new THREE.PlaneGeometry(W,H), uv=g.attributes.uv; for(let i=0;i<uv.count;i++) uv.setX(i,a+(b-a)*uv.getX(i));
    const m=new THREE.Mesh(g,new THREE.MeshBasicMaterial({map:tex,toneMapped:false,side:THREE.FrontSide})); scene.add(m); return m; });
  let fold=0;
  function setFold(k){ fold=k; const t=k*ROOM.angle*Math.PI/180, y=ROOM.lift, c=Math.cos(t), s=Math.sin(t);
    const O=[[-W/2-W*c,y,W*s],[-W/2,y,0],[W/2,y,0]], U=[[W*c,0,-W*s],[W,0,0],[W*c,0,W*s]];
    screens.forEach((m,i)=>{ S.O.value[i].set(...O[i]); S.U.value[i].set(...U[i]); m.position.set(O[i][0]+U[i][0]/2,y+H/2,O[i][2]+U[i][2]/2); m.rotation.y=i===0?t:i===2?-t:0; S.N.value[i].set(0,0,1).applyEuler(m.rotation); }); }
  setFold(0);

  /* the floor: the film upside down, blurrier as it goes away from the wall, and its glow; the visitors stand in the way of both */
  const n=PEOPLE.length;
  const floor=new THREE.Mesh(new THREE.PlaneGeometry(90,90).rotateX(-Math.PI/2), new THREE.ShaderMaterial({ uniforms:S, vertexShader:'varying vec3 w; void main(){ w=(modelMatrix*vec4(position,1.)).xyz; gl_Position=projectionMatrix*viewMatrix*vec4(w,1.); }',
    fragmentShader:`precision highp float; varying vec3 w; uniform vec4 who[${n}]; uniform sampler2D mask; uniform vec2 res; uniform float wide; ${LIGHT}
    float h2(vec2 p){ vec3 q=fract(vec3(p.xyx)*.1031); q+=dot(q,q.yzx+33.33); return fract((q.x+q.y)*q.z); }
    float ns(vec2 p){ vec2 i=floor(p), f=fract(p); f=f*f*(3.-2.*f); return mix(mix(h2(i),h2(i+vec2(1,0)),f.x),mix(h2(i+vec2(0,1)),h2(i+vec2(1,1)),f.x),f.y); }
    void main(){ vec3 V0=normalize(w-cameraPosition), R=vec3(V0.x,-V0.y,V0.z); float rough=.75+.5*ns(w.xz*1.7)+.25*ns(w.xz*9.);
      vec3 mir=vec3(0), dif=vec3(0); float jit=h2(gl_FragCoord.xy);
      for(int i=0;i<3;i++){
        float dn=dot(R,N[i]); if(dn<-.001){ float t=dot(O[i]-w,N[i])/dn; if(t>0.){
          vec3 P=w+R*t-O[i]; vec2 q=vec2(dot(P,U[i])/dot(U[i],U[i]),P.y/V[i].y); float b=.012+.055*t*rough, bx=b/length(U[i])*1.0, by=b/V[i].y*1.9;
          float lod=clamp(log2(b*300.),0.,6.); vec3 c=vec3(0); for(int k=0;k<6;k++){ float a=(float(k)+jit)*2.399, r=sqrt((float(k)+.5)/6.); c+=at(i,q+vec2(cos(a)*bx,sin(a)*by)*r,lod); } c/=6.;
          float e=smoothstep(-bx,bx,q.x)*smoothstep(-bx,bx,1.-q.x)*smoothstep(-by,by,q.y)*smoothstep(-by,by,1.-q.y); mir+=c*e; } }
        for(int j=0;j<3;j++){ vec3 P; vec3 c=lamp(i,j,P); vec3 L=P-w; float d2=dot(L,L); vec3 l=L/sqrt(d2); float f=max(dot(-l,N[i]),0.)*l.y/(d2+.35);
          float sh=1.; for(int k=0;k<${n};k++){ vec2 a=who[k].xz-w.xz, d=P.xz-w.xz; float s=clamp(dot(a,d)/max(dot(d,d),1e-4),0.,1.); float gap=length(a-d*s), yy=(P.y-w.y)*s; float r=.2+.16*length(a); sh*=1.-who[k].w*(1.-smoothstep(who[k].y*.12,who[k].y*.12+r,gap))*step(yy,who[k].y)*.85; }
          dif+=c*f*sh*(wide*V[i].y/3.)/3.1416; } }
      vec2 sc=gl_FragCoord.xy/res; float m=0.; for(int k=0;k<6;k++){ float a=(float(k)+jit)*2.399, r=sqrt((float(k)+.5)/6.); m+=texture2D(mask,sc+vec2(cos(a)*.35,sin(a))*r*.010*rough).r; } m/=6.;
      float fr=.17+.83*pow(1.-max(-V0.y,0.),3.2);
      vec3 col=mir*fr*(1.-m*.96)+dif*.40*(.75+.5*ns(w.xz*3.1)); col*=smoothstep(26.,8.,length(w.xz))*gain;
      col=pow(col,vec3(1./2.2)); col+=(jit-.5)/255.; gl_FragColor=vec4(col,1.); }` }));
  scene.add(floor);

  /* the visitors: dark clothes, edged by the light of the screens */
  const cloth=new THREE.MeshLambertMaterial({color:0xffffff,transparent:true}); cloth.onBeforeCompile=s=>{ Object.assign(s.uniforms,S); s.uniforms.camW={value:cam.matrixWorld};
    s.fragmentShader=s.fragmentShader.replace('void main() {',`uniform mat4 camW; ${LIGHT}\nvoid main() {`).replace('#include <opaque_fragment>',`
      vec3 wp=(camW*vec4(-vViewPosition,1.)).xyz, wn=normalize((camW*vec4(normalize(vNormal),0.)).xyz), to=normalize(cameraPosition-wp); vec3 got=vec3(0);
      for(int i=0;i<3;i++) for(int j=0;j<3;j++){ vec3 P; vec3 c=lamp(i,j,P); vec3 L=P-wp; float d2=dot(L,L); vec3 l=L/sqrt(d2); float f=max(dot(-l,N[i]),0.)/(d2+.35);
        float rim=pow(1.-max(dot(wn,to),0.),2.5)*max(dot(-to,l)*.5+.5,0.); got+=c*f*(max(dot(wn,l),0.)*.13+rim*.62*max(dot(wn,l)*.5+.5,0.))*wide*V[i].y/3.; }
      gl_FragColor=vec4(pow(got*gain,vec3(1./2.2)),vis);`).replace(LIGHT,LIGHT+'\nuniform float wide, vis;').replace('#include <colorspace_fragment>',''); };
  const crowd=new THREE.Group(), black=new THREE.MeshBasicMaterial({color:0xffffff}); scene.add(crowd); const men=[];
  const BONES=['pelvis','spine','chest','neck','head','uarmL','larmL','handL','uarmR','larmR','handR','ulegL','llegL','footL','ulegR','llegR','footR'], UP=[-1,0,1,2,3,2,5,6,2,8,9,0,11,12,0,14,15];
  /* one gesture: rest, then a move that starts and ends softly, then rest again; never a sine */
  const gesture=(seed,amp,rest0,rest1,dur0,dur1)=>{ let x=seed*9301+49297; const rnd=()=>{ x=(x*16807)%2147483647; return (x&65535)/65536; }; let a=0,b=0,t=0,d=1,w=rnd()*rest1*.5;
    return dt=>{ if(w>0){ w-=dt; if(w<=0){ a=b; b=(rnd()*2-1)*amp; if(rnd()<.35) b*=.25; d=dur0+rnd()*(dur1-dur0); t=0; return a; } return b; } t+=dt/d; if(t>=1){ w=rest0+rnd()*(rest1-rest0); return b; } return a+(b-a)*t*t*t*(10+t*(-15+6*t)); }; };
  Promise.resolve(opt.visitors()).then(buf=>{ const L=new DataView(buf).getUint32(0,true), list=JSON.parse(new TextDecoder().decode(new Uint8Array(buf,4,L))), B=4+L;
    PEOPLE.forEach((p,i)=>{ const d=list.find(q=>q.name===p.who), g=new THREE.BufferGeometry(), n=d.n;
      const P=new Int16Array(buf,B+d.p,n*4), pos=new Float32Array(n*3); for(let k=0;k<n;k++){ pos[k*3]=P[k*4]/16000; pos[k*3+1]=P[k*4+1]/16000; pos[k*3+2]=P[k*4+2]/16000; }
      g.setAttribute('position',new THREE.BufferAttribute(pos,3)); g.setAttribute('normal',new THREE.BufferAttribute(new Int8Array(buf,B+d.nm,n*4),4,true)); g.setAttribute('skinIndex',new THREE.BufferAttribute(new Uint8Array(buf,B+d.j,n*4),4)); g.setAttribute('skinWeight',new THREE.BufferAttribute(new Uint8Array(buf,B+d.w,n*4),4,true)); g.setIndex(new THREE.BufferAttribute(new Uint16Array(buf,B+d.f,d.i),1));
      const b={}, bs=BONES.map((nm,k)=>{ const o=new THREE.Bone(), q=UP[k]; o.position.set(d.b[k][0]-(q<0?0:d.b[q][0]),d.b[k][1]-(q<0?0:d.b[q][1]),d.b[k][2]-(q<0?0:d.b[q][2])); b[nm]=o; return o; }); BONES.forEach((nm,k)=>{ if(UP[k]>=0) bs[UP[k]].add(bs[k]); });
      const m=new THREE.SkinnedMesh(g,cloth); m.frustumCulled=false; m.add(bs[0]); m.updateMatrixWorld(true); m.bind(new THREE.Skeleton(bs));
      const hold=new THREE.Group(); hold.add(m); hold.position.set(p.x*W/2,0,p.z*W); hold.rotation.y=p.a*Math.PI/180; crowd.add(hold); p.h=d.h; const sd=i*7+3, R=Math.PI/180;
      const mv={ yaw:gesture(sd,30*R,3,10,1.1,2.4), nod:gesture(sd+1,5*R,4,11,1.2,2.4), tilt:gesture(sd+2,4*R,6,15,1.4,2.8), shift:gesture(sd+3,.022,7,19,1.8,3.2), turn:gesture(sd+4,5*R,9,22,2,3.6), arm:gesture(sd+5,4*R,6,17,1.4,2.8) };
      men.push({p,hold,b,mv,rest:bs[0].position.clone(),leg:d.b[11][1]-d.b[13][1],late:0,lag:0,t:p.t}); });
    }).catch(x=>console.warn('visitors',x));
  const live=(m,dt)=>{ m.t+=dt; const b=m.b, v=m.mv, yaw=v.yaw(dt), nod=v.nod(dt), tilt=v.tilt(dt), sh=v.shift(dt), tr=v.turn(dt), ar=v.arm(dt); m.late+=(yaw-m.late)*(1-Math.exp(-dt*1.6)); m.lag+=(sh-m.lag)*(1-Math.exp(-dt*1.9));
    const t=m.t, br=Math.sin(t*1.42+.35*Math.sin(t*.23)), tiny=k=>.0045*(Math.sin(t*.71*k+k)+Math.sin(t*1.13*k+2.1*k)*.6), roll=-sh*1.7, lean=-sh/m.leg;
    b.pelvis.position.set(m.rest.x+sh+tiny(1)*.35,m.rest.y-Math.abs(sh)*.03,m.rest.z+tiny(1.3)*.4); b.pelvis.rotation.set(0,tr*.4,roll); 
    for(const s of ['L','R']){ const pz=(b.pelvis.position.z-m.rest.z)/m.leg; b['uleg'+s].rotation.set(pz,-tr*.4,lean-roll); b['foot'+s].rotation.set(-pz,0,-lean); }
    b.spine.rotation.set(.004*br,tr*.3,-roll*.75); b.chest.rotation.set(-.010*br+tiny(1.1),tr*.3+m.late*.16,-roll*.45+tiny(.9)); b.chest.scale.set(1+.004*br,1,1+.013*br);
    b.neck.rotation.set(nod*.4+tiny(1.7),yaw*.34,tilt*.4); b.head.rotation.set(nod*.6+tiny(2.1),yaw*.5,tilt*.6+tiny(1.4));
    const sw=(sh-m.lag)*2.2; b.uarmL.rotation.set(ar*.35+tiny(1.2),0,sw+.006*br); b.uarmR.rotation.set(-ar*.2+tiny(1.5),0,sw-.006*br); b.larmL.rotation.set(-Math.abs(ar)*.5,0,0); b.larmR.rotation.set(-Math.abs(ar)*.25,0,0); };
  const maskRT=new THREE.WebGLRenderTarget(8,8,{depthBuffer:true}); S.mask.value=maskRT.texture; const mcam=new THREE.PerspectiveCamera();

  /* the camera: a slow drift; on a phone it can follow the device, from the middle of the room */
  let mode='room', k=0, want=1, yaw=0, pitch=0, gyro=null, gz=null, inside=0, wantIn=0; const base=new THREE.Quaternion(), qa=new THREE.Quaternion(), qb=new THREE.Quaternion(), e=new THREE.Euler(), look=new THREE.Vector3(), pos=new THREE.Vector3(), pI=new THREE.Vector3();
  function size(){ const w=box.clientWidth,h=box.clientHeight; gl.setPixelRatio(Math.min(devicePixelRatio,phone?1.25:1.5)*(opt.scale||1)); gl.setSize(w,h,false); cam.aspect=w/h; gl.getDrawingBufferSize(S.res.value); maskRT.setSize(Math.ceil(S.res.value.x/3),Math.ceil(S.res.value.y/3)); }
  size(); addEventListener('resize',size);
  let drag=null, moved=0; const cv=gl.domElement;
  cv.addEventListener('pointerdown',ev=>{ drag={x:ev.clientX,y:ev.clientY,yaw,pitch}; moved=0; cv.setPointerCapture(ev.pointerId); });
  cv.addEventListener('pointermove',ev=>{ if(!drag) return; const dx=ev.clientX-drag.x, dy=ev.clientY-drag.y; moved=Math.max(moved,Math.hypot(dx,dy)); if(moved<6) return; const f=wantIn?.0045:.0016; yaw=drag.yaw+dx*f; pitch=Math.max(-.5,Math.min(.5,drag.pitch+dy*f)); if(!wantIn) yaw=Math.max(-.7,Math.min(.7,yaw)); });
  cv.addEventListener('pointerup',()=>{ if(drag&&moved<6){ const f=film(); f.paused?f.play():f.pause(); } drag=null; });
  /* the device's orientation, as a rotation of the camera; the first reading is "straight ahead" */
  const z=new THREE.Vector3(0,0,1), q1=new THREE.Quaternion(-Math.SQRT1_2,0,0,Math.SQRT1_2), qz=new THREE.Quaternion(), R=Math.PI/180;
  const turn=ev=>{ if(ev.alpha==null) return; e.set(ev.beta*R,ev.alpha*R,-ev.gamma*R,'YXZ'); const q=new THREE.Quaternion().setFromEuler(e).multiply(q1).multiply(qz.setFromAxisAngle(z,-((screen.orientation&&screen.orientation.angle)||0)*R));
    if(gz===null) gz=new THREE.Euler().setFromQuaternion(q,'YXZ').y; gyro=q; };

  /* "Flat": the visitors fade, the room opens into a strip, and the camera goes to the screen that the one-screen version of the film
     (opt.one, same length) shows at that moment; that version then takes over, at the same instant. Going back does the same the other way. */
  let one=null, oneH=null, oneOn=false, rest=false, z1=0, px=0, panel=-1, seen=0, turnNo=0; const film=()=>oneOn?one:v;
  const eyeC=document.createElement('canvas'); eyeC.width=48; eyeC.height=27; const eyeX=eyeC.getContext('2d',{willReadFrequently:true});
  const peek=(el,a,b)=>{ eyeX.drawImage(el,a*el.videoWidth,0,b*el.videoWidth,el.videoHeight,0,0,48,27); return eyeX.getImageData(0,0,48,27).data; };
  function which(){ try{ const o=peek(one,0,1), d=[0,1,2].map(i=>{ const q=peek(v,i/3,1/3); let e=0; for(let j=0;j<q.length;j++) e+=(q[j]-o[j])**2; return Math.sqrt(e/q.length); }), b=d.indexOf(Math.min(...d)); if(panel<0||d[b]<.6*Math.min(...d.filter((_,i)=>i!==b))) panel=b; }catch(x){ if(panel<0) panel=1; } }
  function callOne(){ if(!opt.one||!strip) return; panel=-1;
    if(!one){ one=document.createElement('video'); one.crossOrigin='anonymous'; one.playsInline=true; one.loop=true; one.muted=true; one.style.cssText='position:absolute;inset:0;width:100%;height:100%;object-fit:contain;opacity:0;transition:opacity .5s;pointer-events:none'; box.insertBefore(one,bar);
      if(opt.one.src) one.src=opt.one.src; else if(window.Hls&&Hls.isSupported()){ one.disableRemotePlayback=true; oneH=new Hls({startPosition:v.currentTime,maxBufferLength:20}); oneH.loadSource(opt.one.hls); oneH.attachMedia(one); } else one.src=opt.one.hls;
      one.addEventListener('loadedmetadata',()=>{ one.currentTime=v.currentTime; },{once:true}); }
    else one.currentTime=v.currentTime;
    if(!v.paused) one.play().catch(()=>{}); }
  function follow(dt){ const to=want===0&&one&&panel>=0&&k<.13?1:0; z1+=(to-z1)*(1-Math.exp(-dt*2.2)); if(panel>=0) px+=((panel-1)*W-px)*(1-Math.exp(-dt*5)); if(want!==0||!one||oneOn||one.readyState<2||one.seeking) return;
    const late=v.currentTime-one.currentTime; if(Math.abs(late)>.6&&Math.abs(late)<v.duration-2) one.currentTime=v.currentTime+(v.paused?0:.12); else one.playbackRate=Math.abs(late)<.02?1:1+Math.max(-.2,Math.min(.2,late*1.5));
    if(v.paused!==one.paused) v.paused?one.pause():one.play().catch(()=>{});
    if(Math.abs(late)<.1&&time-seen>.3){ const was=panel; which(); if(was<0) px=(panel-1)*W; seen=time; }
    if(panel>=0&&k<.02&&z1>.98&&Math.abs(px-(panel-1)*W)<W*.002&&Math.abs(late)<.05){ oneOn=true; one.playbackRate=1; one.style.opacity=1; const n=++turnNo; setTimeout(()=>{ if(n!==turnNo||dead) return; one.muted=v.muted; v.pause(); rest=true; },600); } }
  function leaveOne(then){ const n=++turnNo, was=rest; rest=false; const next=()=>{ if(n!==turnNo||dead) return; which(); px=(panel-1)*W; oneOn=false; one.style.opacity=0; then(); setTimeout(()=>{ if(!oneOn&&want) one.pause(); },600); };
    if(!was){ next(); return; } const quiet=one.muted, still=one.paused; one.muted=true; v.muted=quiet; let done=false; const ok=()=>{ if(!done){ done=true; next(); } }; v.addEventListener('seeked',()=>setTimeout(ok,60),{once:true}); setTimeout(ok,4000); v.currentTime=one.currentTime; if(!still) v.play().catch(()=>{}); }

  const bFlat=btn(T.flat,()=>go(0)), bRoom=btn(T.space,()=>go(1)); let bIn=null, bNote=null;
  function go(m){ if(m&&oneOn) leaveOne(()=>{ want=1; wantIn=m===2?1:0; }); else { want=m?1:0; wantIn=m===2?1:0; if(!m&&!oneOn) callOne(); } yaw=pitch=0; mark(bFlat,m===0); mark(bRoom,m===1); if(bIn) mark(bIn,m===2); if(m!==2){ removeEventListener('deviceorientation',turn); gyro=null; } }
  bIn=btn(T.inside,async()=>{ go(2); gz=null; try{ const D=window.DeviceOrientationEvent; if(D&&D.requestPermission&&await D.requestPermission()!=='granted') return; addEventListener('deviceorientation',turn); }catch(x){} });
  const bS=btn(T.sound,b=>{ const f=film(); f.muted=!f.muted; mark(b,!f.muted); f.play().catch(()=>{}); });
  bNote=document.createElement('span'); bNote.textContent=T.note; bNote.style.cssText='margin-left:auto;opacity:.4;font-size:12px'; bar.appendChild(bNote);
  const x=btn('',()=>close()); x.setAttribute('aria-label','Back'); x.style.cssText+=';position:absolute;left:50%;transform:translateX(-50%);bottom:calc(100vh - 80px);padding:20px'; x.innerHTML='<i style="display:block;width:28px;height:1px;background:#fff"></i>'; mark(x,1);

  const smooth=t=>t*t*(3-2*t); let last=performance.now(), dead=false, time=0;
  function frame(now,dtf){ const dt=dtf||Math.min(.05,(now-last)/1000); last=now; time+=dt; k+=(want-k)*(1-Math.exp(-dt*(want?1.5:1.9))); follow(dt); { const vt=want&&k>.45?1:0; S.vis.value+=(vt-S.vis.value)*(1-Math.exp(-dt*(vt?1.6:3.2))); if(Math.abs(vt-S.vis.value)<.004) S.vis.value=vt; } if(Math.abs(want-k)<.0005) k=want; inside+=(wantIn-inside)*(1-Math.exp(-dt*1.6));
    setFold(smooth(k));
    const tall=cam.aspect<1, hf=(tall?62:58)*R, fv=2*Math.atan(Math.tan(hf/2)/cam.aspect)/R; cam.fov=THREE.MathUtils.lerp(Math.min(fv,tall?84:50),tall?72:62,inside);
    const tv=Math.tan(cam.fov*R/2), wd=strip?W*3:W, need=Math.max(H/2/tv, wd/2/(tv*cam.aspect));                                     /* flat: the film fills the window (its three screens side by side) */
    const dr=Math.sin(time*.11), dr2=Math.sin(time*.077+1);
    const far=Math.max(W*(tall?1.9:2.1),5); const zz=smooth(z1), need1=Math.max(H/2/tv,W/2/(tv*cam.aspect)); pos.set(px*zz,H/2+ROOM.lift,THREE.MathUtils.lerp(need,need1,zz)).lerp(new THREE.Vector3(dr*W*.16-yaw*W*.8,ROOM.eye+.25+dr2*.12+pitch*1.5,far),smooth(k)); look.set(px*zz,H/2+ROOM.lift,0).lerp(new THREE.Vector3(dr*.15,H*.44,0),smooth(k));
    cam.position.copy(pos); cam.lookAt(look); base.copy(cam.quaternion);
    if(inside>.001){ pI.set(0,ROOM.eye,W*.55); cam.position.lerp(pI,smooth(Math.min(1,inside))); if(gyro) qa.setFromAxisAngle(new THREE.Vector3(0,1,0),yaw-gz).multiply(gyro); else qa.setFromEuler(e.set(pitch,yaw+Math.sin(time*.09)*.12,0,'YXZ')); cam.quaternion.copy(base).slerp(qa,smooth(Math.min(1,inside))); }
    cam.updateProjectionMatrix(); cam.updateMatrixWorld();
    screens.forEach((m,i)=>m.material.color.setScalar(i===panel?1:1-zz)); black.color.setScalar(S.vis.value);   /* the other two screens go out */
    men.forEach((m,i)=>{ if(!opt.still) live(m,dt);
      m.hold.visible=S.vis.value>0&&m.hold.position.distanceTo(cam.position)>.9; S.who.value[i].set(m.hold.position.x,m.p.h,m.hold.position.z,m.hold.visible?S.vis.value:0); });
    S.gain.value=smooth(Math.min(1,k*1.4));
    gl.setRenderTarget(small); gl.render(flat,fcam);
    /* the visitors seen in the floor */
    floor.visible=false; screens.forEach(s=>s.visible=false); scene.overrideMaterial=black; mcam.projectionMatrix.copy(cam.projectionMatrix); mcam.projectionMatrixInverse.copy(cam.projectionMatrixInverse);
    crowd.scale.y=-1; black.side=THREE.BackSide; gl.setClearColor(0,1); gl.setRenderTarget(maskRT); gl.clear(); gl.render(scene,cam); crowd.scale.y=1; crowd.updateMatrixWorld(true); scene.overrideMaterial=null; floor.visible=true; screens.forEach(s=>s.visible=true);
    gl.setRenderTarget(null); gl.render(scene,cam); }
  const loop=now=>{ if(dead) return; if(rest) last=now; else frame(now); requestAnimationFrame(loop); };
  function close(){ if(dead) return; dead=true; removeEventListener('resize',size); removeEventListener('deviceorientation',turn); removeEventListener('keydown',key,true); v.pause(); if(one) one.pause(); if(oneH) oneH.destroy(); if(hls) hls.destroy(); v.removeAttribute('src'); v.load(); box.style.opacity=0; setTimeout(()=>{ gl.dispose(); small.dispose(); maskRT.dispose(); box.remove(); },800); opt.closed&&opt.closed(); }
  const key=ev=>{ ev.stopPropagation(); if(ev.key==='Escape'||ev.key==='-') close(); if(ev.key===' '){ ev.preventDefault(); const f=film(); f.paused?f.play():f.pause(); } }; addEventListener('keydown',key,true);
  go(1); if(opt.manual) want=0; requestAnimationFrame(()=>{ box.style.opacity=1; });
  if(!opt.manual) requestAnimationFrame(loop);
  return { frame, go, state:()=>({k,z1,px,panel,oneOn,rest,vis:S.vis.value,t:v.currentTime,t1:one&&one.currentTime,r1:one&&one.readyState}), close, video:v, men, set(o){ if('k' in o){ k=want=o.k; } if('inside' in o) inside=wantIn=o.inside; if('yaw' in o) yaw=o.yaw; }, gl };
}
