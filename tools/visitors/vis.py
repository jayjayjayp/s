"""Tools to look at the visitors without a browser: read people.bin, skin a body with a motion, draw silhouettes."""
import json, struct, base64
import numpy as np
from PIL import Image, ImageDraw

def load_bin(path):
    b = open(path, 'rb').read(); L = struct.unpack('<I', b[:4])[0]; J = json.loads(b[4:4 + L]); B = 4 + L
    return J, b, B

def mesh_of(J, b, B, name):
    d = next(x for x in J if x['name'] == name); n = d['n']
    P = np.frombuffer(b, np.int16, n * 4, B + d['p']).reshape(n, 4)[:, :3] / 16000.
    jj = np.frombuffer(b, np.uint8, n * 4, B + d['j']).reshape(n, 4).astype(int)
    ww = np.frombuffer(b, np.uint8, n * 4, B + d['w']).reshape(n, 4) / 255.
    f = np.frombuffer(b, np.uint16, d['body'] + d['hair'], B + d['f']).reshape(-1, 3).astype(int)
    bind = np.array(d['bind'])
    mo = np.frombuffer(b, np.int16, d['F'] * 22 * 7, B + d['m']).reshape(d['F'], 22, 7).astype(float)
    return dict(P=P, j=jj, w=ww, f=f, bind=bind, mo=mo, d=d)

def mesh_json(path):
    r = json.load(open(path)); n = r['n']; D = lambda k, t: np.frombuffer(base64.b64decode(r[k]), t)
    P = D('p', np.int16).reshape(n, 4)[:, :3] / 16000.; jj = D('j', np.uint8).reshape(n, 4).astype(int); ww = D('w', np.uint8).reshape(n, 4) / 255.
    f = D('f', np.uint16).reshape(-1, 3).astype(int); m = motion_json(path)
    return dict(P=P, j=jj, w=ww, f=f, bind=m[-1], mo=m, r=r)

def motion_json(path):
    r = json.load(open(path)); return np.frombuffer(base64.b64decode(r['m']), np.float32).reshape(-1, 22, 7).astype(float)

def qmat(q):
    x, y, z, w = q / np.linalg.norm(q)
    return np.array([[1 - 2 * (y * y + z * z), 2 * (x * y - z * w), 2 * (x * z + y * w)], [2 * (x * y + z * w), 1 - 2 * (x * x + z * z), 2 * (y * z - x * w)], [2 * (x * z - y * w), 2 * (y * z + x * w), 1 - 2 * (x * x + y * y)]])

def T(b):
    M = np.eye(4); M[:3, :3] = qmat(np.array(b[3:7])); M[:3, 3] = b[:3]; return M

def skin(m, frame, quantised=False):
    fr = frame.copy()
    if quantised: fr[:, :3] /= 16000.; fr[:, 3:] /= 32767.
    Ms = [T(fr[k]) @ np.linalg.inv(T(m['bind'][k])) for k in range(22)]
    P = np.c_[m['P'], np.ones(len(m['P']))]; out = np.zeros((len(P), 3))
    for k in range(4):
        A = np.stack([Ms[j] for j in range(22)])[m['j'][:, k]]
        out += m['w'][:, k:k + 1] * np.einsum('nij,nj->ni', A, P)[:, :3]
    return out

def draw(views, path, scale=180, size=(900, 420)):
    """views: list of (vertices, faces, axis) axis 'x' side view (z,y) or 'z' front view (x,y)"""
    im = Image.new('L', size, 255); dr = ImageDraw.Draw(im); W = size[0] / len(views)
    for i, (V, F, ax) in enumerate(views):
        u = V[:, 2] if ax == 'side' else V[:, 0]; y = V[:, 1]; ox = W * i + W / 2; oy = size[1] - 20
        for t in F: dr.polygon([(ox + u[k] * scale, oy - y[k] * scale) for k in t], fill=0)
        dr.line([(W * i + 10, oy), (W * (i + 1) - 10, oy)], fill=128)
    im.save(path)
