"""Gedeelde hulp voor de sitetests. Alleen op een testsite."""
import subprocess, sys
MAP = sys.argv[1]; B = (sys.argv[2] if len(sys.argv) > 2 else "http://localhost:8099").rstrip("/"); D = sys.argv[3] if len(sys.argv) > 3 else None
fouten = []


def ok(n, c, x=""):
    print(("  ok    " if c else "  FOUT  ") + n + ("" if c else f"  -> {str(x)[:600]}"), flush=True)
    if not c:
        fouten.append(n)


def php(c):
    r = subprocess.run(["php", "-d", "display_errors=0", "-r", f'define("DISABLE_WP_CRON",true); require "{MAP}/wp/wp-load.php"; global $wpdb; {c}'], capture_output=True, text=True)
    return r.stdout.strip() or r.stderr[-300:].strip()


def klusser(login, naam, soort="Loodgieterswerk", plaats="Wouw", profiel=True):
    return int(php(f"require_once ABSPATH.'wp-admin/includes/user.php'; if($o=get_user_by('login','{login}')) wp_delete_user($o->ID); $s=get_term_by('name','{soort}','klusmaat_klustype')->term_id; $p=get_term_by('name','{plaats}','klusmaat_plaats')->term_id; $u=wp_insert_user(['user_login'=>'{login}','user_email'=>'{login}@example.com','user_pass'=>'proef','display_name'=>'{naam}','role'=>Klusmaat\\Core\\Wp\\Plugin::ROL_KLUSSER]); update_user_meta($u,'klusmaat_plaatsen',[$p]); update_user_meta($u,'klusmaat_soorten',[$s]); $k=Klusmaat\\Core\\Wp\\Plugin::kern()->klussers; $k->aanmelden($u); $k->goedkeuren($u,1); Klusmaat\\Core\\Wp\\Bedrijf::bewaar($u,['bedrijf'=>'{naam}','kvk'=>'12345678','adres'=>'Klusstraat 1','postcode'=>'4701 AB','woonplaats'=>'Roosendaal']); Klusmaat\\Core\\Wp\\Bedrijf::bewaarAntwoorden($u,['sinds'=>'2015','verzekerd'=>'ja','co'=>'nee','voorrijkosten'=>'nee','offerte'=>'ja','tijden'=>['doordeweeks']]); " + (f"Klusmaat\\Profiel\\Gegevens::bewaar($u,['naam'=>'{naam}','over'=>'Wij doen al jaren klussen in de buurt.','kvk'=>'','logo'=>'','zichtbaar'=>1]); " if profiel else "") + "echo $u;"))


def klus():
    """Geeft nummer en token van een nieuwe klus."""
    i, t = php("$s=get_term_by('name','Loodgieterswerk','klusmaat_klustype')->term_id; $p=get_term_by('name','Wouw','klusmaat_plaats')->term_id; $r=Klusmaat\\Core\\Wp\\Plugin::kern()->aanvragen->plaats(['klustype_id'=>$s,'plaats_id'=>$p,'omschrijving'=>'De kraan lekt','gewenst_moment'=>'flexibel','naam'=>'Karel Klant','email'=>'karel@example.com','telefoon'=>'0612345678','adres'=>'Dorpsstraat 1','postcode'=>'4724 AA']); echo $r['id'].' '.$r['token'];").split()
    return int(i), t


def login(ctx, naam, ww="proef"):
    q = ctx.new_page(); q.goto(B + "/wp-login.php"); q.wait_for_timeout(600); q.fill("#user_login", naam); q.fill("#user_pass", ww); q.click("#wp-submit"); q.wait_for_load_state()
    return q


def bedrijf_invullen(q, kvk="87654321", **k):
    for n, v in {"bedrijf": "Test Klusbedrijf", "kvk": kvk, "adres": "Klusstraat 12", "postcode": "4701ab", "woonplaats": "Roosendaal", "sinds": "2015", **k}.items():
        q.fill(f"[name={n}]", v)
    for n, v in {"verzekerd": "ja", "co": "nee", "voorrijkosten": "nee", "offerte": "ja"}.items():
        q.check(f"[name={n}][value={v}]")
    q.check("[name='tijden[]'][value=doordeweeks]"); q.check("[name='tijden[]'][value=zaterdag]")


def open_stappen(q):
    """Aanmelden staat in drie stappen. Voor een test van de server: alles tonen."""
    q.evaluate("document.querySelectorAll('[data-km-stap]').forEach(x=>x.hidden=false)")


def stuur_aanmelding(q):
    """Verstuurt zonder de controle in de browser, zodat de server het werk doet."""
    with q.expect_navigation():
        q.evaluate("document.querySelector('form.km-stapform').submit()")
    if q.locator("form.km-stapform").count():
        open_stappen(q)


def einde():
    print(f"\n{len(fouten)} mislukt." if fouten else "\nAlles goed."); sys.exit(1 if fouten else 0)
