# Eén functie per stap. Wordt ingeladen door illustraties.py.
def korrel(x, y, val, uitstel=0):
    return A(R(x, y, 7, 7, POT, 'none', 0) + R(x+14, y+10, 5, 5, POT, 'none', 0), {'0%': 'transform:translate(0,0);opacity:0', '20%': 'opacity:1', '100%': f'transform:translate(0,{val}px);opacity:0'}, 1.1, uitstel=uitstel, soort='ease-in')
S = 'behang-verwijderen'
@tekening(S, 'Zet de stroom uit')
def _():
    kast = R(50, 70, 190, 220, WIT) + T(145, 108, 'meterkast', 22)
    for i, x in enumerate((75, 130, 185)):
        kast += R(x, 130, 40, 100, STAAL)
    kast += R(83, 136, 24, 40, INK) + R(138, 136, 24, 40, INK)
    kast += A(R(193, 136, 24, 40, ROOD), {'0%,25%': 'transform:translateY(0)', '50%,100%': 'transform:translateY(48px)'}, 3)
    kast += label(145, 270, 'uit', 20)
    return muur() + kast + stopcontact(400, 210) + tape(355, 165, 90, 26) + tape(355, 230, 90, 26) + tape(355, 165, 24, 91) + tape(421, 165, 24, 91) + A(lamp(510, 100, True), {'0%,45%': 'opacity:1', '55%,100%': 'opacity:0'}, 3) + A(lamp(510, 100, False), {'0%,45%': 'opacity:0', '55%,100%': 'opacity:1'}, 3) + vloer() + P('M250 368L590 368L560 390H280Z', f=WATER, w=2)

@tekening(S, 'Test welk behang je hebt')
def _():
    muurtje = muur(0, 0, 600, 350, ROZE) + ''.join(P(f'M{x} 0V350', s=WIT, w=10) for x in range(60, 600, 80))
    bloot = P('M180 350V180L340 350Z', f=BETON)
    flap = P('M180 180L340 350L330 190Z', f=WIT)
    return muurtje + bloot + A(flap + hand(334, 196, -35) + pijl(345, 150, 440, 80), {'0%,100%': 'transform:translate(0,0)', '50%': 'transform:translate(26px,-30px)'}, 2.6) + vloer() + label(440, 260, 'schuin omhoog')

@tekening(S, 'Maak het behang nat')
def _():
    m = muur(0, 0, 600, 350, ROZE)
    gaatjes = ''.join(C(x, y, 4, INK, 'none', 0) for x in range(70, 330, 45) for y in range(60, 320, 45))
    nat = R(50, 40, 300, 300, WATER, 'none', 0, 0, 'opacity=".65"')
    return m + groei(nat, 50, 40, 3.2, 'Y') + gaatjes + heen(G(390, 60, spons(0, 0) + hand(34, 30, 0, True)), 0, 180, 3.2) + vloer() + R(465, 270, 120, 80, WIT) + R(469, 300, 112, 46, WATER, 'none', 0) + label(525, 260, 'warm water', 18)

@tekening(S, 'Gebruik zo nodig stoom')
def _():
    stoom = ''.join(A(P(f'M{x} 120q-16 -18 0 -36t0 -36', s=POT, w=8), {'0%': 'transform:translateY(20px);opacity:0', '40%': 'opacity:1', '100%': 'transform:translateY(-22px);opacity:0'}, 1.8, uitstel=i*0.4) for i, x in enumerate((180, 250, 320)))
    plaat = R(140, 130, 220, 130, STAAL, INK, 5, 12) + R(225, 260, 50, 40, INK) + P('M250 300q0 60 120 60h80', w=10)
    return muur(0, 0, 600, 350, ROZE) + heen(plaat + stoom + hand(250, 286, 25), 40, -20, 4) + vloer() + R(440, 300, 110, 70, WIT, INK, 4, 10) + label(480, 70, 'kort!', 26)

@tekening(S, 'Steek de resten los')
def _():
    m = muur(0, 0, 600, 350, BETON) + P('M80 0H520V150L470 135L420 165L360 140L300 170L240 145L180 168L130 140L80 160Z', f=ROZE)
    krul = P('M250 170q40 -40 90 -10q30 25 -5 40', f=WIT, w=4)
    steek = R(245, 185, 110, 14, STAAL) + P('M268 199L332 199L322 240H278Z', f=STAAL) + R(284, 240, 32, 110, HOUT, INK, 4, 8) + hand(300, 300)
    return m + heen(krul + steek, 0, -70, 2.4) + wijs(pijl(440, 320, 440, 210), 0, -14) + vloer() + label(150, 300, 'mes bijna plat', 20)

@tekening(S, 'Was de muur na')
def _():
    m = muur() + groei(R(60, 40, 480, 280, WATER, 'none', 0, 0, 'opacity=".4"'), 60, 40, 4, 'Y')
    return m + A(spons(90, 70) + hand(154, 100), {'0%,100%': 'transform:translate(0,0)', '25%': 'transform:translate(330px,40px)', '50%': 'transform:translate(0,100px)', '75%': 'transform:translate(330px,170px)'}, 6) + vloer() + emmer(520, 300)

S = 'buitenkraan-winterklaar-maken'
def buitenmuur(): return R(0, 0, 150, 400, 'url(#baksteen)', 'none', 0) + P('M150 0V400')
@tekening(S, 'Koppel de tuinslang los')
def _():
    slang = P('M300 222q0 80 70 90t100 -40t80 30', s=PEN, w=24) + R(278, 196, 44, 34, INK, INK, 0, 6)
    return buitenmuur() + kraan_wand(240, 140) + heen(slang, 14, 56, 2.6) + wijs(pijl(360, 190, 360, 260), 0, 12) + vloer(370) + label(450, 90, 'slang eraf')

@tekening(S, 'Sluit de binnenkraan')
def _():
    return muur(0, 0, 600, 400) + stopkraan(290, 190, True) + boog(290, 190, 90, -150, -30) + label(290, 70, 'rechtsom = dicht') + label(100, 290, 'binnen', 20, WIT)

@tekening(S, 'Open de buitenkraan')
def _():
    kr = draai(hendel(266, 74), 266, 74, -90, 2.6)
    return buitenmuur() + kraan_wand(240, 140) + kr + boog(266, 74, 62, -20, -160) + druppel(336, 190, 120, 0) + druppel(336, 190, 120, .45) + druppel(336, 190, 120, .9) + vloer(370) + label(460, 120, 'helemaal open', 20)

@tekening(S, 'Tap de leiding af')
def _():
    kr = stopkraan(230, 120, True, 'h', False)
    dop = R(318, 134, 30, 30, MESSING)
    return muur(0, 0, 600, 400) + kr + dop + draai(C(333, 178, 16, MESSING) + P('M322 178h22', w=4), 333, 178, -270, 2.6) + druppel(333, 196, 70) + druppel(333, 196, 70, .65) + emmer(333, 300) + label(470, 140, 'aftapdop', 20) + pijl(440, 160, 362, 172, INK, 4) + label(100, 60, 'binnen', 20, WIT)

@tekening(S, 'Laat buiten open')
def _():
    vlok = lambda x, y: P(f'M{x-14} {y}h28M{x} {y-14}v28M{x-10} {y-10}l20 20M{x+10} {y-10}l-20 20', s=PEN, w=3)
    sneeuw = ''.join(A(vlok(x, y), {'0%': 'transform:translateY(-30px);opacity:0', '30%': 'opacity:1', '100%': 'transform:translateY(110px);opacity:0'}, 3.6, uitstel=i*0.6, soort='linear') for i, (x, y) in enumerate([(420, 60), (500, 110), (370, 200), (540, 200), (460, 230), (300, 60)]))
    open_h = G(266, 74, R(-9, -44, 18, 88, ROOD, INK, 4, 8))
    return buitenmuur() + kraan_wand(240, 140) + open_h + sneeuw + vloer(370) + label(460, 340, 'open laten', 22)

