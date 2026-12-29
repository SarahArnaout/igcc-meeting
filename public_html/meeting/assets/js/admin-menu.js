(function () {
  var menu = document.querySelector('.admin-menu');
  if (!menu || !window.matchMedia) return;
  var narrow = window.matchMedia('(max-width: 900px)');
  function sync() { menu.open = !narrow.matches; }
  sync();
  if (narrow.addEventListener) narrow.addEventListener('change', sync);
  else if (narrow.addListener) narrow.addListener(sync);
})();
