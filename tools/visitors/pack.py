"""people.bin gets a few steps for each grown-up (motions only, on the bodies it already has);
people2.bin, loaded only by the rooms that need it: two young teenagers (Rocketbox children, 6 % taller) and three grown-ups sitting on the floor."""
import json, struct, base64, numpy as np
from vis import load_bin, motion_json, mesh_of, skin
from walk import walk
from floor import floor

def q16(m):   # metres and quaternions to int16, as tools/visitors/expo.py does
    m = m.copy(); m[:, :, 3:] /= np.linalg.norm(m[:, :, 3:], axis=2, keepdims=True)
    return np.concatenate([np.round(m[:, :, :3] * 16000), np.round(m[:, :, 3:] * 32767)], 2).astype(np.int16)

def melt(m, B=14):   # the last frames melt into the first, so the loop does not jump
    m = m.copy()
    for i in range(B):
        s = (i + 1) / (B + 1); s = s * s * (3 - 2 * s); a = m[-B + i]; z = m[0].copy(); sg = np.sign((a[:, 3:] * z[:, 3:]).sum(1, keepdims=True)); z[:, 3:] *= np.where(sg == 0, 1, sg); a[:] = a * (1 - s) + z * s
    return m

class Pack:
    def __init__(s): s.head = []; s.blob = b''
    def put(s, b):
        while len(s.blob) % 4: s.blob += b'\0'
        o = len(s.blob); s.blob += b; return o
    def write(s, path):
        J = json.dumps(s.head, separators=(',', ':')).encode(); J += b' ' * ((-len(J)) % 4)
        open(path, 'wb').write(struct.pack('<I', len(J)) + J + s.blob); return 4 + len(J) + len(s.blob)

# 1. people.bin: what it holds, and the steps
J, b, B = load_bin('/home/claude/work/vis/people.orig.bin'); P1 = Pack()
for d in J:
    e = dict(d)
    for k in ['p', 'nm', 'j', 'w', 'uv', 'f', 'm', 'a']:
        if k in d:
            ln = {'p': d['n'] * 8, 'nm': d['n'] * 4, 'j': d['n'] * 4, 'w': d['n'] * 4, 'uv': d['n'] * 4, 'f': (d['body'] + d['hair']) * 2, 'm': d['F'] * 22 * 7 * 2, 'a': d.get('al', 0)}[k]
            e[k] = P1.put(b[B + d[k]:B + d[k] + ln])
    P1.head.append(e)
for w in ['bob', 'slim', 'long', 'jacket', 'coat']:
    m, dd = walk(w); m[:, :, [0, 2]] -= dd[[0, 2]]   # it ends where its body stands: the steps start behind it
    P1.head.append(dict(name=w + '~walk', mesh=w, F=len(m), fps=30, d=[round(float(dd[0]), 4), round(float(dd[2]), 4)], m=P1.put(q16(m).tobytes())))
print('people.bin', P1.write('/home/claude/s/people.bin') / 1e6, 'MB')

# 2. people2.bin
P2 = Pack()
for nm, path, s in [('kid1', '/tmp/kid1.json', 1.06), ('kid2', '/tmp/kid2.json', 1.06)]:
    r = json.load(open(path)); D = lambda k, t: np.frombuffer(base64.b64decode(r[k]), t)
    p16 = D('p', np.int16).reshape(-1, 4).astype(float); p16[:, :3] *= s; p16 = np.round(p16).astype(np.int16)
    mo = motion_json(path); bind = mo[-1].copy(); bind[:, :3] *= s; mo = melt(mo[:250]); mo[:, :, :3] *= s
    P2.head.append(dict(name=nm, h=round(r['h'] * s, 3), n=r['n'], body=r['body'], hair=r['hair'], F=len(mo), fps=10, bind=[[round(float(x), 5) for x in q] for q in bind],
        p=P2.put(p16.tobytes()), nm=P2.put(D('nm', np.uint8).tobytes()), j=P2.put(D('j', np.uint8).tobytes()), w=P2.put(D('w', np.uint8).tobytes()), uv=P2.put(D('uv', np.uint8).tobytes()), f=P2.put(D('f', np.uint8).tobytes()), m=P2.put(q16(mo).tobytes())))
for w, kinds in [('long', ('up', 'up')), ('slim', ('up', 'long')), ('bob', ('long', 'mid'))]:
    raw = melt(motion_json(f'/tmp/sit-{w}.json')[:180]); seat0 = raw[0, 0, 1] - .16
    # seated on the floor: the lowest point of the seat and of the feet touch it, all along the motion
    body = mesh_of(J, b, B, w); dom = body['j'][np.arange(len(body['j'])), body['w'].argmax(1)]; seat, feet = np.isin(dom, [0, 14, 18]), np.isin(dom, [16, 17, 20, 21])
    low = lambda mo, part: min(skin(body, mo[f])[part, 1].min() for f in range(0, len(mo), 6))
    drop, fy = seat0, 0.
    for _ in range(3):
        mo = floor(raw, kinds, drop, fy); drop += low(mo, seat); mo = floor(raw, kinds, drop, fy); fy -= low(mo, feet)
    mo = floor(raw, kinds, drop, fy); print(w, 'seat', round(low(mo, seat), 3), 'feet', round(low(mo, feet), 3))
    P2.head.append(dict(name=w + '~floor', mesh=w, h=.95, F=len(mo), fps=10, m=P2.put(q16(mo).tobytes())))
print('people2.bin', P2.write('/home/claude/s/people2.bin') / 1e6, 'MB')