S = 'doucheputje-ontstoppen'
def put_boven(x=300, y=200, r=120): return C(x, y, r, STAAL) + C(x, y, r-28, POT)
def doorsnede(water=True):
    """Zijaanzicht van douchevloer met afvoer en bocht."""
    g = R(0, 150, 600, 250, BETON, 'none', 0) + P('M0 150H250M350 150H600')
    pijp = 'M300 150V250Q300 310 360 310H600'
    g += P(pijp, s=INK, w=108) + P(pijp, s=STAAL, w=98)
    g += P(pijp, s=WATER if water else WIT, w=72)
    return g
@tekening(S, 'Haal het rooster eraf')
def _():
    put = put_boven(230, 230, 110) + P('M180 210q40 50 70 10t40 30M200 260q20 -40 80 -20', w=4)
    rooster = C(230, 230, 110, STAAL) + ''.join(R(170, y, 120, 12, POT, 'none', 0, 6) for y in (190, 215, 240, 265)) + C(230, 150, 9) + C(230, 310, 9)
    return muur(0, 0, 600, 400) + put + A(rooster, {'0%,15%': 'transform:translate(0,0)', '60%,100%': 'transform:translate(250px,-90px)'}, 3) + label(470, 340, 'haren in de vuilniszak', 18)

@tekening(S, 'Maak de sifon schoon')
def _():
    bakje = R(262, 150, 76, 96, GEEL) + R(250, 140, 100, 18, STAAL) + C(285, 200, 7, INK, 'none', 0) + C(310, 225, 9, INK, 'none', 0)
    borstel = G(440, 150, R(-8, 0, 16, 130, PEN, INK, 3, 6) + R(-30, -10, 22, 56, WIT) + hand(0, 92), 20)
    return doorsnede() + A(bakje, {'0%,15%': 'transform:translate(0,0)', '60%,100%': 'transform:translate(0,-110px)'}, 3) + heen(borstel, -40, 40, .9) + wijs(pijl(210, 190, 210, 80), 0, -10) + label(110, 60, 'eruit halen', 20)

@tekening(S, 'Gebruik de plopper')
def _():
    plop = P('M235 150q0 -80 65 -80t65 80z', f=ROOD) + R(288, -20, 24, 92, HOUT) + hand(300, 34)
    w = R(0, 112, 600, 38, WATER, 'none', 0, 0, 'opacity=".6"')
    return doorsnede() + w + A(plop, {'0%,100%': 'transform:translateY(0) scaleY(1)', '50%': 'transform:translateY(0) scaleY(.82)'}, .9, (300, 150)) + wijs(pijl(430, 30, 430, 110), 0, 14, .9) + wijs(pijl(470, 110, 470, 30), 0, -14, .9) + label(110, 70, 'laagje water', 20)

@tekening(S, 'Gebruik de veer')
def _():
    d = 'M300 20V250Q300 310 360 310H430'
    veer = P(d, s=INK, w=14, extra='stroke-dasharray="6 7"')
    prop = C(452, 310, 24, POT) + P('M430 295l50 30M434 325l40 -30', w=3)
    kruk = draai(P('M300 40h44v-20') + C(344, 16, 9, MESSING), 300, 40, 360, 1.6) + hand(372, 26, -10, False, .8)
    return doorsnede() + prop + veer + kruk + wijs(pijl(230, 40, 230, 130), 0, 14) + label(120, 80, 'rustig draaien', 20)

@tekening(S, 'Spoel door en monteer')
def _():
    kan = G(130, 70, R(-55, -45, 100, 100, WIT, INK, 4, 10) + P('M45 -30L95 -12L45 8Z', f=WIT) + P('M-55 -20q-40 25 0 55') + hand(-78, 6, 20, True, .9), 14)
    straal = P('M232 70q68 0 68 80', s=WATER, w=16, extra='stroke-dasharray="20 8"')
    vloei = A(straal, {'to': 'stroke-dashoffset:-56'}, .8, soort='linear') if False else A(straal, {'0%,100%': 'opacity:1', '50%': 'opacity:.55'}, .5)
    rooster = R(250, 30, 100, 16, STAAL)
    return doorsnede() + kan + vloei + A(G(150, 0, rooster), {'0%,30%': 'transform:translate(0,0);opacity:1', '80%,100%': 'transform:translate(-0px,104px);opacity:1'}, 3) + vink(520, 90) + label(490, 180, 'niet kokend', 18)

S = 'druppelende-kraan-repareren'
def wasbak(y=240): return P(f'M130 {y}H470L440 {y+90}H160Z', f=WIT, w=5) + R(110, y-14, 380, 18, STAAL)
def mengkraan(y=226, kap=True, knop=True):
    g = R(270, y-110, 60, 110, STAAL, INK, 4, 8) + P(f'M330 {y-90}h80q20 0 20 20v30h-30v-20h-70z', f=STAAL)
    if knop: g += R(262, y-148, 76, 40, STAAL, INK, 4, 10)
    return g
@tekening(S, 'Sluit het water af')
def _():
    buis = R(108, 200, 24, 180, STAAL) + R(468, 200, 24, 180, STAAL)
    def wiel(x, k): return draai(C(x, 300, 34, 'none', k, 10) + P(f'M{x-30} 300h60M{x} 270v60', s=k, w=6), x, 300, 270, 2.6) + boog(x, 300, 54, -150, -30)
    return muur(0, 0, 600, 400) + buis + wiel(120, ROOD) + wiel(480, PEN) + P('M160 180H440L420 240H180Z', f=WIT) + R(150, 168, 300, 14, STAAL) + G(0, -48, mengkraan()) + label(120, 385, 'warm', 20) + label(480, 385, 'koud', 20) + label(300, 290, 'beide dicht', 22)

def _():
    buis = R(108, 150, 24, 230, STAAL) + R(468, 150, 24, 230, STAAL)
    def wiel(x, k): return draai(C(x, 280, 34, 'none', k, 10) + P(f'M{x-30} 280h60M{x} 250v60', s=k, w=6), x, 280, 270, 2.6) + boog(x, 280, 54, -150, -30)
    return muur(0, 0, 600, 400) + buis + wiel(120, ROOD) + wiel(480, PEN) + P('M160 120H440L420 180H180Z', f=WIT) + R(150, 108, 300, 14, STAAL) + G(0, -108, mengkraan()) + label(120, 370, 'warm', 20) + label(480, 370, 'koud', 20) + label(300, 250, 'beide dicht', 22)

@tekening(S, 'Bereid je plek voor')
def _():
    stop = R(270, 236, 60, 22, ROOD, INK, 4, 8)
    camera = R(430, 40, 130, 90, INK, INK, 0, 12) + C(495, 85, 28, STAAL) + R(450, 24, 44, 18, INK)
    return vloer(350) + wasbak(250) + mengkraan(236) + A(G(0, 12, stop), {'0%,10%': 'transform:translateY(-70px)', '55%,100%': 'transform:translateY(0)'}, 2.6) + doek(30, 296, 110, 44) + camera + label(120, 60, 'stop erin', 22) + label(84, 280, 'doek', 20, WIT)

@tekening(S, 'Haal de knop of hendel los')
def _():
    basis = R(230, 250, 140, 130, STAAL, INK, 4, 8) + R(282, 222, 36, 30, MESSING)
    knopv = R(215, 160, 170, 80, STAAL, INK, 4, 18) + R(280, 150, 40, 14, INK)
    kapje = C(300, 130, 22, ROOD)
    return muur(0, 0, 600, 400) + basis + A(knopv, {'0%,45%': 'transform:translateY(0)', '80%,100%': 'transform:translateY(-44px)'}, 3.6) + A(kapje, {'0%,5%': 'transform:translate(0,0)', '30%,100%': 'transform:translate(-190px,-40px)'}, 3.6) + schroevendraaier(368, 138, 46, .7) + label(110, 130, '1. kapje', 20) + label(505, 50, '2. schroef', 20) + label(490, 220, '3. knop', 20) + wijs(pijl(420, 260, 420, 190), 0, -10)

