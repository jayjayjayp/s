/* jjpo.us: a film unfolded in its installation (three.js).
   Opened by the words above the film on the page of a work (SPACES in index.html)
   The screens are the only light of the room: the floor and the visitors are lit by the film itself, blurred and shrunk (no real global illumination).
   To change or add a room: ROOMS, just below.
   Source file. The site loads space.js, built from it:  npm i three@0.180.0 esbuild && npx esbuild src/space.js --bundle --minify --format=esm --outfile=space.js */
import * as THREE from 'three';

/* The rooms, in metres. x to the right, y up, z towards the visitors; angles in degrees.
   screens: cut = the part of the film it shows [left, right, bottom, top] from 0 to 1; h = its height; at = its centre; turn = towards the left (+) or the right (-); tilt = lying back (-90 = on the floor); round.
   glow = how much the light of the film is felt, matte = how much the floor reflects (1 = polished), shade = how much the visitors catch (0 = black), reach = how far the floor is seen, flat = height of the middle of the film when it is flat.
   ceiling: height of the grid. walls: plain dark walls [width, height, centre, turn].
   walls can also be {w,h,at,turn,tilt,tone,rib}: tilt 90 = faces the floor, tone = how pale, rib = ribbed, one groove every so many metres.
   top: the ceiling, instead of the grid: 'rods' (hundreds of thin rods; rods = [x0, x1, z0, z1]), 'slats' (boards that run towards the screen), 'panels' (closed black panels, double rails, small round lamps that are off), 'none'. planks: a floor of planks, along x.
   lights: walls that are lit in colour {w,h,at,turn,color}. seams: lines of light at the foot of a wall {a:[x,z], b:[x,z], wide, color}. day: the hall is not dark, this much light comes from elsewhere. blocks: benches, projectors [w,h,d,[x,y,z]]. joints: number of displays side by side in one screen.
   film: a room can hold several films of the same length, one per screen (film:0, film:1, …); flat, one sees them one at a time.
   props: photographs in the room {img (in rooms/), w, h, at, turn, tilt, light; face: 1 = a cut-out that always turns towards us}.
   carpet: a matt floor with a grain, that does not reflect. ground: the colour of the floor. stones: heaps of stones [x0, x1, z0, z1, how many]. columns: [x, z]. rails: glass railings [x0, z0, x1, z1, height of their foot]. camera.high: height of the eye. people y: standing higher.
   niche: a small lit case in a wall, with a brush [w, h, at, turn].
   camera: mid = the point it turns around [x, z], out = its distance (computer, phone), look = height it looks at, start = angle at the opening, turn = how far one can turn [min, max], inside = where one stands in "Look around" [x, z, angle].
   people: x, z, a = facing (180 looks at the back, 270 to the left), thin = narrower body, t = where the motion starts */
export const ROOMS = {
  'barren-garden': { hinge:true, height:3.2, ceiling:4.4 },   /* three screens at right angles, each a third of the film; its people are in PEOPLE */
  'winter-time': { top:'panels', carpet:1, ceiling:4.55, glow:.36, matte:.05, shade:.35, reach:32,            /* from the plan of the National Museum of Korea (file 0910): screens of 8.1 x 3.6 and 5.3 x 3.6 m, each turned a little towards the other, the right one 2.84 m closer */
    screens:[ { cut:[0,.6045,0,1], h:3.6, at:[-2.77,1.82,.62], turn:8.5 }, { cut:[.6045,1,0,1], h:3.6, at:[4.0,1.82,3.13], turn:-5.7 } ],
    walls:[ [9.6,3.6,[-6.92,1.8,6],90], [7.2,3.6,[6.93,1.8,7.2],-90] ],
    camera:{ mid:[.2,1.9], out:[12.4,11.6], look:1.95, start:.1, turn:[-.5,.5], inside:[.3,6.4,.15] },
    people:[ { who:'coat', x:-3.7, z:4.2, a:188, thin:.96, t:12 }, { who:'jacket', x:.75, z:6.7, a:172, thin:.84, t:17 }, { who:'long', x:1.5, z:6.2, a:166, thin:.97, t:4 }, { who:'slim', x:-5.3, z:6.3, a:168, thin:.86, t:9 }, { who:'bob', x:5.2, z:6.1, a:190, thin:.97, t:0 } ] },
  'afterimage': { ceiling:4.4, glow:.3, matte:.5, shade:.4, reach:26,                /* from the plan of the Busan Museum (0526), on its 1 m grid: three squares of 3 x 3 m, parallel; the left one stands 3 m in front of the middle one, the right one 1.7 m. Seen from the entrance their edges meet */
    screens:[ { cut:[0,1/3,0,1], h:3, at:[-2.91,1.5,2.99], turn:0 }, { cut:[1/3,2/3,0,1], h:3, at:[0,1.5,0], turn:0 }, { cut:[2/3,1,0,1], h:3, at:[3.03,1.5,1.7], turn:0 } ],
    walls:[ [9.9,3.6,[-.35,1.8,-.05],0], [3,3,[-2.91,1.5,2.98],0], [3,3,[3.03,1.5,1.69],0], [1.7,3,[1.53,1.5,.84],-90], [9.6,3.6,[-5.26,1.8,4.8],90], [3.8,3.6,[4.56,1.8,3.55],-90] ],
    camera:{ mid:[0,1.7], out:[9.9,9.6], look:1.65, start:.16, turn:[-.5,.5], inside:[.1,6.3,.1] },
    people:[ { who:'coat', x:-1.2, z:4.1, a:176, thin:.96, t:12 }, { who:'slim', x:1.35, z:6.1, a:196, thin:.86, t:9 }, { who:'bob', x:-4.1, z:5.9, a:166, thin:.97, t:0 }, { who:'long', x:3.4, z:4.5, a:184, thin:.97, t:4 } ] },
  'breath': { top:'none', ceiling:3.5, glow:.19, matte:.5, shade:.3, reach:24,                    /* measured on photographs of the calligraphy gallery (National Museum of Korea): one screen of about 6.5 x 2.25 m on the wall of a corridor; at its right end, on the wall at 90 degrees, the inkstone and the brush of Chusa on their plinth, in front of a narrow stone wall lit from its two sides: a photograph of the museum, projected on a wall, a plinth and a cut-out (rooms/, made by tools/brush.py). Both films are shown in this room */
    screens:[ { cut:[0,1,0,1], h:2.25, at:[0,1.51,.08], turn:0 } ],
    walls:[ {w:18.6,h:3.5,at:[-4.7,1.75,0],turn:0,tone:.05}, {w:.42,h:3.5,at:[4.6,1.75,.21],turn:-90,tone:.03}, {w:.5,h:3.5,at:[4.6,1.75,2.02],turn:-90,tone:.03}, {w:4.6,h:3.5,at:[-14,1.75,2.3],turn:90,tone:.05} ], blocks:[ [18.6,.02,.03,[-4.7,3.42,2.4]], [.5,.84,.55,[4.1,.42,1.095]] ],
    props:[ {img:'breath-wall.jpg',w:1.35,h:3.2,at:[4.62,1.6,1.095],turn:-90,light:.85}, {img:'breath-top.jpg',w:.55,h:.5,at:[4.1,.846,1.095],turn:-90,tilt:-90,light:.8}, {img:'breath-brush.png',w:.316,h:.394,at:[4.05,1.032,1.07],turn:-90,light:1.05,face:1} ],
    camera:{ mid:[1.0,.8], out:[7.7,8.6], look:1.45, start:.56, turn:[-.4,.95], inside:[-1.6,3.3,-.45] },
    people:[ { who:'coat', x:-2.75, z:2.3, a:168, thin:.96, t:12 }, { who:'slim', x:.7, z:2.5, a:186, thin:.86, t:9 } ] },
  'resonances': { ceiling:4.6, glow:.5, matte:.45, shade:.4, reach:26,                  /* two screens that meet at a right angle, each half of the film (some shots run over both). Their size is a guess: 3 m high */
    screens:[ { cut:[0,.5,0,1], h:3, at:[-1.266,1.62,1.266], turn:45 }, { cut:[.5,1,0,1], h:3, at:[1.266,1.62,1.266], turn:-45 } ],
    camera:{ mid:[0,1.6], out:[8.2,8.8], look:1.6, start:-.14, turn:[-.5,.5], inside:[.1,4.6,.1] },
    people:[ { who:'coat', x:-1.55, z:4.3, a:160, thin:.96, t:12 }, { who:'long', x:1.5, z:3.4, a:222, thin:.97, t:4 }, { who:'slim', x:2.5, z:4.9, a:205, thin:.86, t:9 } ] },
  'voyage-et-rencontre-de-la-delegation-diplomatique': { top:'slats', ceiling:4.9, glow:.62, matte:.22, shade:.25, reach:40,          /* one flat screen, 14 m long, wall to wall; from the photographs: boards on the ceiling, three projectors, a long bench */
    screens:[ { cut:[0,1,0,1], h:3.71, at:[0,2.1,.06], turn:0 } ],
    walls:[ [14.4,4.9,[0,2.45,0],0], [15,4.9,[-7.15,2.45,7.5],90], [15,4.9,[7.15,2.45,7.5],-90] ],
    blocks:[ [6.4,.42,.62,[.4,.21,5.6]], [.55,.24,.62,[-4.6,4.05,7.4]], [.05,.8,.05,[-4.6,4.5,7.4]], [.55,.24,.62,[0,4.05,7.4]], [.05,.8,.05,[0,4.5,7.4]], [.55,.24,.62,[4.6,4.05,7.4]], [.05,.8,.05,[4.6,4.5,7.4]] ],
    camera:{ mid:[0,2], out:[13.2,14.6], look:2, start:.12, turn:[-.42,.42], inside:[.2,8.4,.08] },
    people:[ { who:'coat', x:-4.7, z:4.0, a:172, thin:.96, t:12 }, { who:'slim', x:-2.0, z:7.0, a:172, thin:.86, t:9 }, { who:'long', x:2.6, z:3.3, a:190, thin:.97, t:4 }, { who:'jacket', x:3.3, z:3.6, a:200, thin:.84, t:17 }, { who:'bob', x:5.4, z:6.6, a:196, thin:.97, t:0 } ] },
  'a-room-of-quiet-contemplation': { top:'rods', rods:[-8,11.6,1.25,4.5], planks:1, ceiling:4.1, glow:.5, matte:.6, shade:.4, reach:44,     /* the corridor before the statues (National Museum of Korea), from photographs: on the left, in its box, a picture 9 m long; hundreds of thin rods; the ochre light of the room of the statues at the end */
    screens:[ { cut:[0,1,0,1], h:3.15, at:[0,1.66,.05], turn:0 } ],
    walls:[ {w:9.4,h:3.4,at:[0,1.7,0],turn:0,tone:.05}, {w:9.4,h:1.25,at:[0,3.3,.625],turn:0,tilt:90,tone:.2}, {w:1.25,h:3.3,at:[4.62,1.65,.625],turn:-90,tone:.26}, {w:1.25,h:3.3,at:[-4.62,1.65,.625],turn:90,tone:.2}, {w:16,h:.9,at:[0,3.75,1.25],turn:0,tone:.1}, {w:7,h:3.3,at:[8.12,1.65,1.25],turn:0,tone:.3}, {w:7,h:3.3,at:[-8.12,1.65,1.25],turn:0,tone:.1}, {w:20,h:4.2,at:[1.6,2.1,4.5],turn:180,tone:.13}, {w:3.3,h:1.3,at:[11.55,3.55,2.87],turn:-90,tone:.03} ],
    lights:[ {w:3.0,h:2.9,at:[11.6,1.45,3.0],turn:-90,color:[.34,.072,.013]} ], seams:[ {a:[-8.4,4.5],b:[11.6,4.5],wide:.17,color:[.95,.56,.2]}, {a:[11.6,1.5],b:[11.6,4.5],wide:.3,color:[1.1,.6,.2]} ],
    camera:{ mid:[1.4,1.0], out:[8.4,8.8], look:1.55, start:1.2, turn:[-.15,1.27], inside:[-3.4,3.3,-1.02] },
    people:[ { who:'slim', x:2.3, z:2.35, a:196, thin:.86, t:9 }, { who:'coat', x:7.6, z:2.9, a:100, thin:.96, t:12 } ] },
  '2030-1500': { flat:2.4, top:'none', ceiling:5.2, glow:1.35, matte:.05, shade:.3, reach:60, day:.012, ground:[1,.80,.60],       /* the excavated streets under Gongpyeong-dong (Insa Historic Sites Museum), from its plans, columns every 8.4 m: 14 = the floor, 5.6 x 10.5 m, seen from the walkway; 16 = the wall, 6 x 3.75 m, on the south side, and the drain in front of it (its film is missing). Looking south. Two columns that would hide the wall are left out */
    screens:[ { film:0, cut:[0,1,0,1], h:5.6, at:[-7.3,.03,10.5], turn:90, tilt:-90 }, { film:1, cut:[0,1,0,1], h:3.75, at:[0,2.05,.06], turn:0 } ],
    walls:[ {w:44,h:5.2,at:[-4,2.6,0],turn:0,tone:.12} ],
    columns:[ [-10.7,13],[-10.7,4.3],[6.13,4.3],[6.13,13],[-19.1,4.3],[-19.1,13] ],
    blocks:[ [4.7,.3,19,[-.35,.15,12.1]] ], rails:[ [-2.7,2.6,-2.7,21.6,.3],[-2.7,2.6,2,2.6,.3],[2,2.6,2,21.6,.3] ],
    stones:[ [-14,9,2.5,3.1,209],[-14,9,.35,.7,154],[-4.35,-3.0,4.6,17,99],[-11.6,-10.3,5,17,110],[-10.4,-4.2,16.0,17.3,79],[-10.4,-4.4,3.9,5.0,74],[2.6,8,5,18,132],[-18,-12,5,18,132] ],
    camera:{ mid:[-3.4,6.4], out:[17.2,19], look:.9, start:.07, turn:[-.55,.6], inside:[-1.5,8.6,.62], high:4.4, eye:1.95 },
    people:[ { who:'coat', x:-1.9, z:9.6, y:.3, a:268, thin:.96, t:12 }, { who:'long', x:-.2, z:4.6, y:.3, a:178, thin:.97, t:4 }, { who:'jacket', x:.75, z:4.9, y:.3, a:184, thin:.84, t:17 }, { who:'slim', x:-2.0, z:12.9, y:.3, a:262, thin:.86, t:9 } ] },
  'lighthouse': { top:'none', ceiling:7, glow:.9, matte:.6, shade:.5, reach:34,          /* outside, on the black ribbed front, to the left of the entrance: five displays side by side, one picture of about 10 000 x 1080. Taken as 65-inch displays: 7.2 x .81 m */
    day:.075, joints:5, screens:[ { cut:[0,1,0,1], h:.81, at:[-1.2,1.56,.05], turn:0 } ],
    walls:[ {w:9.6,h:3.9,at:[-1.5,1.95,0],turn:0,tone:.3,rib:.055}, {w:2.7,h:1.25,at:[4.65,3.375,-.35],turn:0,tone:.12}, {w:2.7,h:.5,at:[4.65,3.9,-.2],turn:0,tilt:90,tone:.12}, {w:1.6,h:3.9,at:[6.8,1.95,.0],turn:0,tone:.3,rib:.055}, {w:1.6,h:3.9,at:[3.3,1.95,-.8],turn:90,tone:.12}, {w:1.6,h:3.9,at:[6.0,1.95,-.8],turn:-90,tone:.12}, {w:4,h:3,at:[4.65,1.5,-1.6],turn:0,tone:.05}, {w:26,h:6,at:[0,6.9,-.02],turn:0,tone:1.15}, {w:8,h:9,at:[-10.3,4.5,-.02],turn:0,tone:1.15}, {w:8,h:9,at:[11.6,4.5,-.02],turn:0,tone:1.15} ],
    seams:[ {a:[3.3,-1.6],b:[6.0,-1.6],wide:.28,color:[.95,.56,.2]} ], sign:{ w:.2, h:.8, at:[2.95,1.75,.02], turn:0, words:'사유의 방' },
    camera:{ mid:[-.6,.8], out:[8.8,7.6], look:1.6, start:.32, turn:[-.6,.75], inside:[-1.0,3.6,-.1] },
    people:[ { who:'coat', x:.8, z:2.1, a:188, thin:.96, t:12 }, { who:'long', x:-4.2, z:1.7, a:160, thin:.97, t:4 }, { who:'slim', x:4.4, z:1.5, a:184, thin:.86, t:9 } ] },
  'from-the-hands': { flat:3.4, ceiling:6.3, glow:.8, matte:.4, shade:.6, reach:30,           /* measured on the museum's film (National Museum of Korea): a big round screen on the wall, one half its size almost lying on the floor in front of it, one on the right wall at the height of the big one's centre */
    screens:[ { cut:[0,.615,.38,1], h:3.2, at:[0,2.42,.12], turn:0, round:true }, { cut:[.155,.464,0,.31], h:1.6, at:[0,.26,2.5], turn:0, tilt:-75, round:true }, { cut:[.691,1,.534,.844], h:1.6, at:[4.98,2.42,2.5], turn:-90, round:true } ],
    walls:[ [11.2,4.85,[-.5,2.425,0],0], [11,4.85,[5.1,2.425,5.5],-90] ],
    camera:{ mid:[1.7,1.6], out:[9.4,10.6], look:1.9, start:.45, turn:[-.2,.85], inside:[-.8,6.6,-.35] },
    people:[ { who:'bob', x:-3.4, z:4.3, a:143, thin:.97, t:0 }, { who:'slim', x:.95, z:5.3, a:188, thin:.86, t:9 }, { who:'long', x:2.85, z:.8, a:52, thin:.97, t:4 } ] } };
