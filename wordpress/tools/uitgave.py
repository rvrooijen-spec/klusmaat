#!/usr/bin/env python3
"""Zet een nieuwe versie klaar voor de site. Klusmaat Updates haalt die daar binnen een uur op.

Gebruik:
  python3 wordpress/tools/uitgave.py "Titel" -n "Eerste punt" -n "Tweede punt"          zet klaar op GitHub
  python3 wordpress/tools/uitgave.py "Titel" -n "..." --map /tmp/bron --werkmap          proef: schrijft naar een map, niets naar GitHub

Wat er gebeurt: de code op deze plek (de laatste commit) krijgt een lijst met alle bestanden en hun controlegetal.
Die lijst, uitgave.json, komt op de tak "uitgave". Alleen wat daar staat, komt op de site. Gewone commits dus niet.

Vooraf wordt gecontroleerd: alles is vastgelegd en staat op GitHub, elk PHP-bestand is geldig, de tests slagen,
en elk onderdeel met andere inhoud heeft een hoger versienummer. Draai zelf ook tests/site/keten.py en updates.py.
"""
import argparse, datetime, hashlib, json, os, re, subprocess, sys, tempfile

REPO = os.path.realpath(os.path.join(os.path.dirname(__file__), "../.."))
TAK = "uitgave"
# Deze plugins gaan bij een nieuwe site of nieuwe plaatsing niet vanzelf aan.
NIET_AAN = {"klusmaat-besloten", "klusmaat-vindbaar"}


def git(*a, cwd=REPO, tekst=True, mag=False):
    r = subprocess.run(["git", *a], cwd=cwd, capture_output=True, text=tekst)
    if r.returncode and not mag:
        sys.exit("git %s: %s" % (a[0], r.stderr if tekst else r.stderr.decode()))
    return r.stdout if not r.returncode else None


def versie(v):
    return tuple(int(x) for x in v.split("."))


def bestanden(werkmap, commit):
    """pad onder wordpress/ => inhoud"""
    uit = {}
    if werkmap:
        for soort in ("plugins", "themes"):
            for m, _, fs in os.walk(os.path.join(REPO, "wordpress", soort)):
                for f in fs:
                    p = os.path.join(m, f)
                    uit[os.path.relpath(p, os.path.join(REPO, "wordpress"))] = open(p, "rb").read()
    else:
        for pad in git("ls-tree", "-r", "-z", "--name-only", commit, "wordpress/plugins", "wordpress/themes").split("\0"):
            if pad:
                uit[pad[len("wordpress/"):]] = git("show", f"{commit}:{pad}", tekst=False)
    return {p: b for p, b in uit.items() if "/tools/" not in p}


