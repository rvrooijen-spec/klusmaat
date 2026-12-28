#!/usr/bin/env python3
"""Test de onderwerpen, knoppen en meldingen in Telegram, met een nagebootste Telegram-server.

Gebruik: python3 wordpress/tests/site/telegram.py <map van opzetten.sh> [http://localhost:8099]
Er gaat niets naar het echte Telegram. Wist de chatgegevens van de testsite.
"""
import json, os, re, subprocess, sys, threading, time, urllib.error, urllib.request
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

MAP = sys.argv[1]
BASIS = (sys.argv[2] if len(sys.argv) > 2 else "http://localhost:8099").rstrip("/")
TOKEN, IK = "123456789:" + "NEP" * 12, 777
G = {"X-Telegram-Bot-Api-Secret-Token": "goedgeheim"}
log, onderwerpen, stand, fouten = [], {}, {"aan": False, "stuk": False}, []
nr = {"m": 100, "u": 1, "t": 5000}


class Nep(BaseHTTPRequestHandler):
    """Let op de regels van het echte Telegram: 64 tekens per knop, bekende kleuren, bestaand onderwerp."""

    def do_POST(self):
        d = json.loads(self.rfile.read(int(self.headers.get("Content-Length", 0))) or b"{}")
        m = self.path.rsplit("/", 1)[1]
        code, r, uitleg = 200, True, ""
        for rij in (d.get("reply_markup") or {}).get("inline_keyboard", []):
            for k in rij:
                if not k.get("text") or len(k.get("callback_data", "x").encode()) > 64 or k.get("style", "primary") not in ("primary", "success", "danger") or ("url" in k) == ("callback_data" in k):
                    code, uitleg = 400, "Bad Request: knop deugt niet " + json.dumps(k)
        t = d.get("message_thread_id")
        if stand["stuk"]:
            code, uitleg = 500, "stuk"
        elif t and t not in onderwerpen:
            code, uitleg = 400, "Bad Request: message thread not found"
        elif m == "getMe":
            r = {"id": 1, "is_bot": True, "username": "klusmaat_test_bot", "has_topics_enabled": stand["aan"]}
        elif m == "createForumTopic":
            if stand["aan"]:
                nr["t"] += 1
                onderwerpen[nr["t"]] = d["name"]
                r = {"message_thread_id": nr["t"], "name": d["name"]}
            else:
                code, uitleg = 400, "Bad Request: the chat is not a forum"
        elif m == "sendMessage" and code == 200:
            nr["m"] += 1
            r = {"message_id": nr["m"]}
            d["id"] = nr["m"]
        log.append({"m": m, "code": code, **d})
        self.send_response(code)
        self.end_headers()
        self.wfile.write(json.dumps({"ok": code == 200, "result": r if code == 200 else None, "description": uitleg}).encode())

    def log_message(self, *a):
        pass


def ok(naam, klopt, extra=""):
    print(("  ok    " if klopt else "  FOUT  ") + naam + ("" if klopt else f"  -> {str(extra)[:700]}"), flush=True)
    if not klopt:
        fouten.append(naam)


def php(code):
    r = subprocess.run(["php", "-d", "display_errors=0", "-r", f'define("DISABLE_WP_CRON", true); require "{MAP}/wp/wp-load.php"; global $wpdb; {code}'], capture_output=True, text=True)
    return r.stdout.strip() or r.stderr[-400:].strip()


def http(pad, data=None, kop=None):
    q = urllib.request.Request(BASIS + pad, data=None if data is None else json.dumps(data).encode(), headers={"Content-Type": "application/json", **(kop or {})})
    try:
        r = urllib.request.urlopen(q, timeout=40)
        return r.status, r.read().decode()
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode()


def lever(u, geheim=G):
    nr["u"] += 1
    n = len(log)
    c = http("/wp-json/klusmaat-chat/v1/telegram", {"update_id": nr["u"], **u}, geheim)[0]
    return c, log[n:]


def plek(t):
    return {"message_thread_id": t, "is_topic_message": True} if t else {}


def typ(tekst, t=None, op=None, van=IK, **x):
    nr["m"] += 1
    m = {"message_id": nr["m"], "chat": {"id": van, "type": "private"}, "from": {"id": van, "first_name": "Co"}, "text": tekst, **plek(t), **x}
    if op:
        m["reply_to_message"] = op
    if tekst is None:
        del m["text"]
    return lever({"message": m})[1]