@tekening(S, 'Verwijder het binnenwerk')
def _():
    basis = R(235, 260, 130, 130, STAAL, INK, 4, 8)
    patroon = R(268, 150, 64, 112, MESSING) + R(284, 110, 32, 44, MESSING)
    ring = R(246, 232, 108, 34, STAAL, INK, 4, 4) + doek(240, 226, 120, 22)
    sl = G(300, 244, sleutel(0, 0, 90, 1.15))
    return muur(0, 0, 600, 400) + basis + patroon + A(sl, {'0%,100%': 'transform:translateY(0)'}, 3) + ring + wijs(boog(300, 150, 110, 150, 30, PEN), 0, 6) + label(130, 80, 'linksom los', 22) + label(470, 330, 'doek ertussen', 20)

@tekening(S, 'Vervang het onderdeel')
def _():
    def patroon(x, k, ring): return R(x-34, 130, 68, 150, MESSING) + R(x-16, 80, 32, 54, MESSING) + R(x-42, 238, 84, 14, ring, INK, 3, 7) + R(x-42, 268, 84, 14, ring, INK, 3, 7)
    oud = patroon(150, MESSING, POT) + P('M118 240l16 12M165 268l-10 14', s=ROOD, w=5)
    nieuw = patroon(430, MESSING, INK)
    return muur(0, 0, 600, 400) + oud + heen(nieuw, -20, 0, 2) + label(150, 330, 'oud', 24, WIT) + label(430, 330, 'nieuw', 24) + knipper(T(290, 210, '=', 70, PEN), 1.6, 0, .3) + label(300, 56, 'zelfde maat en vorm', 22)

@tekening(S, 'Test op lekken')
def _():
    straal = R(400, 188, 16, 62, WATER, 'none', 0)
    hend = R(250, 62, 100, 30, STAAL, INK, 4, 10) + R(286, 90, 28, 28, STAAL)
    return vloer(350) + wasbak(250) + mengkraan(236, knop=False) + draai(hend, 300, 100, 28, 3) + verschijn(straal, 3) + verschijn(vink(520, 100), 3, .5) + label(120, 70, 'rustig open', 22) + label(130, 180, 'blijft alles droog?', 20)

S = 'een-kamer-schilderen'
def raampje(x=60, y=80): return raam(x, y, 130, 140)
@tekening(S, 'Maak de kamer leeg')
def _():
    meubels = R(215, 230, 170, 90, HOUT) + R(240, 190, 60, 40, PEN) + R(320, 160, 46, 70, ROZE)
    folie = P('M190 160q60 -40 120 -10t100 10L430 345H170Z', f=WATER, w=3, extra='fill-opacity=".45"')
    return muur() + raampje(30, 60) + meubels + A(folie, {'0%,10%': 'transform:translateY(-180px);opacity:0', '55%,100%': 'transform:translateY(0);opacity:1'}, 3) + vloer() + P('M20 362H580L560 392H40Z', f=HOUT, w=3) + label(300, 80, 'midden, onder folie', 22)

@tekening(S, 'Maak schoon en herstel')
def _():
    gat = C(170, 190, 16, POT) + P('M360 100l14 40l-10 30l16 44', s=POT, w=6)
    vul = verschijn(C(170, 190, 24, WIT, INK, 3), 3.6)
    blok = R(320, 130, 110, 60, GEEL, INK, 4, 8)
    return muur() + gat + vul + heen(mes(170, 214, 24, .8), -20, -30, 1.8) + A(blok, {'0%,100%': 'transform:translate(0,0)', '25%': 'transform:translate(30px,30px)', '50%': 'transform:translate(0,60px)', '75%': 'transform:translate(-30px,30px)'}, 2) + vloer() + label(150, 80, '1. vullen', 20) + label(480, 80, '2. schuren', 20) + R(490, 240, 80, 56, WIT, INK, 4, 20) + P('M490 250q-30 -10 -30 20M570 250q20 -10 20 20', w=3) + label(530, 326, 'masker', 18, WIT)

@tekening(S, 'Plak af en gronden')
def _():
    m = muur() + raam(330, 80, 190, 170)
    t = groei(tape(312, 62, 226, 18), 312, 71, 3.2) + tape(312, 80, 18, 188) + tape(520, 80, 18, 188) + tape(312, 250, 226, 18)
    grond = groei(R(60, 90, 130, 220, WIT, 'none', 0, 0, 'opacity=".9"'), 60, 90, 3.2, 'Y')
    return m + t + grond + vloer() + tape(0, 334, 600, 16) + heen(G(125, 100, roller(0, 0, WIT, 110), 0, .8), 0, 150, 3.2) + label(125, 50, 'voorstrijk', 20) + label(430, 44, 'tape', 20)

@tekening(S, 'Schilder het plafond')
def _():
    plafond = R(0, 0, 600, 90, WIT, 'none', 0) + P('M0 90H600') + R(0, 66, 600, 24, ROZE, 'none', 0)
    baan = groei(R(120, 20, 300, 46, ROZE, 'none', 0), 120, 40, 3.4)
    rl = R(100, 90, 44, 110, PEN, INK, 4, 18)
    steel = P('M122 200v30l150 160', w=14)
    return muur() + plafond + baan + raam(20, 140, 90, 140) + A(G(0, 0, R(140, 62, 110, 40, ROZE, INK, 4, 16) + P('M195 102v30h60l90 250', w=12) + hand(292, 232)), {'0%': 'transform:translateX(0)', '65%,100%': 'transform:translateX(230px)'}, 3.4) + wijs(pijl(140, 250, 260, 250)) + vloer() + label(120, 320, 'begin bij het raam', 20)

@tekening(S, 'Schilder de muren')
def _():
    m = muur() + P('M110 0V350') + R(114, 0, 22, 350, PEN, 'none', 0)
    vlak = groei(R(136, 0, 280, 350, PEN, 'none', 0), 136, 0, 3.6)
    return m + vlak + vloer() + A(G(170, 60, roller(0, 0, WIT, 100)), {'0%': 'transform:translate(0,0)', '16%': 'transform:translate(0,170px)', '33%': 'transform:translate(100px,0)', '50%': 'transform:translate(100px,170px)', '66%,100%': 'transform:translate(220px,0)'}, 3.6) + label(525, 80, '1. hoek', 20) + label(525, 130, '2. rollen', 20) + pijl(470, 62, 148, 40, INK, 4)

@tekening(S, 'Lak het houtwerk')
def _():
    m = muur(0, 0, 600, 350, PEN)
    deur = R(200, 60, 180, 290, WIT) + R(225, 90, 130, 100, WIT) + R(225, 215, 130, 100, WIT) + C(352, 205, 9, STAAL)
    kozijn = P('M180 350V40H400V350', s=HOUT, w=30) + P('M160 350V20H420V350', s=GEEL, w=14)
    lak = groei(P('M180 350V40', s=WIT, w=26), 180, 350, 3, 'Y')
    return m + deur + kozijn + lak + heen(kwast(180, 90, 0, WIT, .8), 0, 190, 3) + vloer() + label(505, 90, 'tape eraf', 20) + label(505, 130, 'vóór het', 20, WIT) + label(505, 164, 'hard is', 20, WIT)

S = 'gaten-in-muur-vullen'
def muur_doorsnede(): return R(330, 0, 270, 400, BETON, 'none', 0) + P('M330 0V400')
@tekening(S, 'Haal de plug eruit')
def _():
    plug = R(330, 185, 90, 34, ROOD) + P('M340 202h70', w=3, s=WIT)
    schroef = R(250, 195, 140, 14, STAAL) + R(238, 184, 14, 36, STAAL)
    tang = P('M70 140L255 196M70 264L255 208', w=20, s=INK) + P('M70 140L130 158M70 264L130 246', w=20, s=ROOD) + hand(150, 236, 0, True)
    return muur_doorsnede() + R(330, 183, 92, 38, WIT) + A(plug + schroef + tang, {'0%,15%': 'transform:translateX(0)', '60%,100%': 'transform:translateX(-70px)'}, 3) + wijs(pijl(200, 80, 100, 80), -12, 0) + label(470, 60, 'muur (zijkant)', 18, WIT)