def main():
    a = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    a.add_argument("titel")
    a.add_argument("-n", "--nieuws", action="append", default=[], help="punt dat Co in Telegram en in het beheer leest; gewone taal")
    a.add_argument("--map", help="schrijf naar deze map in plaats van GitHub (voor tests)")
    a.add_argument("--werkmap", action="store_true", help="neem de bestanden zoals ze nu op schijf staan (alleen met --map)")
    a.add_argument("--nummer", type=int)
    o = a.parse_args()
    if o.werkmap and not o.map:
        sys.exit("--werkmap kan alleen samen met --map.")
    commit = git("rev-parse", "HEAD").strip()
    vorige = None
    if not o.map:
        if git("status", "--porcelain").strip():
            sys.exit("Er zijn wijzigingen die nog niet zijn vastgelegd.")
        git("fetch", "-q", "origin")
        if not (git("branch", "-r", "--contains", commit) or "").strip():
            sys.exit("Deze commit staat nog niet op GitHub. Eerst pushen.")
        git("fetch", "-q", "origin", f"+refs/heads/{TAK}:refs/remotes/origin/{TAK}", mag=True)
        t = git("show", f"origin/{TAK}:uitgave.json", mag=True)
        vorige = json.loads(t) if t else None

    pakketten = {}
    for pad, inhoud in sorted(bestanden(o.werkmap, commit).items()):
        soort, naam, rest = pad.split("/", 2)
        p = pakketten.setdefault(naam, {"naam": naam, "soort": "thema" if soort == "themes" else "plugin", "bestanden": {}, "_i": {}})
        if not re.fullmatch(r"[A-Za-z0-9_-][A-Za-z0-9._-]*(/[A-Za-z0-9_-][A-Za-z0-9._-]*)*", rest) or len(rest) > 200:
            sys.exit(f"Deze bestandsnaam weigert de site: {pad}")
        p["bestanden"][rest] = hashlib.sha256(inhoud).hexdigest()
        p["_i"][rest] = inhoud
    fouten = []
    oud = {p["naam"]: p for p in (vorige or {}).get("pakketten", [])}
    with tempfile.TemporaryDirectory() as tmp:
        for naam, p in pakketten.items():
            kop = p["_i"].get("style.css" if p["soort"] == "thema" else naam + ".php", b"").decode()
            m = re.search(r"^[ *]*Version:\s*(\S+)", kop, re.M)
            if not m:
                fouten.append(f"{naam}: geen versienummer gevonden"); continue
            p["versie"] = m[1]
            if "Update URI: https://github.com/rvrooijen-spec/klusmaat" not in kop:
                fouten.append(f"{naam}: de regel Update URI ontbreekt. Zonder die regel kan een vreemde plugin met dezelfde naam op wordpress.org hem overschrijven")
            if naam in oud and oud[naam]["bestanden"] != p["bestanden"] and versie(p["versie"]) <= versie(oud[naam]["versie"]):
                fouten.append(f"{naam}: andere inhoud, maar versie {p['versie']} is niet hoger dan {oud[naam]['versie']}")
            for r, b in p["_i"].items():
                if r.endswith(".php"):
                    f = os.path.join(tmp, "x.php"); open(f, "wb").write(b)
                    l = subprocess.run(["php", "-l", f], capture_output=True, text=True)
                    if l.returncode:
                        fouten.append(f"{naam}/{r}: {l.stdout.strip()}")
            p["aan"] = p["soort"] == "plugin" and naam not in NIET_AAN
    for naam in set(oud) - set(pakketten):
        print(f"Let op: {naam} zit niet meer in deze uitgave. Hij blijft op de site staan tot iemand hem daar verwijdert.")
    if not o.map:
        t = subprocess.run(["php", os.path.join(REPO, "wordpress/tests/run.php")], capture_output=True, text=True)
        if t.returncode:
            fouten.append("De tests slagen niet:\n" + t.stdout[-1500:])
    if fouten:
        sys.exit("Niet klaargezet.\n- " + "\n- ".join(fouten))
    nummer = o.nummer or (vorige["nummer"] + 1 if vorige else 1)
    lijst = {"formaat": 1, "nummer": nummer, "commit": commit, "datum": datetime.date.today().isoformat(), "titel": o.titel, "nieuws": o.nieuws,
             "eisen": {"php": "8.1", "wp": "6.5"},
             "pakketten": [{k: p[k] for k in ("naam", "soort", "versie", "aan", "bestanden")} for p in pakketten.values()]}
    tekst = json.dumps(lijst, ensure_ascii=False, indent=1) + "\n"
    if o.map:
        for p in pakketten.values():
            for r, b in p["_i"].items():
                f = os.path.join(o.map, commit, "themes" if p["soort"] == "thema" else "plugins", p["naam"], r)
                os.makedirs(os.path.dirname(f), exist_ok=True); open(f, "wb").write(b)
        open(os.path.join(o.map, "uitgave.json"), "w").write(tekst)
    else:
        # Bouw de commit zonder de werkmap aan te raken.
        def blob(t):
            return subprocess.run(["git", "hash-object", "-w", "--stdin"], cwd=REPO, input=t, capture_output=True, text=True, check=True).stdout.strip()
        uitleg = "Deze tak bevat alleen uitgave.json: de versie die op de site hoort te staan.\nMaak hem met wordpress/tools/uitgave.py. Niet met de hand wijzigen.\n"
        boom = subprocess.run(["git", "mktree"], cwd=REPO, input=f"100644 blob {blob(uitleg)}\tLEESMIJ.md\n100644 blob {blob(tekst)}\tuitgave.json\n", capture_output=True, text=True, check=True).stdout.strip()
        ouder = git("rev-parse", "-q", "--verify", f"origin/{TAK}", mag=True)
        c = git("commit-tree", boom, *(["-p", ouder.strip()] if ouder else []), "-m", f"Uitgave {nummer}: {o.titel}\n\nCo-Authored-By: Claude <noreply@anthropic.com>").strip()
        git("push", "-q", "origin", f"{c}:refs/heads/{TAK}")
    anders = [n for n, p in pakketten.items() if n not in oud or oud[n]["bestanden"] != p["bestanden"]]
    print(f"Uitgave {nummer} staat klaar ({len(tekst) // 1024} kB, {sum(len(p['bestanden']) for p in pakketten.values())} bestanden). Anders dan de vorige: {', '.join(anders) or 'niets'}.")


main()
