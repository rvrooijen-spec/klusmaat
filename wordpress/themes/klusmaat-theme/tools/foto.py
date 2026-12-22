#!/usr/bin/env python3
"""Zet originele foto's om naar de drie WebP-breedtes voor het thema.

Gebruik: python3 tools/foto.py <map met originelen>
De bestandsnaam bepaalt de plek: hero, schilderwerk, loodgieterswerk, tuinwerk, elektra, montage
(of een eigen naam, bijvoorbeeld voor een plaats of artikel). hero.jpg wordt hero-800.webp enz.
Er wordt nooit opgeschaald: een foto van 1800 px breed krijgt alleen 800 en 1600.
"""
import sys, os
from PIL import Image, ImageOps

UIT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'assets', 'foto')
BREEDTES = (800, 1600, 2400)

def main(bron):
    os.makedirs(UIT, exist_ok=True)
    for f in sorted(os.listdir(bron)):
        naam, ext = os.path.splitext(f)
        if ext.lower() not in ('.jpg', '.jpeg', '.png', '.webp'):
            continue
        naam = naam.lower().replace(' ', '-')
        im = ImageOps.exif_transpose(Image.open(os.path.join(bron, f))).convert('RGB')
        if im.width < 1200:
            print(f'LET OP {f}: slechts {im.width} px breed, beter minstens 2400')
        for w in BREEDTES:
            if w > im.width:
                continue
            k = im.resize((w, round(im.height * w / im.width)), Image.LANCZOS)
            pad = os.path.join(UIT, f'{naam}-{w}.webp')
            k.save(pad, 'WEBP', quality=80, method=6)
            kb = os.path.getsize(pad) // 1024
            print(f'{naam}-{w}.webp {kb} kB' + ('  (te zwaar voor hero, max 200 kB)' if naam == 'hero' and w == 1600 and kb > 200 else ''))
        print(f'  Vul docs/fotolijst.md in voor {naam}')

if __name__ == '__main__':
    if len(sys.argv) != 2 or not os.path.isdir(sys.argv[1]):
        sys.exit(__doc__)
    main(sys.argv[1])
