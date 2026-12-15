import cv2, numpy as np, sys
src = sys.argv[1]
im = cv2.imread(src, cv2.IMREAD_UNCHANGED)
a = im[:, :, 3].astype(np.float32)
S = 8
big = cv2.resize(a, None, fx=S, fy=S, interpolation=cv2.INTER_CUBIC)
big = cv2.GaussianBlur(big, (0, 0), S * 0.55)
_, bw = cv2.threshold(big, 110, 255, cv2.THRESH_BINARY)
bw = bw.astype(np.uint8)
cnts, hier = cv2.findContours(bw, cv2.RETR_CCOMP, cv2.CHAIN_APPROX_NONE)
W = a.shape[1] * S
def path(c):
    c = cv2.approxPolyDP(c, S * 0.18, True)[:, 0, :].astype(float) / S
    if len(c) < 3: return ''
    # courbes lissées : on passe par les milieux des segments
    mids = (c + np.roll(c, -1, axis=0)) / 2
    d = f'M{mids[-1][0]:.2f} {mids[-1][1]:.2f}'
    for p, m in zip(c, mids): d += f'Q{p[0]:.2f} {p[1]:.2f} {m[0]:.2f} {m[1]:.2f}'
    return d + 'Z'
parts = []
for c in cnts:
    area = cv2.contourArea(c) / (S * S)
    if area < 1.2: continue  # poussières de la texture
    parts.append(path(c))
d = ''.join(parts)
open('loup_path.txt', 'w').write(d)
print(len(cnts), 'contours,', len(parts), 'gardés,', len(d), 'caractères')