/* the visitors (people.bin): people of the Microsoft Rocketbox library (MIT licence), with its recorded standing motions, packed by tools/visitors.
   x in half-widths of the middle screen, z in widths from it, a = facing in degrees (180 looks at the middle screen, 270 at the left one), thin = narrower body, t = where its motion starts */
const PEOPLE = [ { who:'bob', x:-0.35, z:0.55, a:232, thin:.97, t:0 }, { who:'slim', x:0.45, z:1.1, a:196, thin:.86, t:9 }, { who:'long', x:0.52, z:0.33, a:222, thin:.97, t:4 }, { who:'jacket', x:-0.62, z:0.35, a:222, thin:.84, t:17 }, { who:'coat', x:-0.71, z:1.14, a:200, thin:.96, t:12 } ];

const LIGHT_ = `
uniform sampler2D film; uniform vec3 O[NS], U[NS], V[NS], N[NS]; uniform vec4 part[NS]; uniform float disc[NS]; uniform float gain;
vec3 lin(vec3 c){ return pow(max(c,0.),vec3(2.2)); }
vec3 at(int i, vec2 q, float lod){ q=clamp(q,0.,1.); vec2 p=vec2(mix(part[i].x,part[i].y,q.x),mix(part[i].z,part[i].w,q.y)); return lin(textureLod(film,p,lod).rgb); }
/* what a small patch of floor or of skin receives: three soft lamps on each screen */
vec2 on(int i, vec3 P){ vec3 q=P-O[i]; return vec2(dot(q,U[i])/dot(U[i],U[i]),dot(q,V[i])/dot(V[i],V[i])); }
float area(int i){ return length(U[i])*length(V[i])/3.*mix(1.,.785,disc[i]); }
vec3 lamp(int i,int j,out vec3 P){ float u=mix((float(j)+.5)/3.,.5+(float(j)-1.)*.25,disc[i]); P=O[i]+U[i]*u+V[i]*.45; return at(i,vec2(u,.45),6.); }
/* the screens are walls: 0 when one of them stands between a point and a lamp of screen i */
float open_(vec3 a, vec3 b, int i){ float o=1.; for(int k=0;k<NS;k++){ if(k==i) continue; float da=dot(a-O[k],N[k]), db=dot(b-O[k],N[k]); if(da*db<0.){ vec2 q=on(k,mix(a,b,da/(da-db))); float in_=disc[k]>.5?1.-smoothstep(.47,.52,length(q-.5)):smoothstep(-.004,.004,q.x)*smoothstep(-.004,.03,1.-q.x)*smoothstep(-.02,.06,1.-q.y); o*=1.-in_; } } return o; }`;

