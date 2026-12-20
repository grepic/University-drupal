(function () {
  document.querySelectorAll('.uni-slides').forEach(function (root) {
    var slides = root.querySelectorAll('.uni-slide');
    if (slides.length < 2) return;
    var i = 0, timer = null;
    root.classList.add('is-enhanced');
    function show(n) {
      i = (n + slides.length) % slides.length;
      slides.forEach(function (s, k) { s.hidden = k !== i; });
    }
    function stop() { if (timer) { clearInterval(timer); timer = null; } }
    root.querySelector('.uni-slides-prev').addEventListener('click', function () { stop(); show(i - 1); });
    root.querySelector('.uni-slides-next').addEventListener('click', function () { stop(); show(i + 1); });
    var pause = root.querySelector('.uni-slides-pause');
    if (root.dataset.autoplay === '1' && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      timer = setInterval(function () { show(i + 1); }, 7000);
      root.addEventListener('focusin', stop);
    }
    if (pause) pause.addEventListener('click', function () {
      if (timer) { stop(); pause.textContent = pause.dataset.play || 'Play'; pause.setAttribute('aria-pressed', 'true'); }
      else { timer = setInterval(function () { show(i + 1); }, 7000); pause.textContent = 'Pause'; pause.setAttribute('aria-pressed', 'false'); }
    });
    show(0);
  });
})();
