(function () {
  'use strict';

  var toggle = document.querySelector('.nav-toggle');
  var nav = document.getElementById('site-nav');

  function setMenu(open) {
    nav.classList.toggle('open', open);
    toggle.setAttribute('aria-expanded', String(open));
  }

  toggle.addEventListener('click', function () {
    setMenu(toggle.getAttribute('aria-expanded') !== 'true');
  });
  nav.addEventListener('click', function (e) {
    if (e.target.closest('a')) setMenu(false);
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') setMenu(false);
  });

  document.getElementById('year').textContent = new Date().getFullYear();

  // Placeholder contact handler: opens the visitor's mail client with the
  // message prefilled. Replace with a server-side endpoint when one exists.
  var form = document.getElementById('contact-form');
  var note = document.getElementById('form-note');
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var data = new FormData(form);
    var subject = 'Website inquiry from ' + data.get('name');
    var body = data.get('message') + '\n\n' + data.get('name') + '\n' + data.get('email');
    window.location.href = 'mailto:support@appligeeks.com' +
      '?subject=' + encodeURIComponent(subject) +
      '&body=' + encodeURIComponent(body);
    note.textContent = 'Opening your email app. If nothing happens, email support@appligeeks.com directly.';
  });
})();
