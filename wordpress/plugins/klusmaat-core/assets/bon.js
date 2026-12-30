/* Homepage: wie een klus aanklikt, krijgt het formulier op dezelfde plek, zonder dat de pagina opnieuw laadt.
   Lukt dat niet, dan opent gewoon de pagina van de werkbon. */
(function () {
  'use strict';
  var lijst = document.querySelector('.km-hero-onder .km-stapel, .km-hero > .km-stapel');
  var balk = lijst && lijst.querySelector('a.km-rij-balk');
  if (!balk || !window.fetch || !window.DOMParser || !history.pushState || !window.Promise) { return; }
  var pad = new URL(balk.href).pathname, titel = document.title, plek = null, bontitel = '', laden = null, klussen = {};

  function haal() {
    laden = laden || fetch(pad, { credentials: 'same-origin' }).then(function (r) {
      if (!r.ok) { throw new Error(r.status); }
      return r.text();
    }).then(function (t) {
      var d = new DOMParser().parseFromString(t, 'text/html');
      if (!d.querySelector('form.km-bladen')) { throw new Error('geen formulier'); }
      return d;
    }).catch(function (e) { laden = null; throw e; });
    return laden;
  }

  function bouw(d) {
    if (plek) { return; }
    plek = document.createElement('div');
    plek.className = 'km-pagina km-bon-plek';
    plek.style.display = 'none';
    var terug = document.createElement('button');
    terug.type = 'button'; terug.className = 'km-bon-terug'; terug.textContent = 'Terug naar alle klussen';
    terug.addEventListener('click', function () { if (history.state && history.state.kmbon) { history.back(); } else { history.pushState({}, '', thuis); wissel(); } });
    plek.appendChild(terug);
    plek.appendChild(document.importNode(d.querySelector('form.km-bladen'), true));
    lijst.insertAdjacentElement('afterend', plek);
    bontitel = d.title;
    klussen = JSON.parse(plek.querySelector('form').dataset.klussen || '{}');
    // Scripts uit opgehaalde tekst lopen niet vanzelf.
    [].forEach.call(d.querySelectorAll('.km-pagina script, script[data-km-bon]'), function (s) {
      var n = document.createElement('script'); n.textContent = s.textContent; plek.appendChild(n);
    });
    document.dispatchEvent(new CustomEvent('km-bon-open', { detail: plek }));
  }

  /* Zet de aangeklikte klus en plaats in het formulier. Een vak zoals Schilderwerk is nog geen klus: dan staan de klussen van dat vak bovenaan. */
  function vul(url) {
    var u = new URL(url), k = klussen[u.searchParams.get('klus') || ''], p = u.searchParams.get('plaats');
    var s = document.getElementById('km-klustype_id'), w = document.getElementById('km-plaats_id');
    if (k) {
      if (k.vak) {
        [].forEach.call(s.querySelectorAll('optgroup'), function (g) { if (g.label === k.vak) { s.insertBefore(g, s.options[0].nextSibling); } });
        s.options[0].textContent = 'Kies ' + k.vak.toLowerCase();
        s.value = '';
      } else { s.value = k.id; }
      s.dispatchEvent(new Event('change', { bubbles: true }));
    }
    if (p && w.querySelector('option[value="' + parseInt(p, 10) + '"]')) { w.value = String(parseInt(p, 10)); }
  }

  var thuis = location.pathname === pad ? '/' : location.href.split('#')[0];

  /* Het adres bepaalt wat je ziet, dus de terugknop werkt zoals je verwacht. */
  function wissel() {
    var bon = location.pathname === pad;
    if (bon && !plek) { open(location.href, false); return; }
    if (!plek) { return; }
    plek.style.display = bon ? '' : 'none';
    lijst.style.display = bon ? 'none' : '';
    document.title = bon ? bontitel : titel;
  }

  function open(url, nieuw) {
    lijst.setAttribute('aria-busy', 'true');
    haal().then(function (d) {
      bouw(d); vul(url);
      if (nieuw) { history.pushState({ kmbon: 1 }, '', url); }
      var f = plek.querySelector('form'); f.dataset.blad = '1';
      wissel();
      lijst.removeAttribute('aria-busy');
      var top = plek.getBoundingClientRect().top;
      if (top < 0 || top > window.innerHeight / 3) { plek.scrollIntoView({ block: 'start' }); }
      var h = f.querySelector('h2'); h.tabIndex = -1; h.focus({ preventScroll: true });
    }).catch(function () { location.href = url; });
  }

  function link(e) {
    var a = e.target.closest && e.target.closest('a[href]');
    return a && a.origin === location.origin && a.pathname === pad && !a.target ? a : null;
  }
  // Alvast ophalen zodra iemand de bon aanraakt of erboven hangt. Dan staat het formulier er meteen na de klik.
  function vast(e) { if (!laden && (lijst.contains(e.target) || link(e))) { haal().catch(function () {}); } }
  ['pointerover', 'pointerdown', 'focusin'].forEach(function (n) { document.addEventListener(n, vast, { passive: true }); });
  document.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
    var a = link(e);
    if (a) { e.preventDefault(); open(a.href, true); }
  });
  window.addEventListener('popstate', wissel);
})();
