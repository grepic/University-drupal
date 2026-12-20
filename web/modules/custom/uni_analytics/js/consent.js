/**
 * Consent banner for University Analytics. Stores the choice in a first-party
 * cookie for a year and updates Google Consent Mode.
 */
(function () {
  'use strict';
  if (/(?:^|; )uni_consent=/.test(document.cookie)) {
    return;
  }
  var bar = document.createElement('div');
  bar.className = 'uni-consent';
  bar.setAttribute('role', 'region');
  bar.setAttribute('aria-label', 'Cookie consent');
  bar.innerHTML = '<p>We use analytics cookies to learn how the site is used. They are off until you agree.</p>' +
    '<button type="button" data-v="granted">Accept analytics</button> <button type="button" data-v="denied">No, thanks</button>';
  bar.addEventListener('click', function (e) {
    var v = e.target && e.target.getAttribute('data-v');
    if (!v) {
      return;
    }
    document.cookie = 'uni_consent=' + v + '; max-age=31536000; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
    if (v === 'granted' && window.gtag) {
      window.gtag('consent', 'update', { analytics_storage: 'granted' });
    }
    bar.remove();
  });
  document.body.appendChild(bar);
})();
