/* Klusmaat: meldingen op dit toestel aan- en uitzetten. */
(function () {
  'use strict';
  var el = document.getElementById('km-push');
  if (!el) { return; }
  var q = function (n) { return el.querySelector('[data-km-push-' + n + ']'); };
  var aan = q('aan'), uit = q('uit'), proef = q('proef'), stand = q('stand');
  var apple = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var los = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;

  function zeg(t) { stand.textContent = t; }
  function toon(s) { aan.hidden = s !== 'uit'; uit.hidden = proef.hidden = s !== 'aan'; }
  function roep(pad, data) {
    return fetch(el.dataset.api + pad, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': el.dataset.nonce }, body: JSON.stringify(data || {}), credentials: 'same-origin' })
      .then(function (r) { return r.json().then(function (j) { if (!r.ok) { throw new Error(j.message || 'Dat lukte niet.'); } return j; }); });
  }
  function sleutel() {
    var s = atob(el.dataset.sleutel.replace(/-/g, '+').replace(/_/g, '/')), u = new Uint8Array(s.length);
    for (var i = 0; i < s.length; i++) { u[i] = s.charCodeAt(i); }
    return u;
  }
  function geblokkeerd() { toon(''); zeg('Meldingen van Klusmaat zijn geblokkeerd. Zet ze aan in de instellingen van je browser of telefoon en laad deze pagina opnieuw.'); }

  if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
    if (apple && !los) { q('iphone').hidden = false; } else { zeg('Deze browser kan geen meldingen tonen. Je krijgt wel mail.'); }
    return;
  }
  var werker = navigator.serviceWorker.register(el.dataset.werker, { scope: new URL(el.dataset.map).pathname }).then(function () { return navigator.serviceWorker.ready; });

  werker.then(function (r) { return r.pushManager.getSubscription(); }).then(function (a) {
    if (Notification.permission === 'denied') { geblokkeerd(); return; }
    if (!a) { toon('uit'); return; }
    // Opnieuw doorgeven: zo hoort dit toestel altijd bij wie nu is ingelogd.
    return roep('aan', { adres: a.endpoint }).then(function () { toon('aan'); zeg('Meldingen staan aan op dit toestel.'); });
  }).catch(function () { toon('uit'); });

  aan.addEventListener('click', function () {
    aan.disabled = true; zeg('Even geduld.');
    Notification.requestPermission().then(function (t) {
      if (t === 'denied') { geblokkeerd(); return; }
      if (t !== 'granted') { zeg('Je hebt nog niets gekozen. Tik op de knop en kies Toestaan.'); return; }
      return werker.then(function (r) { return r.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: sleutel() }); })
        .then(function (a) { return roep('aan', { adres: a.endpoint }); })
        .then(function () { toon('aan'); zeg('Meldingen staan aan op dit toestel. Stuur een proefmelding om te kijken of het werkt.'); });
    }).catch(function (e) { zeg('Aanzetten lukte niet. ' + (e.message || '')); }).then(function () { aan.disabled = false; });
  });
  uit.addEventListener('click', function () {
    werker.then(function (r) { return r.pushManager.getSubscription(); }).then(function (a) {
      if (!a) { return; }
      return roep('uit', { adres: a.endpoint }).then(function () { return a.unsubscribe(); });
    }).then(function () { toon('uit'); zeg('Meldingen staan uit op dit toestel.'); }).catch(function (e) { zeg('Uitzetten lukte niet. ' + (e.message || '')); });
  });
  proef.addEventListener('click', function () {
    zeg('De proefmelding is onderweg.');
    roep('proef').catch(function (e) { zeg(e.message); });
  });
})();
