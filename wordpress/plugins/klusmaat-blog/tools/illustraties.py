"""Maakt de bewegende SVG-tekeningen bij de blogstappen (600x400, huisstijl).
Gebruik: python3 illustraties.py  (schrijft naar ../illustraties/<slug>--<titel>.svg)
De stilstaande stand (zonder animatie) moet de stap al goed laten zien."""
import json, os, re, math, unicodedata

HIER = os.path.dirname(os.path.abspath(__file__))
INK, PEN, PAP, GEEL, ROZE, BETON, POT = '#161B26', '#2547B5', '#FCFCF9', '#F4E8A0', '#F2CBCB', '#E3E6DF', '#4B5260'
WIT, STAAL, WATER, HOUT, ROOD = '#FFFFFF', '#C9CED6', '#A9CBEA', '#D9B98A', '#B3372F'
MESSING = '#D9A441'  # messing leidingwerk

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
    return f'<path transform="translate({x:.1f} {y:.1f}) rotate({hoek:.1f})" d="M9 0L-17 -14L-17 14Z" fill="{k}" stroke="#FFFFFF" stroke-width="2.5" stroke-linejoin="round"/>'
def pijl(x1, y1, x2, y2, k=PEN, w=8):
    h = math.degrees(math.atan2(y2 - y1, x2 - x1))
    d = f'M{x1} {y1}L{x2 - 12 * math.cos(math.radians(h)):.1f} {y2 - 12 * math.sin(math.radians(h)):.1f}'
    rand = P(d, s=WIT, w=w + 6) if k != WIT else ''
    return rand + P(d, s=k, w=w) + kop(x2, y2, h, k)
def boog(cx, cy, r, a0, a1, k=PEN, w=8):
    """Gebogen pijl van hoek a0 naar a1 (graden, 0 = rechts, met de klok mee als a1 > a0)."""
    p = lambda a: (cx + r * math.cos(math.radians(a)), cy + r * math.sin(math.radians(a)))
    x0, y0 = p(a0); x1, y1 = p(a1)
    d = f'M{x0:.1f} {y0:.1f}A{r} {r} 0 {int(abs(a1 - a0) > 180)} {int(a1 > a0)} {x1:.1f} {y1:.1f}'
    return P(d, s=WIT, w=w + 6) + P(d, s=k, w=w) + kop(x1, y1, a1 + (90 if a1 > a0 else -90), k)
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
def hand(x, y, hoek=0, spiegel=False, maat=1.0):
    """Werkhandschoen die iets vasthoudt op (x, y); de arm loopt naar rechtsonder."""
    g = (P('M46 -6L190 62L164 118L30 40Z', f='url(#mouw)', w=2.5) + P('M38 -22L68 -6L44 46L16 30Z', f='url(#manchet)', w=2.5)
         + P('M-6 -34Q30 -40 52 -16Q60 6 44 32Q22 46 -4 36Z', f='url(#handschoen)', w=2.5)
         + ''.join(R(-32, -32 + i * 17, 46, 16, 'url(#handschoen)', INK, 2.5, 8) for i in range(4))
         + P('M6 -30Q-6 -58 14 -58Q32 -56 34 -26', f='url(#handschoen)', w=2.5)
         + P('M20 -22Q34 0 24 30', s='#B45A12', w=2.5))
    return f'<g transform="translate({x} {y}) rotate({hoek}) scale({-maat if spiegel else maat} {maat})">{g}</g>'
def vloer(y=350): return R(0, y, 600, 400 - y, 'url(#vloer)', 'none', 0) + R(0, y - 7, 600, 9, WIT, INK, 1.5) + P(f'M0 {y + 2}H600', w=2)
def muur(x=0, y=0, b=600, h=350, f='url(#muur)'): return R(x, y, b, h, f, 'none', 0)
def kruis(x, y, g=18, k=ROOD): return P(f'M{x-g} {y-g}L{x+g} {y+g}M{x+g} {y-g}L{x-g} {y+g}', s=k, w=10)
def vink(x, y, k=PEN): return P(f'M{x-18} {y}l13 14l25 -28', s=k, w=10)
def emmer(x, y, vol=True):
    w = R(x - 38, y + 26, 76, 40, WATER, 'none', 0) if vol else ''
    return w + P(f'M{x-48} {y}L{x-38} {y+70}H{x+38}L{x+48} {y}', w=5) + P(f'M{x-48} {y}H{x+48}') + P(f'M{x-48} {y}q48 -50 96 0', w=3)
def schroevendraaier(x, y, hoek=0, s=1):
    return G(x, y, R(-6, -92, 12, 92, STAAL) + R(-17, -170, 34, 82, PEN, INK, 4, 10) + P('M-6 0H6', w=5) + hand(0, -128), hoek, s)
def sleutel(x, y, hoek=0, s=1):
    d = 'M-14 0C-40 -6 -40 -44 -16 -52V-28H16V-52C40 -44 40 -6 14 0L11 140A11 11 0 0 1 -11 140Z'
    return G(x, y, P(d, f=STAAL) + hand(0, 104), hoek, s)
