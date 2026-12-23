/* helpers.js - Shared UI formatting, toast notifications, and listing pagination */
window.Vaahan = (function () {
  'use strict';

  var toastTimer = null;

  function esc(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, function (ch) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
    });
  }

  function formatDate(value) {
    if (!value) return '-';
    var m = String(value).match(/^(\d{4})-(\d{2})-(\d{2})(?:\s+(\d{2}):(\d{2}))?/);
    if (!m) return esc(value);
    var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    var d = m[3] + '-' + (months[parseInt(m[2], 10) - 1] || m[2]) + '-' + m[1];
    return m[4] ? (d + ' ' + m[4] + ':' + m[5]) : d;
  }

  function pill(status) {
    if (!status) return '';
    var s = String(status);
    var cls = 'badge';
    if (/Rejected|Cancelled|Suspended|Expired/i.test(s)) {
      cls = 'badge warn';
    } else if (/Pending|New|Awaiting|Paused|Trial/i.test(s)) {
      cls = 'badge blue';
    } else if (/Inactive|Closed/i.test(s)) {
      cls = 'badge gray';
    }
    return '<span class="' + cls + '">' + esc(s) + '</span>';
  }

  function toast(message, icon) {
    if (window.Swal) {
      Swal.fire({
        icon: icon || 'success',
        title: message,
        confirmButtonColor: '#078f82',
        timer: 2400,
        showConfirmButton: false
      });
      return;
    }
    var el = document.getElementById('toast');
    if (!el) return;
    el.textContent = message;
    el.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { el.hidden = true; }, 4000);
  }

  function confirmAction(title, text) {
    if (window.Swal) {
      return Swal.fire({
        icon: 'warning',
        title: title,
        text: text || '',
        showCancelButton: true,
        confirmButtonColor: '#111e35',
        cancelButtonColor: '#78879c',
        confirmButtonText: 'Yes, proceed'
      }).then(function (r) { return !!r.isConfirmed; });
    }
    return Promise.resolve(window.confirm(text || title));
  }

  /* Bottom pagination bar: Left = Showing X-Y of Z (Page P of T), Right = Prev 1, 2 Next */
  function renderPagination(containerSelector, meta, onPageChange) {
    var container = typeof containerSelector === 'string'
      ? document.querySelector(containerSelector)
      : containerSelector;
    if (!container) return;

    if (!meta || !meta.total || meta.total <= 0) {
      container.innerHTML = '';
      return;
    }

    var page = Number(meta.page) || 1;
    var perPage = Number(meta.per_page) || 10;
    var total = Number(meta.total) || 0;
    var totalPages = Math.max(1, Number(meta.total_pages) || 1);

    var from = ((page - 1) * perPage) + 1;
    var to = Math.min(total, page * perPage);

    var startPage = Math.max(1, page - 2);
    var endPage = Math.min(totalPages, startPage + 4);
    if (endPage - startPage < 4) {
      startPage = Math.max(1, endPage - 4);
    }

    var buttonsHtml = '<button type="button" class="page-btn" data-page="' + (page - 1) + '"' + (page <= 1 ? ' disabled' : '') + '>Prev</button>';
    for (var p = startPage; p <= endPage; p++) {
      buttonsHtml += '<button type="button" class="page-btn' + (p === page ? ' active' : '') + '" data-page="' + p + '">' + p + '</button>';
    }
    buttonsHtml += '<button type="button" class="page-btn" data-page="' + (page + 1) + '"' + (page >= totalPages ? ' disabled' : '') + '>Next</button>';

    container.innerHTML =
      '<div class="pagination-bar">' +
        '<div class="pagination-info">Showing ' + from + '–' + to + ' of ' + total + ' (Page ' + page + ' of ' + totalPages + ')</div>' +
        '<div class="pagination-buttons">' + buttonsHtml + '</div>' +
      '</div>';

    var btns = container.querySelectorAll('.page-btn');
    for (var i = 0; i < btns.length; i++) {
      btns[i].addEventListener('click', function () {
        var targetPage = Number(this.getAttribute('data-page'));
        if (targetPage >= 1 && targetPage <= totalPages && targetPage !== page) {
          onPageChange(targetPage);
        }
      });
    }
  }

  return {
    esc: esc,
    formatDate: formatDate,
    pill: pill,
    toast: toast,
    confirmAction: confirmAction,
    renderPagination: renderPagination
  };
})();

