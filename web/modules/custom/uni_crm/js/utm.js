// Keeps campaign values from the landing page and adds them, with ?program=, to forms sent to the CRM.
(function () {
  try {
    var keys = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid'];
    var q = new URLSearchParams(location.search);
    var saved = JSON.parse(sessionStorage.getItem('uniUtm') || '{}');
    keys.forEach(function (k) { if (q.get(k)) { saved[k] = q.get(k).slice(0, 200); } });
    sessionStorage.setItem('uniUtm', JSON.stringify(saved));
    var program = q.get('program') || '';
    document.querySelectorAll('form.uni-form').forEach(function (form) {
      Object.keys(saved).forEach(function (k) {
        var i = document.createElement('input'); i.type = 'hidden'; i.name = 'uni_utm[' + k + ']'; i.value = saved[k]; form.appendChild(i);
      });
      if (program) {
        var p = document.createElement('input'); p.type = 'hidden'; p.name = 'uni_program'; p.value = program; form.appendChild(p);
      }
    });
  } catch (e) {}
})();
