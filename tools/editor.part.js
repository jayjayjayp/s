/* The editor of a work's passages and pictures, on its CMS page (cms.php?w=<work>), on a phone as on a computer.
   The film plays from Bunny (hls.js). One picture at a time: the arrows (or ◀ ▶) step one frame, with Shift one second; Space plays and pauses.
   A passage is only its start: it plays the reel's length (Settings), shown here in a loop. A picture taken goes into a tray, then into the grid,
   in the film's order, numbered after the pictures already there (none is ever replaced). It is taken from the film's original file when
   this browser can read it (ED.orig, given by the CMS page only), otherwise from the best level of the stream, and the tray says which. */
(function(){
  const C=window.ED; if(!C||!C.films||!C.films.length) return;
  const box=document.getElementById('ed'); if(!box) return;
  const T=C.T, L=+C.len||10, $=s=>box.querySelector(s);
  let fi=0, h=null, fps=25, loopS=null, rows=(C.rows||[]).map(r=>({...r})), shots=[], dirty=false;
  const pad=n=>String(n).padStart(2,'0');
  const fmt=t=>{ t=Math.max(0,t||0); const m=Math.floor(t/60), s=t-m*60; return m+':'+pad(Math.floor(s))+'.'+pad(Math.floor((s%1)*100)); };
  box.innerHTML='<div class="ed-v"><video playsinline muted preload="auto"></video></div>'
    +'<input type="range" class="ed-r" min="0" max="1" step="0.01" value="0" aria-label="'+T.time+'">'
    +'<div class="ed-bar"><button type="button" data-a="back" title="'+T.back+'">◀</button><button type="button" data-a="play">'+T.play+'</button><button type="button" data-a="fwd" title="'+T.fwd+'">▶</button>'
    +'<span class="ed-t">0:00.00</span>'+(C.films.length>1? '<select class="ed-f">'+C.films.map((f,i)=>'<option value="'+i+'">'+(f.l||('Film '+(i+1)))+'</option>').join('')+'</select>' : '')+'</div>'
    +'<div class="ed-bar"><button type="button" data-a="add">'+T.add+'</button><button type="button" data-a="shot">'+T.shot+'</button></div>'
    +'<h3>'+T.passages+'</h3><div class="ed-rows"></div>'
    +'<div class="ed-bar"><button type="button" data-a="save">'+T.save+'</button><small class="ed-msg"></small></div>'
    +'<h3>'+T.pictures+'</h3><div class="ed-shots"></div>'
    +'<div class="ed-bar"><button type="button" data-a="up">'+T.up+'</button><small class="ed-umsg"></small></div>';
  const v=$('video'), R=$('.ed-r'), tl=$('.ed-t'), msg=$('.ed-msg'), umsg=$('.ed-umsg');
  const say=(e,t)=>{ e.textContent=t||''; };
  const needHls=()=>window.Hls? Promise.resolve() : new Promise(ok=>{ const s=document.createElement('script'); s.src='https://cdn.jsdelivr.net/npm/hls.js@1/dist/hls.min.js'; s.onload=s.onerror=()=>ok(); document.head.appendChild(s); });
  function load(i,t){ fi=i; loopS=null; if(h){ h.destroy(); h=null; } const u=C.stream+C.films[i].g+'/playlist.m3u8';
    needHls().then(()=>{
      if(window.Hls&&Hls.isSupported()){ h=new Hls({maxBufferLength:20,startPosition:t||0}); h.on(Hls.Events.MANIFEST_PARSED,(e,x)=>{ const fr=(x.levels||[]).map(l=>l.frameRate||parseFloat((l.attrs||{})['FRAME-RATE'])).find(n=>n>0); if(fr) fps=fr; });
        h.loadSource(u); h.attachMedia(v); }
      else { v.src=u; if(t) v.addEventListener('loadedmetadata',()=>{ v.currentTime=t; },{once:true}); } });
    draw(); }
  v.addEventListener('loadedmetadata',()=>{ R.max=v.duration||1; });
  v.addEventListener('timeupdate',()=>{ if(loopS!=null&&v.currentTime>=Math.min(loopS+L,v.duration-.05)) v.currentTime=loopS; R.value=v.currentTime; tl.textContent=fmt(v.currentTime); });
  v.addEventListener('seeked',()=>{ R.value=v.currentTime; tl.textContent=fmt(v.currentTime); });
  v.addEventListener('play',()=>{ $('[data-a=play]').textContent=T.pause; }); v.addEventListener('pause',()=>{ $('[data-a=play]').textContent=T.play; });
  R.addEventListener('input',()=>{ loopS=null; v.currentTime=+R.value; });
  const step=d=>{ loopS=null; v.pause(); v.currentTime=Math.max(0,Math.min((v.duration||0)-.01,v.currentTime+d)); };
  const toggle=()=>{ if(v.paused) v.play().catch(()=>{}); else { v.pause(); loopS=null; } };
  document.addEventListener('keydown',e=>{ const t=e.target; if(t&&(/^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName)&&t!==R||t.isContentEditable)) return; if(!box.isConnected) return;
    if(e.key==='ArrowLeft'||e.key==='ArrowRight'){ e.preventDefault(); step((e.key==='ArrowLeft'?-1:1)*(e.shiftKey?1:1/fps)); }
    else if(e.key===' '){ e.preventDefault(); toggle(); } });
  const sel=$('.ed-f'); if(sel) sel.addEventListener('change',()=>load(+sel.value,0));
  /* the passages of the work, all films: a start each; the clip a passage came from and its framing (x/y) go with it unchanged */
  function draw(){ const D=v.duration||Infinity;
    $('.ed-rows').innerHTML=rows.length? rows.map((r,i)=>'<div class="ed-row"><button type="button" data-j="'+i+'">'+fmt(r.t)+'</button>'
      +(C.films.length>1? '<small>'+(C.films[r.f-1]||{}).l+'</small>' : '')
      +'<button type="button" data-l="'+i+'">'+(loopS===r.t&&r.f-1===fi? T.stop : T.loop)+'</button>'
      +'<button type="button" data-s="'+i+'" title="'+T.hereT+'">'+T.here+'</button>'
      +'<label><input type="checkbox" data-n="'+i+'"'+(r.noir?' checked':'')+'> '+T.noir+'</label>'
      +'<button type="button" data-d="'+i+'" aria-label="'+T.del+'">×</button></div>').join('') : '<small>'+T.none+'</small>';
    say(msg,dirty? T.unsaved : ''); }
  const late=t=>v.duration&&t+L>v.duration-.05;   /* a start too near the end: the passage would run out of film */
  const go=(r,play)=>{ if(r.f-1!==fi){ if(sel) sel.value=r.f-1; load(r.f-1,r.t); } else v.currentTime=r.t; if(play){ loopS=r.t; v.play().catch(()=>{}); } draw(); };
  box.addEventListener('click',e=>{ const b=e.target.closest('button,input'); if(!b||!box.contains(b)) return; const d=b.dataset;
    if(d.a==='play') toggle(); else if(d.a==='back') step(-1/fps); else if(d.a==='fwd') step(1/fps);
    else if(d.a==='add'){ const t=Math.round(v.currentTime*100)/100; if(late(t)){ say(msg,T.late); return; } rows.push({t,f:fi+1,clip:'',pos:'',noir:false}); rows.sort((a,b)=>a.f-b.f||a.t-b.t); dirty=true; loopS=t; v.play().catch(()=>{}); draw(); }
    else if(d.j!=null) go(rows[+d.j],false);
    else if(d.l!=null){ const r=rows[+d.l]; if(loopS===r.t&&r.f-1===fi){ loopS=null; v.pause(); draw(); } else go(r,true); }
    else if(d.s!=null){ const r=rows[+d.s], t=Math.round(v.currentTime*100)/100; if(r.f-1!==fi){ say(msg,T.otherFilm); return; } if(late(t)){ say(msg,T.late); return; } r.t=t; dirty=true; loopS=t; v.play().catch(()=>{}); draw(); }
    else if(d.n!=null){ rows[+d.n].noir=b.checked; dirty=true; draw(); }
    else if(d.d!=null){ if(!confirm(T.delQ)) return; rows.splice(+d.d,1); dirty=true; draw(); }
    else if(d.a==='save') save();
    else if(d.a==='shot') capture();
    else if(d.a==='up') upload();
    else if(d.x!=null){ shots.splice(+d.x,1); drawShots(); } });
  function save(){ if(C.test){ say(msg,T.test); return; } say(msg,T.saving); const f=new FormData(); f.append('k',C.k); f.append('a','passages'); f.append('rows',JSON.stringify(rows));
    fetch('cms.php?w='+encodeURIComponent(C.slug),{method:'POST',body:f,credentials:'same-origin'}).then(r=>r.json()).then(j=>{ if(j.ok){ dirty=false; say(msg,j.same? T.same : T.saved); } else say(msg,j.msg||T.err); }).catch(()=>say(msg,T.err)); }
  addEventListener('beforeunload',e=>{ if(dirty||shots.length){ e.preventDefault(); e.returnValue=''; } });
  /* a picture: the original file when this browser reads it (H.265 is not read everywhere), else the stream's best level, at the same time */
  const seek=(m,t)=>new Promise(ok=>{ const f=()=>{ m.removeEventListener('seeked',f); ok(); }; m.addEventListener('seeked',f); setTimeout(f,20000); m.currentTime=t; });
  const grab=m=>{ const c=document.createElement('canvas'); c.width=m.videoWidth; c.height=m.videoHeight; const x=c.getContext('2d'); x.drawImage(m,0,0); x.getImageData(0,0,1,1); return c; };   /* getImageData throws if the picture may not be read */
  let O=null;   /* the original, opened once per film */
  async function fromOrig(t){ if(!C.orig) return null; const g=C.films[fi].g;
    if(!O||O.g!==g){ const o=document.createElement('video'); o.crossOrigin='anonymous'; o.muted=true; o.preload='auto'; o.playsInline=true; o.src=C.stream+g+'/'+C.orig;
      const ok=await new Promise(r=>{ o.onloadeddata=()=>r(true); o.onerror=()=>r(false); setTimeout(()=>r(false),15000); }); O={g,o:ok&&o.videoWidth? o : null}; }
    if(!O.o) return null; await seek(O.o,t); try{ return O.o.videoWidth? grab(O.o) : null; }catch(e){ O.o=null; return null; } }
  async function fromStream(t){ if(h&&h.levels&&h.levels.length){ const top=h.levels.reduce((b,l,j)=>l.height>h.levels[b].height?j:b,0), H=h.levels[top].height;
      if(v.videoHeight!==H){ h.currentLevel=top; await seek(v,t); for(let i=0;i<50&&v.videoHeight!==H;i++) await new Promise(r=>setTimeout(r,200)); await seek(v,t); } }
    return grab(v); }
  async function capture(){ const was=!v.paused; v.pause(); loopS=null; const t=v.currentTime; say(umsg,T.taking);
    let c=null, src=''; try{ c=await fromOrig(t); if(c) src=T.orig; }catch(e){}
    if(!c){ try{ c=await fromStream(t); src=T.stream+(C.orig? ' · '+T.noOrig : ''); }catch(e){ say(umsg,T.noRead); return; } }
    shots.push({t,f:fi,c,src}); shots.sort((a,b)=>a.f-b.f||a.t-b.t); drawShots(); say(umsg,''); if(was) v.play().catch(()=>{}); }
  function drawShots(){ const S=$('.ed-shots'); S.innerHTML=''; shots.forEach((s,i)=>{ const d=document.createElement('div'); d.className='ed-shot'; const k=s.c; k.style.cssText='width:100%;height:auto;display:block';
      d.appendChild(k); d.insertAdjacentHTML('beforeend','<small>'+fmt(s.t)+' · '+s.c.width+'×'+s.c.height+' · '+s.src+'</small><button type="button" data-x="'+i+'" aria-label="'+T.del+'">×</button>'); S.appendChild(d); });
    $('[data-a=up]').hidden=!shots.length; }
  async function upload(){ if(!shots.length) return; if(C.test){ say(umsg,T.test); return; } let n=0;
    for(const s of shots){ say(umsg,T.sending+' '+(n+1)+' / '+shots.length);
      const b=await new Promise(r=>s.c.toBlob(r,'image/jpeg',.92)); const f=new FormData(); f.append('k',C.k); f.append('a','upload'); f.append('f[]',b,'capture-'+Math.round(s.t*100)+'.jpg');
      const r=await fetch('cms.php?w='+encodeURIComponent(C.slug),{method:'POST',body:f,credentials:'same-origin'}).catch(()=>null); if(!r||!r.ok){ say(umsg,T.err); return; } n++; }
    shots=[]; location.href='cms.php?w='+encodeURIComponent(C.slug)+'&ok='+n+'&prep=1'; }
  drawShots(); load(0,0);
})();
