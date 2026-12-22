"""Maakt de bewegende SVG-tekeningen bij de blogstappen (600x400, huisstijl).
Gebruik: python3 illustraties.py  (schrijft naar ../illustraties/<slug>--<titel>.svg)
De stilstaande stand (zonder animatie) moet de stap al goed laten zien."""
import json, os, re, math, unicodedata

HIER = os.path.dirname(os.path.abspath(__file__))
INK, PEN, PAP, GEEL, ROZE, BETON, POT = '#161B26', '#2547B5', '#FCFCF9', '#F4E8A0', '#F2CBCB', '#E3E6DF', '#4B5260'
WIT, STAAL, WATER, HOUT, ROOD = '#FFFFFF', '#C9CED6', '#A9CBEA', '#D9B98A', '#B3372F'

_kf = []
def A(inhoud, frames, duur=2.4, oorsprong=None, uitstel=0, soort='ease-in-out'):
    """Geef een groep een eigen beweging. frames: {'0%': css, ...}"""
    n = f'a{len(_kf)}'
    body = ''.join(f'{k}{{{v}}}' for k, v in frames.items())
    o = f'transform-box:view-box;transform-origin:{oorsprong[0]}px {oorsprong[1]}px;' if oorsprong else ''
    _kf.append(f'@keyframes {n}{{{body}}}.{n}{{{o}animation:{n} {duur}s {soort} {uitstel}s infinite}}')
    return f'<g class="{n}">{inhoud}</g>'

# --- basisvormen
def R(x, y, b, h, f=WIT, s=INK, w=4, rx=0, extra=''): return f'<rect x="{x}" y="{y}" width="{b}" height="{h}" rx="{rx}" fill="{f}" stroke="{s}" stroke-width="{w}" {extra}/>'
def C(x, y, r, f=WIT, s=INK, w=4, extra=''): return f'<circle cx="{x}" cy="{y}" r="{r}" fill="{f}" stroke="{s}" stroke-width="{w}" {extra}/>'
def P(d, f='none', s=INK, w=4, extra=''): return f'<path d="{d}" fill="{f}" stroke="{s}" stroke-width="{w}" stroke-linejoin="round" stroke-linecap="round" {extra}/>'
def T(x, y, t, g=22, k=INK, anker='middle'): return f'<text x="{x}" y="{y}" font-family="system-ui,Arial,sans-serif" font-weight="700" font-size="{g}" fill="{k}" text-anchor="{anker}">{t}</text>'
def label(x, y, t, g=22, f=GEEL):
    g = max(g, 21)  # leesbaar op een telefoon
    b = len(t) * g * 0.58 + 20
    x = min(max(x, b / 2 + 6), 594 - b / 2)
    y = min(max(y, g + 6), 386)
    return R(x - b / 2, y - g, b, g + 12, f, INK, 2) + T(x, y, t, g)
def G(x, y, inhoud, hoek=0, schaal=1): return f'<g transform="translate({x} {y}) rotate({hoek}) scale({schaal})">{inhoud}</g>'

def kop(x, y, hoek, k=PEN):
    return f'<path transform="translate({x:.1f} {y:.1f}) rotate({hoek:.1f})" d="M6 0L-16 -11L-16 11Z" fill="{k}"/>'
def pijl(x1, y1, x2, y2, k=PEN, w=8):
    h = math.degrees(math.atan2(y2 - y1, x2 - x1))
    return P(f'M{x1} {y1}L{x2 - 12 * math.cos(math.radians(h)):.1f} {y2 - 12 * math.sin(math.radians(h)):.1f}', s=k, w=w) + kop(x2, y2, h, k)
def boog(cx, cy, r, a0, a1, k=PEN, w=8):
    """Gebogen pijl van hoek a0 naar a1 (graden, 0 = rechts, met de klok mee als a1 > a0)."""
    p = lambda a: (cx + r * math.cos(math.radians(a)), cy + r * math.sin(math.radians(a)))
    x0, y0 = p(a0); x1, y1 = p(a1)
    d = f'M{x0:.1f} {y0:.1f}A{r} {r} 0 {int(abs(a1 - a0) > 180)} {int(a1 > a0)} {x1:.1f} {y1:.1f}'
    return P(d, s=k, w=w) + kop(x1, y1, a1 + (90 if a1 > a0 else -90), k)
def wijs(inhoud, dx=8, dy=0, duur=1.4):
    return A(inhoud, {'0%,100%': 'transform:translate(0,0)', '50%': f'transform:translate({dx}px,{dy}px)'}, duur)
