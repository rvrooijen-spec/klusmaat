/* Klusmaat: draait op de achtergrond en toont meldingen. Bewaart geen pagina's. */
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) { e.waitUntil(self.clients.claim()); });

self.addEventListener('push', function (e) {
  var terugval = [{ titel: 'Nieuws op Klusmaat', tekst: 'Open Mijn klussen om het te bekijken.', url: KM.dash }];
  e.waitUntil(self.registration.pushManager.getSubscription().then(function (a) {
    if (!a) { return terugval; }
    return fetch(KM.api, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ adres: a.endpoint }), credentials: 'omit', cache: 'no-store' })
      .then(function (r) { return r.ok ? r.json() : terugval; });
  }).catch(function () { return terugval; }).then(function (l) {
    // Een browser eist bij elk seintje een melding. Is het bericht al opgehaald, toon dan de algemene tekst.
    if (!l.length) { l = terugval; }
    return Promise.all(l.map(function (b) {
      return self.registration.showNotification(b.titel, { body: b.tekst, icon: KM.icoon, badge: KM.icoon, lang: 'nl', tag: b.titel, data: { url: b.url } });
    }));
  }));
});

self.addEventListener('notificationclick', function (e) {
  e.notification.close();
  var url = (e.notification.data && e.notification.data.url) || KM.dash;
  if (new URL(url).origin !== self.location.origin) { url = KM.dash; }
  e.waitUntil(self.clients.matchAll({ type: 'window' }).then(function (l) {
    for (var i = 0; i < l.length; i++) {
      if (l[i].url.split('#')[0].split('?')[0] === url.split('#')[0]) { return l[i].navigate(url).then(function (c) { return (c || l[i]).focus(); }); }
    }
    return self.clients.openWindow(url);
  }));
});