def doek(x, y, b=90, h=40, k=ROZE): return P(f'M{x} {y}q{b*0.25} -10 {b*0.5} 0t{b*0.5} 0v{h}q-{b*0.25} 10 -{b*0.5} 0t-{b*0.5} 0z', f=k)
def spons(x, y): return R(x, y, 96, 52, GEEL, INK, 4, 14) + C(x+26, y+18, 5, INK, 'none', 0) + C(x+60, y+32, 6, INK, 'none', 0) + C(x+74, y+14, 4, INK, 'none', 0)
def mes(x, y, hoek=0, s=1):  # plamuurmes/steekmes, punt op (0,0)
    return G(x, y, P('M-36 0H36L22 -62H-22Z', f=STAAL) + R(-13, -160, 26, 100, HOUT, INK, 4, 8) + hand(0, -122), hoek, s)
def kwast(x, y, hoek=0, verf=PEN, s=1):
    return G(x, y, P('M-24 -44H24L18 0H-18Z', f=verf) + R(-26, -70, 52, 26, STAAL) + R(-10, -170, 20, 102, HOUT, INK, 4, 8) + hand(0, -128), hoek, s)
def roller(x, y, verf=PEN, b=120):
    return R(x - b/2, y - 22, b, 44, verf, INK, 4, 18) + P(f'M{x+b/2} {y}h16v58H{x}v34') + R(x - 11, y + 92, 22, 62, INK, INK, 0, 8) + hand(x, y + 126)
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
    return (R(x-90, y-18, 90, 36, STAAL) + R(x-4, y-30, 60, 60, MESSING, INK, 4, 8) + P(f'M{x+56} {y-16}h34a26 26 0 0 1 26 26v34h-30v-30h-30z', f=MESSING)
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

# muurkleur boven, muurkleur onder, vloer licht, vloer donker
THEMA = {
    'behang-verwijderen': ('#FCE3C8', '#F4BE8E', '#C98A55', '#9C6236'),
    'buitenkraan-winterklaar-maken': ('#9FD0F5', '#E6F4FD', '#8FA86A', '#627C45'),
    'doucheputje-ontstoppen': ('#C9F0EC', '#8FD6D3', '#B9C6D4', '#8796AA'),
    'druppelende-kraan-repareren': ('#D5ECFB', '#9ECDEF', '#D9A56B', '#A9713C'),
    'een-kamer-schilderen': ('#FFF0C9', '#FBD57E', '#C98F58', '#97602F'),
    'gaten-in-muur-vullen': ('#F7D9CE', '#EDAE99', '#C49063', '#936238'),
    'keukenkastdeur-afstellen': ('#E1F4DA', '#B4DFA7', '#C9C2B4', '#9A9283'),
    'kitrand-badkamer-vervangen': ('#D3F1F7', '#97D7E6', '#A8B8CA', '#7C8EA5'),
    'planken-ophangen': ('#DCEBD5', '#A9CDA0', '#C28D5C', '#8F5E34'),
    'radiator-ontluchten': ('#FFE2CC', '#F9B98F', '#B98256', '#855530'),
    'tochtstrips-plaatsen': ('#DDE4FB', '#AEBBEF', '#C39464', '#90653A'),
    'wc-blijft-doorlopen': ('#D8F3E6', '#9FDCC2', '#B5C2CF', '#8594A8'),
    'aardlekschakelaar-slaat-uit': ('#E9E2FB', '#C3B2F0', '#B98A5E', '#885C36'),
    'condens-op-ramen': ('#FFE8D2', '#F6C9A0', '#B98A5E', '#885C36'),
    'druif-en-fruitboom-snoeien-winter': ('#A8D8F8', '#EFF8FF', '#9BB374', '#6F8A50'),
}
def verloop(i, stops, x2=0, y2=1):
    t = ''.join(f'<stop offset="{o}" stop-color="{k}"/>' for o, k in stops)
    return f'<linearGradient id="{i}" x1="0" y1="0" x2="{x2}" y2="{y2}">{t}</linearGradient>'
def defs(slug):
    m1, m2, v1, v2 = THEMA[slug]
    d = verloop('muur', [(0, m1), (1, m2)]) + verloop('vloer', [(0, v1), (1, v2)])
    d += verloop('wit', [(0, '#FFFFFF'), (.6, '#F6F9FD'), (1, '#D7E0EC')], 1, 1)
    d += verloop('staal', [(0, '#F8FAFD'), (.35, '#B7C1D1'), (.55, '#EEF2F8'), (1, '#77849B')], 1, 1)
    d += verloop('blauw', [(0, '#5C86F2'), (1, '#1B368C')], 1, 1)
    d += verloop('rood', [(0, '#FF6F5E'), (1, '#A81F1A')], 1, 1)
    d += verloop('geel', [(0, '#FFF3A6'), (1, '#FFCB3D')])
    d += verloop('roze', [(0, '#FFD3D6'), (1, '#F093A2')])
    d += verloop('water', [(0, '#BFE6FF'), (1, '#3F93E0')])
    d += verloop('messing', [(0, '#FCE7A8'), (.4, '#D29A35'), (.6, '#F3CF74'), (1, '#8E6318')], 1, 1)
    d += verloop('pot', [(0, '#7B869C'), (1, '#333B4E')], 1, 1)
    d += verloop('inkt', [(0, '#4A5470'), (1, '#151A2A')], 1, 1)
    d += verloop('handschoen', [(0, '#FFC062'), (.55, '#F5902C'), (1, '#CF6410')], 1, 1)
    d += verloop('mouw', [(0, '#3F7DA8'), (1, '#1E4766')])
    d += verloop('manchet', [(0, '#55607A'), (1, '#252D42')])
    d += ('<pattern id="hout" width="90" height="64" patternUnits="userSpaceOnUse"><rect width="90" height="64" fill="#D99A55"/>'
          '<path d="M0 10Q22 2 45 11T90 9M0 27Q30 36 52 26T90 29M0 45Q20 39 48 47T90 44M0 58Q35 64 60 57T90 59" fill="none" stroke="#A9672C" stroke-width="2.2" opacity=".6"/>'
          '<path d="M0 18Q40 24 90 17M0 37Q45 30 90 38" fill="none" stroke="#F2C58A" stroke-width="3" opacity=".7"/></pattern>')
    d += ('<pattern id="steen" width="48" height="48" patternUnits="userSpaceOnUse"><rect width="48" height="48" fill="#CDBFB0"/>'
          '<g fill="#A8968A"><circle cx="7" cy="9" r="3"/><circle cx="31" cy="17" r="2"/><circle cx="18" cy="33" r="2.5"/><circle cx="41" cy="40" r="3.5"/></g>'
          '<g fill="#E7DDD2"><circle cx="22" cy="7" r="2"/><circle cx="40" cy="27" r="2.5"/><circle cx="8" cy="42" r="2"/></g></pattern>')
    d += ('<pattern id="baksteen" width="80" height="44" patternUnits="userSpaceOnUse"><rect width="80" height="44" fill="#E8D9C8"/>'
          '<path fill="#B9533A" d="M2 2H38V20H2zM42 2H78V20H42zM0 24H18V42H0zM22 24H58V42H22zM62 24H80V42H62z"/>'
          '<path d="M4 4H36M44 4H76M24 26H56" stroke="#D9765A" stroke-width="3"/></pattern>')
    d += '<filter id="s" x="-20%" y="-20%" width="140%" height="140%"><feDropShadow dx="3" dy="5" stdDeviation="3.5" flood-color="#10162A" flood-opacity=".28"/></filter>'
    d += '<radialGradient id="licht" cx=".3" cy=".2" r="1"><stop offset="0" stop-color="#FFFFFF" stop-opacity=".22"/><stop offset=".55" stop-color="#FFFFFF" stop-opacity="0"/><stop offset="1" stop-color="#10162A" stop-opacity=".16"/></radialGradient>'
    return f'<defs>{d}</defs>'

VULLING = {WIT: 'wit', STAAL: 'staal', PEN: 'blauw', ROOD: 'rood', GEEL: 'geel', ROZE: 'roze', WATER: 'water', POT: 'pot', INK: 'inkt', HOUT: 'hout', BETON: 'steen', MESSING: 'messing'}
def kleed_aan(t):
    def vorm(m):
        e = m[0]
        for k, naam_ in VULLING.items():
            e = e.replace(f'fill="{k}"', f'fill="url(#{naam_})"')
        # dunnere, zachtere omlijning
        e = re.sub(f'stroke="{INK}" stroke-width="([345])"', lambda n: f'stroke="#2B344F" stroke-width="{int(n[1]) * 0.6:.1f}"', e)
        return e
    return re.sub(r'<(?:rect|circle|path|ellipse)\b[^>]*/>', vorm, t)

def svg(f, slug):
    _kf.clear()
    inhoud = kleed_aan(f())
    css = ''.join(_kf) + '@media (prefers-reduced-motion:reduce){*{animation:none!important}}'
    return (f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 400" width="600" height="400"><style>{css}</style>{defs(slug)}'
            f'<rect width="600" height="400" fill="url(#muur)"/><g filter="url(#s)">{inhoud}</g>'
            f'<rect width="600" height="400" fill="url(#licht)"/><rect x="1" y="1" width="598" height="398" fill="none" stroke="#2B344F" stroke-width="2"/></svg>')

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
            open(os.path.join(uit, f'{slug}--{naam(titel)}.svg'), 'w', encoding='utf-8').write(svg(T_[(slug, titel)], slug))
    print(len(verwacht) - len(mist), 'gemaakt; mist:', mist, 'over:', over)