def heen(inhoud, dx, dy, duur=2.4, uitstel=0):
    return A(inhoud, {'0%,100%': 'transform:translate(0,0)', '50%': f'transform:translate({dx}px,{dy}px)'}, duur, uitstel=uitstel)
def draai(inhoud, cx, cy, hoek, duur=2.4):
    return A(inhoud, {'0%,15%': 'transform:rotate(0deg)', '70%,100%': f'transform:rotate({hoek}deg)'}, duur, (cx, cy))
def knipper(inhoud, duur=1.4, uitstel=0, laag=0.15):
    return A(inhoud, {'0%,100%': 'opacity:1', '50%': f'opacity:{laag}'}, duur, uitstel=uitstel)
def verschijn(inhoud, duur=3, uitstel=0):
    return A(inhoud, {'0%,10%': 'opacity:0', '45%,90%': 'opacity:1', '100%': 'opacity:0'}, duur, uitstel=uitstel)
def groei(inhoud, ox, oy, duur=3, as_='X'):
    return A(inhoud, {'0%': f'transform:scale{as_}(0.02)', '65%,100%': f'transform:scale{as_}(1)'}, duur, (ox, oy))
def druppel(x, y, val=90, uitstel=0, duur=1.3, k=WATER):
    d = P(f'M{x} {y}q-9 13 -9 19a9 9 0 0 0 18 0q0 -6 -9 -19z', f=k, w=3)
    return A(d, {'0%': 'transform:translate(0,0);opacity:0', '15%': 'opacity:1', '85%': 'opacity:1', '100%': f'transform:translate(0,{val}px);opacity:0'}, duur, uitstel=uitstel, soort='ease-in')

# --- voorwerpen
def vloer(y=350): return R(0, y, 600, 400 - y, BETON, 'none', 0) + P(f'M0 {y}H600')
def muur(x=0, y=0, b=600, h=350, f=BETON): return R(x, y, b, h, f, 'none', 0)
def kruis(x, y, g=18, k=ROOD): return P(f'M{x-g} {y-g}L{x+g} {y+g}M{x+g} {y-g}L{x-g} {y+g}', s=k, w=10)
def vink(x, y, k=PEN): return P(f'M{x-18} {y}l13 14l25 -28', s=k, w=10)
def emmer(x, y, vol=True):
    w = R(x - 38, y + 26, 76, 40, WATER, 'none', 0) if vol else ''
    return w + P(f'M{x-48} {y}L{x-38} {y+70}H{x+38}L{x+48} {y}', w=5) + P(f'M{x-48} {y}H{x+48}') + P(f'M{x-48} {y}q48 -50 96 0', w=3)
def schroevendraaier(x, y, hoek=0, s=1):
    return G(x, y, R(-6, -92, 12, 92, STAAL) + R(-17, -170, 34, 82, PEN, INK, 4, 10) + P('M-6 0H6', w=5), hoek, s)
def sleutel(x, y, hoek=0, s=1):
    d = 'M-14 0C-40 -6 -40 -44 -16 -52V-28H16V-52C40 -44 40 -6 14 0L11 140A11 11 0 0 1 -11 140Z'
    return G(x, y, P(d, f=STAAL), hoek, s)
def doek(x, y, b=90, h=40, k=ROZE): return P(f'M{x} {y}q{b*0.25} -10 {b*0.5} 0t{b*0.5} 0v{h}q-{b*0.25} 10 -{b*0.5} 0t-{b*0.5} 0z', f=k)
def spons(x, y): return R(x, y, 96, 52, GEEL, INK, 4, 14) + C(x+26, y+18, 5, INK, 'none', 0) + C(x+60, y+32, 6, INK, 'none', 0) + C(x+74, y+14, 4, INK, 'none', 0)
def mes(x, y, hoek=0, s=1):  # plamuurmes/steekmes, punt op (0,0)
    return G(x, y, P('M-36 0H36L22 -62H-22Z', f=STAAL) + R(-13, -160, 26, 100, HOUT, INK, 4, 8), hoek, s)
def kwast(x, y, hoek=0, verf=PEN, s=1):
    return G(x, y, P('M-24 -44H24L18 0H-18Z', f=verf) + R(-26, -70, 52, 26, STAAL) + R(-10, -170, 20, 102, HOUT, INK, 4, 8), hoek, s)
def roller(x, y, verf=PEN, b=120):
    return R(x - b/2, y - 22, b, 44, verf, INK, 4, 18) + P(f'M{x+b/2} {y}h16v58H{x}v34') + R(x - 11, y + 92, 22, 62, INK, INK, 0, 8)
