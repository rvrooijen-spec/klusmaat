/* Klusmaat Gesprekken: nieuwe berichten ophalen en versturen zonder de pagina te laden. Zonder dit script werkt het formulier ook. */
(function () {
  'use strict';
  var el = document.getElementById('km-gesprek');
  if (!el || !window.fetch) { return; }
  var q = function (s) { return el.querySelector(s); };
  var lijst = q('.km-gesprek-lijst'), leeg = q('.km-gesprek-leeg'), dicht = q('.km-gesprek-dicht'), form = q('.km-gesprek-form'), veld = q('textarea'), fout = q('.km-fout'), knop = q('button[type=submit]'), las = q('.km-gesprek-gelezen');
  var d = el.dataset, titel = document.title, gelezen = +d.gelezen, laatste = 0, bezig = false, haalt = false, klok = null, rust = 0, ongezien = 0;
  Array.prototype.forEach.call(lijst.children, function (p) { laatste = Math.max(laatste, +p.dataset.id); });

  function roep(tekst) {
    var kop = d.token ? { 'X-Klusmaat-Gesprek': d.token } : { 'X-WP-Nonce': d.nonce };
    if (tekst !== undefined) { kop['Content-Type'] = 'application/json'; }
    var u = d.api + (d.api.indexOf('?') < 0 ? '?' : '&') + 'na=' + laatste + (d.klus ? '&klus=' + d.klus : '');
    return fetch(u, { method: tekst === undefined ? 'GET' : 'POST', headers: kop, body: tekst === undefined ? undefined : JSON.stringify({ tekst: tekst }), credentials: d.token ? 'omit' : 'same-origin', cache: 'no-store' })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, code: r.status, data: j }; }); });
  }
  function onderaan() { lijst.scrollTop = lijst.scrollHeight; }
  function toonGelezen() {
    var mij = lijst.querySelectorAll('.km-van-mij'), l = lijst.lastElementChild;
    las.hidden = !(mij.length && l === mij[mij.length - 1] && +l.dataset.id <= gelezen);
  }
  function verwerk(s) {
    var bij = lijst.scrollHeight - lijst.scrollTop - lijst.clientHeight < 80, nieuw = 0;
    (s.berichten || []).forEach(function (b) {
      if (lijst.querySelector('[data-id="' + b.id + '"]')) { return; }
      var p = document.createElement('p'), t = document.createElement('time');
      p.className = b.mij ? 'km-van-mij' : 'km-van-ander'; p.dataset.id = b.id; p.textContent = b.tekst;
      t.textContent = b.wie + ', ' + b.tijd; p.appendChild(t); lijst.appendChild(p);
      laatste = Math.max(laatste, b.id); nieuw++;
      if (!b.mij && document.hidden) { ongezien++; }
    });
    gelezen = s.gelezen; leeg.hidden = lijst.children.length > 0;
    var meer = document.querySelector('.km-gesprek-meer[hidden]');
    if (meer && leeg.hidden) { meer.hidden = false; }
    dicht.hidden = !s.dicht; dicht.textContent = s.dicht; form.hidden = !!s.dicht;
    if (nieuw) { rust = 0; if (bij || nieuw === lijst.children.length) { onderaan(); } }
    document.title = (ongezien ? '(' + ongezien + ') ' : '') + titel;
    toonGelezen();
  }
  function meld(t) {
    fout.hidden = !t; fout.textContent = t || '';
    veld.classList.toggle('km-veld-fout', !!t);
  }
  function haal() {
    if (haalt || bezig) { return plan(); }
    haalt = true;
    roep().then(function (r) { rust++; if (r.ok) { verwerk(r.data); } else if (r.code === 403) { meld(r.data.fout || 'Laad de pagina opnieuw.'); rust = 1e6; } })
      .catch(function () { rust++; }).then(function () { haalt = false; plan(); });
  }
  // In beeld: elke 5 seconden, na een paar minuten stilte elke 20. Tabblad weg: niet, want ophalen telt als gelezen.
  function plan() {
    clearTimeout(klok);
    if (document.hidden || rust >= 1e6) { return; }
    klok = setTimeout(haal, (rust > 40 ? 20 : 5) * 1000);
  }
  document.addEventListener('visibilitychange', function () { if (document.hidden) { clearTimeout(klok); } else { ongezien = 0; if (rust < 1e6) { rust = 0; haal(); } } });
  veld.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && window.matchMedia('(pointer: fine)').matches) { e.preventDefault(); form.requestSubmit(); }
  });
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var t = veld.value.trim();
    if (bezig) { return; }
    if (!t) { meld('Typ eerst je bericht.'); veld.focus(); return; }
    bezig = true; meld(''); knop.setAttribute('aria-disabled', 'true'); knop.textContent = 'Versturen';
    roep(t).then(function (r) {
      if (!r.ok) { meld(r.data.fout || 'Versturen lukte niet. Probeer het opnieuw.'); return; }
      veld.value = ''; verwerk(r.data); onderaan();
    }).catch(function () { meld('Geen verbinding. Je tekst staat er nog, probeer het opnieuw.'); }).then(function () {
      bezig = false; knop.removeAttribute('aria-disabled'); knop.textContent = 'Verstuur'; veld.focus({ preventScroll: true }); plan();
    });
  });
  onderaan(); toonGelezen(); plan();
})();
