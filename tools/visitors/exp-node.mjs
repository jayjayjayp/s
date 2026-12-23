// Node port of tools/visitors/exp.js: reads Rocketbox FBX files without a browser.
// node exp-node.mjs <avatar.fbx> <anim.fbx> <t0> <sec> <fps> <out.json> [mesh|motion] [quatOnly]
import fs from 'fs';
// a minimal page for three's loaders: images are never needed (the visitors are black)
globalThis.self = globalThis; globalThis.window = globalThis;
globalThis.document = { createElementNS: () => { const o = { style: {}, addEventListener(n, f) { if (n === 'load') setTimeout(() => f({}), 0); }, removeEventListener() {} }; Object.defineProperty(o, 'src', { set() {}, get() { return ''; } }); return o; } };
const THREE = await import('/home/claude/build/node_modules/three/build/three.module.js');
const { FBXLoader } = await import('/home/claude/build/node_modules/three/examples/jsm/loaders/FBXLoader.js');
const { mergeVertices } = await import('/home/claude/build/node_modules/three/examples/jsm/utils/BufferGeometryUtils.js');
const KEEP = ['Pelvis','Spine','Spine1','Spine2','Neck','Head','L Clavicle','L UpperArm','L Forearm','L Hand','R Clavicle','R UpperArm','R Forearm','R Hand','L Thigh','L Calf','L Foot','L Toe0','R Thigh','R Calf','R Foot','R Toe0'];
const b64 = a => Buffer.from(a.buffer, a.byteOffset, a.byteLength).toString('base64');
const [fbx, an, t0s, secs, fpss, out, mode = 'mesh', qo = ''] = process.argv.slice(2);
const t0 = +t0s, fps = +fpss;
const man = new THREE.LoadingManager(); man.setURLModifier(u => /\.(tga|png|jpg)$/i.test(u) ? 'data:,' : u);
const ld = f => new FBXLoader(man).parse(fs.readFileSync(f).buffer.slice(0), '');
const o = ld(fbx), a = ld(an);
const clip = a.animations[0];
// quatOnly: keep the avatar's own bone lengths (a child moved by an adult's motion): only rotations, and the pelvis position scaled to the body
let mesh; o.traverse(m => { if (m.isSkinnedMesh) mesh = m; });
const norm = n => n.replace(/^Bip0\d/, '').replace(/^[ _]+/, '').replace(/_/g, ' ').replace(/\s+/g, ' ').trim().toLowerCase().replace(/ /g, '');
const pre = mesh.skeleton.bones.find(b => /Pelvis$/.test(b.name)).name.match(/^Bip0\d/)[0];   // Bip01 for adults, Bip02 for children
clip.tracks.forEach(t => { t.name = t.name.replace(/^Bip0\d/, pre); });
if (qo) { // the avatar keeps its own bone lengths: rotations only, and the root's position scaled to the body (pelvis height, avatar at rest / motion at its start)
  const pel = b => { let p; b.traverse(x => { if (/Pelvis$/.test(x.name)) p = x; }); return p; }; const v = new THREE.Vector3();
  o.updateMatrixWorld(true); const hA = pel(o).getWorldPosition(v).y; const m0 = new THREE.AnimationMixer(a); m0.clipAction(a.animations[0]).play(); m0.setTime(t0); a.updateMatrixWorld(true); const hB = pel(a).getWorldPosition(v).y; const k = hA / hB;
  clip.tracks = clip.tracks.filter(t => { if (t.name.endsWith('.quaternion')) return true; if (t.name === pre + '.position') { for (let i = 0; i < t.values.length; i++) t.values[i] *= k; return true; } return false; });
  console.error('scale', k.toFixed(3)); }