def tape(x, y, b, h): return R(x, y, b, h, GEEL, INK, 2)
def stopcontact(x, y): return R(x-30, y-30, 60, 60, WIT, INK, 4, 6) + C(x, y, 19) + C(x-8, y, 4, INK, 'none', 0) + C(x+8, y, 4, INK, 'none', 0)
def thermostaatknop(x, y): return C(x, y, 34) + P(f'M{x} {y-30}v16', w=6)
def lamp(x, y, aan):
    g = C(x, y, 26, GEEL if aan else WIT) + R(x-13, y+24, 26, 22, STAAL)
    if aan: g += P(f'M{x-46} {y}h-16M{x+46} {y}h16M{x} {y-46}v-16M{x-34} {y-34}l-11 -11M{x+34} {y-34}l11 -11', w=5)
    return g
def stopkraan(x, y, dicht=True, pijp='h', draaibaar=True):
    buis = R(x-130, y-14, 260, 28, STAAL) if pijp == 'h' else R(x-14, y-130, 28, 260, STAAL)
    huis = R(x-30, y-30, 60, 60, STAAL, INK, 4, 8)
    wiel = C(x, y, 58, 'none', ROOD, 14) + P(f'M{x-55} {y}H{x+55}M{x} {y-55}V{y+55}', s=ROOD, w=8) + C(x, y, 14, ROOD, INK, 3)
    if draaibaar: wiel = draai(wiel, x, y, 270, 2.6)
    return buis + huis + wiel
def radiator(x=90, y=110, b=400, h=220):
    n = 8; rib = b / n
    g = ''.join(R(x + i*rib + 4, y, rib - 8, h, WIT, INK, 4, 14) for i in range(n))
    return g + R(x, y+18, b, 14, STAAL, INK, 3) + R(x, y+h-32, b, 14, STAAL, INK, 3)
def kraan_wand(x, y):  # buitenkraan: muur links, uitloop rechts
    return (R(x-90, y-18, 90, 36, STAAL) + R(x-4, y-30, 60, 60, HOUT, INK, 4, 8) + P(f'M{x+56} {y-16}h34a26 26 0 0 1 26 26v34h-30v-30h-30z', f=HOUT)
            + R(x+18, y-66, 16, 38, STAAL))
def hendel(x, y): return R(x-44, y-10, 88, 18, ROOD, INK, 4, 8)
def raam(x, y, b, h, glas=WATER): return R(x, y, b, h, HOUT) + R(x+18, y+18, b-36, h-36, glas) + P(f'M{x+b/2} {y+18}V{y+h-18}', w=10)

T_ = {}
def tekening(slug, titel):
    def reg(f): T_[(slug, titel)] = f; return f
    return reg

exec(open(os.path.join(HIER, 'illustraties_stappen.py'), encoding='utf-8').read())

def naam(t):
    t = unicodedata.normalize('NFKD', t).encode('ascii', 'ignore').decode().lower()
    return re.sub(r'[^a-z0-9]+', '-', t).strip('-')

def svg(f):
    _kf.clear()
    inhoud = f()
    css = ''.join(_kf) + '@media (prefers-reduced-motion:reduce){*{animation:none!important}}'
    return (f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 400" width="600" height="400"><style>{css}</style>'
            f'<rect width="600" height="400" fill="{PAP}"/>{inhoud}<rect x="2" y="2" width="596" height="396" fill="none" stroke="{INK}" stroke-width="4"/></svg>')

if __name__ == '__main__':
    uit = os.path.join(HIER, '..', 'illustraties'); os.makedirs(uit, exist_ok=True)
    for f in os.listdir(uit): os.remove(os.path.join(uit, f))
    verwacht = []
    for bestand in sorted(os.listdir(os.path.join(HIER, '..', 'artikelen'))):
        a = json.load(open(os.path.join(HIER, '..', 'artikelen', bestand), encoding='utf-8'))
        verwacht += [(a['slug'], s['titel']) for s in a['stappen']] or [(a['slug'], 'kop')]
    mist = [k for k in verwacht if k not in T_]; over = [k for k in T_ if k not in verwacht]
    for slug, titel in verwacht:
        if (slug, titel) in T_:
            open(os.path.join(uit, f'{slug}--{naam(titel)}.svg'), 'w', encoding='utf-8').write(svg(T_[(slug, titel)]))
    print(len(verwacht) - len(mist), 'gemaakt; mist:', mist, 'over:', over)
