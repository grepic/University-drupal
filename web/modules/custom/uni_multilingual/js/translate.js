/**
 * Loads Google Translate only after a visitor presses "Translate".
 */
(function () {
  document.addEventListener('click', function (e) {
    var b = e.target.closest('.uni-translate-button');
    if (!b || window.uniTranslateLoaded) {
      return;
    }
    window.uniTranslateLoaded = true;
    window.uniTranslateInit = function () {
      new google.translate.TranslateElement({pageLanguage: b.dataset.pageLanguage, includedLanguages: b.dataset.languages}, 'uni-translate-widget');
      var n = b.parentNode.querySelector('.uni-translate-note');
      if (n) {
        n.hidden = false;
      }
      b.hidden = true;
    };
    var s = document.createElement('script');
    s.src = 'https://translate.google.com/translate_a/element.js?cb=uniTranslateInit';
    document.head.appendChild(s);
  });
})();
