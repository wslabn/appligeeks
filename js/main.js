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

  // Contact form: posts to contact.php and shows the result inline.
  var form = document.getElementById('contact-form');
  var note = document.getElementById('form-note');
  var button = form.querySelector('button[type="submit"]');
  document.getElementById('ts').value = String(Date.now());

  function show(message, ok) {
    note.textContent = message;
    note.className = 'form-note ' + (ok ? 'ok' : 'err');
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (!form.checkValidity()) {
      form.reportValidity();
      return;
    }
    button.disabled = true;
    show('Sending...', true);
    fetch(form.action, { method: 'POST', body: new FormData(form) })
      .then(function (res) {
        return res.json().catch(function () { return { ok: false }; }).then(function (data) {
          return { status: res.status, data: data };
        });
      })
      .then(function (r) {
        if (r.data.ok) {
          form.reset();
          document.getElementById('ts').value = String(Date.now());
          show(r.data.message, true);
        } else {
          show(r.data.message || 'Sorry, something went wrong. Please email support@appligeeks.com.', false);
        }
      })
      .catch(function () {
        show('Could not reach the server. Please email support@appligeeks.com.', false);
      })
      .then(function () { button.disabled = false; });
  });
})();