@tekening(S, 'Maak het gat schoon')
def _():
    gat = P('M330 160H400L410 200L395 240H330', f=WIT)
    zuig = P('M40 330Q120 330 190 220T322 196', s=INK, w=34) + P('M40 330Q120 330 190 220T322 196', s=STAAL, w=22)
    stof = ''.join(A(C(x, y, 5, POT, 'none', 0), {'0%': 'transform:translate(0,0);opacity:1', '100%': f'transform:translate({322-x}px,{196-y}px);opacity:0'}, 1.2, uitstel=i*.2, soort='ease-in') for i, (x, y) in enumerate([(380, 180), (390, 220), (360, 200), (395, 195), (370, 230)]))
    return muur_doorsnede() + gat + zuig + stof + label(160, 90, 'stof eruit zuigen', 22)

@tekening(S, 'Vul het gat')
def _():
    m = muur() + C(300, 200, 30, POT)
    vul = verschijn(P('M255 200q45 -52 90 0q-45 52 -90 0z', f=WIT), 3)
    return m + vul + A(mes(250, 230, 20), {'0%,10%': 'transform:translate(-40px,30px)', '60%,100%': 'transform:translate(130px,-30px)'}, 3) + wijs(pijl(180, 90, 330, 90)) + label(260, 60, 'in één haal', 22) + vloer()

@tekening(S, 'Laat drogen en vul na')
def _():
    gat = P('M330 140H430V260H330', f=WIT)
    laag1 = P('M330 140H430V260H330Q372 200 330 140Z', f=STAAL)
    laag2 = verschijn(P('M330 140Q372 200 330 260Q314 200 330 140Z', f=GEEL), 3.4, .6)
    klok = C(130, 110, 62) + A(P('M130 110V66', w=8), {'to': 'transform:rotate(360deg)'}, 3, (130, 110), 0, 'linear') + P('M130 110h30', w=8)
    return muur_doorsnede() + gat + laag1 + laag2 + klok + label(190, 300, 'ingezakt? dun laagje erbij', 20) + pijl(250, 270, 320, 222, INK, 4)

@tekening(S, 'Schuur glad')
def _():
    m = muur() + C(300, 190, 56, WIT, STAAL, 3)
    blok = R(245, 165, 110, 60, GEEL, INK, 4, 8) + P('M255 180h90M255 195h90M255 210h90', w=2)
    stof = ''.join(korrel(x, 252, 80, i*.3) for i, x in enumerate((260, 300, 340)))
    return m + A(blok, {'0%,100%': 'transform:translate(35px,0)', '25%': 'transform:translate(0,35px)', '50%': 'transform:translate(-35px,0)', '75%': 'transform:translate(0,-35px)'}, 1.8, soort='linear') + stof + boog(300, 190, 120, 200, 340) + vloer() + label(490, 90, 'licht drukken', 20)

@tekening(S, 'Werk bij met verf')
def _():
    m = muur(0, 0, 600, 350, ROZE) + C(300, 200, 48, WIT, 'none', 0)
    verf = groei(R(225, 40, 150, 290, ROZE, 'none', 0), 225, 40, 3.2, 'Y')
    return m + C(300, 200, 48, BETON, 'none', 0) + verf + vloer() + heen(G(300, 60, roller(0, 0, ROZE, 130)), 0, 180, 3.2) + label(100, 80, '1. voorstrijk', 20) + label(100, 130, '2. muurverf', 20)

S = 'keukenkastdeur-afstellen'
def scharnier(actief):
    """Bovenaanzicht: kastzijwand links, deur onder. A = bij de deur, B = achter, V = voetplaat."""
    wand = R(120, 0, 60, 330, HOUT) + label(150, 40, 'kast', 18, WIT)
    voet = R(180, 90, 46, 170, STAAL, INK, 4, 8)
    arm = P('M214 120H270V250Q270 300 320 312H360V330H296Q240 320 240 270V235H214Z', f=STAAL)
    kom = R(330, 300, 90, 40, STAAL, INK, 4, 8)
    deur = R(130, 330, 430, 44, HOUT) + label(505, 360, 'deur', 18, WIT)
    def schroef(x, y, aan):
        g = C(x, y, 17, GEEL if aan else WIT) + P(f'M{x-9} {y}h18M{x} {y-9}v18', w=4)
        return (draai(g, x, y, 90, 2) + boog(x, y, 32, -160, -20, PEN, 6) + knipper(C(x, y, 24, 'none', ROOD, 4), 1.2)) if aan else g
    return (wand, voet, arm, kom, deur, schroef(256, 262, actief == 'A'), schroef(256, 150, actief == 'B'), schroef(203, 105, actief == 'V') + schroef(203, 245, actief == 'V'))
@tekening(S, 'Zoek de oorzaak')
def _():
    kast = R(120, 40, 360, 330, HOUT) + R(135, 55, 330, 300, POT)
    deur = P('M135 55L300 72V350L135 355Z', f=GEEL)
    pennen = C(150, 110, 10, STAAL) + C(150, 290, 10, STAAL)
    return kast + A(deur + C(272, 210, 9, STAAL), {'0%,100%': 'transform:translateY(0)', '50%': 'transform:translateY(-12px)'}, 1.6) + pennen + knipper(C(150, 110, 26, 'none', ROOD, 6) + C(150, 290, 26, 'none', ROOD, 6), 1.4) + wijs(pijl(330, 260, 330, 150), 0, -10) + wijs(pijl(370, 150, 370, 260), 0, 10) + label(300, 30, 'los of kapot?', 22)

@tekening(S, 'Stel zijwaarts af')
def _():
    w, v, a, k, d, s1, s2, sv = scharnier('A')
    return w + v + a + s2 + sv + heen(k + d, 22, 0, 2) + s1 + wijs(pijl(440, 290, 520, 290), 12) + wijs(pijl(520, 268, 440, 268), -12) + label(440, 80, 'schroef bij deur', 20) + label(440, 124, 'links / rechts', 20, WIT)

@tekening(S, 'Stel de diepte af')
def _():
    w, v, a, k, d, s1, s2, sv = scharnier('B')
    return w + v + s1 + sv + heen(a + k + d, 0, 20, 2) + s2 + wijs(pijl(470, 220, 470, 300), 0, 12) + wijs(pijl(505, 300, 505, 220), 0, -12) + label(430, 80, 'achterste schroef', 20) + label(430, 124, 'voor / achter', 20, WIT)

@tekening(S, 'Stel de hoogte af')
def _():
    binnen = muur(0, 0, 600, 400, HOUT) + P('M150 0V400')
    def voet(y): return R(95, y-55, 80, 110, STAAL, INK, 4, 8) + draai(C(135, y-32, 14) + P(f'M126 {y-32}h18', w=4), 135, y-32, -90, 2) + draai(C(135, y+32, 14) + P(f'M126 {y+32}h18', w=4), 135, y+32, -90, 2)
    deur = R(230, 60, 220, 280, GEEL) + C(420, 200, 10, STAAL) + R(170, 95, 62, 30, STAAL) + R(170, 275, 62, 30, STAAL)
    return binnen + heen(deur, 0, -28, 2.4) + voet(110) + voet(290) + wijs(pijl(490, 230, 490, 130), 0, -14) + wijs(pijl(530, 130, 530, 230), 0, 14) + label(340, 36, 'bij beide scharnieren', 20)

@tekening(S, 'Repareer een uitgelubberd gat')
def _():
    hout = R(300, 0, 200, 400, HOUT) + R(300, 170, 110, 60, WIT)
    pen = R(302, 172, 106, 56, GEEL) + P('M310 188h90M310 210h90', w=2)
    schroef = R(160, 193, 130, 14, STAAL) + P('M175 188l8 24M200 188l8 24M225 188l8 24M250 188l8 24', w=3) + R(146, 180, 16, 40, STAAL)
    return hout + A(pen, {'0%,5%': 'transform:translateX(-230px)', '35%,100%': 'transform:translateX(0)'}, 4) + A(schroef, {'0%,50%': 'transform:translateX(-130px);opacity:0', '55%': 'opacity:1', '85%,100%': 'transform:translateX(110px);opacity:1'}, 4) + label(130, 80, '1. pennetje met lijm', 20) + label(130, 320, '2. drogen, dan schroef', 20)

