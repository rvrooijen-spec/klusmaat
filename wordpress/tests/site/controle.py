#!/usr/bin/env python3
"""Doorloopt alle pagina's van de testsite en meldt wat niet klopt.

Gebruik: python3 wordpress/tests/site/controle.py [http://localhost:8099] [pad/naar/debug.log]
Controleert: kapotte links en bestanden, PHP-meldingen, en per indexeerbare pagina precies één titel,
één H1, één beschrijving, één canonical, geen dubbele robots- of Open Graph-tags, titel tot 65 tekens (Google kort af op breedte, rond 60),
beschrijving onder 156 tekens, alt-tekst bij elke afbeelding, en geen dubbele titels tussen pagina's.
Geeft exitcode 1 als er iets mis is.
"""
import collections, html, re, sys, urllib.error, urllib.parse, urllib.request

BASIS = sys.argv[1].rstrip("/") if len(sys.argv) > 1 else "http://localhost:8099"
LOG = sys.argv[2] if len(sys.argv) > 2 else None
HOST = urllib.parse.urlparse(BASIS).netloc
MAP = urllib.parse.urlparse(BASIS).path  # bijvoorbeeld /klus als de site in een submap staat
BASIS = BASIS[: len(BASIS) - len(MAP)] if MAP else BASIS
OVERSLAAN = ("/wp-admin", "/wp-json", "/feed", "xmlrpc", "/wp-login", "replytocom", "/comments/", "{")


def haal(pad):
    try:
        r = urllib.request.urlopen(urllib.request.Request(BASIS + pad, headers={"User-Agent": "klusmaat-controle"}), timeout=30)
        return r.status, r.read().decode("utf-8", "replace")
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode("utf-8", "replace")


gezien, bestanden, wachtrij = {}, set(), collections.deque(MAP + p for p in ["/", "/wp-sitemap.xml", "/llms.txt", "/blog/", "/hulp/"] + ([] if MAP else ["/robots.txt"]))
inhoud, buiten = {}, collections.defaultdict(set)
while wachtrij and len(gezien) < 800:
    pad = wachtrij.popleft()
    if pad in gezien:
        continue
    code, tekst = haal(pad)
    gezien[pad] = code
    inhoud[pad] = tekst
    for a, b in re.findall(r'(?:href|src)="([^"#]+)"|<loc>([^<]+)</loc>', tekst):
        u = urllib.parse.urlparse(urllib.parse.urljoin(BASIS + pad, (a or b).replace("&amp;", "&")))
        if u.netloc != HOST:
            continue
        p = (MAP + "/" if u.path == MAP else u.path or "/") + ("?" + u.query if u.query else "")
        if MAP and u.path != MAP and not u.path.startswith(MAP + "/"):
            buiten[p].add(pad)
        elif "/wp-content/" in p or "/wp-includes/" in p:
            bestanden.add(p)
        elif not any(x in p for x in OVERSLAAN) and p not in gezien:
            wachtrij.append(p)

fouten = [f"link buiten {MAP}/: {p} (op {len(v)} pagina's, zoals {sorted(v)[0]})" for p, v in sorted(buiten.items())]
for p, c in sorted(gezien.items()):
    if c != 200:
        fouten.append(f"{c} {p}")
for b in sorted(bestanden):
    if haal(b)[0] != 200:
        fouten.append(f"kapot bestand {b}")

titels = collections.defaultdict(list)
for p, t in sorted(inhoud.items()):
    if gezien[p] != 200 or "<html" not in t or p.endswith((".xsl", ".xml", ".txt")):
        continue
    kop = t.split("</head>")[0]
    robots = re.findall(r"<meta name=.robots. content=.([^\"']*)", kop)
    if len(robots) > 1:
        fouten.append(f"{p}: {len(robots)} robots-tags")
    if robots and "noindex" in robots[0]:
        continue
    titel = re.findall(r"<title>(.*?)</title>", kop, re.S)
    besch = re.findall(r'<meta name="description" content="([^"]*)"', kop)
    canon = re.findall(r"<link rel=.canonical.", kop)
    og = re.findall(r'property="og:title"', kop)
    h1 = re.findall(r"<h1[\s>]", t)
    zonder_alt = [i for i in re.findall(r"<img [^>]*>", t) if "alt=" not in i]
    naam = html.unescape(titel[0]).strip() if titel else ""
    titels[naam].append(p)
    for omschrijving, ok in [
        (f"{len(titel)} titels", len(titel) == 1), (f"{len(h1)} H1", len(h1) == 1),
        (f"{len(besch)} beschrijvingen", len(besch) == 1), (f"{len(canon)} canonicals", len(canon) == 1),
        (f"{len(og)} og:title", len(og) <= 1), (f"titel {len(naam)} tekens", len(naam) <= 65),
        (f"beschrijving {len(html.unescape(besch[0])) if besch else 0} tekens", not besch or len(html.unescape(besch[0])) <= 155),
        (f"{len(zonder_alt)} afbeeldingen zonder alt", not zonder_alt),
    ]:
        if not ok:
            fouten.append(f"{p}: {omschrijving}")
for naam, paden in titels.items():
    if len(paden) > 1:
        fouten.append(f"dubbele titel '{naam}': {', '.join(paden)}")

if LOG:
    try:
        regels = [r for r in open(LOG, encoding="utf-8", errors="replace") if "PHP" in r]
        fouten += [f"PHP: {r.strip()[:200]}" for r in regels[-20:]]
    except FileNotFoundError:
        pass

print(f"{len(gezien)} pagina's, {len(bestanden)} bestanden bekeken.")
for f in fouten:
    print(" -", f)
print("Geen problemen gevonden." if not fouten else f"{len(fouten)} problemen.")
sys.exit(1 if fouten else 0)
