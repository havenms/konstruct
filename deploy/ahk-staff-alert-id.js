/* Preserve one inquiry ID through retries, reset after Elementor accepts it. */
(function () {
  'use strict';
  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form || !form.matches('form.elementor-form')) return;
    var input = form.querySelector('input[name="ahk_submission_uuid"]');
    if (!input) {
      input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'ahk_submission_uuid';
      form.appendChild(input);
    }
    if (!input.value) input.value = window.crypto.randomUUID();
  }, true);
  if (window.jQuery) {
    window.jQuery(document).on('submit_success', 'form.elementor-form', function () {
      var input = this.querySelector('input[name="ahk_submission_uuid"]');
      if (input) input.value = '';
    });
  }
})();