S = 'kitrand-badkamer-vervangen'
def naad(kit=None, tapes=False, water=False):
    """Doorsnede: tegelwand links, badrand onder, naad in de hoek."""
    g = R(0, 0, 200, 400, BETON, 'none', 0) + R(170, 0, 30, 270, WIT) + ''.join(P(f'M170 {y}h30', w=3) for y in (80, 180)) + P('M0 270H170')
    g += R(200, 300, 400, 100, WIT) + P('M200 300H600')
    if water: g += R(420, 240, 180, 60, WATER, 'none', 0)
    if kit: g += P('M200 250Q214 290 250 300H200Z', f=kit)
    if tapes: g += R(198, 190, 10, 56, GEEL, INK, 2) + R(254, 290, 60, 10, GEEL, INK, 2)
    return g
@tekening(S, 'Snijd de oude kit los')
def _():
    m = muur(0, 0, 600, 250, WIT) + ''.join(P(f'M{x} 0V250', s=STAAL, w=4) for x in (150, 300, 450)) + R(0, 270, 600, 130, WIT) + P('M0 270H600')
    oud = R(0, 250, 600, 20, POT)
    snij = G(0, 0, P('M110 248l34 -6l-8 -26z', f=STAAL) + P('M136 222l90 -100', w=26, s=ROOD) + hand(196, 158, -20))
    los = groei(R(0, 251, 600, 18, WIT, 'none', 0), 0, 260, 3.4)
    return m + oud + los + A(snij, {'0%': 'transform:translateX(-110px)', '100%': 'transform:translateX(470px)'}, 3.4, soort='linear') + label(400, 90, 'langs beide kanten', 22) + label(400, 340, 'bad niet krassen', 20, WIT)

@tekening(S, 'Maak schoon en droog')
def _():
    d = heen(G(216, 250, doek(0, 0, 90, 34) + hand(92, 14, -20)), 14, -14, 1)
    fles = R(410, 90, 80, 130, PEN, INK, 4, 12) + R(428, 60, 44, 32, STAAL) + T(450, 165, 'ontvet', 20, WIT)
    damp = ''.join(A(P(f'M{x} 250q-12 -16 0 -32', s=WATER, w=6), {'0%': 'transform:translateY(10px);opacity:0', '40%': 'opacity:1', '100%': 'transform:translateY(-30px);opacity:0'}, 2, uitstel=i*.6) for i, x in enumerate((300, 340, 380)))
    return naad() + d + damp + fles + label(360, 360, 'helemaal droog', 22)

@tekening(S, 'Plak de randen af')
def _():
    return naad(water=True) + verschijn(R(198, 190, 10, 56, GEEL, INK, 2), 3) + verschijn(R(254, 290, 60, 10, GEEL, INK, 2), 3, .4) + pijl(300, 200, 216, 215, INK, 4) + pijl(320, 210, 290, 284, INK, 4) + label(380, 190, 'tape, paar mm vrij', 20) + label(500, 220, 'water in bad', 20) + druppel(510, 70, 160) + druppel(510, 70, 160, .65)

@tekening(S, 'Spuit de kit')
def _():
    m = muur(0, 0, 600, 250, WIT) + R(0, 270, 600, 130, WIT) + R(0, 250, 600, 20, POT) + tape(0, 232, 600, 18) + tape(0, 270, 600, 18)
    rups = groei(R(0, 252, 520, 16, WIT, INK, 3, 8), 0, 260, 3.6)
    pistool = G(0, 0, P('M70 254L104 222L190 128L214 150L124 244Z', f=WIT) + P('M190 128L290 20L320 48L214 150Z', f=PEN) + P('M262 90l60 50', w=16) + hand(250, 96, -30))
    return m + rups + A(pistool, {'0%': 'transform:translateX(-70px)', '100%': 'transform:translateX(450px)'}, 3.6, soort='linear') + label(150, 60, 'één rustige beweging', 20) + label(440, 350, 'tuit schuin afsnijden', 18, WIT)

@tekening(S, 'Strijk af')
def _():
    m = muur(0, 0, 600, 250, WIT) + R(0, 270, 600, 130, WIT) + R(0, 250, 600, 20, WIT) + tape(0, 232, 600, 18) + tape(0, 270, 600, 18)
    strijk = P('M180 256l50 -26l80 -76l26 28l-82 74l-22 46z', f=ROZE) + hand(292, 178, -25)
    lint = P('M600 241q-60 -10 -90 -80t-80 -90', s=GEEL, w=16)
    return m + A(strijk, {'0%': 'transform:translateX(-200px)', '100%': 'transform:translateX(230px)'}, 3, soort='linear') + verschijn(lint, 3, .8) + label(120, 100, '1. strijken', 22) + label(470, 340, '2. tape direct weg', 22)

@tekening(S, 'Laat uitharden')
def _():
    klok = C(440, 130, 80) + A(P('M440 130V72', w=8), {'to': 'transform:rotate(360deg)'}, 4, (440, 130), 0, 'linear') + P('M440 130h38', w=8)
    nee = druppel(280, 80, 90) + kruis(280, 190, 26)
    return naad(kit=WIT, water=True) + klok + nee + label(440, 250, 'vaak minstens een dag', 18) + label(380, 360, 'lees de koker', 22)

S = 'planken-ophangen'
@tekening(S, 'Controleer op leidingen')
def _():
    zone = R(130, 0, 100, 350, ROZE, 'none', 0) + R(0, 210, 600, 70, ROZE, 'none', 0)
    zoeker = R(300, 60, 80, 120, PEN, INK, 4, 14) + R(312, 74, 56, 36, WIT) + knipper(C(340, 140, 12, ROOD), .6) + hand(358, 160)
    return muur() + zone + stopcontact(180, 245) + heen(zoeker, 120, 0, 3) + label(180, 40, 'niet boren', 20, WIT) + label(470, 250, 'niet boren', 20, WIT) + kruis(180, 130, 24) + vloer()

@tekening(S, 'Kies de plug')
def _():
    def vak(x, naam, muurkleur, plug, extra=''):
        return R(x, 40, 170, 260, muurkleur) + extra + plug + label(x+85, 342, naam, 18, WIT)
    nylon = R(60, 150, 100, 34, STAAL) + P('M80 150l8 34M105 150l8 34M130 150l8 34', w=3)
    gasb = R(255, 150, 100, 34, GEEL) + P('M262 150l-6 -14l30 14l-6 -14l30 14l-6 -14l30 14M262 184l-6 14l30 -14l-6 14l30 -14l-6 14l30 -14', w=4)
    hol = R(455, 158, 74, 16, STAAL) + P('M495 158q40 -46 50 -48M495 174q40 46 50 48', w=8)
    steen = ''.join(P(f'M30 {y}H200', s=WIT, w=4) for y in range(80, 300, 45))
    bellen = ''.join(C(x, y, 6, WIT, 'none', 0) for x in range(240, 390, 30) for y in range(70, 290, 38))
    gips = R(498, 40, 90, 260, WIT, 'none', 0) + R(466, 40, 30, 260, STAAL)
    def aan(x, i): return A(R(x, 40, 170, 260, 'none', PEN, 10), {'0%,32%': 'opacity:1', '34%,100%': 'opacity:0'}, 4.5, uitstel=i*1.5-4.5)
    return vak(30, 'steen, beton', ROZE, nylon, steen) + vak(215, 'gasbeton', BETON, gasb, bellen) + vak(400, 'gipsplaat', WIT, hol, gips) + aan(30, 0) + aan(215, 1) + aan(400, 2)

def plankmuur(): return muur() + vloer()
def waterpas(x, y, b=300): return R(x, y, b, 34, GEEL, INK, 4, 4) + R(x+b/2-30, y+8, 60, 18, WIT, INK, 3, 9) + C(x+b/2, y+17, 7, PEN, INK, 2) + P(f'M{x+b/2-11} {y+8}v18M{x+b/2+11} {y+8}v18', w=2)
def drager(x, y): return P(f'M{x} {y}h22v100h-22z', f=INK) + P(f'M{x+22} {y}h30l-30 60', f=STAAL)
@tekening(S, 'Teken de gaten af')
def _():
    d1 = drager(120, 160); d2 = drager(430, 160)
    stip = lambda x, y: C(x, y, 6, PEN, 'none', 0)
    potlood = G(131, 180, P('M0 0l14 -22l70 -90l22 17l-70 90z', f=GEEL) + P('M0 0l6 -16l8 6z', f=INK) + hand(70, -80, -20, False, .9))
    return plankmuur() + d1 + G(0, 0, P('M430 160h22v100h-22z', f='none', extra='stroke-dasharray="8 8"')) + stip(131, 180) + stip(131, 240) + verschijn(stip(441, 180) + stip(441, 240), 3.2) + waterpas(131, 122, 320) + heen(potlood, 0, 60, 2.4) + label(300, 60, 'tweede gat met waterpas', 22)

