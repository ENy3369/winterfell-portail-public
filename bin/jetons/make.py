"""Génère les jetons du casino en SVG : un jeton en or et les jetons de couleur du poker, tous avec le loup gravé."""
import math, os, re, sys

OUT = sys.argv[1]
os.makedirs(OUT, exist_ok=True)
WOLF = re.sub(r'(\d+\.\d)\d+', r'\1', open(os.path.join(os.path.dirname(__file__), 'loup_path.txt')).read())

# Cadre réel du dessin du loup, pour le centrer : $size = sa plus grande dimension sur le jeton.
_n = [float(x) for x in re.findall(r'-?\d+(?:\.\d+)?', WOLF)]
BX0, BX1, BY0, BY1 = min(_n[0::2]), max(_n[0::2]), min(_n[1::2]), max(_n[1::2])
def wolf(size, cx=100, cy=100):
    k = size / max(BX1 - BX0, BY1 - BY0)
    return f'translate({cx - (BX0 + BX1) / 2 * k:.2f} {cy - (BY0 + BY1) / 2 * k:.2f}) scale({k:.4f})'

GOLD = '''
  <linearGradient id="or" x1="0" y1="0" x2="1" y2="1">
    <stop offset="0" stop-color="#fff4c9"/><stop offset=".22" stop-color="#ecc56b"/><stop offset=".5" stop-color="#b8862f"/>
    <stop offset=".72" stop-color="#f3d488"/><stop offset="1" stop-color="#8f6421"/>
  </linearGradient>
  <linearGradient id="or2" x1="1" y1="0" x2="0" y2="1">
    <stop offset="0" stop-color="#f6dc96"/><stop offset=".45" stop-color="#c5953c"/><stop offset="1" stop-color="#7d5519"/>
  </linearGradient>
  <radialGradient id="lustre" cx=".32" cy=".26" r=".8">
    <stop offset="0" stop-color="#fff" stop-opacity=".38"/><stop offset=".45" stop-color="#fff" stop-opacity=".06"/><stop offset="1" stop-color="#000" stop-opacity=".22"/>
  </radialGradient>'''

def ring_text(rid, r, top, bottom, color, size, spacing, bsize=None):
    """Texte gravé en arc : en haut, à l'endroit ; en bas, lisible lui aussi."""
    return f'''
  <path id="{rid}h" d="M{100 - r} 100 A{r} {r} 0 0 1 {100 + r} 100" fill="none"/>
  <path id="{rid}b" d="M{100 - r + 2} 100 A{r - 2} {r - 2} 0 0 0 {100 + r - 2} 100" fill="none"/>
  <g font-family="Georgia, 'Times New Roman', serif" font-weight="700" font-size="{size}" letter-spacing="{spacing}" text-anchor="middle" fill="{color}">
    <text dy="{size * 0.36:.1f}"><textPath href="#{rid}h" startOffset="50%">{top}</textPath></text>
    <text dy="{(bsize or size) * 0.36:.1f}" font-size="{bsize or size}"><textPath href="#{rid}b" startOffset="50%">{bottom}</textPath></text>
  </g>'''

def engraved_wolf(size, deep, light, cy=100):
    """Gravure : un liseré clair décalé vers le bas, le creux sombre par-dessus."""
    return f'''
  <defs><path id="loup" transform="{wolf(size, cy=cy)}" fill-rule="evenodd" d="{WOLF}"/></defs>
  <use href="#loup" transform="translate(.8 .9)" fill="{light}" opacity=".85"/>
  <use href="#loup" fill="{deep}"/>'''

def notches(r, width, color, n=8, phase=0.0):
    c = 2 * math.pi * r
    dash = c / (2 * n)
    return f'<circle cx="100" cy="100" r="{r}" fill="none" stroke="{color}" stroke-width="{width}" stroke-dasharray="{dash:.3f} {dash:.3f}" stroke-dashoffset="{dash * (0.5 + phase):.3f}"/>'

