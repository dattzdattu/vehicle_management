/* api.js - Clean fetch wrapper for api/index.php with automatic token refresh */
window.VaahanApi = (function () {
  'use strict';

  function getBase() {
    return (document.body && document.body.dataset.base) ? document.body.dataset.base : '';
  }

  function buildUrl(endpoint) {
    var clean = String(endpoint || '').replace(/^\/+/, '');
    return getBase() + 'api/index.php/' + clean;
  }

  function tryRefreshToken() {
    var refreshToken = VaahanAuth.getRefreshToken();
    if (!refreshToken) return Promise.resolve(false);

    return fetch(buildUrl('auth/refresh'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ refresh_token: refreshToken })
    })
      .then(function (res) { return res.json(); })
      .then(function (json) {
        if (json && json.success && json.data && json.data.token) {
          VaahanAuth.saveSession(json.data);
          return true;
        }
        return false;
      })
      .catch(function () { return false; });
  }

  function request(method, endpoint, body, retry) {
    var isFormData = (typeof FormData !== 'undefined') && (body instanceof FormData);
    var headers = {};
    var token = VaahanAuth.getToken();
    if (token) {
      headers['Authorization'] = 'Bearer ' + token;
    }
    if (!isFormData && body !== undefined && body !== null) {
      headers['Content-Type'] = 'application/json';
    }

    var options = {
      method: method,
      headers: headers
    };
    if (body !== undefined && body !== null && method !== 'GET') {
      options.body = isFormData ? body : JSON.stringify(body);
    }

    return fetch(buildUrl(endpoint), options).then(function (res) {
      if (res.status === 401 && !retry && endpoint.indexOf('auth/') !== 0) {
        return tryRefreshToken().then(function (refreshed) {
          if (refreshed) {
            return request(method, endpoint, body, true);
          }
          VaahanAuth.clearSession();
          location.href = getBase() + 'login.php';
          return { ok: false, status: 401, message: 'Session expired' };
        });
      }

      return res.json().catch(function () {
        return { success: false, message: 'Invalid server response' };
      }).then(function (json) {
        return {
          ok: res.ok && !!json.success,
          status: res.status,
          data: json.data !== undefined ? json.data : null,
          meta: json.meta || null,
          message: json.message || '',
          errors: json.errors || null
        };
      });
    });
  }

  return {
    get: function (endpoint) { return request('GET', endpoint); },
    post: function (endpoint, body) { return request('POST', endpoint, body); },
    put: function (endpoint, body) { return request('PUT', endpoint, body); },
    del: function (endpoint) { return request('DELETE', endpoint); },
    buildUrl: buildUrl
  };
})();