@tekening(S, 'Boor de gaten')
def _():
    m = muur_doorsnede()
    boorm = R(60, 150, 140, 80, PEN, INK, 4, 16) + P('M90 230h50l-12 110h-50z', f=POT) + hand(108, 282, 8, True) + R(200, 168, 40, 44, INK) + A(R(240, 183, 100, 14, STAAL) + P('M250 183l10 14M272 183l10 14M294 183l10 14M316 183l10 14', w=3), {'0%,100%': 'opacity:1', '50%': 'opacity:.6'}, .15)
    stof = ''.join(korrel(316 - i*8, 205, 110, i*.35) for i in range(3))
    bril = P('M70 70q40 -20 80 0v30q-40 20 -80 0zM180 70q40 -20 80 0v30q-40 20 -80 0zM150 80h30', f=WATER, w=5)
    return m + A(boorm + stof, {'0%,10%': 'transform:translateX(-20px)', '70%,85%': 'transform:translateX(80px)', '100%': 'transform:translateX(-20px)'}, 3) + bril + label(470, 70, 'recht boren', 22) + P('M330 190H430', s=PEN, w=3, extra='stroke-dasharray="8 8"') + label(470, 290, 'iets dieper', 18, WIT) + label(470, 322, 'dan de plug', 18, WIT)

@tekening(S, 'Zet de dragers vast')
def _():
    plug = R(330, 175, 100, 30, ROOD) + R(330, 275, 100, 30, ROOD)
    dr = R(304, 140, 26, 200, INK) + P('M304 140H170L304 260', f=STAAL)
    sch = lambda y: A(R(286, y-8, 110, 16, STAAL) + P(f'M300 {y-8}l8 16M325 {y-8}l8 16M350 {y-8}l8 16', w=3) + R(270, y-16, 16, 32, STAAL), {'0%,15%': 'transform:translateX(-50px)', '70%,100%': 'transform:translateX(34px)'}, 3)
    return muur_doorsnede() + plug + dr + sch(190) + sch(290) + A(G(268, 190, schroevendraaier(0, 0, -90, .9)), {'0%,15%': 'transform:translateX(-50px)', '70%,100%': 'transform:translateX(34px)'}, 3) + label(470, 100, 'stevig,', 22) + label(470, 136, 'niet doldraaien', 22)

@tekening(S, 'Leg de plank')
def _():
    dr = drager(150, 210) + drager(410, 210)
    plank = R(100, 184, 400, 26, HOUT) + waterpas(190, 150, 220)
    boeken = R(220, 90, 34, 60, PEN) + R(256, 100, 28, 50, ROOD) + R(286, 84, 36, 66, GEEL)
    return plankmuur() + dr + A(plank, {'0%,10%': 'transform:translateY(-110px)', '45%,100%': 'transform:translateY(0)'}, 3.4) + label(300, 60, 'recht? dan vastschroeven', 22) + verschijn(vink(530, 130), 3.4, .5)

S = 'radiator-ontluchten'
def ventiel(x=496, y=128): return R(x-6, y-16, 26, 32, STAAL) + C(x+34, y, 16, MESSING) + R(x+28, y-6, 12, 12, INK, INK, 0)
def sleutelvent(x, y): return R(x-7, y-7, 14, 14, STAAL, INK, 3) + R(x+4, y-30, 18, 60, ROOD, INK, 4, 6)
@tekening(S, 'Zet de verwarming uit')
def _():
    knop = C(455, 90, 46) + draai(P('M455 90l28 -26', w=8), 455, 90, -100, 2.6)
    bel = ''.join(A(C(x, 310, 8, WIT, PEN, 3), {'0%': 'transform:translateY(0);opacity:0', '20%': 'opacity:1', '100%': 'transform:translateY(-170px);opacity:0'}, 2.8, uitstel=i*.7) for i, x in enumerate((124, 224, 324, 424)))
    return vloer(360) + radiator(70, 150, 400, 190) + bel + knop + boog(455, 90, 66, -30, -150) + label(200, 70, 'thermostaat laag', 22) + label(200, 116, 'wacht 30 minuten', 20, WIT)

@tekening(S, 'Zoek het ventiel')
def _():
    return vloer() + radiator(60, 110, 430, 220) + ventiel(490, 130) + knipper(C(524, 130, 38, 'none', ROOD, 7), 1.2) + emmer(540, 215, False) + doek(500, 290, 80, 30) + label(420, 60, 'bovenaan, zijkant', 22) + pijl(470, 72, 510, 98, INK, 4)

def groot_ventiel():
    return (''.join(R(20 + i*60, 130, 46, 300, WIT, INK, 4, 16) for i in range(4)) + R(250, 150, 60, 70, STAAL) + R(310, 165, 40, 40, MESSING))
@tekening(S, 'Draai voorzichtig open')
def _():
    sl = R(350, 176, 24, 18, STAAL) + draai(R(372, 135, 26, 100, ROOD, INK, 4, 10), 385, 185, -130, 2.6) + hand(418, 190, 0, False, .9)
    lucht = ''.join(A(P(f'M340 {y}h-4', s=PEN, w=1), {'0%': 'opacity:0'}, 1) for y in (0,))
    sis = ''.join(A(P(f'M{352} {y}q14 -6 26 0t26 0', s=PEN, w=5), {'0%': 'transform:translate(0,0);opacity:0', '40%': 'opacity:1', '100%': 'transform:translate(40px,30px);opacity:0'}, 1.2, uitstel=i*.4) for i, y in enumerate((232, 244, 256)))
    return groot_ventiel() + sl + boog(385, 185, 88, -20, -110) + sis + emmer(360, 310, False) + label(400, 56, 'linksom, kwart à halve slag', 20) + label(510, 260, 'pssst', 22, WIT)

@tekening(S, 'Sluit zodra er water komt')
def _():
    sl = R(350, 176, 24, 18, STAAL) + draai(R(372, 135, 26, 100, ROOD, INK, 4, 10), 385, 185, 130, 2.6) + hand(418, 190, 0, False, .9)
    water = druppel(345, 210, 100) + druppel(345, 210, 100, .45) + druppel(345, 210, 100, .9)
    return groot_ventiel() + sl + boog(385, 185, 88, -110, -20) + water + emmer(350, 310) + label(420, 56, 'water? rechtsom dicht', 22)

@tekening(S, 'Controleer de waterdruk')
def _():
    def p(v, r):
        a = math.radians(150 + v/4*240); return 300 + r*math.cos(a), 200 + r*math.sin(a)
    g = C(300, 200, 150, WIT, INK, 8)
    x0, y0 = p(1.5, 112); x1, y1 = p(2, 112)
    g += P(f'M{x0:.0f} {y0:.0f}A112 112 0 0 1 {x1:.0f} {y1:.0f}', s='#4C9A5B', w=34)
    for v in (0, 1, 2, 3, 4):
        x, y = p(v, 82); g += T(round(x), round(y)+9, str(v), 28)
        a, b = p(v, 128), p(v, 145); g += P(f'M{a[0]:.0f} {a[1]:.0f}L{b[0]:.0f} {b[1]:.0f}', w=5)
    mx, my = p(1.7, 120)
    naald = P(f'M300 200L{mx:.0f} {my:.0f}', s=ROOD, w=8)
    return g + A(naald, {'0%,10%': 'transform:rotate(-54deg)', '70%,100%': 'transform:rotate(0deg)'}, 3, (300, 200)) + C(300, 200, 14, INK) + T(300, 270, 'bar', 24) + label(300, 382, 'goed: 1,5 tot 2', 22) + label(505, 50, 'koud meten', 18, WIT)