def chip_gold():
    return f'''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 200" role="img" aria-label="Jeton d'or de Winterfell">
<defs>{GOLD}</defs>
  <circle cx="100" cy="100" r="98" fill="url(#or)"/>
  <circle cx="100" cy="100" r="97" fill="none" stroke="#6e4a14" stroke-width="2"/>
  {notches(89, 14, '#9b6d24', 12)}
  {notches(89, 14, '#ffe9a8', 12, 1).replace('stroke-width="14"', 'stroke-width="2"')}
  <circle cx="100" cy="100" r="80" fill="url(#or2)"/>
  <circle cx="100" cy="100" r="80" fill="none" stroke="#fff2c2" stroke-width="1.2" opacity=".9"/>
  <circle cx="100" cy="100" r="79" fill="none" stroke="#6e4a14" stroke-width="1"/>
  {ring_text('g', 70, 'WINTERFELL', '• CASINO •', '#6e4a14', 12.5, 2.4)}
  <circle cx="100" cy="100" r="59" fill="url(#or)"/>
  <circle cx="100" cy="100" r="59" fill="none" stroke="#6e4a14" stroke-width="1.6"/>
  <circle cx="100" cy="100" r="57" fill="none" stroke="#fff2c2" stroke-width="1" opacity=".8"/>
  {engraved_wolf(104, '#6b4614', '#fff0bd')}
  <circle cx="100" cy="100" r="98" fill="url(#lustre)"/>
</svg>
'''

# Jetons de poker : émail de couleur, plots crème, incrustation d'or au loup, valeur gravée sur l'anneau.
COLORS = {
    1: ('#e9e3d3', '#c9c0aa', '#24394b', '#24394b'),   # ivoire, plots bleu nuit
    5: ('#b3191f', '#7e0f13', '#f3ead6', '#f6dc96'),   # rouge du sceau
    25: ('#1d6b4a', '#0f4430', '#f3ead6', '#f6dc96'),  # vert du tapis
    100: ('#1b2127', '#0b0e11', '#e3b960', '#f6dc96'), # noir, plots dorés
    500: ('#5b2d86', '#3a1859', '#f3ead6', '#f6dc96'), # violet
    1000: ('#24394b', '#101b26', '#e3b960', '#f6dc96'),# bleu de Winterfell
}

def chip(value):
    body, deep, spot, text = COLORS[value]
    label = f'{value:,}'.replace(',', ' ')
    return f'''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 200" role="img" aria-label="Jeton de {label}">
<defs>{GOLD}
  <radialGradient id="email" cx=".4" cy=".35" r=".75"><stop offset="0" stop-color="{body}"/><stop offset="1" stop-color="{deep}"/></radialGradient>
</defs>
  <circle cx="100" cy="100" r="98" fill="url(#email)"/>
  <circle cx="100" cy="100" r="97" fill="none" stroke="{deep}" stroke-width="2"/>
  {notches(88, 17, spot, 8)}
  {notches(88, 17, deep, 8).replace('stroke-width="17"', 'stroke-width="1.4"').replace(f'stroke="{deep}"', f'stroke="{deep}" stroke-opacity=".5"')}
  <circle cx="100" cy="100" r="79" fill="none" stroke="url(#or)" stroke-width="2.4"/>
  <circle cx="100" cy="100" r="77" fill="{deep}" fill-opacity=".35"/>
  {ring_text('v', 68, 'WINTERFELL', f'• {label} •', text, 12.5, 2.2, 19 if value < 1000 else 17)}
  <circle cx="100" cy="100" r="57" fill="url(#or)"/>
  <circle cx="100" cy="100" r="57" fill="none" stroke="#6e4a14" stroke-width="1.6"/>
  <circle cx="100" cy="100" r="55" fill="none" stroke="#fff2c2" stroke-width="1" opacity=".8"/>
  {engraved_wolf(98, '#6b4614', '#fff0bd')}
  <circle cx="100" cy="100" r="98" fill="url(#lustre)"/>
</svg>
'''

open(os.path.join(OUT, 'or.svg'), 'w', encoding='utf-8').write(chip_gold())
for v in COLORS: open(os.path.join(OUT, f'{v}.svg'), 'w', encoding='utf-8').write(chip(v))
print('ok', sorted(os.listdir(OUT)), [os.path.getsize(os.path.join(OUT, f)) for f in sorted(os.listdir(OUT))])