export async function open(opt){ const room=ROOMS[opt.room]||ROOMS['barren-garden'], EYE=1.6, LOOK={grain:.085,halo:.62,bloom:.18,soft:.007}, DIM=.55;   /* DIM: how dark all the rooms are (1 = as before) */   /* the image as a camera would take it: grain, halation (the red-orange glow of film, close around the highlights), bloom (a wide, soft veil of light), and the visitors nearest to us slightly out of focus (share of the height of the picture). 0 = none; the film flat is never touched */
  if(!document.createElement('canvas').getContext('webgl2')) throw new Error('no 3D');   /* before anything is put on the page */
  const box=document.createElement('div'); const host=opt.host; box.style.cssText=(host?'position:absolute;inset:0;z-index:3;cursor:default;touch-action:pan-y;overflow:hidden;':'position:fixed;inset:0;z-index:60;touch-action:none;')+'background:#000;opacity:0;transition:opacity .8s;color:#fff;font:14px Georgia,serif';
  box.className='film'; const foot=document.createElement('div'); foot.style.cssText='position:absolute;left:0;right:0;bottom:0;padding:70px max(22px,min(5vw,40px)) 14px;background:linear-gradient(rgba(0,0,0,0),rgba(0,0,0,.45));transition:opacity .6s;pointer-events:none';
  const bar=document.createElement('div'); bar.style.cssText='display:flex;gap:1.6em;align-items:center;flex-wrap:wrap;pointer-events:none'; foot.appendChild(bar);
  const T=opt.words; const btn=(t,f)=>{ const b=document.createElement('button'); b.textContent=t; b.style.cssText='all:unset;cursor:pointer;pointer-events:auto;padding:10px 0;opacity:.6;transition:opacity .4s'; b.onclick=e=>{ e.stopPropagation(); f(b); }; bar.appendChild(b); return b; };
  const mark=(b,on)=>b.style.opacity=on?1:.55;
  (host||document.body).appendChild(box); box.appendChild(foot); if(host) box.addEventListener('click',e=>e.stopPropagation());   /* in the page: the room opens in the frame of the film; full screen only when asked */
  const full_=()=>document.fullscreenElement===box;

  /* the film */
  const v=document.createElement('video'); v.crossOrigin='anonymous'; v.playsInline=true; v.loop=true; v.muted=true; let hls=null;
  let reelT=null; if(opt.stills){ const c=document.createElement('canvas'); c.width=c.height=1000; const x=c.getContext('2d'); const P=await Promise.all(opt.stills.map(u=>{ const m=new Image(); m.crossOrigin='anonymous'; m.src=u; return m.decode().then(()=>m); })); const t0=performance.now();
    const draw=()=>{ const t=(performance.now()-t0)/6000, i=Math.floor(t)%P.length, f=Math.max(0,(t%1-.75)/.25); x.globalAlpha=1; x.drawImage(P[i],0,0,1000,1000); if(f){ x.globalAlpha=f; x.drawImage(P[(i+1)%P.length],0,0,1000,1000); } }; draw(); reelT=setInterval(draw,50); v.srcObject=c.captureStream(20); v.play().catch(()=>{}); }
  else if(opt.src) v.src=opt.src;
  else if(window.Hls&&Hls.isSupported()){ v.disableRemotePlayback=true; hls=new Hls({maxBufferLength:20}); hls.loadSource(opt.hls); hls.attachMedia(v);
    if(matchMedia('(pointer:coarse)').matches) hls.on(Hls.Events.MANIFEST_PARSED,()=>{ const i=hls.levels.map((l,i)=>[l.width,i]).filter(l=>l[0]<=3840).sort((a,b)=>b[0]-a[0])[0]; if(i) hls.autoLevelCapping=i[1]; }); }   /* phones: never wider than 3840, what they all can read */
  else v.src=opt.mp4;   /* old iPhones: Safari does not give the pixels of its own HLS player to WebGL, the mp4 yes */
  v.addEventListener('loadedmetadata',()=>{ if(opt.from&&v.duration>opt.from) v.currentTime=opt.from; v.play().catch(()=>{}); },{once:true});
  /* the other films of the room: silent, they follow the first */
  const more=(opt.more||[]).map(u=>{ const w=document.createElement('video'); w.crossOrigin='anonymous'; w.playsInline=true; w.loop=true; w.muted=true; w._h=null; if(!opt.src&&window.Hls&&Hls.isSupported()){ w.disableRemotePlayback=true; w._h=new Hls({maxBufferLength:20}); w._h.loadSource(u); w._h.attachMedia(w); if(matchMedia('(pointer:coarse)').matches) w._h.on(Hls.Events.MANIFEST_PARSED,()=>{ const i=w._h.levels.map((l,i)=>[l.width,i]).filter(l=>l[0]<=2100).sort((a,b)=>b[0]-a[0])[0]; if(i) w._h.autoLevelCapping=i[1]; }); } else w.src=u; w.addEventListener('loadedmetadata',()=>{ if(opt.from&&w.duration>opt.from) w.currentTime=opt.from; w.play().catch(()=>{}); },{once:true}); return w; });
  await Promise.all(more.map(w=>new Promise(ok=>{ w.addEventListener('loadeddata',ok,{once:true}); setTimeout(ok,15000); }))).then(()=>{});
  if(v.readyState<2) await new Promise((ok,no)=>{ v.addEventListener('loadeddata',ok,{once:true}); v.addEventListener('error',no,{once:true}); setTimeout(ok,15000); });
  const ratio=(v.videoWidth||1920)/(v.videoHeight||1080), hinge=!!room.hinge, multi=more.length>0, rat=j=>j?(more[j-1].videoWidth||1920)/(more[j-1].videoHeight||1080):ratio, strip=hinge&&ratio>2.8;    /* hinge: a wide file holds the three screens; else the same film stands on each, for the trial */
  const H=hinge?room.height:room.screens[0].h, W=hinge?H*(strip?ratio/3:ratio):6;
  const PN=hinge? (strip?[[0,1/3],[1/3,2/3],[2/3,1]]:[[0,1],[0,1],[0,1]]).map(p=>({cut:[...p,0,1],w:W,h:H})) : room.screens.map(q=>({...q,w:q.h*rat(q.film||0)*(q.cut[1]-q.cut[0])/(q.cut[3]-q.cut[2])}));
  const FH=hinge?H:H/(PN[0].cut[3]-PN[0].cut[2]), FW=hinge?(strip?W*3:W):FH*ratio, FY=hinge?H/2:room.flat||Math.max(FH/2,1.6);    /* the film flat, as one picture */
  const LIGHT=LIGHT_.replace(/NS/g,PN.length), folk=hinge?PEOPLE.map(p=>({...p,x:p.x*W/2,z:p.z*W})):room.people;

  const phone=matchMedia('(pointer:coarse)').matches;
  const gl=new THREE.WebGLRenderer({antialias:false,powerPreference:'high-performance'}); gl.outputColorSpace=THREE.LinearSRGBColorSpace; gl.toneMapping=THREE.NoToneMapping;
  gl.domElement.style.cssText='position:absolute;inset:0;width:100%;height:100%;display:block'; box.insertBefore(gl.domElement,foot);
  const scene=new THREE.Scene(), cam=new THREE.PerspectiveCamera(50,1,.05,120);
  const tex=new THREE.VideoTexture(v); tex.colorSpace=THREE.NoColorSpace; tex.minFilter=tex.magFilter=THREE.LinearFilter; tex.generateMipmaps=false;
  const TX=[tex,...more.map(w=>{ const t=new THREE.VideoTexture(w); t.colorSpace=THREE.NoColorSpace; t.minFilter=t.magFilter=THREE.LinearFilter; t.generateMipmaps=false; return t; })], NF=TX.length;

  /* a small copy of the film with all its blurred versions: reflections and light read it */
  const small=new THREE.WebGLRenderTarget(1024,512,{generateMipmaps:true,minFilter:THREE.LinearMipmapLinearFilter,magFilter:THREE.LinearFilter,depthBuffer:false});
  const flat=new THREE.Scene(), fcam=new THREE.OrthographicCamera(-1,1,1,-1,0,1); TX.forEach((t,j)=>{ const m=new THREE.Mesh(new THREE.PlaneGeometry(2/NF,2),new THREE.MeshBasicMaterial({map:t,toneMapped:false,depthTest:false})); m.position.x=-1+(2*j+1)/NF; flat.add(m); });   /* several films: side by side in the small copy */

  const glow=room.glow||1; const S={ film:{value:small.texture}, O:{value:PN.map(()=>new THREE.Vector3())}, U:{value:PN.map(()=>new THREE.Vector3())}, V:{value:PN.map(()=>new THREE.Vector3())}, N:{value:PN.map(()=>new THREE.Vector3())}, disc:{value:PN.map(q=>q.round?1:0)},
    part:{value:PN.map(p=>new THREE.Vector4((p.cut[0]+(p.film||0))/NF,(p.cut[1]+(p.film||0))/NF,p.cut[2],p.cut[3]))}, gain:{value:1}, who:{value:folk.map(()=>new THREE.Vector4(0,1,0,0))}, mask:{value:null}, vis:{value:1}, res:{value:new THREE.Vector2()}, wide:{value:W}, warm:{value:0}, focus:{value:8}, soft:{value:0} };

  /* the three screens */
  const screens=PN.map(q=>{ const [a,b,c,d]=q.cut, g=q.round?new THREE.CircleGeometry(q.h/2,96):new THREE.PlaneGeometry(q.w,q.h), uv=g.attributes.uv; for(let i=0;i<uv.count;i++) uv.setXY(i,a+(b-a)*uv.getX(i),c+(d-c)*uv.getY(i));
    const m=new THREE.Mesh(g,new THREE.MeshBasicMaterial({map:TX[q.film||0],toneMapped:false,side:THREE.FrontSide})); scene.add(m); return m; });
  let fold=0; const D2R=Math.PI/180, home=hinge?[]:PN.map(q=>({ p0:new THREE.Vector3(((q.cut[0]+q.cut[1])/2-.5)*FW,FY+((q.cut[2]+q.cut[3])/2-.5)*FH,0), p1:new THREE.Vector3(...q.at), q0:new THREE.Quaternion(), q1:new THREE.Quaternion().setFromEuler(new THREE.Euler((q.tilt||0)*D2R,q.turn*D2R,0,'YXZ')) }));
  let face=0; const fw=()=>multi?PN[face].w:FW, fh=()=>multi?PN[face].h:FH, setFace=f=>{ face=f; home.forEach((q,i)=>q.p0.set(i===f?0:(i>f?1:-1)*(PN[i].w+fw()+12),FY,0)); }; if(multi) setFace(opt.face||0);   /* several films: flat, the chosen one is in front of us, the others wait at the side */
  function setFold(k){ fold=k;
    if(hinge){ const t=k*90*D2R, c=Math.cos(t), s=Math.sin(t), C=[[-W/2-W*c/2,W*s/2],[0,0],[W/2+W*c/2,W*s/2]]; screens.forEach((m,i)=>{ m.position.set(C[i][0],H/2,C[i][1]); m.rotation.y=i===0?t:i===2?-t:0; }); }
    else screens.forEach((m,i)=>{ m.position.lerpVectors(home[i].p0,home[i].p1,k); m.quaternion.slerpQuaternions(home[i].q0,home[i].q1,k); });
    screens.forEach((m,i)=>{ const q=m.quaternion, U=S.U.value[i].set(PN[i].w,0,0).applyQuaternion(q), V=S.V.value[i].set(0,PN[i].h,0).applyQuaternion(q); S.N.value[i].set(0,0,1).applyQuaternion(q); S.O.value[i].copy(m.position).addScaledVector(U,-.5).addScaledVector(V,-.5); }); }
  setFold(0);
  /* from behind, a screen is a black wall */
  screens.forEach(m=>m.add(new THREE.Mesh(m.geometry,new THREE.MeshBasicMaterial({color:0x020203,toneMapped:false,side:THREE.BackSide}))));

  /* the floor: the film upside down, blurrier as it goes away from the wall, and its glow; the visitors stand in the way of both */
  const n=folk.length;
  /* coloured lights that do not come from the film: lines of light at the foot of a wall, and the reflection of the lit walls */
  const g3=a=>`vec3(${a.map(q=>(+q).toFixed(4)).join(',')})`, g2=a=>`vec2(${a.map(q=>(+q).toFixed(4)).join(',')})`;
  const WARM=(room.seams||[]).map(q=>`{ float d=seg(w.xz,${g2(q.a)},${g2(q.b)}); vec2 e_=normalize(${g2(q.b)}-${g2(q.a)}), n_=vec2(-e_.y,e_.x)*sign(dot(${g2(room.camera.mid)}-${g2(q.a)},vec2(-e_.y,e_.x))); if(dot(w.xz-${g2(q.a)},n_)>-.005) col+=${g3(q.color)}*warm/gain*(exp(-d/${q.wide.toFixed(3)})*.5+exp(-d/${(q.wide*4).toFixed(3)})*.035); }`).join('')
    +(room.lights||[]).map(q=>{ const t=q.turn*Math.PI/180, N=[Math.sin(t),0,Math.cos(t)], U=[Math.cos(t),0,-Math.sin(t)]; return `{ vec3 C=${g3(q.at)}, N0=${g3(N)}, U0=${g3(U)}; float dn=dot(R,N0); if(dn<-.001){ float t=dot(C-w,N0)/dn; if(t>0.&&t<wall){ vec3 p=w+R*t-C; float b=.02+.07*t*rough, x=dot(p,U0), y=p.y; col+=${g3(q.color)}*warm/gain*fr*.55*smoothstep(-b,b,${(q.w/2).toFixed(3)}-abs(x))*smoothstep(-b,b,${(q.h/2).toFixed(3)}-abs(y))*(1.-m*.96); } } vec3 L=C-w; float d2=dot(L,L); col+=${g3(q.color)}*warm/gain*max(dot(-L,N0),0.)*L.y/(d2*d2+.4)*${(q.w*q.h*.25).toFixed(3)}; }`; }).join('');
  const floor=new THREE.Mesh(new THREE.PlaneGeometry(90,90).rotateX(-Math.PI/2), new THREE.ShaderMaterial({ uniforms:S, vertexShader:'varying vec3 w; void main(){ w=(modelMatrix*vec4(position,1.)).xyz; gl_Position=projectionMatrix*viewMatrix*vec4(w,1.); }',
    fragmentShader:`precision highp float; varying vec3 w; uniform vec4 who[${n}]; uniform sampler2D mask; uniform vec2 res; uniform float wide, warm; ${LIGHT}
    float h2(vec2 p){ vec3 q=fract(vec3(p.xyx)*.1031); q+=dot(q,q.yzx+33.33); return fract((q.x+q.y)*q.z); }
    float seg(vec2 p, vec2 a, vec2 b){ vec2 d=b-a; return length(p-a-d*clamp(dot(p-a,d)/dot(d,d),0.,1.)); }
    float ns(vec2 p){ vec2 i=floor(p), f=fract(p); f=f*f*(3.-2.*f); return mix(mix(h2(i),h2(i+vec2(1,0)),f.x),mix(h2(i+vec2(0,1)),h2(i+vec2(1,1)),f.x),f.y); }
    void main(){ vec3 V0=normalize(w-cameraPosition), R=vec3(V0.x,-V0.y,V0.z); float rough=.75+.5*ns(w.xz*1.7)+.25*ns(w.xz*9.);
      float wall=1e6; for(int k=0;k<${PN.length};k++){ float dn=dot(R,N[k]); if(dn>.001){ float t=dot(O[k]-w,N[k])/dn; if(t>0.){ vec2 q=on(k,w+R*t); if(disc[k]>.5?length(q-.5)<.5:q.x>0.&&q.x<1.&&q.y>0.&&q.y<1.) wall=min(wall,t); } } }
      vec3 mir=vec3(0), dif=vec3(0); float jit=h2(gl_FragCoord.xy);
      for(int i=0;i<${PN.length};i++){
        float dn=dot(R,N[i]); if(dn<-.001){ float t=dot(O[i]-w,N[i])/dn; if(t>0.&&t<wall){
          vec2 q=on(i,w+R*t); float b=.012+.055*t*rough, bx=b/length(U[i])*1.0, by=b/length(V[i])*1.9;
          float lod=clamp(log2(b*300.),0.,6.); vec3 c=vec3(0); for(int k=0;k<6;k++){ float a=(float(k)+jit)*2.399, r=sqrt((float(k)+.5)/6.); c+=at(i,q+vec2(cos(a)*bx,sin(a)*by)*r,lod); } c/=6.;
          float e=smoothstep(-bx,bx,q.x)*smoothstep(-bx,bx,1.-q.x)*smoothstep(-by,by,q.y)*smoothstep(-by,by,1.-q.y); if(disc[i]>.5) e=1.-smoothstep(.5-by,.5+by,length(q-.5)); mir+=c*e*smoothstep(.0,.16,-dn); } }
        for(int j=0;j<3;j++){ vec3 P; vec3 c=lamp(i,j,P); vec3 L=P-w; float d2=dot(L,L); vec3 l=L/sqrt(d2); float f=max(dot(-l,N[i]),0.)*l.y/(d2+.35);
          float sh=open_(w,P,i); for(int k=0;k<${n};k++){ vec2 a=who[k].xz-w.xz, d=P.xz-w.xz; float s=clamp(dot(a,d)/max(dot(d,d),1e-4),0.,1.); float gap=length(a-d*s), yy=(P.y-w.y)*s; float r=.2+.16*length(a); sh*=1.-who[k].w*(1.-smoothstep(who[k].y*.12,who[k].y*.12+r,gap))*step(yy,who[k].y)*.85; }
          dif+=c*f*sh*area(i)/3.1416; } }
      vec2 sc=gl_FragCoord.xy/res; float m=0.; for(int k=0;k<6;k++){ float a=(float(k)+jit)*2.399, r=sqrt((float(k)+.5)/6.); m+=texture2D(mask,sc+vec2(cos(a)*.35,sin(a))*r*.010*rough).r; } m/=6.;
      float fr=.17+.83*pow(1.-max(-V0.y,0.),3.2);
      vec3 col=mir*fr*${(room.matte||1).toFixed(2)}*(1.-m*.96)+dif*.40*(.75+.5*ns(w.xz*3.1))${room.ground?`*${g3(room.ground)}*(.55+.6*ns(w.xz*.9)+.35*ns(w.xz*7.))`:''}${room.carpet?`*mix(1.,max(0.,-.25+1.5*ns(w.xz*46.)+1.*ns(w.xz*19.)),1.-smoothstep(.012,.06,fwidth(w.z)))*(.55+.55*ns(w.xz*.7)+.45*ns(w.xz*5.))*2.4`:''}; ${WARM}${room.planks?`
      { float r0=floor(w.z/.17), x0=w.x/2.3+h2(vec2(r0,3.))*7., fz=fwidth(w.z)/.17, fx=fwidth(w.x)/2.3, dz=abs(fract(w.z/.17+.5)-.5), dx=abs(fract(x0+.5)-.5); float id=h2(vec2(r0,floor(x0)));
        col*=mix(1.,(.62+.7*id)*(.86+.28*ns(vec2(w.x*2.5,w.z*60.+id*40.))),1.-smoothstep(.3,1.2,fz)); col*=1.-.7*clamp((.018-dz)/max(fz,1e-4)+.5,0.,1.)*min(1.,.036/max(fz,.036)+.25); col*=1.-.6*clamp((.0016-dx)/max(fx,1e-5)+.5,0.,1.)*min(1.,.0032/max(fx,.0032)); }`:''}
      ${room.day?`{ float o=1.; for(int k=0;k<${n};k++) o*=1.-who[k].w*.75*exp(-dot(w.xz-who[k].xz,w.xz-who[k].xz)*9.); col+=vec3(1.,.92,.8)*${room.day.toFixed(3)}*warm/gain*${(.42*DIM).toFixed(3)}*o*(.85+.3*ns(w.xz*.6))*(1.-.35*m)*smoothstep(-.05,.9,w.z); }`:''}
      col*=smoothstep(${(room.reach||26).toFixed(1)},${((room.reach||26)*.31).toFixed(1)},length(w.xz))*gain;
      col=pow(col,vec3(1./2.2)); col+=(jit-.5)/255.; gl_FragColor=vec4(col,1.); }` }));
  scene.add(floor);

  /* the visitors: black and opaque. Only a breath of the light of the screens on the edges that face them; nothing of the picture behind them, or they look transparent */
  const dress=(hair,fade)=>{ const c=new THREE.MeshLambertMaterial({color:0xffffff,transparent:true,side:hair?THREE.DoubleSide:THREE.FrontSide}); if(hair){ c.alphaMap=hair; c.alphaTest=.35; } c.onBeforeCompile=s=>{ Object.assign(s.uniforms,S); s.uniforms.fade=fade; s.uniforms.camW={value:cam.matrixWorld};
    s.fragmentShader=s.fragmentShader.replace('void main() {',`uniform mat4 camW; ${LIGHT}\nuniform float wide, vis, fade, focus, soft;\nvoid main() {`).replace('#include <opaque_fragment>',`
      vec3 wp=(camW*vec4(-vViewPosition,1.)).xyz, wn=normalize((camW*vec4(normalize(vNormal),0.)).xyz), to=normalize(cameraPosition-wp); vec3 got=vec3(0);
      for(int i=0;i<${PN.length};i++) for(int j=0;j<3;j++){ vec3 P; vec3 c=lamp(i,j,P); vec3 L=P-wp; float d2=dot(L,L); vec3 l=L/sqrt(d2); float f=max(dot(-l,N[i]),0.)/(d2+.35);
        float rim=pow(1.-abs(dot(wn,to)),4.)*max(dot(-to,l)*.5+.5,0.); got+=c*f*(pow(max(dot(wn,l)*.6+.4,0.),2.)*.0012+rim*.03*max(dot(wn,l)*.5+.5,0.))*area(i); }
      gl_FragColor=vec4(pow(got*gain*${(room.shade||1).toFixed(2)},vec3(1./2.2)),vis<1.?vis*fade:1.-clamp((focus/length(vViewPosition)-1.12)*.7,0.,1.)*soft*.94);   /* opaque: alpha carries how much out of focus */`).replace('#include <colorspace_fragment>',''); }; return c; };
  const crowd=new THREE.Group(), black=new THREE.MeshBasicMaterial({color:0xffffff}); scene.add(crowd); const men=[];
  Promise.resolve(opt.visitors()).then(buf=>{ const L=new DataView(buf).getUint32(0,true), list=JSON.parse(new TextDecoder().decode(new Uint8Array(buf,4,L))), B=4+L, NB=22;
    return Promise.all(folk.map(async(p,i)=>{ const d=list.find(q=>q.name===p.who), g=new THREE.BufferGeometry(), n=d.n;
      const P=new Int16Array(buf,B+d.p,n*4), pos=new Float32Array(n*3); for(let k=0;k<n;k++){ pos[k*3]=P[k*4]/16000; pos[k*3+1]=P[k*4+1]/16000; pos[k*3+2]=P[k*4+2]/16000; }
      g.setAttribute('position',new THREE.BufferAttribute(pos,3)); g.setAttribute('normal',new THREE.BufferAttribute(new Int8Array(buf,B+d.nm,n*4),4,true)); g.setAttribute('uv',new THREE.BufferAttribute(new Uint16Array(buf,B+d.uv,n*2),2,true)); g.setAttribute('skinIndex',new THREE.BufferAttribute(new Uint8Array(buf,B+d.j,n*4),4)); g.setAttribute('skinWeight',new THREE.BufferAttribute(new Uint8Array(buf,B+d.w,n*4),4,true)); g.setIndex(new THREE.BufferAttribute(new Uint16Array(buf,B+d.f,d.body+d.hair),1));
      g.addGroup(0,d.body,0); const fade={value:1}, cloth=dress(null,fade); let coat=cloth; if(d.a){ const im=await createImageBitmap(new Blob([new Uint8Array(buf,B+d.a,d.al)],{type:'image/png'}),{imageOrientation:'none'}); const c=document.createElement('canvas'); c.width=im.width; c.height=im.height; c.getContext('2d').drawImage(im,0,0); const t=new THREE.CanvasTexture(c); t.flipY=false; t.wrapS=t.wrapT=THREE.RepeatWrapping; coat=dress(t,fade); } g.addGroup(d.body,d.hair,1);
      const bones=d.bind.map(b=>{ const o=new THREE.Bone(); o.position.set(b[0],b[1],b[2]); o.quaternion.set(b[3],b[4],b[5],b[6]); return o; });
      const m=new THREE.SkinnedMesh(g,[cloth,coat]); m.frustumCulled=false; bones.forEach(b=>m.add(b)); m.updateMatrixWorld(true); m.bind(new THREE.Skeleton(bones));
      const hold=new THREE.Group(); hold.add(m); hold.scale.set(p.thin,1,p.thin); hold.position.set(p.x,p.y||0,p.z); hold.rotation.y=p.a*Math.PI/180; crowd.add(hold); p.h=d.h;
      men.push({p,i,hold,fade,skin:[...new Set([cloth,coat])],bones,F:d.F,fps:d.fps,mo:new Int16Array(buf,B+d.m,d.F*NB*7),t:p.t}); })); }).catch(x=>console.warn('visitors',x));
  const live=(m,dt)=>{ m.t+=dt; const x=(m.t*m.fps)%m.F, a=Math.floor(x), f=x-a, A=a*154, C=((a+1)%m.F)*154, M=m.mo; m.bones.forEach((b,k)=>{ const i=A+k*7, j=C+k*7, w=q=>M[i+q]+(M[j+q]-M[i+q])*f; b.position.set(w(0)/16000,w(1)/16000,w(2)/16000); b.quaternion.set(w(3),w(4),w(5),w(6)).normalize(); }); };

  /* the ceiling of the museum: a grid of beams and thin bars, spots that are off, and the big air ducts above; painted black, seen only by the light of the screens */
  const facing=[];   /* cut-outs: always turned towards us */
  let lamp1=null; const roof=new THREE.Group(), low=new THREE.Group(); scene.add(roof); crowd.add(low);   /* low: what stands on the floor, seen in its reflections like the visitors */ const Y=room.ceiling, ZC=4;
  const sky={value:1}, paint=(tone,grid,rib)=>new THREE.ShaderMaterial({ uniforms:{...S,gain:sky,tone:{value:tone}}, transparent:!!grid, depthWrite:!grid, side:grid?THREE.DoubleSide:THREE.FrontSide,
    vertexShader:'varying vec3 w, nn; varying vec2 lo; void main(){ lo=position.xy; mat4 m=modelMatrix;\n#ifdef USE_INSTANCING\n m=m*instanceMatrix;\n#endif\n w=(m*vec4(position,1.)).xyz; nn=mat3(m)*normal; gl_Position=projectionMatrix*viewMatrix*vec4(w,1.); }',
    fragmentShader:`precision highp float; varying vec3 w, nn; varying vec2 lo; uniform float wide, tone; ${LIGHT}
    float h2(vec2 p){ vec3 q=fract(vec3(p.xyx)*.1031); q+=dot(q,q.yzx+33.33); return fract((q.x+q.y)*q.z); }
    /* thin bars, exact at any distance: the share of the pixel that the bar covers */
    float bar(float x,float step,float half_){ float f=max(fwidth(x),1e-5), d=abs(fract(x/step+.5)-.5)*step; return clamp((half_-d)/f+.5,0.,1.)*min(1.,2.*half_/f+.15)*mix(1.,min(1.,2.*half_/step*3.),smoothstep(step*.35,step,f)); }
    void main(){ vec3 n=normalize(nn), e=vec3(0); float a=1.;
      ${grid?`a=max(bar(w.x-.10,.20,.0055),bar(w.z,.20,.0055)); if(a<.004) discard;`:''}
      for(int i=0;i<${PN.length};i++) for(int j=0;j<3;j++){ vec3 P; vec3 c=lamp(i,j,P); vec3 L=P-w; float d2=dot(L,L); vec3 l=L/sqrt(d2); float f=max(dot(-l,N[i])*.85+.15,0.)/(d2+.5); e+=c*f*open_(w,P,i)*${grid?'(.45*max(-l.y,0.)+.4*length(l.xz))':'max(dot(n,l),0.)'}*area(i); }
      ${rib?`{ float x=lo.x/${rib.toFixed(3)}, f=fwidth(x), q=.5+.5*cos(x*6.2832); e*=mix(.55,.12+.88*smoothstep(.12,.6,q),1.-smoothstep(.25,.8,f)); }`:''}${room.day?`e+=vec3(1.,.93,.82)*${room.day.toFixed(3)}*(.5+.5*smoothstep(0.,4.5,w.y))${rib?`*mix(.7,.35+.65*smoothstep(.1,.6,.5+.5*cos(lo.x/${rib.toFixed(3)}*6.2832)),1.-smoothstep(.25,.8,fwidth(lo.x)/${rib.toFixed(3)}))`:''}/${glow.toFixed(2)};`:''}vec3 col=e*tone*gain*smoothstep(${((room.reach||26)*.65).toFixed(1)},${((room.reach||26)*.19).toFixed(1)},length(w.xz-vec2(0.,${(ZC).toFixed(2)}))); col=pow(col,vec3(1./2.2)); col+=(h2(gl_FragCoord.xy)-.5)/255.; gl_FragColor=vec4(col,a); }` });
  /* the closed ceiling of Winter Time, from its installation photographs (space-16): black matt panels, wide black channels towards the screens, and across them big double rails of satin metal that catch the light of the screens; round lamps, off, with a shiny rim */
  const panels=()=>{ const m=paint(.11); m.fragmentShader=m.fragmentShader.replace('vec3 col=e*tone*gain',`
      { vec2 f=max(fwidth(w.xz),1e-5); float gx=abs(fract(w.x/3.2+.5)-.5)*3.2, rz=(fract(w.z/1.9+.5)-.5)*1.9, gz=abs(rz);
        #define LN(d,h,f) (clamp((h-d)/f+.5,0.,1.)*min(1.,2.*h/f))
        float joint=LN(gx,.075,f.x), bed=LN(gz,.12,f.y), s1=LN(abs(gz-.052),.036,f.y), hot=LN(abs(gz-.046),.013,f.y);
        vec3 V=normalize(cameraPosition-w), sp=vec3(0.), sr=vec3(0.); vec2 cell=floor(w.xz/1.5), c=(fract(w.xz/1.5)-.5)*1.5; c.x+=(h2(cell)-.5)*.6; float on_=step(.35,h2(cell+7.)), q=length(c), fq=max(f.x,f.y);
        for(int i=0;i<${PN.length};i++) for(int j=0;j<3;j++){ vec3 P; vec3 k=lamp(i,j,P); vec3 L=P-w; float d2=dot(L,L); L/=sqrt(d2); vec3 H=normalize(L+V); float at=max(dot(-L,N[i])*.85+.15,0.)*area(i)/(d2+.5), t=H.x; sp+=k*at*(pow(max(1.-t*t,0.),14.)*1.1+pow(max(1.-t*t,0.),90.)*2.6); sr+=k*at*(.35+smoothstep(.1,.95,dot(normalize(c+1e-4),normalize(L.xz+1e-4)))*1.6); }
        float ring=LN(abs(q-.082),.017,fq)*on_, hole=clamp((.068-q)/fq+.5,0.,1.)*on_, bulb=LN(q,.028,fq)*on_;
        float t=.8+.4*h2(floor(vec2(w.x/3.2+.5,w.z/1.9+.5))); t=mix(t,.12,bed); t=mix(t,.02,joint); t=mix(t,.25,hole); e*=t*(1.-ring);
        e+=(sp*(s1*.5+hot*1.8)*(1.-joint)*3.4+sr*(ring*2.+bulb*2.4))/tone; }
      vec3 col=e*tone*gain`); return m; };
  { const add=(g,m,x,y,z)=>{ const o=new THREE.Mesh(g,m); o.position.set(x,y,z); roof.add(o); return o; }, skin=paint(.15), pipe=paint(.24), far=paint(.04);
    if(!room.top){ add(new THREE.PlaneGeometry(36,36).rotateX(Math.PI/2),paint(.17,true),0,Y,ZC);                               /* thin bars, every 20 cm: small, the room looks bigger */
    const N=22, st=.8, beam=new THREE.InstancedMesh(new THREE.BoxGeometry(1,1,1),skin,(2*N+1)*2), M=new THREE.Matrix4(); let c=0;
    for(let i=-N;i<=N;i++){ beam.setMatrixAt(c++,M.makeScale(.045,.045,36).setPosition(i*st+.1,Y+.01,ZC)); beam.setMatrixAt(c++,M.makeScale(36,.045,.045).setPosition(0,Y+.01,i*st+.1+ZC)); } beam.frustumCulled=false; roof.add(beam);
    /* a duct: a big soft tube with its rings */
    const duct=(pts,rad,ring)=>{ rad*=.62; const cu=new THREE.CatmullRomCurve3(pts.map(q=>new THREE.Vector3(...q)),false,'catmullrom',.12), len=cu.getLength(), seg=Math.round(len*(ring?20:4)), g=new THREE.TubeGeometry(cu,seg,rad,20,false); if(ring){ const p=g.attributes.position, nr=g.attributes.normal; for(let i=0;i<p.count;i++){ const q=Math.floor(i/21), b=(q%4===0?.022:0)-.011*((q*7919%13)/13); p.setXYZ(i,p.getX(i)+nr.getX(i)*b,p.getY(i)+nr.getY(i)*b,p.getZ(i)+nr.getZ(i)*b); } g.computeVertexNormals(); } add(g,pipe,0,0,0); };
    const T=Y+.46; duct([[-3.1,T,-6],[-3.1,T,2],[-3.0,T,5.2],[-1.2,T,7.2],[2.4,T,7.6],[12,T,7.6]],.36,1); duct([[3.0,T+.1,-6],[3.0,T+.1,5.0],[3.4,T+.1,12],[3.4,T+.1,20]],.30,1); duct([[-12,T+.15,3.1],[-3.4,T+.15,3.1]],.24,1); duct([[-.2,T-.05,1.2],[1.4,T-.05,1.4],[2.8,T+.05,2.2]],.20,1); duct([[-5.6,T,12],[-2,T,11.2],[3.2,T,11.6]],.30,1);
    duct([[.6,Y+.32,-6],[.6,Y+.32,18]],.055); duct([[.85,Y+.36,-6],[.85,Y+.36,18]],.035); duct([[-12,Y+.42,4.6],[12,Y+.42,4.6]],.05); duct([[-6.2,Y+.3,-6],[-6.2,Y+.3,18]],.07);
    add(new THREE.BoxGeometry(.56,.24,14),pipe,-7.6,T,5); add(new THREE.BoxGeometry(14,.22,.44),pipe,1,T+.25,9.6);
    for(const [x,z] of [[-1.55,3.6],[1.75,5.7],[-1.55,8.4],[4.6,3.4]]) for(let i=0;i<7;i++) add(new THREE.BoxGeometry(.022,.03,.72),pipe,x+i*.043,Y+.06,z);     /* air vents */
    }
    if(room.top==='panels') add(new THREE.PlaneGeometry(40,40).rotateX(Math.PI/2),panels(),0,Y,ZC);
    else if(room.top!=='none') add(new THREE.PlaneGeometry(40,40).rotateX(Math.PI/2),far,0,Y+(room.top==='rods'?.5:room.top?1.25:.95),ZC);
    if(room.top==='slats'){ const o=new THREE.InstancedMesh(new THREE.BoxGeometry(1,1,1),paint(.4),64), Mx=new THREE.Matrix4(); for(let i=0;i<64;i++) o.setMatrixAt(i,Mx.makeScale(.035,.2,15).setPosition((i-31.5)*.24,Y-.1,7.6)); o.frustumCulled=false; roof.add(o); }
    if(room.top==='rods'){ const [x0,x1,z0,z1]=room.rods, st=.155, P=[]; let sd=7; const rnd=()=>(sd=(sd*16807)%2147483647)/2147483647;          /* thin rods of different lengths, each with a point of light at its tip */
      for(let x=x0;x<x1;x+=st) for(let z=z0+.1;z<z1-.05;z+=st) P.push([x+(rnd()-.5)*.07,z+(rnd()-.5)*.07,.28+rnd()*.42]);
      const o=new THREE.InstancedMesh(new THREE.CylinderGeometry(.006,.006,1,5,1,true),paint(.5),P.length), Mx=new THREE.Matrix4(), tip=new Float32Array(P.length*3); P.forEach(([x,z,l],i)=>{ o.setMatrixAt(i,Mx.makeScale(1,l,1).setPosition(x,Y+.12-l/2,z)); tip.set([x,Y+.115-l,z],i*3); }); o.frustumCulled=false; roof.add(o);
      const g=new THREE.BufferGeometry(); g.setAttribute('position',new THREE.BufferAttribute(tip,3)); const pt=new THREE.Points(g,new THREE.ShaderMaterial({transparent:true,depthWrite:false,uniforms:{warm:S.warm,res:S.res}, vertexShader:'uniform vec2 res; varying float a; void main(){ vec4 p=modelViewMatrix*vec4(position,1.); gl_Position=projectionMatrix*p; float s=.019*projectionMatrix[1][1]*res.y*.5/-p.z; gl_PointSize=max(s,1.6); a=min(1.,s*s/2.56+.04)*(.55+.45*fract(sin(dot(position.xz,vec2(12.9,78.2)))*43758.5)); }', fragmentShader:'uniform float warm; varying float a; void main(){ float d=length(gl_PointCoord-.5); gl_FragColor=vec4(vec3(.72,.66,.58),a*warm*.62*smoothstep(.5,.2,d)); }'})); pt.frustumCulled=false; roof.add(pt); }
    for(const q of room.walls||[]){ const o=Array.isArray(q)?{w:q[0],h:q[1],at:q[2],turn:q[3]}:q, m=add(new THREE.PlaneGeometry(o.w,o.h),paint(o.tone||.10,false,o.rib),...o.at); m.rotation.set((o.tilt||0)*D2R,o.turn*D2R,0,'YXZ'); }
    for(const [w,h,d,at] of room.blocks||[]){ const m=new THREE.Mesh(new THREE.BoxGeometry(w,h,d),paint(.12)); m.position.set(...at); (at[1]<1?low:roof).add(m); }
    for(const q of room.lights||[]){ const m=add(new THREE.PlaneGeometry(q.w,q.h),new THREE.ShaderMaterial({uniforms:{warm:S.warm},vertexShader:'varying vec2 p; void main(){ p=position.xy; gl_Position=projectionMatrix*modelViewMatrix*vec4(position,1.); }',fragmentShader:`uniform float warm; varying vec2 p; float h2(vec2 p){ vec3 q=fract(vec3(p.xyx)*.1031); q+=dot(q,q.yzx+33.33); return fract((q.x+q.y)*q.z); } float ns(vec2 p){ vec2 i=floor(p), f=fract(p); f=f*f*(3.-2.*f); return mix(mix(h2(i),h2(i+vec2(1,0)),f.x),mix(h2(i+vec2(0,1)),h2(i+vec2(1,1)),f.x),f.y); }
      void main(){ float y=p.y/${q.h.toFixed(2)}+.5; vec3 c=${g3(q.color)}*(.42+.5*exp(-y*3.2)+.22*y)*(.8+.28*ns(p*1.3+4.)+.14*ns(p*vec2(9.,5.)))*warm; c*=1.-.35*smoothstep(.2,.0,.5-abs(p.x/${q.w.toFixed(2)})); gl_FragColor=vec4(pow(c,vec3(1./2.2))+(h2(gl_FragCoord.xy)-.5)/255.,1.); }`}),...q.at); m.rotation.y=q.turn*D2R; }
    for(const q of room.props||[]){ if(!opt.asset) break; const t=new THREE.TextureLoader().load(opt.asset(q.img)); t.colorSpace=THREE.NoColorSpace; t.anisotropy=8; const m=add(new THREE.PlaneGeometry(q.w,q.h),new THREE.ShaderMaterial({transparent:/png$/.test(q.img),uniforms:{t:{value:t},warm:S.warm},vertexShader:'varying vec2 u; void main(){ u=uv; gl_Position=projectionMatrix*modelViewMatrix*vec4(position,1.); }',fragmentShader:`uniform sampler2D t; uniform float warm; varying vec2 u; void main(){ vec4 c=texture2D(t,u); gl_FragColor=vec4(c.rgb*${q.light.toFixed(2)}*warm,c.a); }`}),...q.at); m.rotation.set((q.tilt||0)*D2R,q.turn*D2R,0,'YXZ'); if(q.face) facing.push(m); }
    if(room.columns){ const m=paint(.3); room.columns.forEach(([x,z])=>add(new THREE.BoxGeometry(.95,Y,.95),m,x,Y/2,z)); }
    if(room.rails){ const bar_=paint(.7), post=paint(.35); room.rails.forEach(([x0,z0,x1,z1,y])=>{ const L=Math.hypot(x1-x0,z1-z0), a=Math.atan2(x1-x0,z1-z0), top=add(new THREE.BoxGeometry(.035,.03,L),bar_,(x0+x1)/2,y+1.05,(z0+z1)/2); top.rotation.y=a; const n=Math.round(L/1.6); for(let i=0;i<=n;i++) add(new THREE.BoxGeometry(.018,1.05,.018),post,x0+(x1-x0)*i/n,y+.52,z0+(z1-z0)*i/n); }); }
    if(room.stones){ let sd=11; const rnd=()=>(sd=(sd*16807)%2147483647)/2147483647, L=[]; for(const [x0,x1,z0,z1,n] of room.stones) for(let i=0;i<n;i++){ const s=.09+rnd()*rnd()*.36; L.push([x0+(x1-x0)*rnd(),s*.3,z0+(z1-z0)*rnd(),s,rnd()]); }
      const g=new THREE.DodecahedronGeometry(1,0), o=new THREE.InstancedMesh(g,paint(.5),L.length), Mx=new THREE.Matrix4(), Qx=new THREE.Quaternion(); L.forEach(([x,y,z,s,t],i)=>o.setMatrixAt(i,Mx.compose(new THREE.Vector3(x,y,z),Qx.setFromEuler(new THREE.Euler(t*.7,t*40,t*.5)),new THREE.Vector3(s,s*(.5+.35*t),s*(.7+.3*t))))); o.frustumCulled=false; roof.add(o); }
    if(room.joints) for(let i=1;i<room.joints;i++){ const q=PN[0], m=add(new THREE.PlaneGeometry(.006,q.h),new THREE.MeshBasicMaterial({color:0x020203,toneMapped:false}),q.at[0]+(i/room.joints-.5)*q.w,q.at[1],q.at[2]+.004); }
    if(room.sign){ const q=room.sign, c=document.createElement('canvas'); c.width=128; c.height=512; const x=c.getContext('2d'); x.fillStyle='#fff'; x.textAlign='center'; x.font='72px "Noto Serif KR","Nanum Myeongjo",Batang,serif'; [...q.words.replace(' ','')].forEach((a,i)=>x.fillText(a,64,90+i*104)); const t=new THREE.CanvasTexture(c), m=add(new THREE.PlaneGeometry(q.w,q.h),new THREE.ShaderMaterial({transparent:true,uniforms:{t:{value:t},warm:S.warm},vertexShader:'varying vec2 u; void main(){ u=uv; gl_Position=projectionMatrix*modelViewMatrix*vec4(position,1.); }',fragmentShader:'uniform sampler2D t; uniform float warm; varying vec2 u; void main(){ gl_FragColor=vec4(vec3(.62,.58,.5),texture2D(t,u).a*warm); }'}),...q.at); m.rotation.y=q.turn*D2R; }
    if(room.niche){ const q=room.niche, c=document.createElement('canvas'), H2=1024, W2=Math.round(H2*q.w/q.h); c.width=W2; c.height=H2; const x=c.getContext('2d'); x.fillStyle='#070504'; x.fillRect(0,0,W2,H2);
      let g=x.createRadialGradient(W2/2,H2*.30,10,W2/2,H2*.42,H2*.52); g.addColorStop(0,'rgba(226,184,126,.62)'); g.addColorStop(.45,'rgba(150,108,64,.30)'); g.addColorStop(1,'rgba(20,12,6,0)'); x.fillStyle=g; x.fillRect(0,0,W2,H2);
      if(!q.empty){ const m=W2*.5, y0=H2*.17, y1=H2*.60, y2=H2*.80, w=W2*.019; x.save(); x.filter='blur(9px)'; x.fillStyle='rgba(0,0,0,.6)'; x.fillRect(m+w*2.2,y0+14,w*2,y2-y0-30); x.restore();     /* its shadow on the back of the case */
      x.strokeStyle='#1a120b'; x.lineWidth=2; x.beginPath(); x.moveTo(m,H2*.07); x.lineTo(m,y0); x.stroke();
      g=x.createLinearGradient(m-w,0,m+w,0); g.addColorStop(0,'#2b1a0e'); g.addColorStop(.35,'#a87a48'); g.addColorStop(.6,'#5d3c20'); g.addColorStop(1,'#1a0f07'); x.fillStyle=g; x.fillRect(m-w,y0,w*2,y1-y0); x.fillStyle='#1c130c'; x.fillRect(m-w*1.35,y1-6,w*2.7,26);
      g=x.createLinearGradient(m-w*2.4,0,m+w*2.4,0); g.addColorStop(0,'#120d09'); g.addColorStop(.4,'#6b5844'); g.addColorStop(1,'#0c0805'); x.fillStyle=g; x.beginPath(); x.moveTo(m-w*1.25,y1+20); x.bezierCurveTo(m-w*2.7,y1+90,m-w*2,y2-70,m,y2); x.bezierCurveTo(m+w*2,y2-70,m+w*2.7,y1+90,m+w*1.25,y1+20); x.fill();
      } x.strokeStyle='#000'; x.lineWidth=26; x.strokeRect(0,0,W2,H2);
      const t=new THREE.CanvasTexture(c); t.colorSpace=THREE.NoColorSpace; t.anisotropy=8; if(q.photo){ const im=new Image(); im.crossOrigin='anonymous'; im.onload=()=>{ x.drawImage(im,0,0,W2,H2); t.needsUpdate=true; }; im.src=q.photo; } lamp1=new THREE.Mesh(new THREE.PlaneGeometry(q.w,q.h),new THREE.MeshBasicMaterial({map:t,toneMapped:false})); lamp1.position.set(...q.at); lamp1.rotation.y=q.turn*D2R; roof.add(lamp1); }
    /* the spots, off, below the grid */
    if(!room.top){ let c=0; const M=new THREE.Matrix4(), can=new THREE.InstancedMesh(new THREE.CylinderGeometry(.038,.043,.125,16),skin,77), arm=new THREE.InstancedMesh(new THREE.BoxGeometry(.011,.1,.025),skin,77), Q=new THREE.Quaternion(), one1=new THREE.Vector3(1,1,1);
    for(let a=0;a<7;a++) for(let b=0;b<11;b++){ const x=(a-3)*2.4+.1, z=-1.1+b*1.6+(a%2)*.8, t=(a*37+b*61)%17/17; can.setMatrixAt(c,M.compose(new THREE.Vector3(x,Y-.145,z),Q.setFromEuler(new THREE.Euler((t-.5)*.9,0,((t*7)%1-.5)*.8)),one1)); arm.setMatrixAt(c++,M.makeTranslation(x+.043,Y-.07,z)); } can.frustumCulled=arm.frustumCulled=false; roof.add(can,arm); } }
  /* the camera: what is drawn in shot is finished here */
  const shot=new THREE.WebGLRenderTarget(8,8,{samples:phone?0:4,generateMipmaps:false}), hA=new THREE.WebGLRenderTarget(8,8,{depthBuffer:false}), hB=new THREE.WebGLRenderTarget(8,8,{depthBuffer:false}), wA=new THREE.WebGLRenderTarget(8,8,{depthBuffer:false}), wB=new THREE.WebGLRenderTarget(8,8,{depthBuffer:false});
  const quad=new THREE.Mesh(new THREE.PlaneGeometry(2,2)), qs=new THREE.Scene(); quad.frustumCulled=false; qs.add(quad); const VQ='varying vec2 u; void main(){ u=uv; gl_Position=vec4(position.xy,0.,1.); }', full=(f,un)=>new THREE.ShaderMaterial({vertexShader:VQ,fragmentShader:'precision highp float; varying vec2 u;'+f,uniforms:un,depthTest:false,depthWrite:false});
  const pick=full(`uniform sampler2D t; uniform vec2 px; void main(){ vec3 c=vec3(0); for(int y=0;y<2;y++) for(int x=0;x<2;x++) c+=texture2D(t,u+(vec2(x,y)-.5)*2.*px).rgb; c*=.25; float l=dot(c,vec3(.3,.6,.1)); gl_FragColor=vec4(c*smoothstep(.22,.85,l),1.); }`,{t:{value:shot.texture},px:{value:new THREE.Vector2()}});
  const blur=full(`uniform sampler2D t; uniform vec2 d; void main(){ vec3 c=vec3(0); float s=0.; for(int i=-8;i<=8;i++){ float x=float(i), w=exp(-x*x/22.); c+=texture2D(t,u+d*x).rgb*w; s+=w; } gl_FragColor=vec4(c/s,1.); }`,{t:{value:null},d:{value:new THREE.Vector2()}});
  const fin=full(`uniform sampler2D t, halo, veil; uniform vec2 px; uniform float R, amt, bl, grain, time;
    float h(vec2 p){ vec3 q=fract(vec3(p.xyx)*.1031); q+=dot(q,q.yzx+33.33); return fract((q.x+q.y)*q.z); }
    void main(){ vec4 c0=texture2D(t,u); vec3 c=c0.rgb; float cp=(1.-c0.a)*R;
      if(R>.3){ vec3 F=vec3(0), B=vec3(0); float A=0., nb=0., j=h(gl_FragCoord.xy)*6.283; const int N=${phone?16:30};
        for(int i=0;i<N;i++){ float a=float(i)*2.39996+j, r=sqrt((float(i)+.5)/float(N))*R; vec4 s=texture2D(t,u+vec2(cos(a),sin(a))*r*px); float cs=(1.-s.a)*R; if(cs>.3){ if(r<=max(cs,.6)){ float w=min(R*R/(cs*cs),float(N)*.5)/float(N); F+=s.rgb*w; A+=w; } } else if(r<=cp){ B+=s.rgb; nb+=1.; } }
        vec3 bg=cp>.3?(nb>0.?B/nb:c):c; c=A>1.?F/A:F+bg*(1.-A); }
      vec3 H=texture2D(halo,u).rgb, B2=texture2D(veil,u).rgb; float l=dot(c,vec3(.3,.6,.1)), hl=dot(H,vec3(.3,.6,.1)); c+=(vec3(1.,.30,.09)*hl*.85+H*.15)*amt*pow(max(1.-l,0.),3.); c+=B2*bl*(1.-c);
      float f=floor(time*24.); vec2 g=gl_FragCoord.xy+vec2(f*17.13,f*9.71); float n=(h(g)+h(g+31.7)+h(floor(g*.62)+91.3))/3.-.5; l=dot(c,vec3(.3,.6,.1)); c+=n*grain*(.35+1.3*sqrt(clamp(l,0.,1.))*(1.-.65*l)); gl_FragColor=vec4(c,1.); }`,{t:{value:shot.texture},halo:{value:hA.texture},veil:{value:wA.texture},bl:{value:0},px:{value:new THREE.Vector2()},R:{value:0},amt:{value:0},grain:{value:0},time:{value:0}});
  const pass=(m,to)=>{ quad.material=m; gl.setRenderTarget(to); gl.render(qs,fcam); };
  function develop(q){ const W2=shot.width, H2=shot.height; pick.uniforms.px.value.set(1/W2,1/H2); pass(pick,hA); const st=H2*.0021; blur.uniforms.t.value=hA.texture; blur.uniforms.d.value.set(st/W2,0); pass(blur,hB); blur.uniforms.t.value=hB.texture; blur.uniforms.d.value.set(0,st/H2); pass(blur,hA);
    /* the bloom: the same highlights, much smaller and much more blurred */
    { const w2=wA.width, h2=wA.height; blur.uniforms.t.value=hA.texture; blur.uniforms.d.value.set(1.3/w2,0); pass(blur,wB); blur.uniforms.t.value=wB.texture; blur.uniforms.d.value.set(0,1.3/h2); pass(blur,wA); blur.uniforms.t.value=wA.texture; blur.uniforms.d.value.set(2.2/w2,0); pass(blur,wB); blur.uniforms.t.value=wB.texture; blur.uniforms.d.value.set(0,2.2/h2); pass(blur,wA); }
    const U=fin.uniforms; U.bl.value=LOOK.bloom*q; U.px.value.set(1/W2,1/H2); U.R.value=LOOK.soft*H2*Math.max(1,.75*W2/H2/1.2); U.amt.value=LOOK.halo*q; U.grain.value=LOOK.grain*q; U.time.value=grainT%60; pass(fin,null); }
  let grainT=0;
  const maskRT=new THREE.WebGLRenderTarget(8,8,{depthBuffer:true}); S.mask.value=maskRT.texture; const mcam=new THREE.PerspectiveCamera();

  /* the camera: it turns only when the visitor turns it, around the vertical; on a phone it can follow the device, from the middle of the room */
  let dead=false, k=0, want=1, yaw=0, yw=room.camera?room.camera.start:-.2, pw=0, pitch=0, gyro=null, gz=null, inside=0, wantIn=0; const base=new THREE.Quaternion(), qa=new THREE.Quaternion(), qb=new THREE.Quaternion(), e=new THREE.Euler(), look=new THREE.Vector3(), pos=new THREE.Vector3(), pI=new THREE.Vector3();
  function size(){ let w=box.clientWidth,h=box.clientHeight; { const c=gl.domElement.style; if(host&&!full_()){ [w,h]=opt.view(); c.inset='auto'; c.left='0'; c.width=w+'px'; c.height=h+'px'; c.top='50%'; c.transform='translateY(-50%)'; box.style.touchAction='pan-y'; } else { c.inset='0'; c.width=c.height='100%'; c.transform='none'; if(host) box.style.touchAction='none'; } }   /* the picture has the size of the room's frame from the start; the frame of the page opens around it */ gl.setPixelRatio(Math.min(devicePixelRatio,phone?1.25:1.5)*(opt.scale||1)); gl.setSize(w,h,false); cam.aspect=w/h; gl.getDrawingBufferSize(S.res.value); maskRT.setSize(Math.ceil(S.res.value.x/3),Math.ceil(S.res.value.y/3)); shot.setSize(S.res.value.x,S.res.value.y); [hA,hB].forEach(q=>q.setSize(Math.ceil(S.res.value.x/4),Math.ceil(S.res.value.y/4))); { const h=108, w=Math.ceil(h*S.res.value.x/S.res.value.y); wA.setSize(w,h); wB.setSize(w,h); } }
  size(); addEventListener('resize',size); const fsc=()=>{ dress_(); size(); wake(); }; document.addEventListener('fullscreenchange',fsc); let seen=true; const eye=host&&new IntersectionObserver(q=>seen=q[q.length-1].isIntersecting); if(eye) eye.observe(host);
  let drag=null, moved=0; const cv=gl.domElement;
  cv.addEventListener('pointerdown',ev=>{ drag={x:ev.clientX,y:ev.clientY,yaw,pitch}; moved=0; cv.setPointerCapture(ev.pointerId); });
  cv.addEventListener('pointermove',ev=>{ if(!drag) return; const dx=ev.clientX-drag.x, dy=ev.clientY-drag.y; moved=Math.max(moved,Math.hypot(dx,dy)); if(moved<6) return; yaw=drag.yaw+dx*.0045; if(!wantIn) { const t=room.camera?room.camera.turn:[-.6,.6]; yaw=Math.max(t[0],Math.min(t[1],yaw)); }; });
  cv.addEventListener('pointercancel',()=>drag=null);
  cv.addEventListener('pointerup',()=>{ if(drag&&moved<6) toggle(); drag=null; });
  /* the device's orientation, as a rotation of the camera; the first reading is "straight ahead" */
  const z=new THREE.Vector3(0,0,1), q1=new THREE.Quaternion(-Math.SQRT1_2,0,0,Math.SQRT1_2), qz=new THREE.Quaternion(), R=Math.PI/180;
  const turn=ev=>{ if(ev.alpha==null) return; e.set(ev.beta*R,ev.alpha*R,-ev.gamma*R,'YXZ'); const q=new THREE.Quaternion().setFromEuler(e).multiply(q1).multiply(qz.setFromAxisAngle(z,-((screen.orientation&&screen.orientation.angle)||0)*R));
    if(gz===null) gz=new THREE.Euler().setFromQuaternion(q,'YXZ').y; gyro=q; };

  /* "Flat": the visitors fade; in one move the room opens and the camera goes straight to the screen that the one-screen version of the film
     (opt.one, same length) shows at that moment; that version then takes over, at the same instant. Going back does the same the other way.
     Without opt.one, the three screens end side by side. */
  let one=null, oneH=null, oneOn=false, rest=false, panel=-1, asked=0, turnNo=0; const solo=!!(opt.one&&strip); const film=()=>oneOn?one:v;
  const eyeC=document.createElement('canvas'); eyeC.width=48; eyeC.height=27; const eyeX=eyeC.getContext('2d',{willReadFrequently:true});
  const peek=(el,a,b)=>{ eyeX.drawImage(el,a*el.videoWidth,0,b*el.videoWidth,el.videoHeight,0,0,48,27); return eyeX.getImageData(0,0,48,27).data; };
  function which(){ try{ const o=peek(one,0,1), d=[0,1,2].map(i=>{ const q=peek(v,i/3,1/3); let e=0; for(let j=0;j<q.length;j++) e+=(q[j]-o[j])**2; return Math.sqrt(e/q.length); }), b=d.indexOf(Math.min(...d)); if(panel<0||d[b]<.6*Math.min(...d.filter((_,i)=>i!==b))) panel=b; }catch(x){ if(panel<0) panel=1; } }
  /* if the other version is late: the screen with the brightest figure */
  function guess(){ try{ const d=[0,1,2].map(i=>{ const q=peek(v,i/3,1/3), l=[]; for(let j=0;j<q.length;j+=4) l.push(q[j]+q[j+1]+q[j+2]); l.sort((a,b)=>b-a); return l.slice(2,14).reduce((a,b)=>a+b,0); }); panel=d.indexOf(Math.max(...d)); }catch(x){ panel=1; } }
  /* opt.one.cuts: [second, screen, second, screen…], the edit of the one-screen version */
  const cut=t=>{ const c=opt.one&&opt.one.cuts; if(!c) return -1; let q=c[1]; for(let i=0;i<c.length;i+=2) if(t>=c[i]) q=c[i+1]; return q; };
  function readyOne(){ if(!solo||dead) return;
    if(!one){ one=document.createElement('video'); one.crossOrigin='anonymous'; one.playsInline=true; one.loop=true; one.muted=true; one.style.cssText='position:absolute;inset:0;width:100%;height:100%;object-fit:contain;opacity:0;transition:opacity .5s;pointer-events:none'; box.insertBefore(one,foot); wire(one);
      if(opt.one.src) one.src=opt.one.src; else if(window.Hls&&Hls.isSupported()){ one.disableRemotePlayback=true; oneH=new Hls({startPosition:v.currentTime,maxBufferLength:6}); oneH.loadSource(opt.one.hls); oneH.attachMedia(one); } else one.src=opt.one.hls;
      one.addEventListener('loadedmetadata',()=>{ one.currentTime=v.currentTime; },{once:true}); } }
  function callOne(){ if(!solo) return; panel=cut(v.currentTime+(playing?2:0)); asked=time; const was=one; readyOne(); if(was) one.currentTime=v.currentTime+(playing?.15:0);
    if(playing) one.play().catch(()=>{}); }
  function follow(){ if(want!==0||!solo||oneOn) return; const late=one.readyState>1?v.currentTime-one.currentTime:9;
    if(panel<0){ if(one.readyState>1&&!one.seeking&&Math.abs(late)<.5) which(); else if(time-asked>1.5) guess(); }
    if(one.readyState<2||one.seeking) return;
    if(Math.abs(late)>.6&&Math.abs(late)<v.duration-2) one.currentTime=v.currentTime+(playing?.12:0); else one.playbackRate=Math.abs(late)<.02?1:1+Math.max(-.2,Math.min(.2,late*1.5));
    if(playing===one.paused) playing?one.play().catch(()=>{}):one.pause();
    if(panel>=0&&k<.02&&inside<.01&&Math.abs(late)<.06){ oneOn=true; one.playbackRate=1; one.style.opacity=1; const n=++turnNo; setTimeout(()=>{ if(n!==turnNo||dead) return; one.muted=hush; v.pause(); rest=true; show(); oneTex(); },600); } }
  /* going back: the room opens at once around the one-screen film, which stays on its screen until the three-screen film has caught up */
  let late=false, since=0, lit=1; const oneTex=()=>{ if(!spot){ const t=new THREE.VideoTexture(one); t.colorSpace=THREE.NoColorSpace; t.minFilter=t.magFilter=THREE.LinearFilter; t.generateMipmaps=false; spot=new THREE.Mesh(new THREE.PlaneGeometry(W,H),new THREE.MeshBasicMaterial({map:t,toneMapped:false})); } return spot; }; let spot=null;
  function leaveOne(then){ const n=++turnNo, was=rest; rest=false; if(!was){ one.style.opacity=0; oneOn=false; then(); return; }
    const c=cut(one.currentTime); if(c>=0) panel=c; else which(); const sp=oneTex(); screens[panel].add(sp); sp.position.z=.004; sp.visible=true; sp.material.map.needsUpdate=true; late=true; since=time; lit=0; v.muted=true; v.currentTime=one.currentTime+(playing?.25:0); if(playing) v.play().catch(()=>{}); then();
    frames=0; }
  let frames=9;
  function catchUp(dt){ if(frames<4&&++frames===4) one.style.opacity=0;   /* the film above fades once its copy is on the screen of the room */
    if(late&&time-since>4){ late=false; oneOn=false; one.playbackRate=1; one.muted=true; v.muted=hush; spot.visible=false; one.pause(); }   /* a slow line: the other screens come anyway */
    if(late){ const d=v.currentTime-one.currentTime; if(v.readyState>2&&!v.seeking){ if(Math.abs(d)>.8&&Math.abs(d)<v.duration-2) v.currentTime=one.currentTime+(playing?.3:0); else { one.playbackRate=Math.abs(d)<.03?1:1+Math.max(-.25,Math.min(.25,d*2)); if(Math.abs(d)<.05||!playing){ late=false; oneOn=false; one.playbackRate=1; one.muted=true; v.muted=hush; spot.visible=false; one.pause(); show(); } } } }
    else if(want&&one&&!one.paused&&!oneOn) one.pause(); if(!late) lit+=(1-lit)*(1-Math.exp(-dt*2.5));
    if(playing&&time-again>.7){ again=time; const f=film(); if(f.paused&&!f.seeking) f.play().catch(()=>{ f.muted=true; hush=true; $1('.snd',ct).classList.add('muted'); f.play().catch(()=>{}); }); } }

  const bFlat=btn(T.flat,()=>go(0)), bRoom=btn(T.space,()=>go(1)); let bIn=null, bNote=null;
  const first=()=>room.camera?room.camera.start:(act()-1)*.2;
  const act=()=>{ const c=cut(film().currentTime||opt.from||0); return c<0?0:c; };
  function go(m,f){ if(multi&&!m&&f!==undefined&&f!==face&&(want===0||!playing||1)){ const was=want===0; if(was||k<.02) setFace(f); else { setFace(f); } if(was){ opt.mode&&opt.mode(0,face); return; } } if(!m&&want===0) return; if(m&&oneOn&&!late) leaveOne(()=>{ want=1; wantIn=m===2?1:0; }); else { want=m?1:0; wantIn=m===2?1:0; if(!m){ if(late){ late=oneOn=false; lit=1; spot.visible=false; v.muted=hush; one.muted=true; } callOne(); } } if(m){ yaw=m===2?(room.camera?room.camera.inside[2]:(1-act())*.95):first(); pitch=0; } mark(bFlat,m===0); mark(bRoom,m===1); if(bIn) mark(bIn,m===2); opt.mode&&opt.mode(m,face); if(m!==2){ removeEventListener('deviceorientation',turn); gyro=null; } }
  const around=async()=>{ if(wantIn){ go(1); return; } go(2); gz=null; try{ const D=window.DeviceOrientationEvent; if(D&&D.requestPermission&&await D.requestPermission()!=='granted') return; addEventListener('deviceorientation',turn); }catch(x){} }; bIn=btn(T.inside,around);
  bNote=document.createElement('span'); bNote.textContent=T.note; bNote.style.cssText='margin-left:auto;opacity:.4;font-size:12px'; bar.appendChild(bNote);
  /* the − : in the page it is the page's own; full screen it stands in the middle, above the pause, and leaves the full screen */
  const x=btn('',()=>full_()?document.exitFullscreen():close()); x.setAttribute('aria-label','Back'); x.style.cssText+=';position:absolute;left:50%;top:calc(50% - 84px);transform:translate(-50%,-50%);padding:22px;transition:opacity .6s;z-index:2'; x.innerHTML='<i style="display:block;width:28px;height:1px;background:#fff"></i>'; box.appendChild(x);
  const dress_=()=>{ const f=!host||full_(); x.style.display=f?'':'none'; bFlat.style.display=f&&!opt.noflat?'':'none'; bRoom.style.display=f?'':'none'; bar.style.display=f?'flex':'none'; };   /* in the page these words stand above the frame, with the others */ dress_();
  const mk=(tag,cls,html)=>{ const q=document.createElement(tag); q.className=cls; q.innerHTML=html; return q; }, $1=(c,q)=>q.querySelector(c);
  const big=mk('div','fbox on','<svg class="go" viewBox="0 0 84 84"><polygon class="pl" points="34,29 55,42 34,55"/><g class="ps"><line x1="37" y1="30" x2="37" y2="54"/><line x1="47" y1="30" x2="47" y2="54"/></g></svg>'); big.style.cssText='position:absolute;inset:0;aspect-ratio:auto;background:none;pointer-events:none'; box.insertBefore(big,foot);
  const ct=mk('div','ctl on','<button class="pp" aria-label="Play"><svg viewBox="0 0 16 16"><g class="i-pause"><rect x="3.5" y="2.5" width="2.6" height="11"/><rect x="9.9" y="2.5" width="2.6" height="11"/></g><polygon class="i-play" points="4,2.5 13.5,8 4,13.5"/></svg></button><div class="bar"><i></i><b></b></div><span class="tc">00:00 / 00:00</span><button class="snd muted" aria-label="Sound"><svg viewBox="0 0 16 16"><g class="i-on"><polygon points="2,6 5,6 9,3 9,13 5,10 2,10"/><path d="M11 5.5q2 2.5 0 5" fill="none" stroke="currentColor"/></g><g class="i-off"><polygon points="2,6 5,6 9,3 9,13 5,10 2,10"/><path d="M11 6l4 4M15 6l-4 4" stroke="currentColor"/></g></svg></button><button class="fs" aria-label="Full screen"><svg viewBox="0 0 16 16"><path d="M2 6V2h4M10 2h4v4M14 10v4h-4M6 14H2v-4"/></svg></button>');
  ct.style.cssText='position:relative;padding:12px 0 6px;background:none;pointer-events:auto'; foot.appendChild(ct); if(opt.stills) ct.style.visibility='hidden';
  const line=$1('.bar',ct), done=$1('.bar b',ct), clock=$1('.tc',ct), two=q=>String(Math.floor(q)).padStart(2,'0'), tc=q=>two((q||0)/60)+':'+two((q||0)%60);
  let grab=false, hush=true, playing=true, again=0, idle=0; line.style.touchAction='none'; line.style.height='24px';
  const tell=t=>{ const f=film(); done.style.width=(f.duration?t/f.duration*100:0)+'%'; clock.textContent=tc(t)+' / '+tc(f.duration); };
  const show=()=>show_();
  function toggle(){ playing=!playing; [v,one].forEach(f=>{ if(f&&(f===film()||(f===v&&late))) playing?f.play().catch(()=>{}):f.pause(); }); if(!playing&&film().paused) show(); wake(); }
  const show_=()=>{ big.classList.toggle('paused',!playing); $1('.pp',ct).classList.toggle('paused',!playing); if(!playing) wake(); };
  function wake(){ box.classList.remove('idle'); foot.style.opacity=1; x.style.opacity=1; opt.idle&&opt.idle(false,!playing); clearTimeout(idle); idle=setTimeout(()=>{ if(playing&&!grab&&!dead){ box.classList.add('idle'); foot.style.opacity=0; x.style.opacity=0; opt.idle&&opt.idle(true,false); } },2600); }
  function wire(f){ ['play','playing','pause'].forEach(n=>f.addEventListener(n,()=>{ if(f===film()) show(); })); ['timeupdate','durationchange'].forEach(n=>f.addEventListener(n,()=>{ if(f===film()&&!grab) tell(f.currentTime); })); }
  wire(v); $1('.pp',ct).onclick=toggle; let aim=0, sent=0;
  const seek=(ev,end)=>{ const f=film(), b=line.getBoundingClientRect(); if(!f.duration) return; aim=Math.max(0,Math.min(.999,(ev.clientX-b.left)/b.width))*f.duration; tell(aim); const now=performance.now(); if(end||now-sent>180&&!f.seeking){ sent=now; f.currentTime=aim; } };
  line.addEventListener('pointerdown',ev=>{ grab=true; line.setPointerCapture(ev.pointerId); seek(ev); wake(); }); line.addEventListener('pointermove',ev=>{ if(grab){ seek(ev); wake(); } }); ['pointerup','pointercancel'].forEach(n=>line.addEventListener(n,ev=>{ if(!grab) return; if(n==='pointerup') seek(ev,true); grab=false; wake(); }));
  $1('.snd',ct).onclick=()=>{ hush=!hush; film().muted=hush; $1('.snd',ct).classList.toggle('muted',hush); };
  const fsb=$1('.fs',ct); if(!box.requestFullscreen) fsb.style.display='none'; fsb.onclick=()=>{ document.fullscreenElement?document.exitFullscreen():box.requestFullscreen(); };
  ['pointermove','pointerdown'].forEach(n=>box.addEventListener(n,wake,{passive:true}));

  function keepUp(){ for(const w of more){ if(w.readyState<2) continue; if(playing!==!w.paused) playing?w.play().catch(()=>{}):w.pause(); if(v.seeking||w.seeking||v.readyState<2) continue; const d=w.currentTime-v.currentTime, D=v.duration||1e9; if(Math.abs(d)>.6&&Math.abs(d)<D-2){ w.currentTime=v.currentTime+(playing?.12:0); } else w.playbackRate=Math.abs(d)<.03||Math.abs(d)>1?1:1+Math.max(-.2,Math.min(.2,-d*1.5)); if(!playing&&Math.abs(d)>.05&&Math.abs(d)<D-2) w.currentTime=v.currentTime; } }
  const smooth=t=>t*t*(3-2*t); let last=performance.now(), time=0, run=1;
  function frame(now,dtf){ const dt=dtf||Math.min(.05,(now-last)/1000); last=now; time+=dt; run+=((playing?1:0)-run)*(1-Math.exp(-dt*7)); if(run<.01&&!playing) run=0; { const to=want===0&&solo&&panel<0?1:want; k+=(to-k)*(1-Math.exp(-dt*(to?1.5:1.9))); } follow(); keepUp(); catchUp(dt); if(solo&&!one&&want&&time>3.5) readyOne(); { const vt=want&&k>.45?1:0; S.vis.value+=(vt-S.vis.value)*(1-Math.exp(-dt*(vt?4:3.2))); if(Math.abs(vt-S.vis.value)<.004) S.vis.value=vt; } if(Math.abs(want-k)<.0005) k=want; inside+=(wantIn-inside)*(1-Math.exp(-dt*(wantIn?1.6:2.6)));
    setFold(smooth(k));
    const tall=cam.aspect<1, hf=(tall?62:58)*R, fv=2*Math.atan(Math.tan(hf/2)/cam.aspect)/R; cam.fov=THREE.MathUtils.lerp(Math.min(fv,tall?84:50),tall?72:62,inside);
    const tv=Math.tan(cam.fov*R/2), need=Math.max(fh()/2/tv, fw()/2/(tv*cam.aspect));                                     /* flat: the film fills the window (its three screens side by side) */
    if(!wantIn){  const g=1-Math.exp(-dt*6); yw+=(yaw-yw)*g; pw+=(pitch-pw)*g; } const ang=-yw, K=room.camera, cz=K?K.mid[1]:W*.42, cx=K?K.mid[0]:0, out=K?K.out[tall?1:0]:Math.max(W*(tall?1.55:1.6),5), far=out, turnX=cx+Math.sin(ang)*far, turnZ=cz+Math.cos(ang)*far; const at1=solo&&panel>=0, need1=Math.max(H/2/tv,W/2/(tv*cam.aspect)); if(at1){ const x=(panel-1)*W; pos.set(x,H/2,need1); look.set(x,H/2,0); } else { pos.set(0,FY,need); look.set(0,FY,0); }   /* where that screen will be once flat: the camera slides, it does not turn */
    pos.lerp(new THREE.Vector3(turnX,(K&&K.high||EYE+.1)+pw*1.4,turnZ),smooth(k)); look.lerp(K?new THREE.Vector3(cx,K.look+(tall?.15:0)-pw*.3,cz*(1-Math.cos(ang)*.6)):new THREE.Vector3(-Math.sin(ang)*W*.12,H*(tall?.56:.53)-pw*.3,cz*(1-Math.cos(ang)*.6)),smooth(k));
    cam.position.copy(pos); cam.lookAt(look); base.copy(cam.quaternion);
    if(inside>.001){ room.camera?pI.set(room.camera.inside[0],room.camera.eye||EYE,room.camera.inside[1]):pI.set(W*.12,EYE,W*.5); cam.position.lerp(pI,smooth(Math.min(1,inside))); if(gyro) qa.setFromAxisAngle(new THREE.Vector3(0,1,0),yaw-gz).multiply(gyro); else qa.setFromEuler(e.set(0,yaw,0,'YXZ'));   /* with the hand the view only turns around the vertical; with the phone held up (gyroscope) one looks freely, up and down too */ cam.quaternion.copy(base).slerp(qa,smooth(Math.min(1,inside))); }
    cam.updateProjectionMatrix(); cam.updateMatrixWorld();
    screens.forEach((m,i)=>m.material.color.setScalar((multi&&i!==face?smooth(Math.min(1,k*1.6)):1)*(!at1||i===panel?1:smooth(Math.min(1,k*1.15)))*(i===panel?1:lit))); black.color.setScalar(S.vis.value);   /* the other two screens go out */
    sky.value=S.gain.value*Math.pow(smooth(Math.max(0,Math.min(1,(k-.55)/.42))),1.5); roof.visible=low.visible=k>.5; facing.forEach(m=>m.rotation.y=Math.atan2(cam.position.x-m.position.x,cam.position.z-m.position.z)); S.warm.value=lit*Math.pow(smooth(Math.max(0,Math.min(1,(k-.55)/.42))),1.5); if(lamp1) lamp1.material.color.setScalar(.8*smooth(Math.max(0,Math.min(1,(k-.55)/.42))));
    men.forEach(m=>{ const i=m.i; if(!opt.still&&S.vis.value>0) live(m,dt*run);
      const near=Math.hypot(m.hold.position.x-cam.position.x,m.hold.position.z-cam.position.z); m.fade.value=near>.7?1:0; m.skin.forEach(c=>{ const t=S.vis.value<1; if(c.transparent!==t){ c.transparent=t; c.needsUpdate=true; } }); m.hold.visible=S.vis.value*m.fade.value>0; S.who.value[i].set(m.hold.position.x,m.p.h,m.hold.position.z,m.hold.visible?S.vis.value:0); });
    S.gain.value=smooth(Math.min(1,k*1.4))*lit*glow*DIM;
    gl.setRenderTarget(small); gl.render(flat,fcam);
    /* the visitors seen in the floor */
    floor.visible=false; const up=roof.visible; roof.visible=false; screens.forEach(s=>s.visible=false); scene.overrideMaterial=black; mcam.projectionMatrix.copy(cam.projectionMatrix); mcam.projectionMatrixInverse.copy(cam.projectionMatrixInverse);
    crowd.scale.y=-1; black.side=THREE.BackSide; gl.setClearColor(0,1); gl.setRenderTarget(maskRT); gl.clear(); gl.render(scene,cam); crowd.scale.y=1; crowd.updateMatrixWorld(true); scene.overrideMaterial=null; floor.visible=true; roof.visible=up; screens.forEach(s=>s.visible=true);
    const q=smooth(Math.max(0,Math.min(1,(k-.1)/.8)))*lit; grainT+=dt*run; S.soft.value+=((S.vis.value===1?1:0)-S.soft.value)*(1-Math.exp(-dt*3)); { let f=0; screens.forEach(m=>f+=m.position.distanceTo(cam.position)/screens.length); S.focus.value=f; }
    if(q<.002){ gl.setRenderTarget(null); gl.render(scene,cam); } else { gl.setRenderTarget(shot); gl.render(scene,cam); develop(q); } }
  const loop=now=>{ if(dead) return; if(rest||!seen) last=now; else frame(now); requestAnimationFrame(loop); };
  function close(){ if(dead) return; const at=film().currentTime; dead=true; clearTimeout(idle); clearInterval(reelT); v.srcObject=null; if(full_()) document.exitFullscreen(); removeEventListener('resize',size); document.removeEventListener('fullscreenchange',fsc); if(eye) eye.disconnect(); removeEventListener('deviceorientation',turn); removeEventListener('keydown',key,true); v.pause(); if(one) one.pause(); if(oneH) oneH.destroy(); if(hls) hls.destroy(); more.forEach(w=>{ w.pause(); if(w._h) w._h.destroy(); w.removeAttribute('src'); w.load(); }); v.removeAttribute('src'); v.load(); box.style.opacity=0; setTimeout(()=>{ gl.dispose(); small.dispose(); maskRT.dispose(); [shot,hA,hB,wA,wB].forEach(q=>q.dispose()); box.remove(); },800); opt.closed&&opt.closed(at,!hush); }
  const key=ev=>{ if(ev.key===' '&&seen){ ev.stopPropagation(); ev.preventDefault(); toggle(); } else if(full_()){ ev.stopPropagation(); if(ev.key==='-') document.exitFullscreen(); } else if(!host&&(ev.key==='Escape'||ev.key==='-')){ ev.stopPropagation(); close(); } }; addEventListener('keydown',key,true);
  if(solo) panel=cut(opt.from||0);
  if(opt.start===0){ go(0); k=0; } else go(1); wake(); show(); if(opt.sound){ hush=false; v.muted=false; $1('.snd',ct).classList.remove('muted'); } if(opt.manual) want=0; requestAnimationFrame(()=>{ box.style.opacity=1; });
  if(!opt.manual) requestAnimationFrame(loop);
  return { host, get ratio(){ return solo?W/H:fw()/fh(); }, size, wake, frame, go, around, state:()=>({k,inside,panel,oneOn,rest,run,vis:S.vis.value,t:v.currentTime,t1:one&&one.currentTime,r1:one&&one.readyState}), close, video:v, men, set(o){ if('k' in o){ k=want=o.k; } if('inside' in o) inside=wantIn=o.inside; if('yaw' in o){ yaw=yw=o.yaw; } if('pitch' in o) pitch=pw=o.pitch; }, gl };
}