S = 'tochtstrips-plaatsen'
def kozijndoorsnede(strip=True, dicht=None):
    """Doorsnede: vast kozijn links met sponning, raam rechts."""
    g = P('M60 40H220V250H290V360H60Z', f=HOUT)
    if strip: g += R(226, 236, 56, 14, INK, INK, 2, 6)
    raamdeel = R(232, 40, 90, 188, ROZE) + R(262, 40, 26, 140, WATER, INK, 3)
    return g, raamdeel
@tekening(S, 'Zoek de tocht')
def _():
    w = raam(90, 60, 250, 260)
    stok = P('M470 330L405 205', s=HOUT, w=8) + C(405, 205, 8, ROOD) + hand(456, 304, -5)
    rook = A(P('M405 196q-20 -20 -40 -18t-44 -20t-40 0', s=POT, w=6), {'0%,100%': 'transform:translate(0,0);opacity:.9', '50%': 'transform:translate(-14px,-8px);opacity:.45'}, 1.6)
    gord = P('M560 30q-30 90 0 180t0 140h40V30z', f=PEN)
    return muur() + w + rook + stok + wijs(pijl(280, 190, 370, 190, ROOD), 10) + gord + label(470, 70, 'rook beweegt?', 20) + vloer() + label(470, 380, 'niet bij gordijn', 18, WIT)

@tekening(S, 'Meet de kier')
def _():
    k, r = kozijndoorsnede(False)
    klei = lambda rx, ry, y: f'<ellipse cx="254" cy="{y}" rx="{rx}" ry="{ry}" fill="{GEEL}" stroke="{INK}" stroke-width="3"/>'
    los = A(klei(15, 11, 239), {'0%,40%': 'opacity:1', '50%,100%': 'opacity:0'}, 3.6)
    plat = A(klei(26, 6, 244), {'0%,40%': 'opacity:0', '50%,100%': 'opacity:1'}, 3.6)
    return k + A(r, {'0%,10%': 'transform:translateY(-70px)', '40%,65%': 'transform:translateY(10px)', '90%,100%': 'transform:translateY(-70px)'}, 3.6) + los + plat + pijl(380, 245, 292, 244, INK, 4) + label(455, 240, 'klei in folie', 22) + label(455, 280, 'dikte = kier', 22, WIT) + label(130, 390, 'kozijn', 18, WIT)

@tekening(S, 'Maak het kozijn schoon')
def _():
    k, r = kozijndoorsnede(False)
    rest = P('M228 248h20M262 248h14', s=POT, w=8)
    d = heen(G(214, 206, doek(0, 0, 80, 36) + hand(84, 14, -20)), 24, 0, .9)
    oud = P('M300 190q60 -60 110 -30t80 -40', s=INK, w=12)
    return k + rest + d + heen(oud, 14, -14, 2) + label(450, 80, 'oude strip weg', 22) + label(450, 250, 'ontvetten', 22) + label(450, 300, 'droog laten', 22, WIT)

@tekening(S, 'Plak de strips')
def _():
    w = P('M90 40H510V360H90Z', f=HOUT) + R(140, 90, 320, 220, POT)
    strip = lambda d, o, as_: groei(P(d, s=INK, w=12), o[0], o[1], 3.6, as_)
    return muur(0, 0, 600, 400) + w + strip('M146 96H454', (146, 96), 'X') + strip('M454 96V304', (454, 96), 'Y') + strip('M146 304H454', (146, 304), 'X') + strip('M146 96V304', (146, 96), 'Y') + label(300, 190, 'in de sponning van', 22) + label(300, 232, 'het vaste kozijn', 22) + label(300, 32, 'niet uitrekken', 18, WIT)

@tekening(S, 'Test de sluiting')
def _():
    k, r = kozijndoorsnede(True)
    return k + A(r, {'0%,10%': 'transform:translate(70px,-20px)', '45%,70%': 'transform:translate(0,8px)', '95%,100%': 'transform:translate(70px,-20px)'}, 3) + label(450, 140, 'sluit soepel?', 22) + verschijn(vink(450, 200), 3) + label(450, 300, 'zwaar? dunnere strip', 18, WIT)

S = 'wc-blijft-doorlopen'
def bak(water_y=190, vlot=True):
    g = R(130, 90, 340, 250, WIT, INK, 6, 16) + R(136, water_y, 328, 334 - water_y, WATER, 'none', 0)
    g += R(360, 170, 26, 170, STAAL)
    return g
@tekening(S, 'Open de stortbak')
def _():
    deksel = R(120, 130, 360, 34, WIT, INK, 5, 10)
    knop = R(272, 112, 56, 20, STAAL, INK, 4, 8)
    onder = R(140, 164, 320, 200, WIT, INK, 5, 24)
    return muur(0, 0, 600, 400) + onder + A(deksel, {'0%,40%': 'transform:translateY(0)', '75%,100%': 'transform:translateY(-70px)'}, 3.6) + A(knop, {'0%,5%': 'transform:translate(0,0)', '30%,100%': 'transform:translate(220px,-40px)'}, 3.6) + label(110, 60, '1. knop los', 22) + label(500, 180, '2. deksel', 22) + wijs(pijl(90, 210, 90, 110), 0, -10) + label(300, 300, 'inbouw? haal de plaat eraf', 20)

@tekening(S, 'Kijk naar het waterpeil')
def _():
    g = bak(160)
    loop = R(365, 170, 16, 170, WATER, 'none', 0) + druppel(373, 190, 130) + druppel(373, 190, 130, .65)
    return muur(0, 0, 600, 400) + g + loop + A(R(136, 160, 328, 14, WATER, 'none', 0), {'0%,100%': 'transform:translateY(0)', '50%': 'transform:translateY(-3px)'}, .8) + P('M140 170H356', s=ROOD, w=5, extra='stroke-dasharray="10 8"') + label(250, 60, 'water over de rand:', 22) + label(250, 130, 'vlotter', 22, WIT) + label(520, 250, 'overloop', 18) + pijl(490, 225, 392, 190, INK, 4)

@tekening(S, 'Stel de vlotter af')
def _():
    g = R(130, 90, 340, 250, WIT, INK, 6, 16)
    water = A(R(136, 204, 328, 130, WATER, 'none', 0), {'0%,15%': 'transform:scaleY(1.35)', '65%,100%': 'transform:scaleY(1)'}, 3.4, (300, 334))
    vl = A(R(180, 184, 90, 46, ROOD, INK, 4, 12) + P('M225 184V150'), {'0%,15%': 'transform:translateY(-46px)', '65%,100%': 'transform:translateY(0)'}, 3.4)
    mech = R(360, 170, 26, 164, STAAL) + P('M225 112H170V330', w=10) + P('M225 112V150', w=5)
    return muur(0, 0, 600, 400) + g + water + mech + P('M140 170H356', s=ROOD, w=4, extra='stroke-dasharray="10 8"') + vl + draai(C(225, 100, 15, GEEL) + P('M216 100h18', w=4), 225, 100, 360, 3.4) + wijs(pijl(310, 220, 310, 290), 0, 10) + label(300, 56, 'vlotter lager', 22) + label(505, 150, 'rand overloop', 16, WIT) + label(300, 385, 'peil onder de rand', 18)

def _():
    g = R(130, 90, 340, 250, WIT, INK, 6, 16)
    water = A(R(136, 170, 328, 164, WATER, 'none', 0), {'0%,15%': 'transform:translateY(-12px)', '65%,100%': 'transform:translateY(34px)'}, 3.4)
    vl = R(180, 150, 90, 46, ROOD, INK, 4, 12) + P('M225 150V112')
    mech = R(360, 170, 26, 170, STAAL) + P('M225 112H170V330', w=10)
    return muur(0, 0, 600, 400) + g + water + mech + P('M140 170H356', s=ROOD, w=4, extra='stroke-dasharray="10 8"') + A(vl, {'0%,15%': 'transform:translateY(0)', '65%,100%': 'transform:translateY(46px)'}, 3.4) + draai(C(225, 100, 15, GEEL) + P('M216 100h18', w=4), 225, 100, 360, 3.4) + wijs(pijl(310, 210, 310, 280), 0, 10) + label(300, 56, 'vlotter lager', 22) + label(505, 150, 'rand overloop', 16, WIT) + label(300, 385, 'peil onder de rand', 18)

