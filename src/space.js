/* jjpo.us, trial: a film unfolded in its installation (three.js).
   Address (hidden): /s/#/space  or  /s/#/space/<Bunny id of the film with its three screens side by side>
   The screens are the only light of the room: the floor and the visitors are lit by the film itself, blurred and shrunk (no real global illumination).
   One line to change for the real room: ROOM.
   Source file. The site loads space.js, built from it:  npm i three@0.180.0 esbuild && npx esbuild src/space.js --bundle --minify --format=esm --outfile=space.js */
import * as THREE from 'three';
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';
import { clone as cloneSkinned } from 'three/examples/jsm/utils/SkeletonUtils.js';

export const ROOM = { height: 3.2, lift: 0.0, angle: 90, eye: 1.6 };            /* metres; the width follows the shape of the picture */
const FIGURE = 'https://threejs.org/examples/models/gltf/Xbot.glb';            /* provisional visitors */
/* where they stand: x in half-widths of the middle screen, z in widths from it, height in metres, facing (degrees, 180 = looks at the middle screen) */
const PEOPLE = [ { x:-.66, z:.74, h:1.79, a:168, s:.82, t:0, coat:.24, hair:'short' }, { x:-.33, z:.70, h:1.64, a:186, s:.7, t:1.7, coat:.52, hair:'long' }, { x:.52, z:1.02, h:1.70, a:152, s:.9, t:3.1, coat:.38, hair:'bun' } ];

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
    part:{value:parts.map(p=>new THREE.Vector2(...p))}, gain:{value:1}, who:{value:PEOPLE.map(()=>new THREE.Vector4(0,0,0,0))}, mask:{value:null}, res:{value:new THREE.Vector2()}, wide:{value:W} };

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
          float sh=1.; for(int k=0;k<${n};k++){ vec2 a=who[k].xz-w.xz, d=P.xz-w.xz; float s=clamp(dot(a,d)/dot(d,d),0.,1.); float gap=length(a-d*s), yy=(P.y-w.y)*s; float r=.2+.16*length(a); sh*=1.-who[k].w*(1.-smoothstep(who[k].y*.12,who[k].y*.12+r,gap))*step(yy,who[k].y)*.85; }
          dif+=c*f*sh*(wide*V[i].y/3.)/3.1416; } }
      vec2 sc=gl_FragCoord.xy/res; float m=0.; for(int k=0;k<6;k++){ float a=(float(k)+jit)*2.399, r=sqrt((float(k)+.5)/6.); m+=texture2D(mask,sc+vec2(cos(a)*.35,sin(a))*r*.010*rough).r; } m/=6.;
      float fr=.10+.62*pow(1.-max(-V0.y,0.),3.2);
      vec3 col=mir*fr*(1.-m*.96)+dif*.17*(.75+.5*ns(w.xz*3.1)); col*=smoothstep(26.,8.,length(w.xz))*gain;
      col=pow(col,vec3(1./2.2)); col+=(jit-.5)/255.; gl_FragColor=vec4(col,1.); }` }));
  scene.add(floor);

  /* the visitors: dark clothes, edged by the light of the screens */
  const cloth=new THREE.MeshLambertMaterial({color:0xffffff}); cloth.onBeforeCompile=s=>{ Object.assign(s.uniforms,S); s.uniforms.camW={value:cam.matrixWorld};
    s.fragmentShader=s.fragmentShader.replace('void main() {',`uniform mat4 camW; ${LIGHT}\nvoid main() {`).replace('#include <opaque_fragment>',`
      vec3 wp=(camW*vec4(-vViewPosition,1.)).xyz, wn=normalize((camW*vec4(normalize(vNormal),0.)).xyz), to=normalize(cameraPosition-wp); vec3 got=vec3(0);
      for(int i=0;i<3;i++) for(int j=0;j<3;j++){ vec3 P; vec3 c=lamp(i,j,P); vec3 L=P-wp; float d2=dot(L,L); vec3 l=L/sqrt(d2); float f=max(dot(-l,N[i]),0.)/(d2+.35);
        float rim=pow(1.-max(dot(wn,to),0.),2.5)*max(dot(-to,l)*.5+.5,0.); got+=c*f*(max(dot(wn,l),0.)*.05+rim*.22*max(dot(wn,l)*.5+.5,0.))*wide*V[i].y/3.; }
      gl_FragColor=vec4(pow(got*gain,vec3(1./2.2)),1.);`).replace(LIGHT,LIGHT+'\nuniform float wide;').replace('#include <colorspace_fragment>',''); };
  /* the provisional figure is a jointed dummy: it is dressed. The body swells into loose clothes, then a coat and hair are added */
  function dress(o,p){ o.updateMatrixWorld(true);
    o.traverse(m=>{ if(!m.isSkinnedMesh||m.userData.done) return; m.userData.done=1; const g=m.geometry=m.geometry.clone(), P=g.attributes.position, N=g.attributes.normal; g.computeBoundingBox(); const b=g.boundingBox, sz=b.getSize(new THREE.Vector3()), up=sz.y>sz.z?'y':'z';
      const tot=p.box[up].max-p.box[up].min, lo=p.box[up].min, cm=tot/181; const X=P.clone();
      for(let i=0;i<P.count;i++){ const h=((up==='y'?P.getY(i):P.getZ(i))-lo)/tot, ax=Math.abs(P.getX(i))/tot; let a= h>.875?1.1 : h>.83?1.6 : ax>.40?.5 : ax>.12?3.2 : h>.62?3.6 : h>.45?1.6 : h>.07?3.4 : 1.2; a*=cm; X.setXYZ(i,P.getX(i)+N.getX(i)*a,P.getY(i)+N.getY(i)*a,P.getZ(i)+N.getZ(i)*a); }
      g.setAttribute('position',X); });
    const find=k=>{ let b=null; o.traverse(x=>{ if(!b&&x.isBone&&new RegExp(k+'$','i').test(x.name)) b=x; }); return b; }, hips=find('Hips'), head=find('Head'), q=new THREE.Quaternion(), sc=new THREE.Vector3(), ps=new THREE.Vector3();
    const put=(bone,geo,y,zz)=>{ const m=new THREE.Mesh(geo,cloth); m.frustumCulled=false; bone.matrixWorld.decompose(ps,q,sc); m.scale.setScalar(1/sc.y); m.position.set(0,y/sc.y,zz/sc.y); bone.add(m); return m; };
    if(p.coat&&hips){ const L=p.coat, pr=[[.12,.47],[.185,.40],[.198,.28],[.196,.12],[.212,-.02],[.226,-L*.5],[.240,-L],[.22,-L-.005]].map(([a,b])=>new THREE.Vector2(a,b)); const g=new THREE.LatheGeometry(pr,28); g.scale(1.06,1,.78);
      const A=g.attributes.position; for(let i=0;i<A.count;i++){ const y=A.getY(i), x=A.getX(i), z=A.getZ(i), f=y<0?1+.05*Math.sin(Math.atan2(z,x)*5+p.t)*Math.min(1,-y*3):1; A.setX(i,x*f); A.setZ(i,z*f); } g.computeVertexNormals(); put(hips,g,0,0); }
    if(head){ const g=new THREE.SphereGeometry(.112,24,18); g.scale(.93,1.12,1.08); put(head,g,.115,-.004);
      if(p.hair==='long'){ const g2=new THREE.CapsuleGeometry(.088,.16,6,18); g2.scale(1.15,1,.62); put(head,g2,-.005,-.055); }
      if(p.hair==='bun') put(head,new THREE.SphereGeometry(.056,16,12),.20,-.105); } }
  const crowd=new THREE.Group(), black=new THREE.MeshBasicMaterial({color:0xffffff}); scene.add(crowd); const men=[];
  new GLTFLoader().loadAsync(FIGURE).then(g=>{ const idle=g.animations.find(a=>/idle/i.test(a.name))||g.animations[0];
    PEOPLE.forEach((p,i)=>{ const o=cloneSkinned(g.scene); o.traverse(m=>{ if(m.isMesh){ m.material=cloth; m.frustumCulled=false; } }); if(!p.box){ p.box=new THREE.Box3(); o.traverse(m=>{ if(m.isSkinnedMesh){ m.geometry.computeBoundingBox(); p.box.union(m.geometry.boundingBox); } }); p.box={x:{min:p.box.min.x,max:p.box.max.x},y:{min:p.box.min.y,max:p.box.max.y},z:{min:p.box.min.z,max:p.box.max.z}}; }
      const hold=new THREE.Group(); hold.add(o); o.scale.multiplyScalar(p.h/1.81);   /* the figure is 1.81 m tall */
      hold.position.set(p.x*W/2,0,p.z*W); hold.rotation.y=p.a*Math.PI/180; crowd.add(hold);
      const mx=new THREE.AnimationMixer(o); const ac=mx.clipAction(idle); ac.play(); ac.time=p.t%idle.duration; ac.timeScale=p.s*.6;
      dress(o,p); const bone=k=>{ let b=null; o.traverse(x=>{ if(!b&&x.isBone&&new RegExp(k+'$','i').test(x.name)) b=x; }); return b; };
      men.push({p,mx,hold,head:bone('Head'),neck:bone('Neck'),spine:bone('Spine1'),hips:bone('Hips'),legs:[bone('LeftUpLeg'),bone('RightUpLeg')]}); });
    }).catch(x=>console.warn('visitors',x));
  const maskRT=new THREE.WebGLRenderTarget(8,8,{depthBuffer:true}); S.mask.value=maskRT.texture; const mcam=new THREE.PerspectiveCamera();

  /* the camera: a slow drift; on a phone it can follow the device, from the middle of the room */
  let mode='room', k=0, want=1, yaw=0, pitch=0, gyro=null, gz=null, inside=0, wantIn=0; const base=new THREE.Quaternion(), qa=new THREE.Quaternion(), qb=new THREE.Quaternion(), e=new THREE.Euler(), look=new THREE.Vector3(), pos=new THREE.Vector3(), pI=new THREE.Vector3();
  function size(){ const w=box.clientWidth,h=box.clientHeight; gl.setPixelRatio(Math.min(devicePixelRatio,phone?1.25:1.5)*(opt.scale||1)); gl.setSize(w,h,false); cam.aspect=w/h; gl.getDrawingBufferSize(S.res.value); maskRT.setSize(Math.ceil(S.res.value.x/3),Math.ceil(S.res.value.y/3)); }
  size(); addEventListener('resize',size);
  let drag=null, moved=0; const cv=gl.domElement;
  cv.addEventListener('pointerdown',ev=>{ drag={x:ev.clientX,y:ev.clientY,yaw,pitch}; moved=0; cv.setPointerCapture(ev.pointerId); });
  cv.addEventListener('pointermove',ev=>{ if(!drag) return; const dx=ev.clientX-drag.x, dy=ev.clientY-drag.y; moved=Math.max(moved,Math.hypot(dx,dy)); if(moved<6) return; const f=wantIn?.0045:.0016; yaw=drag.yaw+dx*f; pitch=Math.max(-.5,Math.min(.5,drag.pitch+dy*f)); if(!wantIn) yaw=Math.max(-.7,Math.min(.7,yaw)); });
  cv.addEventListener('pointerup',()=>{ if(drag&&moved<6) v.paused?v.play():v.pause(); drag=null; });
  /* the device's orientation, as a rotation of the camera; the first reading is "straight ahead" */
  const z=new THREE.Vector3(0,0,1), q1=new THREE.Quaternion(-Math.SQRT1_2,0,0,Math.SQRT1_2), qz=new THREE.Quaternion(), R=Math.PI/180;
  const turn=ev=>{ if(ev.alpha==null) return; e.set(ev.beta*R,ev.alpha*R,-ev.gamma*R,'YXZ'); const q=new THREE.Quaternion().setFromEuler(e).multiply(q1).multiply(qz.setFromAxisAngle(z,-((screen.orientation&&screen.orientation.angle)||0)*R));
    if(gz===null) gz=new THREE.Euler().setFromQuaternion(q,'YXZ').y; gyro=q; };

  const bFlat=btn(T.flat,()=>go(0)), bRoom=btn(T.space,()=>go(1)); let bIn=null, bNote=null;
  function go(m){ want=m?1:0; wantIn=m===2?1:0; yaw=pitch=0; mark(bFlat,m===0); mark(bRoom,m===1); if(bIn) mark(bIn,m===2); if(m!==2){ removeEventListener('deviceorientation',turn); gyro=null; } }
  bIn=btn(T.inside,async()=>{ go(2); gz=null; try{ const D=window.DeviceOrientationEvent; if(D&&D.requestPermission&&await D.requestPermission()!=='granted') return; addEventListener('deviceorientation',turn); }catch(x){} });
  const bS=btn(T.sound,b=>{ v.muted=!v.muted; mark(b,!v.muted); v.play().catch(()=>{}); });
  bNote=document.createElement('span'); bNote.textContent=T.note; bNote.style.cssText='margin-left:auto;opacity:.4;font-size:12px'; bar.appendChild(bNote);
  const x=btn('',()=>close()); x.setAttribute('aria-label','Back'); x.style.cssText+=';position:absolute;left:50%;transform:translateX(-50%);bottom:calc(100vh - 80px);padding:20px'; x.innerHTML='<i style="display:block;width:28px;height:1px;background:#fff"></i>'; mark(x,1);

  const smooth=t=>t*t*(3-2*t); let last=performance.now(), dead=false, time=0;
  function frame(now,dtf){ const dt=dtf||Math.min(.05,(now-last)/1000); last=now; time+=dt; k+=(want-k)*(1-Math.exp(-dt*1.5)); if(Math.abs(want-k)<.0005) k=want; inside+=(wantIn-inside)*(1-Math.exp(-dt*1.6));
    setFold(smooth(k));
    const tall=cam.aspect<1, hf=(tall?62:58)*R, fv=2*Math.atan(Math.tan(hf/2)/cam.aspect)/R; cam.fov=THREE.MathUtils.lerp(Math.min(fv,tall?84:50),tall?72:62,inside);
    const tv=Math.tan(cam.fov*R/2), wd=strip?W*3:W, need=Math.max(H/2/tv, wd/2/(tv*cam.aspect));                                     /* flat: the film fills the window (its three screens side by side) */
    const dr=Math.sin(time*.11), dr2=Math.sin(time*.077+1);
    const far=Math.max(W*(tall?1.9:2.1),5); pos.set(0,H/2+ROOM.lift,need).lerp(new THREE.Vector3(dr*W*.16-yaw*W*.8,ROOM.eye+.25+dr2*.12+pitch*1.5,far),smooth(k)); look.set(0,H/2+ROOM.lift,0).lerp(new THREE.Vector3(dr*.15,H*.44,0),smooth(k));
    cam.position.copy(pos); cam.lookAt(look); base.copy(cam.quaternion);
    if(inside>.001){ pI.set(0,ROOM.eye,W*.55); cam.position.lerp(pI,smooth(Math.min(1,inside))); if(gyro) qa.setFromAxisAngle(new THREE.Vector3(0,1,0),yaw-gz).multiply(gyro); else qa.setFromEuler(e.set(pitch,yaw+Math.sin(time*.09)*.12,0,'YXZ')); cam.quaternion.copy(base).slerp(qa,smooth(Math.min(1,inside))); }
    cam.updateProjectionMatrix(); cam.updateMatrixWorld();
    men.forEach((m,i)=>{ m.mx.update(dt); const t=time*m.p.s+m.p.t*9; const a=.34*Math.sin(t*.13)*Math.sin(t*.31+1), b=.07*Math.sin(t*.21); if(m.legs[0]){ m.legs[0].rotation.z-=.085; m.legs[1].rotation.z+=.085; } if(m.neck) m.neck.rotation.y+=a*.5; if(m.head){ m.head.rotation.y+=a*.7; m.head.rotation.x+=b-.04; } if(m.spine){ m.spine.rotation.y+=a*.18; m.spine.rotation.z+=.018*Math.sin(t*.27); }
      m.hold.visible=k>.35&&m.hold.position.distanceTo(cam.position)>.9; S.who.value[i].set(m.hold.position.x,m.p.h,m.hold.position.z,m.hold.visible?1:0); });
    S.gain.value=smooth(Math.min(1,k*1.4));
    gl.setRenderTarget(small); gl.render(flat,fcam);
    /* the visitors seen in the floor */
    floor.visible=false; screens.forEach(s=>s.visible=false); scene.overrideMaterial=black; mcam.projectionMatrix.copy(cam.projectionMatrix); mcam.projectionMatrixInverse.copy(cam.projectionMatrixInverse);
    crowd.scale.y=-1; black.side=THREE.BackSide; gl.setClearColor(0,1); gl.setRenderTarget(maskRT); gl.clear(); gl.render(scene,cam); crowd.scale.y=1; crowd.updateMatrixWorld(true); scene.overrideMaterial=null; floor.visible=true; screens.forEach(s=>s.visible=true);
    gl.setRenderTarget(null); gl.render(scene,cam); }
  const loop=now=>{ if(dead) return; frame(now); requestAnimationFrame(loop); };
  function close(){ if(dead) return; dead=true; removeEventListener('resize',size); removeEventListener('deviceorientation',turn); removeEventListener('keydown',key,true); v.pause(); if(hls) hls.destroy(); v.removeAttribute('src'); v.load(); box.style.opacity=0; setTimeout(()=>{ gl.dispose(); small.dispose(); maskRT.dispose(); box.remove(); },800); opt.closed&&opt.closed(); }
  const key=ev=>{ ev.stopPropagation(); if(ev.key==='Escape'||ev.key==='-') close(); if(ev.key===' '){ ev.preventDefault(); v.paused?v.play():v.pause(); } }; addEventListener('keydown',key,true);
  go(1); if(opt.manual) want=0; requestAnimationFrame(()=>{ box.style.opacity=1; });
  if(!opt.manual) requestAnimationFrame(loop);
  return { frame, go, close, video:v, men, set(o){ if('k' in o){ k=want=o.k; } if('inside' in o) inside=wantIn=o.inside; if('yaw' in o) yaw=o.yaw; }, gl };
}
