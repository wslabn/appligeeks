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
          show(r.data.message || 'Sorry, something went wrong. Please try again later.', false);
        }
      })
      .catch(function () {
        show('Could not reach the server. Please try again later.', false);
      })
      .then(function () { button.disabled = false; });
  });

  // Call-back dialog: posts the visitor's number to call.php.
  var dialog = document.getElementById('call-dialog');
  var callForm = document.getElementById('call-form');
  var callNote = document.getElementById('call-note');
  var callButton = callForm.querySelector('button[type="submit"]');
  var callTs = document.getElementById('call-ts');
  callTs.value = String(Date.now());

  function showCall(message, ok) {
    callNote.textContent = message;
    callNote.className = 'form-note ' + (ok ? 'ok' : 'err');
  }

  document.querySelectorAll('[data-open-call]').forEach(function (el) {
    el.addEventListener('click', function () {
      showCall('', true);
      dialog.showModal();
      document.getElementById('phone').focus();
    });
  });
  dialog.querySelector('[data-close-call]').addEventListener('click', function () { dialog.close(); });
  dialog.addEventListener('click', function (e) { if (e.target === dialog) dialog.close(); });

  callForm.addEventListener('submit', function (e) {
    e.preventDefault();
    if (!callForm.checkValidity()) {
      callForm.reportValidity();
      return;
    }
    callButton.disabled = true;
    showCall('Placing your call...', true);
    fetch(callForm.action, { method: 'POST', body: new FormData(callForm) })
      .then(function (res) {
        return res.json().catch(function () { return { ok: false }; });
      })
      .then(function (data) {
        if (data.ok) {
          callForm.reset();
          showCall(data.message, true);
        } else {
          showCall(data.message || 'Sorry, something went wrong. Please try again later.', false);
        }
      })
      .catch(function () {
        showCall('Could not reach the server. Please try again later.', false);
      })
      .then(function () { callButton.disabled = false; });
  });
})();
