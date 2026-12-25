#!/usr/bin/env python3
"""Keurt één browser goed om als Claude in te loggen op de site. Werkt met alleen schrijfrecht op GitHub.

1. Open <site>/wp-login.php?action=klusmaat_toegang in de browser en lees het kenmerk (64 tekens).
2. python3 wordpress/tools/toegang.py <kenmerk>
3. GitHub kan het oude bestand 5 minuten vasthouden. Druk daarna in dezelfde browser op "Kijk of het is goedgekeurd".

Keur alleen een kenmerk goed dat je zelf net in je eigen browser hebt gelezen, nooit een dat iemand je toestuurt.
"""
import json, os, re, subprocess, sys, time

REPO = os.path.realpath(os.path.join(os.path.dirname(__file__), "../.."))


def git(*a, stdin=None):
    return subprocess.run(["git", *a], cwd=REPO, input=stdin, capture_output=True, text=True, check=True).stdout


if len(sys.argv) != 2 or not re.fullmatch(r"[0-9a-f]{64}", sys.argv[1]):
    sys.exit(__doc__)
git("fetch", "-q", "origin", "+refs/heads/uitgave:refs/remotes/origin/uitgave")
tot = int(time.time()) + 25 * 60
blob = git("hash-object", "-w", "--stdin", stdin=json.dumps({"formaat": 1, "kenmerk": sys.argv[1], "tot": tot}) + "\n").strip()
rest = [r for r in git("ls-tree", "origin/uitgave").splitlines() if not r.endswith("\ttoegang.json")]
boom = git("mktree", stdin="\n".join(rest + [f"100644 blob {blob}\ttoegang.json"]) + "\n").strip()
c = git("commit-tree", boom, "-p", git("rev-parse", "origin/uitgave").strip(), "-m", "Toegang voor één browser, 25 minuten geldig").strip()
git("push", "-q", "origin", f"{c}:refs/heads/uitgave")
print("Goedgekeurd tot", time.strftime("%H:%M UTC", time.gmtime(tot)))