def druk(data, b, van=IK, qid=None, op=None):
    m = {"message_id": b["id"], "chat": {"id": van, "type": "private"}, "text": b.get("text", ""), **plek(b.get("message_thread_id"))}
    if op:
        m["reply_to_message"] = op
    nr["u"] += 1
    return lever({"callback_query": {"id": qid or str(nr["u"]), "from": {"id": van}, "message": m, "data": data}})[1]


def codes(d):
    return [k.get("callback_data", k.get("url")) for r in (d.get("reply_markup") or {}).get("inline_keyboard", []) for k in r]


def van(l, m):
    return [x for x in l if x["m"] == m]


def bezoeker(tekst, sleutel=None):
    php('$wpdb->query("DELETE FROM $wpdb->options WHERE option_name LIKE \'%km_rl_%\'");')
    n = len(log)
    c, r = http("/wp-json/klusmaat-chat/v1/berichten", {"tekst": tekst}, {"X-Klusmaat-Chat": sleutel} if sleutel else None)
    return json.loads(r).get("sleutel", sleutel), van(log[n:], "sendMessage")


def ziet(sleutel):
    return http("/wp-json/klusmaat-chat/v1/berichten", kop={"X-Klusmaat-Chat": sleutel})[1]


nep = ThreadingHTTPServer(("127.0.0.1", 0), Nep)
threading.Thread(target=nep.serve_forever, daemon=True).start()
os.makedirs(f"{MAP}/wp/wp-content/mu-plugins", exist_ok=True)
MU = f"{MAP}/wp/wp-content/mu-plugins/km-tg-nep.php"
open(MU, "w").write(f"<?php add_filter('klusmaat_chat_api', fn() => 'http://127.0.0.1:{nep.server_port}'); defined('DISABLE_WP_CRON') || define('DISABLE_WP_CRON', true);")
OUD = "['token'=>'%s','bot'=>'klusmaat_test_bot','chat'=>%d,'naam'=>'Co','code'=>'','code_tot'=>0,'wijze'=>'webhook','geheim'=>'goedgeheim','offset'=>0]" % (TOKEN, IK)
try:
    print("Na de update, onderwerpen staan nog uit")
    php("$wpdb->query('DELETE FROM wp_klusmaat_chat_gesprek'); $wpdb->query('DELETE FROM wp_klusmaat_chat_bericht'); $wpdb->query(\"DELETE FROM $wpdb->options WHERE option_name LIKE '%klusmaat_tg_%'\"); delete_option('klusmaat_chat'); delete_transient('klusmaat_chat_inrichten'); wp_unschedule_hook('klusmaat_chat_inrichten'); wp_unschedule_hook('klusmaat_melding_stuur'); update_option('klusmaat_chat_telegram', " + OUD + ");")
    http("/")
    ok("bestaande koppeling: inrichten staat gepland", php("echo (int)(bool)wp_next_scheduled('klusmaat_chat_inrichten');") == "1")
    php("do_action('klusmaat_chat_inrichten');")
    w = van(log, "setWebhook")
    ok("Telegram levert nu ook knoppen af, met hetzelfde geheim", w and w[-1]["allowed_updates"] == ["message", "callback_query"] and w[-1]["secret_token"] == "goedgeheim", w)
    c = van(log, "setMyCommands")
    ok("opdrachten alleen voor deze telefoon", c and c[-1]["scope"] == {"type": "chat", "chat_id": IK} and [x["command"] for x in c[-1]["commands"]] == ["menu", "chats", "klussen", "klussers", "updates", "weg", "terug", "uitleg"], c)
    uitn = van(log, "sendMessage")[-1]
    ok("uitleg over de ene stap, met knop", "Threads Settings" in uitn["text"] and codes(uitn) == ["https://t.me/BotFather?startapp", "splits"], uitn)
    php("wp_unschedule_hook('klusmaat_chat_inrichten'); delete_transient('klusmaat_chat_inrichten');"); n = len(log); http("/")
    ok("inrichten gebeurt maar één keer", php("echo (int)(bool)wp_next_scheduled('klusmaat_chat_inrichten');") == "0" and len(log) == n)
    s1, m = bezoeker("Vraag zonder onderwerpen")
    ok("zonder onderwerpen komt een vraag gewoon aan, met knoppen", len(m) == 1 and "message_thread_id" not in m[0] and any(x.startswith("antwoord:") for x in codes(m[0])), m)
    l = druk("splits", uitn)
    ok("te vroeg op Splits op: uitleg blijft", "Nog niet gelukt" in van(l, "answerCallbackQuery")[0]["text"] and "Threads Settings" in van(l, "editMessageText")[0]["text"], l)

    print("Onderwerpen")
    stand["aan"] = True
    l = druk("splits", uitn)
    T = {v: k for k, v in onderwerpen.items()}
    ok("drie onderwerpen, elk met een eerste bericht", list(T) == ["Opdrachten", "Updates", "Klantchats"] and [x["message_thread_id"] for x in van(l, "sendMessage")] == list(T.values()), l)
    druk("splits", uitn); php("Klusmaat\\Chat\\Onderwerpen::splits();")
    ok("nog een keer drukken maakt er geen bij", len(onderwerpen) == 3)
    s2, m = bezoeker("Tweede bezoeker")
    ok("vraag van bezoeker staat in Klantchats", m[-1]["message_thread_id"] == T["Klantchats"])
    n = len(log); php("apply_filters('klusmaat_beheer_bericht', false, 'De site is bijgewerkt');")
    ok("bericht zonder vak staat in Updates", log[-1]["message_thread_id"] == T["Updates"] and len(log) == n + 1)
    vraag2 = m[-1]; g2 = int(re.search(r"gesprek (\d+)", vraag2["text"])[1]); g1 = g2 - 1

    print("Klantchats")
    KC = T["Klantchats"]
    begin = {"message_id": KC, "forum_topic_created": {"name": "Klantchats"}}
    l = typ("Voor wie?", KC, op=begin)
    keus = l[-1]
    ok("losse tekst bij twee gesprekken: bot vraagt voor wie", "Voor wie is dit?" in keus["text"] and sorted(codes(keus)) == sorted([f"naar:{g2}", f"naar:{g1}", "naar:0"]) and "reply_parameters" in keus, l)
    ok("en er is nog niets verstuurd", "Voor wie?" not in ziet(s1) + ziet(s2))
    zelf = {"message_id": keus["reply_parameters"]["message_id"], "text": "Voor wie?"}
    l = druk(f"naar:{g1}", keus, op=zelf); l2 = druk(f"naar:{g2}", keus, op=zelf)
    ok("kiezen verstuurt naar de juiste, maar één keer", ziet(s1).count("Voor wie?") == 1 and "Voor wie?" not in ziet(s2) and f"Verstuurd naar gesprek {g1}" in van(l, "editMessageText")[0]["text"] and "al verstuurd" in van(l2, "editMessageText")[0]["text"], (l, l2))
    l = druk(f"antwoord:{g2}", vraag2); p = van(l, "sendMessage")[0]
    ok("Beantwoorden opent een antwoordveld in Klantchats", p["reply_markup"]["force_reply"] and p["message_thread_id"] == KC, l)
    typ("Dag tweede!", KC, op={"message_id": p["id"], "text": p["text"], "from": {"id": 1, "is_bot": True}})
    ok("antwoord komt bij de juiste bezoeker", "Dag tweede!" in ziet(s2) and "Dag tweede!" not in ziet(s1))
    typ("Nep", KC, op={"message_id": 9999, "text": f"Je antwoord aan gesprek {g2}:", "from": {"id": IK, "is_bot": False}})
    ok("zelfde tekst van iemand anders telt niet", "Nep" not in ziet(s2))
    l = druk(f"snel:{g2}", vraag2)
    ok("snelle antwoorden verschijnen als knoppen", f"snelstuur:{g2}.1" in codes(van(l, "editMessageReplyMarkup")[0]) and not van(l, "editMessageText"), l)
    druk(f"snelstuur:{g2}.2", vraag2, qid="zelfde"); druk(f"snelstuur:{g2}.2", vraag2, qid="zelfde")
    ok("snel antwoord staat één keer op de site, ook bij dubbele levering", ziet(s2).count("Kun je er een foto bij sturen?") == 1)
    l = druk(f"gesprek:{g2}", vraag2)
    ok("Lees terug toont het gesprek", "Dag tweede!" in van(l, "editMessageText")[0]["text"] and "Tweede bezoeker" in van(l, "editMessageText")[0]["text"], l)
    druk(f"blokvraag:{g2}", vraag2)
    ok("blokkeren vraagt eerst om zekerheid", php(f"echo $wpdb->get_var('SELECT geblokkeerd FROM wp_klusmaat_chat_gesprek WHERE id={g2}');") == "0")
    l = druk(f"blok:{g2}", vraag2)
    ok("daarna is het gesprek dicht", http("/wp-json/klusmaat-chat/v1/berichten", {"tekst": "x"}, {"X-Klusmaat-Chat": s2})[0] == 403 and f"vrij:{g2}" in codes(van(l, "editMessageReplyMarkup")[0]))
    l = typ("Toch nog iets", KC, op={"message_id": vraag2["id"]})
    ok("antwoorden in een geblokkeerd gesprek: uitleg", "geblokkeerd" in l[-1]["text"] and "Toch nog iets" not in ziet(s2))
    druk(f"vrij:{g2}", vraag2)
    ok("blokkade opheffen werkt", http("/wp-json/klusmaat-chat/v1/berichten", {"tekst": "terug"}, {"X-Klusmaat-Chat": s2})[0] == 201)
    php(f"$wpdb->query(\"UPDATE wp_klusmaat_chat_gesprek SET laatste_vraag='2026-01-01' WHERE id={g1}\");")
    l = typ("Geheim over een klus", T["Opdrachten"], op={"message_id": T["Opdrachten"]})
    ok("tekst in Opdrachten gaat nooit naar een klant", "Geheim" not in ziet(s1) + ziet(s2) and "niet verstuurd" in l[-1]["text"] and l[-1]["message_thread_id"] == T["Opdrachten"], l)
    typ("Alleen jij", KC, op=begin)
    ok("één lopend gesprek: meteen typen mag", "Alleen jij" in ziet(s2))
    ok("melding van Telegram zelf geeft geen antwoord", typ(None, KC, forum_topic_created={"name": "x"}) == [])
    ok("spraakbericht geeft uitleg", "Alleen tekst" in typ(None, KC, voice={"file_id": "x"})[-1]["text"])

    print("Beveiliging")
    ok("knop van een vreemde doet niets", druk(f"blok:{g2}", vraag2, van=666) == [])
    ok("zonder geheim komt er niets binnen", lever({"callback_query": {"id": "z", "from": {"id": IK}, "message": {"message_id": 1, "chat": {"id": IK}}, "data": f"blok:{g2}"}}, {})[0] in (401, 403))
    ok("onbekende knop: nette melding", "werkt niet meer" in van(druk("bestaatniet:1", vraag2), "answerCallbackQuery")[0]["text"])

    print("Opdrachten")
    php("$u=get_user_by('login','tgklusser'); if($u){require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user($u->ID); $wpdb->delete('wp_klusmaat_klussers',['user_id'=>$u->ID]);}")
    KLUS = "$s=get_terms(['taxonomy'=>'klusmaat_klustype','hide_empty'=>false,'childless'=>true])[0]->term_id; $p=get_term_by('name','Wouw','klusmaat_plaats')->term_id; $k=Klusmaat\\Core\\Wp\\Plugin::kern(); $r=$k->aanvragen->plaats(['klustype_id'=>$s,'plaats_id'=>$p,'omschrijving'=>'De schutting is omgewaaid','gewenst_moment'=>'flexibel','naam'=>'Karel Geheim','email'=>'karel@example.com','telefoon'=>'0612345678','adres'=>'Geheimstraat 1','postcode'=>'4724 AA']); do_action('klusmaat_klus_geplaatst',$r['id'],$r['token'],'karel@example.com'); echo $r['id'];"
    n = len(log); kid = int(php(KLUS)); b = van(log[n:], "sendMessage")
    ok("nieuwe klus staat in Opdrachten", len(b) == 1 and b[0]["message_thread_id"] == T["Opdrachten"] and "schutting" in b[0]["text"] and "Wouw" in b[0]["text"], b)
    ok("zonder gegevens van de klant", not re.search("Karel|Geheimstraat|0612|karel@|4724", json.dumps(b)))
    ok("en de geplande tweede poging is weg", php("echo count(array_filter(_get_cron_array(), fn($x)=>isset($x['klusmaat_melding_stuur'])));") == "0")
    kaart = b[0]
    stand["stuk"] = True; kid2 = int(php(KLUS)); stand["stuk"] = False
    ok("Telegram weg: melding blijft gepland", php("echo count(array_filter(_get_cron_array(), fn($x)=>isset($x['klusmaat_melding_stuur'])));") == "1")
    n = len(log); php("foreach(_get_cron_array() as $t=>$h) foreach($h['klusmaat_melding_stuur'] ?? [] as $e){ wp_unschedule_event($t,'klusmaat_melding_stuur',$e['args']); do_action_ref_array('klusmaat_melding_stuur',$e['args']); }")
    ok("en komt daarna alsnog", f"Klus {kid2}:" in van(log[n:], "sendMessage")[0]["text"])
    druk(f"klus_sluitvraag:{kid}", kaart); STATUS = lambda i: php(f"echo $wpdb->get_var('SELECT status FROM wp_klusmaat_aanvragen WHERE id={i}');")
    ok("sluiten vraagt eerst om zekerheid", STATUS(kid) == "open")
    l = druk(f"klus_sluit:{kid}", kaart); l2 = druk(f"klus_sluit:{kid}", kaart)
    ok("klus gesloten, kaart ververst", STATUS(kid) == "gesloten" and "Gesloten" in van(l, "editMessageText")[0]["text"] and "al gesloten" in van(l2, "answerCallbackQuery")[0]["text"], (l, l2))
    ok("in het logboek op naam van de beheerder", int(php(f"echo $wpdb->get_var(\"SELECT actor_id FROM wp_klusmaat_logboek WHERE actie='klus_gesloten' AND object_id={kid}\");") or 0) > 0)
    n = len(log)
    uid = int(php("$u=wp_insert_user(['user_login'=>'tgklusser','user_email'=>'tg@example.com','user_pass'=>'x','display_name'=>'Bouw Best','role'=>Klusmaat\\Core\\Wp\\Plugin::ROL_KLUSSER]); update_user_meta($u,'klusmaat_plaatsen',[get_term_by('name','Wouw','klusmaat_plaats')->term_id]); Klusmaat\\Core\\Wp\\Plugin::kern()->klussers->aanmelden($u); do_action('klusmaat_klusser_aangemeld',$u); echo $u;"))
    kk = van(log[n:], "sendMessage")[0]
    ok("nieuwe klusser met knoppen", "Bouw Best" in kk["text"] and "Wouw" in kk["text"] and "tg@example" not in kk["text"] and f"klusser_goedvraag:{uid}" in codes(kk), kk)
    KS = lambda: php(f"echo Klusmaat\\Core\\Wp\\Plugin::kern()->klussers->status({uid});")
    druk(f"klusser_goedvraag:{uid}", kk); eerst = KS(); l = druk(f"klusser_goed:{uid}", kk)
    ok("goedkeuren met twee tikken", eerst == "nieuw" and KS() == "goedgekeurd" and "Goedgekeurd" in van(l, "editMessageText")[0]["text"], (eerst, l))
    php(f"Klusmaat\\Core\\Wp\\Plugin::kern()->klussers->blokkeren({uid},1,'test');")
    l = druk(f"klusser_goed:{uid}", kk)
    ok("oude knop heft geen blokkade op", KS() == "geblokkeerd" and "al besloten" in van(l, "answerCallbackQuery")[0]["text"])

    print("Gegevens wijzigen")
    W = "Klusmaat\\Core\\Wp\\Wijziging"
    zet = lambda tel, nr_: php(f"Klusmaat\\Core\\Wp\\Plugin::kern()->klussers->goedkeuren({uid},1); update_user_meta({uid},{W}::META,['nr'=>{nr_},'op'=>gmdate('Y-m-d H:i:s'),'velden'=>['telefoon'=>'{tel}','email'=>'nieuwadres@example.com']]); do_action('klusmaat_klusser_wijziging_gevraagd',{uid});")
    n = len(log); zet("0655555555", 111111); w1 = van(log[n:], "sendMessage")[0]
    ok("bericht met knoppen, zonder heel nummer of adres", "Bouw Best wil gegevens wijzigen" in w1["text"] and "eindigt op 555" in w1["text"] and "0655555555" not in w1["text"] and "nieuwadres" not in w1["text"] and f"wijziging_goed:{uid}.111111" in codes(w1), w1)
    zet("0666666666", 222222); l = druk(f"wijziging_goed:{uid}.111111", w1); TEL = lambda: php(f"echo get_user_meta({uid},'klusmaat_telefoon',true);")
    ok("oude knop keurt nieuwe vraag niet goed", TEL() == "" and "intussen aangepast" in van(l, "answerCallbackQuery")[0]["text"] and "eindigt op 666" in van(l, "editMessageText")[0]["text"], l)
    l = druk(f"wijziging_goed:{uid}.222222", w1); ok("goedkeuren met een tik", TEL() == "0666666666" and "Goedgekeurd" in van(l, "answerCallbackQuery")[0]["text"], (TEL(), l))

    print("Menu en updates")
    for o, t in (("/menu", "Open klussen: "), ("/klussen", "Open klussen"), ("/klussers", "goedkeuring"), ("/chats", "gesprekken"), ("/updates@klusmaat_test_bot", "uitgave"), ("/uitleg", "Zo werkt het"), ("/raar", "Zo werkt het")):
        l = typ(o, T["Updates"])
        ok(f"{o} antwoordt op dezelfde plek", len(l) == 1 and l[0]["code"] == 200 and t in l[0]["text"] and l[0]["message_thread_id"] == T["Updates"], l)
    b = typ("/menu", T["Updates"])[0]
    for x in [c for c in codes(b) if ":" not in c or not c.startswith("http")]:
        l = druk(x, b)
        ok(f"menuknop {x}", all(y["code"] == 200 for y in l) and len(l) >= 2, l)
    ok("/terug zet op aanwezig", "aanwezig" in typ("/terug", KC)[0]["text"] and php("echo Klusmaat\\Chat\\Instellingen::alle()['aanwezig'];") == "1")
    l = druk("updates_terugvraag", b)
    ok("terugzetten vraagt eerst om zekerheid", codes(van(l, "editMessageReplyMarkup")[0]) == ["updates_terug", "updates"], l)
    php("$u=wp_insert_user(['user_login'=>'nepclaude','user_pass'=>'x','role'=>'subscriber']); if(is_wp_error($u)) $u=get_user_by('login','nepclaude')->ID; Klusmaat\\Updates\\Stand::zet(['toegang_id'=>$u]); WP_Session_Tokens::get_instance($u)->create(time()+999);")
    l = typ("/updates", T["Updates"]); d = druk("updates_claude_uit", l[0])
    ok("Claude uitloggen met de knop", "updates_claude_uit" in codes(l[0]) and php("echo (int)Klusmaat\\Updates\\Toegang::binnen();") == "0")
    ok("en de uitslag blijft in het bericht staan", "Claude is uitgelogd" in van(d, "editMessageText")[0]["text"], d)
    php("Klusmaat\\Updates\\Stand::zet(['toegang_id'=>0]); require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user(get_user_by('login','nepclaude')->ID);")

    print("Onderwerp gewist of weer uit")
    oud = T["Updates"]; del onderwerpen[oud]
    php("apply_filters('klusmaat_beheer_bericht', false, 'Na het wissen');")
    ok("gewist onderwerp komt terug, bericht gaat niet verloren", log[-1]["text"] == "Na het wissen" and log[-1]["message_thread_id"] != oud and log[-1]["code"] == 200, log[-3:])
    onderwerpen.clear(); stand["aan"] = False
    _, m = bezoeker("Is dit er nog?", s2)
    ok("Threaded Mode weer uit: bericht komt in het gewone gesprek", m[-1]["code"] == 200 and "message_thread_id" not in m[-1], m)
    ok("alle berichten waren geldig voor Telegram", not [x for x in log if "knop deugt niet" in str(x)] and not [x for x in log if x["code"] == 400 and x["m"] not in ("sendMessage", "createForumTopic")])
finally:
    os.remove(MU)
print(f"\n{len(fouten)} mislukt." if fouten else "\nAlles goed.")
sys.exit(1 if fouten else 0)
