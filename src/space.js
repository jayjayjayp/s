/* jjpo.us, trial: a film unfolded in its installation (three.js).
   Address (hidden): /s/#/space  or  /s/#/space/<Bunny id of the film with its three screens side by side>
   The screens are the only light of the room: the floor and the visitors are lit by the film itself, blurred and shrunk (no real global illumination).
   One line to change for the real room: ROOM (ceiling: height of the grid; the ducts run above it).
   Source file. The site loads space.js, built from it:  npm i three@0.180.0 esbuild && npx esbuild src/space.js --bundle --minify --format=esm --outfile=space.js */
import * as THREE from 'three';

export const ROOM = { height: 3.2, lift: 0.0, angle: 90, eye: 1.6, ceiling: 4.4 };/* metres; the width follows the shape of the picture */
/* the visitors (people.bin): people of the Microsoft Rocketbox library (MIT licence), with its recorded standing motions, packed by tools/visitors.
   x in half-widths of the middle screen, z in widths from it, a = facing in degrees (180 looks at the middle screen, 270 at the left one), thin = narrower body, t = where its motion starts */
const PEOPLE = [ { who:'bob', x:-0.46, z:0.93, a:214, thin:.97, t:0 }, { who:'slim', x:0.4, z:0.633, a:228, thin:.86, t:9 }, { who:'long', x:.80, z:.52, a:232, thin:.97, t:4 }, { who:'jacket', x:-.74, z:.98, a:200, thin:.84, t:17 }, { who:'coat', x:0.21, z:0.756, a:214, thin:.96, t:12 } ];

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
  /* from behind, a screen is a faint veil */
  const veils=screens.map(m=>{ const b=new THREE.Mesh(m.geometry,new THREE.MeshBasicMaterial({map:tex,toneMapped:false,side:THREE.BackSide,transparent:true,opacity:0,depthWrite:false})); b.renderOrder=3; m.add(b); return b.material; });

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

  /* the visitors: black, with only a thread of light on their edge */
  const dress=(hair)=>{ const c=new THREE.MeshLambertMaterial({color:0xffffff,transparent:true,side:hair?THREE.DoubleSide:THREE.FrontSide}); if(hair){ c.alphaMap=hair; c.alphaTest=.35; } c.onBeforeCompile=s=>{ Object.assign(s.uniforms,S); s.uniforms.camW={value:cam.matrixWorld};
    s.fragmentShader=s.fragmentShader.replace('void main() {',`uniform mat4 camW; ${LIGHT}\nuniform float wide, vis;\nvoid main() {`).replace('#include <opaque_fragment>',`
      vec3 wp=(camW*vec4(-vViewPosition,1.)).xyz, wn=normalize((camW*vec4(normalize(vNormal),0.)).xyz), to=normalize(cameraPosition-wp); vec3 got=vec3(0);
      for(int i=0;i<3;i++) for(int j=0;j<3;j++){ vec3 P; vec3 c=lamp(i,j,P); vec3 L=P-wp; float d2=dot(L,L); vec3 l=L/sqrt(d2); float f=max(dot(-l,N[i]),0.)/(d2+.35);
        float rim=pow(1.-abs(dot(wn,to)),4.)*max(dot(-to,l)*.5+.5,0.); got+=c*f*(max(dot(wn,l),0.)*.004+rim*.045*max(dot(wn,l)*.5+.5,0.))*wide*V[i].y/3.; }
      gl_FragColor=vec4(pow(got*gain,vec3(1./2.2)),vis);`).replace('#include <colorspace_fragment>',''); }; return c; };
  const cloth=dress(null), crowd=new THREE.Group(), black=new THREE.MeshBasicMaterial({color:0xffffff}); scene.add(crowd); const men=[];
  Promise.resolve(opt.visitors()).then(buf=>{ const L=new DataView(buf).getUint32(0,true), list=JSON.parse(new TextDecoder().decode(new Uint8Array(buf,4,L))), B=4+L, NB=22;
    return Promise.all(PEOPLE.map(async(p,i)=>{ const d=list.find(q=>q.name===p.who), g=new THREE.BufferGeometry(), n=d.n;
      const P=new Int16Array(buf,B+d.p,n*4), pos=new Float32Array(n*3); for(let k=0;k<n;k++){ pos[k*3]=P[k*4]/16000; pos[k*3+1]=P[k*4+1]/16000; pos[k*3+2]=P[k*4+2]/16000; }
      g.setAttribute('position',new THREE.BufferAttribute(pos,3)); g.setAttribute('normal',new THREE.BufferAttribute(new Int8Array(buf,B+d.nm,n*4),4,true)); g.setAttribute('uv',new THREE.BufferAttribute(new Uint16Array(buf,B+d.uv,n*2),2,true)); g.setAttribute('skinIndex',new THREE.BufferAttribute(new Uint8Array(buf,B+d.j,n*4),4)); g.setAttribute('skinWeight',new THREE.BufferAttribute(new Uint8Array(buf,B+d.w,n*4),4,true)); g.setIndex(new THREE.BufferAttribute(new Uint16Array(buf,B+d.f,d.body+d.hair),1));
      g.addGroup(0,d.body,0); let coat=cloth; if(d.a){ const im=await createImageBitmap(new Blob([new Uint8Array(buf,B+d.a,d.al)],{type:'image/png'}),{imageOrientation:'none'}); const c=document.createElement('canvas'); c.width=im.width; c.height=im.height; c.getContext('2d').drawImage(im,0,0); const t=new THREE.CanvasTexture(c); t.flipY=false; t.wrapS=t.wrapT=THREE.RepeatWrapping; coat=dress(t); } g.addGroup(d.body,d.hair,1);
      const bones=d.bind.map(b=>{ const o=new THREE.Bone(); o.position.set(b[0],b[1],b[2]); o.quaternion.set(b[3],b[4],b[5],b[6]); return o; });
      const m=new THREE.SkinnedMesh(g,[cloth,coat]); m.frustumCulled=false; bones.forEach(b=>m.add(b)); m.updateMatrixWorld(true); m.bind(new THREE.Skeleton(bones));
      const hold=new THREE.Group(); hold.add(m); hold.scale.set(p.thin,1,p.thin); hold.position.set(p.x*W/2,0,p.z*W); hold.rotation.y=p.a*Math.PI/180; crowd.add(hold); p.h=d.h;
      men.push({p,i,hold,bones,F:d.F,fps:d.fps,mo:new Int16Array(buf,B+d.m,d.F*NB*7),t:p.t}); })); }).catch(x=>console.warn('visitors',x));
  const live=(m,dt)=>{ m.t+=dt; const x=(m.t*m.fps)%m.F, a=Math.floor(x), f=x-a, A=a*154, C=((a+1)%m.F)*154, M=m.mo; m.bones.forEach((b,k)=>{ const i=A+k*7, j=C+k*7, w=q=>M[i+q]+(M[j+q]-M[i+q])*f; b.position.set(w(0)/16000,w(1)/16000,w(2)/16000); b.quaternion.set(w(3),w(4),w(5),w(6)).normalize(); }); };

  /* the ceiling of the museum: a grid of beams and thin bars, spots that are off, and the big air ducts above; painted black, seen only by the light of the screens */
  const roof=new THREE.Group(); scene.add(roof); const Y=ROOM.ceiling, ZC=W*.7;
  const paint=(tone,grid)=>new THREE.ShaderMaterial({ uniforms:{...S,tone:{value:tone}}, transparent:!!grid, depthWrite:!grid, side:grid?THREE.DoubleSide:THREE.FrontSide,
    vertexShader:'varying vec3 w, nn; void main(){ mat4 m=modelMatrix;\n#ifdef USE_INSTANCING\n m=m*instanceMatrix;\n#endif\n w=(m*vec4(position,1.)).xyz; nn=mat3(m)*normal; gl_Position=projectionMatrix*viewMatrix*vec4(w,1.); }',
    fragmentShader:`precision highp float; varying vec3 w, nn; uniform float wide, tone; ${LIGHT}
    float h2(vec2 p){ vec3 q=fract(vec3(p.xyx)*.1031); q+=dot(q,q.yzx+33.33); return fract((q.x+q.y)*q.z); }
    /* thin bars, exact at any distance: the share of the pixel that the bar covers */
    float bar(float x,float step,float half_){ float f=max(fwidth(x),1e-5), d=abs(fract(x/step+.5)-.5)*step; return clamp((half_-d)/f+.5,0.,1.)*min(1.,2.*half_/f+.15)*mix(1.,min(1.,2.*half_/step*3.),smoothstep(step*.35,step,f)); }
    void main(){ vec3 n=normalize(nn), e=vec3(0); float a=1.;
      ${grid?`a=max(bar(w.x-${(0.17).toFixed(2)},.34,.009),bar(w.z,.34,.009)); if(a<.004) discard;`:''}
      for(int i=0;i<3;i++) for(int j=0;j<3;j++){ vec3 P; vec3 c=lamp(i,j,P); vec3 L=P-w; float d2=dot(L,L); vec3 l=L/sqrt(d2); float f=max(dot(-l,N[i])*.85+.15,0.)/(d2+.5); e+=c*f*${grid?'(.45*max(-l.y,0.)+.4*length(l.xz))':'max(dot(n,l),0.)'}*wide*V[i].y/3.; }
      vec3 col=e*tone*gain*smoothstep(17.,5.,length(w.xz-vec2(0.,${(ZC).toFixed(2)}))); col=pow(col,vec3(1./2.2)); col+=(h2(gl_FragCoord.xy)-.5)/255.; gl_FragColor=vec4(col,a); }` });
  { const add=(g,m,x,y,z)=>{ const o=new THREE.Mesh(g,m); o.position.set(x,y,z); roof.add(o); return o; }, skin=paint(.34), pipe=paint(.62), far=paint(.12);
    add(new THREE.PlaneGeometry(36,36).rotateX(Math.PI/2),paint(.40,true),0,Y,ZC);                               /* thin bars, every 34 cm */
    const N=13, st=1.36, beam=new THREE.InstancedMesh(new THREE.BoxGeometry(1,1,1),skin,(2*N+1)*2), M=new THREE.Matrix4(); let c=0;
    for(let i=-N;i<=N;i++){ beam.setMatrixAt(c++,M.makeScale(.075,.07,36).setPosition(i*st+.17,Y+.01,ZC)); beam.setMatrixAt(c++,M.makeScale(36,.07,.075).setPosition(0,Y+.01,i*st+.17+ZC-ZC%1.36)); } beam.frustumCulled=false; roof.add(beam);
    /* a duct: a big soft tube with its rings */
    const duct=(pts,rad,ring)=>{ const cu=new THREE.CatmullRomCurve3(pts.map(q=>new THREE.Vector3(...q)),false,'catmullrom',.12), len=cu.getLength(), seg=Math.round(len*(ring?14:4)), g=new THREE.TubeGeometry(cu,seg,rad,20,false); if(ring){ const p=g.attributes.position, nr=g.attributes.normal; for(let i=0;i<p.count;i++){ const q=Math.floor(i/21), b=(q%4===0?.035:0)-.018*((q*7919%13)/13); p.setXYZ(i,p.getX(i)+nr.getX(i)*b,p.getY(i)+nr.getY(i)*b,p.getZ(i)+nr.getZ(i)*b); } g.computeVertexNormals(); } add(g,pipe,0,0,0); };
    const T=Y+.62; duct([[-3.1,T,-6],[-3.1,T,2],[-3.0,T,5.2],[-1.2,T,7.2],[2.4,T,7.6],[12,T,7.6]],.36,1); duct([[3.0,T+.1,-6],[3.0,T+.1,5.0],[3.4,T+.1,12],[3.4,T+.1,20]],.30,1); duct([[-12,T+.15,3.1],[-3.4,T+.15,3.1]],.24,1); duct([[-.2,T-.05,1.2],[1.4,T-.05,1.4],[2.8,T+.05,2.2]],.20,1); duct([[-5.6,T,12],[-2,T,11.2],[3.2,T,11.6]],.30,1);
    duct([[.6,Y+.32,-6],[.6,Y+.32,18]],.055); duct([[.85,Y+.36,-6],[.85,Y+.36,18]],.035); duct([[-12,Y+.42,4.6],[12,Y+.42,4.6]],.05); duct([[-6.2,Y+.3,-6],[-6.2,Y+.3,18]],.07);
    add(new THREE.BoxGeometry(.9,.38,14),pipe,-7.6,T,5); add(new THREE.BoxGeometry(14,.34,.7),pipe,1,T+.25,9.6);
    for(const [x,z] of [[-1.55,3.6],[1.75,5.7],[-1.55,8.4],[4.6,3.4]]) for(let i=0;i<7;i++) add(new THREE.BoxGeometry(.035,.05,1.15),pipe,x+i*.07,Y+.09,z);     /* air vents */
    add(new THREE.PlaneGeometry(40,40).rotateX(Math.PI/2),far,0,Y+1.25,ZC);
    /* the spots, off, below the grid */
    const can=new THREE.InstancedMesh(new THREE.CylinderGeometry(.062,.07,.2,18),skin,40), arm=new THREE.InstancedMesh(new THREE.BoxGeometry(.018,.16,.04),skin,40), Q=new THREE.Quaternion(), one1=new THREE.Vector3(1,1,1); c=0;
    for(let a=0;a<5;a++) for(let b=0;b<8;b++){ const x=(a-2)*2.72+.17, z=-1.2+b*2.04+(a%2)*1.02, t=(a*37+b*61)%17/17; can.setMatrixAt(c,M.compose(new THREE.Vector3(x,Y-.23,z),Q.setFromEuler(new THREE.Euler((t-.5)*.9,0,((t*7)%1-.5)*.8)),one1)); arm.setMatrixAt(c++,M.makeTranslation(x+.07,Y-.11,z)); } can.frustumCulled=arm.frustumCulled=false; roof.add(can,arm); }
  const maskRT=new THREE.WebGLRenderTarget(8,8,{depthBuffer:true}); S.mask.value=maskRT.texture; const mcam=new THREE.PerspectiveCamera();

  /* the camera: a slow drift; on a phone it can follow the device, from the middle of the room */
  let k=0, want=1, yaw=0, yw=-.62, pw=0, pitch=0, gyro=null, gz=null, inside=0, wantIn=0; const base=new THREE.Quaternion(), qa=new THREE.Quaternion(), qb=new THREE.Quaternion(), e=new THREE.Euler(), look=new THREE.Vector3(), pos=new THREE.Vector3(), pI=new THREE.Vector3();
  function size(){ const w=box.clientWidth,h=box.clientHeight; gl.setPixelRatio(Math.min(devicePixelRatio,phone?1.25:1.5)*(opt.scale||1)); gl.setSize(w,h,false); cam.aspect=w/h; gl.getDrawingBufferSize(S.res.value); maskRT.setSize(Math.ceil(S.res.value.x/3),Math.ceil(S.res.value.y/3)); }
  size(); addEventListener('resize',size);
  let drag=null, moved=0; const cv=gl.domElement;
  cv.addEventListener('pointerdown',ev=>{ drag={x:ev.clientX,y:ev.clientY,yaw,pitch}; moved=0; cv.setPointerCapture(ev.pointerId); });
  cv.addEventListener('pointermove',ev=>{ if(!drag) return; const dx=ev.clientX-drag.x, dy=ev.clientY-drag.y; moved=Math.max(moved,Math.hypot(dx,dy)); if(moved<6) return; yaw=drag.yaw+dx*.0045; pitch=wantIn?Math.max(-1.1,Math.min(1.3,drag.pitch+dy*.0045)):Math.max(-.6,Math.min(1,drag.pitch+dy*.004)); if(!wantIn) yaw=Math.max(-1.9,Math.min(1.9,yaw)); });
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
  function go(m){ if(m&&oneOn) leaveOne(()=>{ want=1; wantIn=m===2?1:0; }); else { want=m?1:0; wantIn=m===2?1:0; if(!m&&!oneOn) callOne(); } yaw=m===2?.95:m?-.62:0; pitch=0; mark(bFlat,m===0); mark(bRoom,m===1); if(bIn) mark(bIn,m===2); if(m!==2){ removeEventListener('deviceorientation',turn); gyro=null; } }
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
    if(!wantIn){ const g=1-Math.exp(-dt*6); yw+=(yaw-yw)*g; pw+=(pitch-pw)*g; } const far=Math.max(W*(tall?1.55:1.6),5), ang=-yw+dr*.07, cz=W*.42, turnX=Math.sin(ang)*far, turnZ=cz+Math.cos(ang)*far; const zz=smooth(z1), need1=Math.max(H/2/tv,W/2/(tv*cam.aspect)); pos.set(px*zz,H/2+ROOM.lift,THREE.MathUtils.lerp(need,need1,zz)).lerp(new THREE.Vector3(turnX,ROOM.eye+.1+dr2*.10+pw*1.4,turnZ),smooth(k)); look.set(px*zz,H/2+ROOM.lift,0).lerp(new THREE.Vector3(-Math.sin(ang)*W*.12,H*(tall?.56:.53)-pw*.3,cz*(1-Math.cos(ang)*.6)),smooth(k));
    cam.position.copy(pos); cam.lookAt(look); base.copy(cam.quaternion);
    if(inside>.001){ pI.set(W*.12,ROOM.eye,W*.5); cam.position.lerp(pI,smooth(Math.min(1,inside))); if(gyro) qa.setFromAxisAngle(new THREE.Vector3(0,1,0),yaw-gz).multiply(gyro); else qa.setFromEuler(e.set(pitch,yaw+Math.sin(time*.09)*.12,0,'YXZ')); cam.quaternion.copy(base).slerp(qa,smooth(Math.min(1,inside))); }
    cam.updateProjectionMatrix(); cam.updateMatrixWorld();
    screens.forEach((m,i)=>m.material.color.setScalar(i===panel?1:1-zz)); black.color.setScalar(S.vis.value);   /* the other two screens go out */
    veils.forEach(m=>m.opacity=.14*smooth(k)); roof.visible=k>.02;
    men.forEach(m=>{ const i=m.i; if(!opt.still&&S.vis.value>0) live(m,dt);
      m.hold.visible=S.vis.value>0&&m.hold.position.distanceTo(cam.position)>.9; S.who.value[i].set(m.hold.position.x,m.p.h,m.hold.position.z,m.hold.visible?S.vis.value:0); });
    S.gain.value=smooth(Math.min(1,k*1.4));
    gl.setRenderTarget(small); gl.render(flat,fcam);
    /* the visitors seen in the floor */
    floor.visible=false; const up=roof.visible; roof.visible=false; screens.forEach(s=>s.visible=false); scene.overrideMaterial=black; mcam.projectionMatrix.copy(cam.projectionMatrix); mcam.projectionMatrixInverse.copy(cam.projectionMatrixInverse);
    crowd.scale.y=-1; black.side=THREE.BackSide; gl.setClearColor(0,1); gl.setRenderTarget(maskRT); gl.clear(); gl.render(scene,cam); crowd.scale.y=1; crowd.updateMatrixWorld(true); scene.overrideMaterial=null; floor.visible=true; roof.visible=up; screens.forEach(s=>s.visible=true);
    gl.setRenderTarget(null); gl.render(scene,cam); }
  const loop=now=>{ if(dead) return; if(rest) last=now; else frame(now); requestAnimationFrame(loop); };
  function close(){ if(dead) return; dead=true; removeEventListener('resize',size); removeEventListener('deviceorientation',turn); removeEventListener('keydown',key,true); v.pause(); if(one) one.pause(); if(oneH) oneH.destroy(); if(hls) hls.destroy(); v.removeAttribute('src'); v.load(); box.style.opacity=0; setTimeout(()=>{ gl.dispose(); small.dispose(); maskRT.dispose(); box.remove(); },800); opt.closed&&opt.closed(); }
  const key=ev=>{ ev.stopPropagation(); if(ev.key==='Escape'||ev.key==='-') close(); if(ev.key===' '){ ev.preventDefault(); const f=film(); f.paused?f.play():f.pause(); } }; addEventListener('keydown',key,true);
  go(1); if(opt.manual) want=0; requestAnimationFrame(()=>{ box.style.opacity=1; });
  if(!opt.manual) requestAnimationFrame(loop);
  return { frame, go, state:()=>({k,z1,px,panel,oneOn,rest,vis:S.vis.value,t:v.currentTime,t1:one&&one.currentTime,r1:one&&one.readyState}), close, video:v, men, set(o){ if('k' in o){ k=want=o.k; } if('inside' in o) inside=wantIn=o.inside; if('yaw' in o) yaw=yw=o.yaw; if('pitch' in o) pitch=pw=o.pitch; }, gl };
}
