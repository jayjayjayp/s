"""A few steps: Rocketbox's walk_start then walk_stop, joined where the first ends; the pelvis travel is kept, so the feet stay planted."""
import json, numpy as np
from vis import motion_json

def walk(who):
    a = motion_json(f'/tmp/w-{who}-walk_start.json'); b = motion_json(f'/tmp/w-{who}-walk_stop.json')
    da = json.load(open(f'/tmp/w-{who}-walk_start.json'))['dur']; db = json.load(open(f'/tmp/w-{who}-walk_stop.json'))['dur']
    na, nb = int(round(da * 30)), int(round(db * 30)) + 1
    a = a[:na]; b = b[:nb].copy(); end = motion_json(f'/tmp/w-{who}-walk_start.json')[na]   # the pose where walk_start ends
    off = end[0, :3] - b[0, 0, :3]; off[1] = 0; b[:, :, :3] += off
    m = np.concatenate([a, b]); d = m[-1, 0, :3].copy(); d[1] = 0
    return m, d   # d: where the pelvis ends, from where it started

if __name__ == '__main__':
    for w in ['long', 'bob', 'coat', 'slim', 'jacket']:
        m, d = walk(w); j = np.abs(m[1:] - m[:-1])[:, :, :3].max(axis=(1, 2))
        lf, rf = m[:, 16, :3], m[:, 20, :3]
        # a planted foot: low and still; how far it slides while it is down
        def slide(f):
            down = f[:, 1] < f[:, 1].min() + .012; v = np.linalg.norm(np.diff(f[:, [0, 2]], axis=0), axis=1)
            return (v * (down[1:] & down[:-1])).sum()
        print(w, 'frames', len(m), 'travel', d.round(3), 'largest jump between frames', j.max().round(3), 'at', j.argmax(), 'foot slide while down L/R', round(slide(lf), 3), round(slide(rf), 3))
