/* validate.js - Client-side validation & server 422 field error mapping */
window.VaahanValidate = (function () {
  'use strict';

  function clearErrors(formEl) {
    if (!formEl) return;
    var invalids = formEl.querySelectorAll('.is-invalid');
    for (var i = 0; i < invalids.length; i++) {
      invalids[i].classList.remove('is-invalid');
    }
    var msgs = formEl.querySelectorAll('.field-error');
    for (var j = 0; j < msgs.length; j++) {
      msgs[j].remove();
    }
    var alertBox = formEl.querySelector('[data-form-alert]');
    if (alertBox) {
      alertBox.hidden = true;
      alertBox.textContent = '';
      alertBox.className = 'form-alert';
    }
  }

  function showAlert(formEl, message, type) {
    if (!formEl) return;
    var alertBox = formEl.querySelector('[data-form-alert]');
    if (!alertBox) return;
    alertBox.textContent = message;
    alertBox.className = 'form-alert ' + (type || 'error');
    alertBox.hidden = false;
  }

  function showFieldError(formEl, fieldName, message) {
    var input = formEl.querySelector('[name="' + fieldName + '"]');
    if (!input) return false;
    input.classList.add('is-invalid');
    var span = document.createElement('span');
    span.className = 'field-error';
    span.textContent = message;
    input.insertAdjacentElement('afterend', span);
    return true;
  }

  function showErrors(formEl, errors, fallbackMessage) {
    clearErrors(formEl);
    var unmapped = [];
    if (errors && typeof errors === 'object') {
      Object.keys(errors).forEach(function (field) {
        if (!showFieldError(formEl, field, errors[field])) {
          unmapped.push(field + ': ' + errors[field]);
        }
      });
    }
    if (unmapped.length > 0) {
      showAlert(formEl, unmapped.join(' | '), 'error');
    } else if (fallbackMessage && (!errors || Object.keys(errors).length === 0)) {
      showAlert(formEl, fallbackMessage, 'error');
    }
  }

  // rules = { fieldName: { required: true, email: true, minLength: 8, mobile: true, match: 'otherField', label: 'Field' } }
  function checkForm(formEl, rules) {
    clearErrors(formEl);
    var errors = {};

    Object.keys(rules).forEach(function (field) {
      var rule = rules[field];
      var input = formEl.querySelector('[name="' + field + '"]');
      var value = input ? String(input.value || '').trim() : '';
      var label = rule.label || field;

      if (rule.required && value === '') {
        errors[field] = label + ' is required';
        return;
      }
      if (value === '') return;

      if (rule.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
        errors[field] = 'Enter a valid email address';
      } else if (rule.mobile && !/^[0-9+\-\s]{7,20}$/.test(value)) {
        errors[field] = 'Enter a valid mobile number';
      } else if (rule.minLength && value.length < rule.minLength) {
        errors[field] = label + ' must be at least ' + rule.minLength + ' characters';
      } else if (rule.match) {
        var other = formEl.querySelector('[name="' + rule.match + '"]');
        if (other && value !== String(other.value || '').trim()) {
          errors[field] = label + ' does not match';
        }
      }
    });

    if (Object.keys(errors).length > 0) {
      showErrors(formEl, errors);
      return false;
    }
    return true;
  }

  return {
    clearErrors: clearErrors,
    showAlert: showAlert,
    showErrors: showErrors,
    checkForm: checkForm
  };
})();

