#!/usr/bin/env python3
"""Maakt van de draaiende testsite een statische voorbeeldversie die je overal kunt openen.

Gebruik: python3 wordpress/tests/site/voorbeeld.py <uitvoermap> [http://localhost:8099]

- Elke pagina wordt <pad>/index.html; links worden relatief en wijzen naar dat bestand.
- Adressen met een vraag (?klus=, ?plaats=) wijzen naar de pagina zonder vraag.
- Bovenaan elke pagina staat een strook: dit is een voorbeeld, versturen werkt hier niet.
- Alleen voor bekijken in de bouwfase. De echte site blijft WordPress.
"""
import collections, os, posixpath, re, shutil, sys, urllib.error, urllib.parse, urllib.request

UIT = sys.argv[1]
BASIS = (sys.argv[2] if len(sys.argv) > 2 else "http://localhost:8099").rstrip("/")
HOST = urllib.parse.urlparse(BASIS).netloc
OVERSLAAN = ("/wp-admin", "/wp-json", "/feed", "xmlrpc", "/wp-login", "replytocom", "/comments/", "wp-sitemap", "{", "/llms.txt", "/robots.txt")
EXTRA = ["/", "/blog/", "/hulp/", "/inloggen/", "/klusser-worden/", "/werkbon/", "/contact/", "/privacy/", "/voorwaarden/"]

STROOK = (
    '<div role="note" style="position:sticky;top:0;z-index:9999;background:#F5DC00;color:#161B26;'
    'font:600 15px/1.4 Archivo,system-ui,sans-serif;padding:8px 16px;border-bottom:2px solid #161B26">'
    '<span id="km-vb">Voorbeeldversie in de bouwfase. Je kunt rondklikken; versturen en inloggen werken hier niet.</span></div>'
)
SCRIPT = (
    '<script>document.addEventListener("submit",function(e){e.preventDefault();var n=document.getElementById("km-vb");'
    'if(n){n.textContent="Dit is een voorbeeld: versturen werkt hier niet. Op de echte site gaat dit naar WordPress.";'
    'window.scrollTo({top:0,behavior:"smooth"})}},true);</script>'
)
ZOEK = (
    '<meta name="claude:search" content="Voorbeeldversie van een klussenwebsite voor Roosendaal en Bergen op Zoom in de bouwfase. '
    'Je klikt door de homepage met werkbon, vak- en plaatspagina\'s, hulp bij klusvragen en een blog met stappenplannen. '
    'Papieren werkbon-stijl met gele markeerstift. Formulieren versturen werkt in dit voorbeeld niet.">'
)


def haal(pad):
    try:
        r = urllib.request.urlopen(urllib.request.Request(BASIS + pad, headers={"User-Agent": "klusmaat-voorbeeld"}), timeout=30)
        return r.status, r.headers.get("Content-Type", ""), r.read()
    except urllib.error.HTTPError as e:
        return e.code, e.headers.get("Content-Type", ""), e.read()


def pagina_bestand(pad):
    """'/schilder/roosendaal/' -> 'schilder/roosendaal/index.html'"""
    pad = urllib.parse.urlparse(pad).path or "/"
    pad = pad.strip("/")
    return (pad + "/index.html") if pad else "index.html"


def is_bestand(pad):
    p = urllib.parse.urlparse(pad).path
    return "/wp-content/" in p or "/wp-includes/" in p


def normaliseer(href, vanaf):
    """Geeft (soort, pad) of None. soort = 'pagina' of 'bestand'."""
    href = href.replace("&amp;", "&").strip()
    if href.startswith(("mailto:", "tel:", "javascript:", "data:", "#")) or not href:
        return None
    u = urllib.parse.urlparse(urllib.parse.urljoin(BASIS + vanaf, href))
    if u.netloc != HOST:
        return None
    pad = u.path or "/"
    if is_bestand(pad):
        return ("bestand", pad)
    if any(x in pad for x in OVERSLAAN):
        return None
    return ("pagina", pad)


def relatief(doel, bron):
    return posixpath.relpath(doel, posixpath.dirname(bron) or ".")


paginas, bestanden = {}, set()
wachtrij = collections.deque(EXTRA)
while wachtrij and len(paginas) < 600:
    pad = wachtrij.popleft()
    pad = urllib.parse.urlparse(pad).path or "/"
    if pad in paginas:
        continue
    code, soort, data = haal(pad)
    if code != 200 or "text/html" not in soort:
        paginas[pad] = None
        continue
    tekst = data.decode("utf-8", "replace")
    paginas[pad] = tekst
    for m in re.finditer(r'(?:href|src|action)=(["\'])(.+?)\1|srcset=(["\'])(.+?)\3|url\(([^)]+)\)', tekst):
        kandidaten = [m.group(2)] if m.group(2) else ([d.strip().split(" ")[0] for d in m.group(4).split(",")] if m.group(4) else [m.group(5).strip("'\"")])
        for k in kandidaten:
            n = normaliseer(k, pad)
            if not n:
                continue
            if n[0] == "bestand":
                bestanden.add(n[1])
            elif n[1] not in paginas:
                wachtrij.append(n[1])

