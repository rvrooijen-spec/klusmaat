#!/usr/bin/env python3
"""Maakt het icoon voor op het beginscherm: een werkbon met een vinkje, in de huisstijl. Gebruik: python3 wordpress/tools/icoon.py"""
import io, os
from PIL import Image
from playwright.sync_api import sync_playwright
M = os.path.realpath(os.path.join(os.path.dirname(__file__), "../plugins/klusmaat-push/assets"))
S = '''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" width="512" height="512"><rect width="512" height="512" fill="#161B26"/>
<g transform="rotate(-3 256 256)"><rect x="170" y="146" width="220" height="264" fill="#F2CBCB"/><rect x="156" y="132" width="220" height="264" fill="#F4E8A0"/><rect x="142" y="118" width="220" height="264" fill="#FCFCF9"/>
<rect x="166" y="146" width="112" height="20" fill="#161B26"/><rect x="166" y="182" width="172" height="5" fill="#161B26"/><path d="M178 274l46 50 92-112" fill="none" stroke="#2547B5" stroke-width="30"/></g></svg>'''
with sync_playwright() as p:
    b = p.chromium.launch(); q = b.new_page(viewport={"width": 512, "height": 512}); q.set_content(f"<style>body{{margin:0}}svg{{display:block}}</style>{S}")
    im = Image.open(io.BytesIO(q.screenshot())).convert("RGB"); b.close()
for m in (512, 192): im.resize((m, m), Image.LANCZOS).quantize(64).save(f"{M}/icoon-{m}.png", optimize=True)
