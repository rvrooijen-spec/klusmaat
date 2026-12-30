#!/usr/bin/env python3
"""Verhoogt het versienummer van elk onderdeel dat anders is dan in de laatste uitgave. Gebruik: python3 wordpress/tools/versie.py [klein|midden]
klein: 0.1.2 wordt 0.1.3. midden: 0.1.2 wordt 0.2.0."""
import os, re, subprocess, sys
R = os.path.realpath(os.path.join(os.path.dirname(__file__), "../.."))
soort = sys.argv[1] if len(sys.argv) > 1 else "klein"
import json
u = json.loads(subprocess.run(["git", "show", "origin/uitgave:uitgave.json"], cwd=R, capture_output=True, text=True).stdout)
oud = {p["naam"]: p["versie"] for p in u["pakketten"]}
uit = subprocess.run(["git", "diff", "--name-only", u["commit"], "--", "wordpress/plugins", "wordpress/themes"], cwd=R, capture_output=True, text=True).stdout
uit += subprocess.run(["git", "ls-files", "--others", "--exclude-standard", "wordpress/plugins", "wordpress/themes"], cwd=R, capture_output=True, text=True).stdout
for naam in sorted({r.split("/")[2] for r in uit.split() if "/tools/" not in r}):
    b = os.path.join(R, "wordpress", "themes", naam, "style.css") if naam.endswith("-theme") else os.path.join(R, "wordpress", "plugins", naam, naam + ".php")
    s = open(b).read()
    v = re.search(r"Version:\s*([\d.]+)", s)[1]
    if naam in oud and v == oud[naam]:
        a, m, k = map(int, v.split("."))
        n = f"{a}.{m}.{k + 1}" if soort == "klein" else f"{a}.{m + 1}.0"
        open(b, "w").write(re.sub(r"(Version:\s*)[\d.]+", r"\g<1>" + n, s, count=1))
        if naam == "klusmaat-core":  # de tabellen worden bijgewerkt als dit nummer verandert
            p = os.path.join(R, "wordpress/plugins/klusmaat-core/src/Wp/Plugin.php")
            t = open(p).read(); open(p, "w").write(t.replace(f"VERSIE = '{v}'", f"VERSIE = '{n}'"))
        v = n
    print(naam, oud.get(naam, "nieuw"), "->", v)