# Bestanden ophalen; CSS kan zelf weer naar lettertypen en beelden verwijzen.
shutil.rmtree(UIT, ignore_errors=True)
os.makedirs(UIT)
klaar = set()
rij = collections.deque(sorted(bestanden))
while rij:
    pad = rij.popleft()
    if pad in klaar:
        continue
    klaar.add(pad)
    code, soort, data = haal(pad)
    if code != 200:
        continue
    doel = os.path.join(UIT, pad.lstrip("/"))
    os.makedirs(os.path.dirname(doel), exist_ok=True)
    if pad.endswith(".css"):
        css = data.decode("utf-8", "replace")
        for u in re.findall(r"url\(([^)]+)\)", css):
            u = u.strip("'\"")
            if u.startswith("data:"):
                continue
            n = normaliseer(u, pad)
            if n and n[0] == "bestand":
                rij.append(n[1])
                css = css.replace(u, relatief(n[1].lstrip("/"), pad.lstrip("/")))
        data = css.encode("utf-8")
    with open(doel, "wb") as f:
        f.write(data)


def herschrijf(tekst, bron_pad):
    bron = pagina_bestand(bron_pad)

    def een(href):
        anker = ""
        if "#" in href:
            href, anker = href.split("#", 1)
            anker = "#" + anker
        if not href:
            return anker
        n = normaliseer(href, bron_pad)
        if not n:
            return href + anker
        if n[0] == "bestand":
            return relatief(n[1].lstrip("/"), bron) + anker
        if paginas.get(n[1]) is None:
            return relatief("index.html", bron) + anker
        return relatief(pagina_bestand(n[1]), bron) + anker

    tekst = re.sub(r'(href|src|action)=(["\'])(.+?)\2', lambda m: f'{m.group(1)}={m.group(2)}{een(m.group(3))}{m.group(2)}', tekst)
    tekst = re.sub(r'srcset=(["\'])(.+?)\1', lambda m: 'srcset=' + m.group(1) + ", ".join(
        " ".join([een(d.strip().split(" ")[0])] + d.strip().split(" ")[1:]) for d in m.group(2).split(",")) + m.group(1), tekst)
    # Emoji-lader en speculatieregels van WordPress laden van de testserver: weg ermee.
    tekst = re.sub(r"<script[^>]*>(?:(?!</script>).)*(?:_wpemojiSettings|speculationrules|wp-emoji)(?:(?!</script>).)*</script>\n?", "", tekst, flags=re.S)
    tekst = re.sub(r"<script[^>]*type=[\"']speculationrules[\"'][^>]*>.*?</script>\n?", "", tekst, flags=re.S)
    # Kop-links naar feeds, REST en oEmbed hebben hier geen doel.
    tekst = re.sub(r"<link [^>]*rel=[\"'](?:alternate|https://api\.w\.org/|EditURI|pingback)[\"'][^>]*>\n?", "", tekst)
    tekst = re.sub(r"url\(([^)]+)\)", lambda m: "url(" + een(m.group(1).strip("'\"")) + ")", tekst)
    # De chat heeft hier geen server: zonder adres zegt hij zelf dat dit een voorbeeld is.
    tekst = re.sub(r'data-api="[^"]*"', 'data-api=""', tekst)
    # Overige absolute adressen (schema, Open Graph) mogen blijven; ze worden niet aangeklikt.
    tekst = re.sub(r"(<body[^>]*>)", r"\1" + STROOK, tekst, count=1)
    # Een formulier heeft hier geen server: laat in de strook zien dat versturen niet werkt.
    tekst = tekst.replace("</body>", SCRIPT + "</body>", 1)
    if bron == "index.html":
        tekst = tekst.replace("</title>", "</title>" + ZOEK, 1)
    return tekst


aantal = 0
for pad, tekst in paginas.items():
    if tekst is None:
        continue
    doel = os.path.join(UIT, pagina_bestand(pad))
    os.makedirs(os.path.dirname(doel), exist_ok=True)
    with open(doel, "w", encoding="utf-8") as f:
        f.write(herschrijf(tekst, pad))
    aantal += 1

print(f"{aantal} pagina's en {len(klaar)} bestanden in {UIT}")
