#!/usr/bin/env python3
"""Maakt van de tekeningen bij het blog één stilstaand plaatje per artikel, voor in lijsten. Zo heeft elk artikel een eigen beeld.
Gebruik: python3 wordpress/tools/artikelbeelden.py"""
import io, os
from PIL import Image
from playwright.sync_api import sync_playwright
M = os.path.realpath(os.path.join(os.path.dirname(__file__), "../plugins/klusmaat-blog"))
KEUZE = {  # artikel => tekening die het beste laat zien waar het over gaat
    "aardlekschakelaar-slaat-uit": "kop", "condens-op-ramen": "kop", "druif-en-fruitboom-snoeien-winter": "kop", "behang-verwijderen": "steek-de-resten-los",
    "buitenkraan-winterklaar-maken": "open-de-buitenkraan", "doucheputje-ontstoppen": "gebruik-de-plopper", "druppelende-kraan-repareren": "test-op-lekken",
    "een-kamer-schilderen": "schilder-de-muren", "gaten-in-muur-vullen": "vul-het-gat", "keukenkastdeur-afstellen": "stel-de-hoogte-af", "kitrand-badkamer-vervangen": "spuit-de-kit",
    "planken-ophangen": "leg-de-plank", "radiator-ontluchten": "draai-voorzichtig-open", "tochtstrips-plaatsen": "plak-de-strips", "wc-blijft-doorlopen": "open-de-stortbak"}
with sync_playwright() as p:
    b = p.chromium.launch(); q = b.new_page(viewport={"width": 600, "height": 400})
    for a, t in KEUZE.items():
        q.goto(f"file://{M}/illustraties/{a}--{t}.svg"); q.wait_for_timeout(2300)
        Image.open(io.BytesIO(q.screenshot())).convert("RGB").resize((480, 320), Image.LANCZOS).save(f"{M}/beelden/{a}.webp", quality=80)
    b.close()