@tekening(S, 'Maak de afsluiter schoon')
def _():
    zit = R(120, 340, 360, 40, WIT) + R(236, 326, 128, 18, INK, INK, 0, 9) + R(262, 340, 76, 40, POT)
    mech = R(268, 90, 64, 150, STAAL, INK, 4, 10) + R(246, 236, 108, 34, STAAL, INK, 4, 6) + R(240, 266, 120, 14, ROOD, INK, 3, 7)
    kalk = C(228, 334, 7, GEEL) + C(374, 334, 8, GEEL) + C(388, 326, 5, GEEL)
    borstel = G(420, 292, R(0, -8, 100, 16, PEN, INK, 3, 6) + R(-40, -10, 42, 30, WIT) + P('M-34 20v10M-22 20v10M-10 20v10', w=3) + hand(98, 0, -10, False, .9))
    return muur(0, 0, 600, 400) + zit + kalk + A(mech, {'0%,10%': 'transform:translateY(46px)', '45%,100%': 'transform:translateY(0)'}, 3.6) + heen(borstel, -26, 6, .8) + boog(300, 110, 90, -160, -90) + label(130, 60, 'kwartslag los', 22) + label(470, 100, 'eerst water dicht', 20)

def _():
    zit = P('M150 330H250V352H350V330H450', w=6) + R(232, 314, 136, 18, INK, INK, 0, 9)
    mech = R(268, 90, 64, 190, STAAL, INK, 4, 10) + R(246, 276, 108, 34, STAAL, INK, 4, 6) + R(240, 306, 120, 14, ROOD, INK, 3, 7)
    kalk = C(250, 334, 6, GEEL) + C(352, 336, 7, GEEL) + C(330, 330, 4, GEEL)
    borstel = G(430, 310, R(-4, -8, 90, 16, PEN, INK, 3, 6) + R(-44, -12, 44, 34, WIT) + hand(60, 0, -15, False, .9))
    return muur(0, 0, 600, 400) + zit + kalk + A(mech, {'0%,10%': 'transform:translateY(0)', '45%,100%': 'transform:translateY(-60px)'}, 3.6) + heen(borstel, -30, 0, .8) + boog(300, 110, 90, -160, -90) + label(130, 60, 'kwartslag los', 22) + label(470, 100, 'eerst water dicht', 20)

@tekening(S, 'Vervang wat versleten is')
def _():
    def ring(x, k, scheur): 
        g = f'<ellipse cx="{x}" cy="200" rx="100" ry="70" fill="none" stroke="{INK}" stroke-width="40"/><ellipse cx="{x}" cy="200" rx="100" ry="70" fill="none" stroke="{k}" stroke-width="30"/>'
        if scheur: g += P(f'M{x+70} 140l16 14l-8 10l18 16', s=WIT, w=8)
        return g
    return muur(0, 0, 600, 400) + ring(160, POT, True) + knipper(C(246, 160, 30, 'none', ROOD, 6), 1.2) + heen(ring(440, ROOD, False), 0, -18, 2) + label(160, 330, 'hard of gescheurd', 20, WIT) + label(440, 330, 'zelfde nieuwe', 20) + wijs(pijl(276, 200, 322, 200), 8)

# Tipsartikelen: één overzichtstekening boven het artikel
@tekening('aardlekschakelaar-slaat-uit', 'kop')
def _():
    kast = R(60, 60, 260, 270, WIT) + T(190, 100, 'groepenkast', 22)
    kast += R(85, 130, 70, 130, STAAL) + T(120, 290, 'aardlek', 18)
    kast += A(R(100, 140, 40, 46, ROOD), {'0%,30%': 'transform:translateY(0)', '40%,100%': 'transform:translateY(60px)'}, 3)
    for x in (175, 220, 265): kast += R(x, 130, 34, 130, STAAL) + R(x+7, 140, 20, 40, INK)
    flits = knipper(P('M440 90l-40 80h34l-24 70l70 -100h-36l24 -50z', f=GEEL), .9)
    stekker = heen(R(420, 290, 50, 46, INK, INK, 0, 8) + P('M470 312q50 0 80 40', w=8) + hand(452, 312, -10), 40, 0, 3)
    return muur(0, 0, 600, 400) + kast + flits + stopcontact(370, 312) + stekker + label(470, 60, 'stekkers eruit', 22)

@tekening('condens-op-ramen', 'kop')
def _():
    w = raam(150, 70, 300, 230)
    drup = ''.join(druppel(x, y, 60, d, 2.2) for x, y, d in [(190, 170, 0), (240, 130, .7), (270, 210, 1.4), (340, 140, .3), (390, 200, 1.1), (415, 150, 1.8)])
    lucht = ''.join(A(P(f'M{x} 55q14 -14 28 0t28 0t28 0', s=PEN, w=6), {'0%': 'transform:translateY(16px);opacity:0', '40%': 'opacity:1', '100%': 'transform:translateY(-26px);opacity:0'}, 2.4, uitstel=i*.8) for i, x in enumerate((190, 260, 330)))
    return muur() + R(200, 20, 200, 24, STAAL) + lucht + w + drup + vloer() + label(90, 140, 'ventileren', 22) + pijl(110, 108, 190, 40, INK, 4)

@tekening('druif-en-fruitboom-snoeien-winter', 'kop')
def _():
    hout, oog = '#7A5A3A', '#8DB36B'
    stam = P('M40 310C160 280 300 300 560 250', s=hout, w=30)
    def scheut(x, y):  # 4 ogen; knippen boven het tweede
        onder = P(f'M{x} {y}V{y-95}', s=hout, w=14) + C(x, y-42, 11, oog, INK, 3) + C(x, y-80, 11, oog, INK, 3)
        boven = P(f'M{x} {y-105}V{y-200}', s=hout, w=14) + C(x, y-128, 11, oog, INK, 3) + C(x, y-168, 11, oog, INK, 3)
        return onder, boven
    delen = [scheut(150, 292), scheut(310, 288), scheut(470, 268)]
    vast = ''.join(o for o, _ in delen) + delen[0][1] + delen[2][1]
    los = A(delen[1][1], {'0%,40%': 'transform:translate(0,0) rotate(0deg)', '80%,100%': 'transform:translate(50px,170px) rotate(40deg)'}, 3.2, (310, 130))
    snoeier = P('M290 188L225 150M290 182L228 212', s=ROOD, w=16) + P('M286 185l48 -10M286 185l46 14', s=STAAL, w=12) + C(288, 186, 7, INK) + hand(236, 196, -25, True, .75)
    return stam + vast + los + heen(snoeier, 10, 0, 1.6) + label(100, 50, 'druif', 24) + label(430, 360, 'laat 2 ogen per scheut staan', 20, WIT)

def _():
    tak = P('M40 270C160 240 300 260 560 200', s='#7A5A3A', w=30) + P('M180 255V140M320 248V110M450 224V120', s='#7A5A3A', w=14)
    knop = ''.join(C(x, y, 11, '#8DB36B', INK, 3) for x, y in [(180, 215), (180, 165), (320, 210), (320, 165), (450, 190), (450, 150)])
    af = P('M320 190V110', s='#7A5A3A', w=14) + C(320, 165, 11, '#8DB36B', INK, 3)
    snoeier = P('M300 190L230 150M300 184L236 210', s=ROOD, w=16) + P('M296 186l50 -12M296 190l48 14', s=STAAL, w=12) + C(298, 188, 7, INK)
    return muur(0, 0, 600, 400, PAP) + tak + knop + A(R(308, 100, 24, 86, PAP, 'none', 0) + G(0, 0, af), {'0%,40%': 'transform:translate(0,0) rotate(0deg)', '80%,100%': 'transform:translate(60px,150px) rotate(40deg)'}, 3.2, (320, 150)) + heen(snoeier, 12, 0, 1.6) + P('M306 185h30', s=ROOD, w=4, extra='stroke-dasharray="6 5"') + label(150, 60, 'snoei in rust', 24) + label(430, 340, 'laat 2 knoppen staan', 20, WIT)
