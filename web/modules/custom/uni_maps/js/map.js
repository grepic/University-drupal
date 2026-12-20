(function (Drupal, drupalSettings) {
  Drupal.behaviors.uniMap = {
    attach(context) {
      const el = context.querySelector ? context.querySelector('#uni-map') : null;
      if (!el || el.dataset.ready || !window.L) { return; }
      el.dataset.ready = '1';
      const pts = drupalSettings.uniMap || [];
      const m = L.map(el, { scrollWheelZoom: false });
      L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '&copy; OpenStreetMap contributors' }).addTo(m);
      const b = [];
      pts.forEach((p) => { const a = document.createElement('a'); a.href = p.url; a.textContent = p.title; L.marker([p.lat, p.lng], { title: p.title, alt: p.title }).addTo(m).bindPopup(a); b.push([p.lat, p.lng]); });
      if (b.length) { m.fitBounds(b, { maxZoom: 15, padding: [20, 20] }); }
    },
  };
})(Drupal, drupalSettings);
