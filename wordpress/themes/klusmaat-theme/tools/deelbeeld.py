"""Maakt de plaatjes met titel voor gedeelde links: foto boven, Papier-strook met titel onder.
Gebruik (vanuit de themamap): python3 tools/deelbeeld.py"""
import json
import subprocess
from pathlib import Path
from PIL import Image, ImageDraw, ImageFont, ImageOps

T = Path(__file__).resolve().parent.parent
PAPIER, INKT, BALPEN = '#FCFCF9', '#161B26', '#2547B5'


def letter(maat, gewicht, breedte):
    f = ImageFont.truetype(str(T / 'assets/fonts/archivo-var.woff'), maat)
    waarden = []
    for a in f.get_variation_axes():
        naam = a['name'].decode() if isinstance(a['name'], bytes) else a['name']
        waarden.append(gewicht if 'eight' in naam else breedte)
    f.set_variation_by_axes(waarden)
    return f


def maak(sleutel, titel, foto):
    bron = sorted((T / 'assets/foto').glob(foto + '-*.webp'), key=lambda p: int(p.stem.rsplit('-', 1)[1]))[-1]
    beeld = Image.new('RGB', (1200, 630), PAPIER)
    beeld.paste(ImageOps.fit(Image.open(bron).convert('RGB'), (1200, 440), Image.LANCZOS, centering=(0.5, 0.6)), (0, 0))
    d = ImageDraw.Draw(beeld)
    d.line([(0, 440), (1200, 440)], fill=INKT, width=4)
    maat = 72
    while d.textlength(titel, font=letter(maat, 850, 125)) > 1104:
        maat -= 2
    d.text((48, 462), titel, font=letter(maat, 850, 125), fill=INKT)
    d.text((48, 562), 'Klusmaat · Zet de klus op de werkbon', font=letter(36, 600, 100), fill=BALPEN)
    doel = T / 'assets/deel/pagina' / (sleutel + '.jpg')
    doel.parent.mkdir(parents=True, exist_ok=True)
    beeld.save(doel, quality=82, progressive=True)


maak('home', 'Zet de klus op papier.', 'hero')
maak('blog', 'Zelf klussen: stappen en tips', 'gereedschap')
maak('klusser-worden', 'Klusser worden in jouw buurt', 'gereedschap')
for slug, naam, foto in (('klusser', 'Klusser', 'straat'), ('schilder', 'Schilder', 'schilderwerk'), ('loodgieter', 'Loodgieter', 'loodgieterswerk'),
                         ('tuinman', 'Tuinman', 'tuinwerk'), ('elektricien', 'Elektricien', 'elektra'), ('monteur', 'Monteur', 'montage')):
    maak(slug, naam + ' in Roosendaal en Bergen op Zoom', foto)
    maak(slug + '-roosendaal', naam + ' in Roosendaal', foto)
    maak(slug + '-bergen-op-zoom', naam + ' in Bergen op Zoom', foto)

# Klusvragen: titels komen uit de plugin, zodat ze niet uit elkaar kunnen lopen.
vragen = T.parent.parent / 'plugins/klusmaat-hulp/src/Vragen.php'
uit = subprocess.check_output(['php', '-r', 'require $argv[1]; echo json_encode(\\Klusmaat\\Hulp\\Vragen::LIJST);', str(vragen)])
FOTO = {'schilder': 'schilderwerk', 'loodgieter': 'loodgieterswerk', 'tuinman': 'tuinwerk', 'elektricien': 'elektra', 'monteur': 'montage'}
for slug, v in json.loads(uit).items():
    maak('hulp-' + slug, v['titel'], FOTO[v['vak']])

# Blogartikelen: eigen plaatje met titel, foto van het vak.
VAK = {slug: v['vak'] for slug, v in json.loads(uit).items()}
for bestand in (T.parent.parent / 'plugins/klusmaat-blog/artikelen').glob('*.json'):
    a = json.loads(bestand.read_text(encoding='utf-8'))
    maak('blog-' + a['slug'], a['titel'], FOTO[VAK[a['categorie']]])
