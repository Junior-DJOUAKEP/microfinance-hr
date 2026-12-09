// Confirmation générique : <form data-confirm="Message ?">  ou  <a data-confirm="...">
document.addEventListener('submit', function (e) {
  const m = e.target.getAttribute('data-confirm');
  if (m && !window.confirm(m)) e.preventDefault();
});
document.addEventListener('click', function (e) {
  const a = e.target.closest('a[data-confirm]');
  if (a && !window.confirm(a.getAttribute('data-confirm'))) e.preventDefault();
});
// Activer l'onglet indiqué dans l'URL (#documents, #parcours…)
document.addEventListener('DOMContentLoaded', function () {
  if (location.hash) {
    const t = document.querySelector('[data-bs-target="' + location.hash + '"]');
    if (t) bootstrap.Tab.getOrCreateInstance(t).show();
  }
  document.querySelectorAll('[data-bs-toggle="tab"]').forEach(function (b) {
    b.addEventListener('shown.bs.tab', function () { history.replaceState(null, '', b.getAttribute('data-bs-target')); });
  });
  document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => new bootstrap.Tooltip(el));
});
