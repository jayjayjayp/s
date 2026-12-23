"""Sitting on the floor, built from Rocketbox's sitting-on-a-chair motion: the legs are turned at hip and knee, the body comes down to the floor."""
import numpy as np
from vis import qmat

L_LEG, R_LEG = [14, 15, 16, 17], [18, 19, 20, 21]

def rot(axis, ang):
    a = axis / np.linalg.norm(axis); x, y, z = a; c, s = np.cos(ang), np.sin(ang); C = 1 - c
    return np.array([[c + x * x * C, x * y * C - z * s, x * z * C + y * s], [y * x * C + z * s, c + y * y * C, y * z * C - x * s], [z * x * C - y * s, z * y * C + x * s, c + z * z * C]])

def m2q(M):
    t = np.trace(M)
    if t > 0: s = np.sqrt(t + 1) * 2; return np.array([(M[2, 1] - M[1, 2]) / s, (M[0, 2] - M[2, 0]) / s, (M[1, 0] - M[0, 1]) / s, s / 4])
    i = np.argmax(np.diag(M))
    if i == 0: s = np.sqrt(1 + M[0, 0] - M[1, 1] - M[2, 2]) * 2; return np.array([s / 4, (M[0, 1] + M[1, 0]) / s, (M[0, 2] + M[2, 0]) / s, (M[2, 1] - M[1, 2]) / s])
    if i == 1: s = np.sqrt(1 + M[1, 1] - M[0, 0] - M[2, 2]) * 2; return np.array([(M[0, 1] + M[1, 0]) / s, s / 4, (M[1, 2] + M[2, 1]) / s, (M[0, 2] - M[2, 0]) / s])
    s = np.sqrt(1 + M[2, 2] - M[0, 0] - M[1, 1]) * 2; return np.array([(M[0, 2] + M[2, 0]) / s, (M[1, 2] + M[2, 1]) / s, s / 4, (M[1, 0] - M[0, 1]) / s])

def turn(fr, chain, pivot, R):
    for k in chain:
        fr[k, :3] = pivot + R @ (fr[k, :3] - pivot)
        q = m2q(R @ qmat(fr[k, 3:7])); fr[k, 3:7] = q if q @ fr[k, 3:7] >= 0 else -q

def leg(fr, hip, knee, foot, toe, thigh_up, foot_y):
    """thigh_up: angle (rad) the thigh is raised from where it is; then the knee bends or opens so that the ankle is at foot_y"""
    chain = [hip, knee, foot, toe]; H = fr[hip, :3].copy(); K = fr[knee, :3]; A = fr[foot, :3]
    td = K - H; side = np.cross(td, [0, 1, 0]); side /= np.linalg.norm(side)
    turn(fr, chain, H, rot(side, thigh_up))   # positive raises the knee (side = thigh x up)
    K = fr[knee, :3].copy(); A = fr[foot, :3]; lc = np.linalg.norm(A - K)
    # the shin turns about the knee, in the plane of thigh and shin, until the ankle is at foot_y, in front of the knee
    td = fr[knee, :3] - H; ax = np.cross(td, A - K); ax = ax / np.linalg.norm(ax) if np.linalg.norm(ax) > 1e-6 else side
    best = None
    for a in np.linspace(-2.6, 2.6, 521):
        R = rot(ax, a); a2 = K + R @ (A - K); fwd = (a2 - K) @ np.array([td[0], 0, td[2]])
        if fwd < -0.02: continue
        e = abs(a2[1] - foot_y)
        if best is None or e < best[0]: best = (e, a)
    turn(fr, [knee, foot, toe], K, rot(ax, best[1]))
    # the foot flat on the floor, toes forward and up a little
    F = fr[foot, :3].copy(); T0 = fr[toe, :3]; d = T0 - F; h = np.array([d[0], 0, d[2]]); h /= np.linalg.norm(h) + 1e-9
    want = h * np.linalg.norm(d) * np.cos(.35) + np.array([0, np.linalg.norm(d) * np.sin(.35), 0]) * (1 if thigh_up > .3 else -0.2)
    c = np.cross(d, want); s = np.linalg.norm(c)
    if s > 1e-6: turn(fr, [foot, toe], F, rot(c, np.arcsin(min(1, s / (np.linalg.norm(d) * np.linalg.norm(want))))))

def floor(mo, kinds, drop=None, fy=0.):
    """mo: frames x 22 x 7 (metres, quaternions); kinds: (left, right) each 'long' (stretched forward, knee a little bent) or 'up' (knee raised, foot flat)"""
    out = mo.copy(); seat = out[0, 0, 1]
    for fr in out:
        fr[:, 1] -= seat - .16 if drop is None else drop     # the pelvis about 16 cm above the floor
        for (h, k, f, t), kind in zip([L_LEG, R_LEG], kinds):
            if kind == 'long': leg(fr, h, k, f, t, 0., .12 + fy)
            elif kind == 'up': leg(fr, h, k, f, t, .75, .09 + fy)
            elif kind == 'mid': leg(fr, h, k, f, t, .35, .09 + fy)
    return out