const mx = new THREE.AnimationMixer(o); mx.clipAction(clip).play();
const kb = KEEP.map(k => mesh.skeleton.bones.find(b => norm(b.name) === k.toLowerCase().replace(/ /g, '')));
if (kb.some(b => !b)) { console.log(JSON.stringify({ miss: KEEP.filter((k, i) => !kb[i]), names: mesh.skeleton.bones.map(b => b.name) })); process.exit(1); }
const S = .01;
mx.setTime(t0); o.updateMatrixWorld(true); mesh.skeleton.update();
const root = new THREE.Vector3(); kb[0].getWorldPosition(root); root.multiplyScalar(S); root.y = 0;
const F = Math.round(+secs * fps), tp = new Float32Array((F + 1) * 22 * 7); const wp = new THREE.Vector3(), wq = new THREE.Quaternion(), ws = new THREE.Vector3();
let last = []; for (let f = 0; f <= F; f++) { mx.setTime(t0 + Math.min(f / fps, clip.duration - 1e-4)); o.updateMatrixWorld(true); kb.forEach((b, k) => { b.matrixWorld.decompose(wp, wq, ws); if (last[k] && last[k].dot(wq) < 0) wq.set(-wq.x, -wq.y, -wq.z, -wq.w); last[k] = wq.clone(); tp.set([wp.x * S - root.x, wp.y * S, wp.z * S - root.z, wq.x, wq.y, wq.z, wq.w], (f * 22 + k) * 7); }); }
const res = { F, dur: clip.duration, m: b64(tp) };
if (mode === 'mesh') {
  mx.setTime(t0); o.updateMatrixWorld(true); mesh.skeleton.update();
  const up = b => { while (b && !kb.includes(b)) b = b.parent; return b ? kb.indexOf(b) : 0; }, map = mesh.skeleton.bones.map(up);
  const g0 = mesh.geometry.clone(); const mats = Array.isArray(mesh.material) ? mesh.material : [mesh.material]; const P = g0.attributes.position, N = g0.attributes.normal, SI = g0.attributes.skinIndex, SW = g0.attributes.skinWeight, UVs = g0.attributes.uv, c = P.count;
  const pos = new Float32Array(c * 3), nor = new Float32Array(c * 3), J = new Float32Array(c * 4), Wt = new Float32Array(c * 4), hair = new Float32Array(c); const bm = mesh.skeleton.boneMatrices, M = new THREE.Matrix4(), v = new THREE.Vector3(), q = new THREE.Vector3(), r = new THREE.Vector3();
  g0.groups.forEach(G => { if (/opac/i.test(mats[G.materialIndex].name)) for (let i = G.start; i < G.start + G.count; i++) hair[g0.index ? g0.index.getX(i) : i] = 1; });
  for (let i = 0; i < c; i++) { v.fromBufferAttribute(P, i); mesh.applyBoneTransform(i, v); v.applyMatrix4(mesh.matrixWorld); pos.set([v.x * S, v.y * S, v.z * S], i * 3);
    r.set(0, 0, 0); const acc = new Map(); for (let k = 0; k < 4; k++) { const w = SW.getComponent(i, k), b = SI.getComponent(i, k); if (!w) continue; M.fromArray(bm, b * 16).multiply(mesh.bindMatrix); q.fromBufferAttribute(N, i).transformDirection(M); r.addScaledVector(q, w); acc.set(map[b], (acc.get(map[b]) || 0) + w); }
    r.transformDirection(mesh.matrixWorld); nor.set([r.x, r.y, r.z], i * 3); const l = [...acc].sort((x, y) => y[1] - x[1]).slice(0, 4), s = l.reduce((x, y) => x + y[1], 0) || 1; l.forEach((e, k) => { J[i * 4 + k] = e[0]; Wt[i * 4 + k] = e[1] / s; }); }
  let g = new THREE.BufferGeometry(); g.setAttribute('position', new THREE.BufferAttribute(pos, 3)); g.setAttribute('normal', new THREE.BufferAttribute(nor, 3)); g.setAttribute('skinIndex', new THREE.BufferAttribute(J, 4)); g.setAttribute('skinWeight', new THREE.BufferAttribute(Wt, 4)); g.setAttribute('hair', new THREE.BufferAttribute(hair, 1)); const uv = new Float32Array(c * 2); for (let i = 0; i < c; i++) if (hair[i]) uv.set([UVs.getX(i), UVs.getY(i)], i * 2); g.setAttribute('uv', new THREE.BufferAttribute(uv, 2)); if (g0.index) g.setIndex(g0.index);
  for (let i = 0; i < nor.length; i++) nor[i] = Math.round(nor[i] * 24) / 24; g = mergeVertices(g, 1e-4);
  const tr = [[], []]; for (let i = 0; i < g.index.count; i += 3) { const x = [g.index.getX(i), g.index.getX(i + 1), g.index.getX(i + 2)]; tr[g.attributes.hair.getX(x[0]) > .5 ? 1 : 0].push(...x); }
  const n = g.attributes.position.count, p16 = new Int16Array(n * 4), n8 = new Int8Array(n * 4), j8 = new Uint8Array(n * 4), w8 = new Uint8Array(n * 4), u16 = new Uint16Array(n * 2); let mn = 1e9, mxh = 0;
  for (let i = 0; i < n; i++) { const x = g.attributes.position.getX(i) - root.x, y = g.attributes.position.getY(i), z = g.attributes.position.getZ(i) - root.z; mn = Math.min(mn, y); mxh = Math.max(mxh, y); p16.set([x * 16000, y * 16000, z * 16000, 0].map(Math.round), i * 4); const qq = ['X', 'Y', 'Z'].map(e => g.attributes.normal['get' + e](i)), l = Math.hypot(...qq) || 1; n8.set([...qq.map(e => Math.round(e / l * 127)), 0], i * 4);
    let s = 0; for (let k = 0; k < 4; k++) { j8[i * 4 + k] = g.attributes.skinIndex.getComponent(i, k); w8[i * 4 + k] = Math.round(g.attributes.skinWeight.getComponent(i, k) * 255); s += w8[i * 4 + k]; } w8[i * 4] += 255 - s; const fr = x => x - Math.floor(x); u16[i * 2] = Math.round(Math.min(1, Math.max(0, g.attributes.uv.getX(i) === 1 ? 1 : fr(g.attributes.uv.getX(i)))) * 65535); u16[i * 2 + 1] = Math.round(fr(g.attributes.uv.getY(i)) * 65535); }
  Object.assign(res, { n, low: mn, h: mxh, body: tr[0].length, hair: tr[1].length, p: b64(p16), nm: b64(n8), j: b64(j8), w: b64(w8), uv: b64(u16), f: b64(new Uint16Array([...tr[0], ...tr[1]])) });
}
fs.writeFileSync(out, JSON.stringify(res));
console.log(fbx.split('/').pop(), an.split('/').pop(), 'F', F, 'dur', clip.duration.toFixed(2), res.n ? 'n ' + res.n + ' h ' + res.h.toFixed(3) + ' low ' + res.low.toFixed(3) : '');
