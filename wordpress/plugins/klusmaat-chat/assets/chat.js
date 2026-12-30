/* Klusmaat Chat. Geen bibliotheken, geen cookies. De sleutel van het gesprek staat in localStorage. */
(function () {
  'use strict';
  var el = document.getElementById('km-chat');
  if (!el || !window.fetch) { return; }
  var q = function (s) { return el.querySelector(s); };
  var knop = q('.km-chat-knop'), venster = q('.km-chat-venster'), lijst = q('.km-chat-lijst'), welkom = q('.km-chat-welkom');
  var form = q('.km-chat-form'), veld = q('textarea'), fout = q('.km-chat-fout'), teller = q('.km-chat-teller'), stuurknop = q('button[type=submit]');
  var api = el.dataset.api, SL = 'klusmaat_chat', GEZIEN = 'klusmaat_chat_gezien';
  var geheugen = {}, laatste = 0, ongelezen = 0, open = false, bezig = false, klok = null, haalt = false, rust = 0;

  // localStorage kan uit staan; dan blijft het gesprek alleen op deze pagina bestaan.
  function lees(k) { try { return localStorage.getItem(k) || geheugen[k] || ''; } catch (e) { return geheugen[k] || ''; } }
  function zet(k, v) { geheugen[k] = v; try { v ? localStorage.setItem(k, v) : localStorage.removeItem(k); } catch (e) { /* zie boven */ } }

  function roep(methode, data) {
    var kop = {};
    if (lees(SL)) { kop['X-Klusmaat-Chat'] = lees(SL); }
    var formulier = data instanceof FormData;
    if (data && !formulier) { kop['Content-Type'] = 'application/json'; }
    var url = data ? api : api + (api.indexOf('?') < 0 ? '?' : '&') + 'na=' + laatste;
    return fetch(url, { method: methode, headers: kop, body: formulier ? data : (data ? JSON.stringify(data) : undefined), credentials: 'omit', cache: 'no-store' })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, data: j }; }); });
  }

  function onderaan() { lijst.scrollTop = lijst.scrollHeight; }

  function toon(b, beeld) {
    if (lijst.querySelector('[data-id="' + b.id + '"]')) { return; }
    var p = document.createElement('p'), t = document.createElement('time');
    p.className = b.van === 'bezoeker' ? 'km-chat-van-jou' : 'km-chat-van-ons';
    p.dataset.id = b.id;
    p.textContent = b.tekst;
    t.textContent = (b.van === 'bezoeker' ? 'Jij, ' : 'Klusmaat, ') + b.tijd;
    if (beeld) {
      var i = document.createElement('img');
      i.alt = 'Je foto'; i.onload = onderaan; i.src = URL.createObjectURL(beeld);
      p.insertBefore(i, p.firstChild);
    }
    p.appendChild(t);
    // Op nummer invoegen: een antwoord kan later binnenkomen dan een vraag met een hoger nummer.
    var na = Array.prototype.filter.call(lijst.querySelectorAll('[data-id]'), function (x) { return +x.dataset.id > b.id; })[0];
    lijst.insertBefore(p, na || null);
    if (b.van !== 'bezoeker' && b.id > (+lees(GEZIEN) || 0) && !open) { ongelezen++; }
  }

  function badge() {
    teller.hidden = ongelezen === 0;
    if (ongelezen) { el.classList.remove('km-chat-weg'); }
    teller.textContent = ongelezen === 0 ? '' : ongelezen + ' nieuw';
  }

  function haal() {
    if (haalt || bezig || !api) { return Promise.resolve(); }
    haalt = true;
    return roep('GET').then(function (r) {
      if (!r.ok) { rust++; return; }
      welkom.textContent = r.data.welkom;
      if (lees(SL) && !r.data.bekend) { zet(SL, ''); }
      if (r.data.berichten.length) {
        rust = 0;
        r.data.berichten.forEach(function (b) { toon(b); laatste = Math.max(laatste, b.id); });
        if (open) { zet(GEZIEN, String(laatste)); onderaan(); }
        badge();
      } else { rust++; }
    }).catch(function () { rust++; }).then(function () { haalt = false; plan(); });
  }

  // Open venster: elke 4 seconden, na een paar minuten stilte elke 15. Dicht: elke 20, dan elke 60. Tabblad weg: niet.
  function plan() {
    clearTimeout(klok);
    if (!lees(SL) || document.hidden) { return; }
    var s = open ? (rust > 45 ? 15 : 4) : (rust > 15 ? 60 : 20);
    klok = setTimeout(haal, s * 1000);
  }

  function meld(t) {
    fout.hidden = !t; fout.textContent = t || '';
    if (t) { veld.setAttribute('aria-invalid', 'true'); } else { veld.removeAttribute('aria-invalid'); }
  }

  // Foto verkleinen in de browser: minder data, en locatiegegevens verlaten de telefoon niet.
  var kies = q('#km-chat-foto'), gekozen = q('.km-chat-gekozen'), foto = null;
  function zetFoto(f) {
    foto = f;
    gekozen.hidden = !f;
    gekozen.firstElementChild.textContent = f ? 'Je foto gaat mee.' : '';
    if (kies && !f) { kies.value = ''; }
  }
  function verklein(f) {
    return new Promise(function (goed, mis) {
      var i = new Image(), url = URL.createObjectURL(f);
      i.onerror = function () { URL.revokeObjectURL(url); mis(); };
      i.onload = function () {
        var s = Math.min(1, 1600 / Math.max(i.naturalWidth, i.naturalHeight)), c = document.createElement('canvas'), x = c.getContext('2d');
        c.width = Math.max(1, Math.round(i.naturalWidth * s)); c.height = Math.max(1, Math.round(i.naturalHeight * s));
        x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(i, 0, 0, c.width, c.height);
        URL.revokeObjectURL(url);
        c.toBlob(function (b) { b ? goed(b) : mis(); }, 'image/jpeg', 0.85);
      };
      i.src = url;
    });
  }
  if (kies) {
    kies.addEventListener('change', function () {
      if (!kies.files[0]) { return; }
      meld('');
      verklein(kies.files[0]).then(zetFoto, function () { zetFoto(null); meld('Deze foto kunnen we niet lezen. Kies een JPG of PNG.'); });
    });
    gekozen.querySelector('button').addEventListener('click', function () { zetFoto(null); kies.focus(); });
  }

  // Telefoon: de knop gaat opzij als je naar beneden leest en komt terug als je omhoog schuift. Een nieuw bericht blijft altijd zichtbaar.
  var vorige = window.scrollY;
  window.addEventListener('scroll', function () {
    var y = window.scrollY;
    if (Math.abs(y - vorige) < 12) { return; }
    el.classList.toggle('km-chat-weg', y > vorige && y > 40 && ongelezen === 0 && !el.contains(document.activeElement));
    vorige = y;
  }, { passive: true });

  function zetOpen(o) {
    open = o;
    venster.hidden = !o; knop.hidden = o;
    knop.setAttribute('aria-expanded', String(o));
    el.classList.toggle('km-chat-open', o);
    if (o) { ongelezen = 0; badge(); rust = 0; zet(GEZIEN, laatste ? String(laatste) : lees(GEZIEN)); veld.focus(); onderaan(); haal(); }
    else { knop.focus(); el.classList.remove('km-chat-weg'); plan(); }
  }

  knop.addEventListener('click', function () { zetOpen(true); });
  q('.km-chat-dicht').addEventListener('click', function () { zetOpen(false); });
  el.addEventListener('keydown', function (e) { if (e.key === 'Escape' && open) { zetOpen(false); } });
  document.addEventListener('visibilitychange', function () { if (!document.hidden && lees(SL)) { rust = 0; haal(); } else { clearTimeout(klok); } });

  // Op een toetsenbord verstuurt Enter; op een telefoon is Enter een nieuwe regel.
  veld.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && window.matchMedia('(pointer: fine)').matches) { e.preventDefault(); form.requestSubmit(); }
  });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var tekst = veld.value.trim();
    if (bezig) { return; }
    if (!api) { meld('Dit is een voorbeeld. Versturen werkt pas op de echte site.'); return; }
    if (!tekst && !foto) { meld('Typ eerst je vraag.'); veld.focus(); return; }
    bezig = true; meld('');
    stuurknop.setAttribute('aria-disabled', 'true'); stuurknop.textContent = 'Versturen';
    var data = { tekst: tekst, pagina: location.pathname, website: form.elements.website.value }, mee = foto;
    if (mee) {
      var fd = new FormData();
      Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
      fd.append('foto', mee, 'foto.jpg');
      data = fd;
    }
    roep('POST', data).then(function (r) {
      if (!r.ok || !r.data.berichten) { meld(r.data.fout || 'Versturen lukte niet. Probeer het opnieuw.'); return; }
      if (r.data.sleutel) { zet(SL, r.data.sleutel); }
      r.data.berichten.forEach(function (b) { toon(b, b.foto ? mee : null); });
      zetFoto(null); // "laatste" schuift bewust niet op: een antwoord dat net eerder binnenkwam zou anders wegvallen
      veld.value = ''; rust = 0; onderaan();
    }).catch(function () { meld('Geen verbinding. Je tekst staat er nog, probeer het opnieuw.'); }).then(function () {
      bezig = false; stuurknop.removeAttribute('aria-disabled'); stuurknop.textContent = 'Verstuur'; veld.focus(); plan();
    });
  });

  // Op een telefoon valt de knop over het formulier heen. Zolang er een formulier in beeld is, wijkt hij. Een open gesprek blijft staan.
  var wijk = document.querySelectorAll('.km-bon, .km-bladen, .km-zoekblok form'), inBeeld = [];
  if (wijk.length && window.IntersectionObserver) {
    var kijker = new IntersectionObserver(function (r) {
      r.forEach(function (x) {
        inBeeld = inBeeld.filter(function (n) { return n !== x.target; });
        if (x.isIntersecting) { inBeeld.push(x.target); }
      });
      el.classList.toggle('km-chat-wijk', inBeeld.length > 0);
    }, { rootMargin: '-60% 0px 0px 0px' });
    wijk.forEach(function (n) { kijker.observe(n); });
    // De homepage zet de werkbon er pas bij na een klik.
    document.addEventListener('km-bon-open', function (e) { e.detail.querySelectorAll('.km-bladen').forEach(function (n) { kijker.observe(n); }); });
  }

  el.hidden = false;
  if (lees(SL)) { haal(); }
})();
