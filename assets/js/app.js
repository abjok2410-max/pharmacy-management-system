(function () {
  var sb = document.getElementById('sidebar'), bd = document.getElementById('backdrop'), btn = document.getElementById('menuBtn');
  if (!sb || !btn) return;
  function toggle(open) { sb.classList.toggle('open', open); bd.classList.toggle('show', open); }
  btn.addEventListener('click', function () { toggle(!sb.classList.contains('open')); });
  bd.addEventListener('click', function () { toggle(false); });
})();
