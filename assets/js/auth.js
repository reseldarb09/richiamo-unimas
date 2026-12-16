// auth.js – live form validation for login.php and register.php.
// Gives instant feedback without reloading the page (HTML DOM).

(function () {
  'use strict';

  // Same rules as isValidPassword() / isValidFullName() / isValidPhone() in includes/auth.php
  var PASSWORD_RULES = {
    length:  function (v) { return v.length >= 6 && v.length <= 8; },
    upper:   function (v) { return /[A-Z]/.test(v); },
    number:  function (v) { return /\d/.test(v); },
    special: function (v) { return /[^A-Za-z0-9\s]/.test(v); },
    space:   function (v) { return v.length > 0 && !/\s/.test(v); }
  };
  var NAME_RE  = /^[A-Za-z]+( [A-Za-z]+)*$/;
  var EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
  var PHONE_RE = /^01\d-?\d{7,8}$/;

  function $(id) { return document.getElementById(id); }

  function setError(field, message) {
    var input = $(field);
    var box = document.querySelector('.field-error[data-for="' + field + '"]');
    if (box) box.textContent = message || '';
    if (input) input.classList.toggle('is-invalid', !!message);
    return !message;
  }

  // Show / hide password buttons
  document.querySelectorAll('.pw-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var input = $(btn.dataset.target);
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.textContent = show ? 'Hide' : 'Show';
      btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
  });

  // Password checklist: ticks each rule as the user types
  function updateChecklist(value) {
    var allOk = true;
    Object.keys(PASSWORD_RULES).forEach(function (rule) {
      var ok = PASSWORD_RULES[rule](value);
      var li = document.querySelector('#pwRules li[data-rule="' + rule + '"]');
      if (li) li.classList.toggle('ok', ok);
      if (!ok) allOk = false;
    });
    return allOk;
  }

  // Register form
  var reg = $('registerForm');
  if (reg) {
    var checks = {
      full_name: function () {
        var v = $('full_name').value.trim().replace(/\s+/g, ' ');
        return setError('full_name', NAME_RE.test(v) && v.length >= 2 ? '' : 'Use letters and spaces only.');
      },
      email: function () {
        return setError('email', EMAIL_RE.test($('email').value.trim()) ? '' : 'Please enter a valid email address.');
      },
      phone: function () {
        var v = $('phone').value.trim();
        return setError('phone', v === '' || PHONE_RE.test(v) ? '' : 'Use a Malaysian mobile number, e.g. 012-3456789.');
      },
      password: function () {
        return setError('password', updateChecklist($('password').value) ? '' : 'Password does not meet all the rules above.');
      },
      confirm_password: function () {
        var c = $('confirm_password').value;
        return setError('confirm_password', c !== '' && c === $('password').value ? '' : 'Passwords do not match.');
      },
      consent: function () {
        return setError('consent', $('consent').checked ? '' : 'Please agree to the privacy notice to continue.');
      }
    };

    // Check each field when the user leaves it
    Object.keys(checks).forEach(function (f) {
      var el = $(f);
      if (el) el.addEventListener('blur', checks[f]);
    });

    // Live checklist while typing the password
    $('password').addEventListener('input', function () {
      updateChecklist(this.value);
      if ($('confirm_password').value !== '') checks.confirm_password();
    });
    $('confirm_password').addEventListener('input', checks.confirm_password);
    $('consent').addEventListener('change', checks.consent);

    // Block the submit if anything is wrong
    reg.addEventListener('submit', function (e) {
      var ok = true;
      Object.keys(checks).forEach(function (f) { if (!checks[f]()) ok = false; });
      if (!ok) {
        e.preventDefault();
        var first = reg.querySelector('.is-invalid');
        if (first) first.focus();
      }
    });

    updateChecklist($('password').value);
  }

  // Profile (change password) and Reset password forms
  ['passwordForm', 'resetForm'].forEach(function (id) {
    var form = $(id);
    if (!form || !$('pwRules')) return;
    var checkPw = function () {
      return setError('password', updateChecklist($('password').value) ? '' : 'Password does not meet all the rules above.');
    };
    var checkConfirm = function () {
      var c = $('confirm_password').value;
      return setError('confirm_password', c !== '' && c === $('password').value ? '' : 'Passwords do not match.');
    };
    $('password').addEventListener('input', function () {
      updateChecklist(this.value);
      if ($('confirm_password').value !== '') checkConfirm();
    });
    $('password').addEventListener('blur', checkPw);
    $('confirm_password').addEventListener('input', checkConfirm);
    form.addEventListener('submit', function (e) {
      var ok = checkPw() & checkConfirm();
      if ($('current_password') && $('current_password').value === '') {
        setError('current_password', 'Please enter your current password.');
        ok = 0;
      }
      if (!ok) e.preventDefault();
    });
    updateChecklist($('password').value);
  });

  // Login form
  var login = $('loginForm');
  if (login) {
    login.addEventListener('submit', function (e) {
      var okEmail = setError('email', EMAIL_RE.test($('email').value.trim()) ? '' : 'Please enter a valid email address.');
      var okPw = setError('password', $('password').value !== '' ? '' : 'Please enter your password.');
      if (!okEmail || !okPw) e.preventDefault();
    });
  }
})();