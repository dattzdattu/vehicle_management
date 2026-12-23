/* auth.js - JWT session storage, page guard, and role redirect */
window.VaahanAuth = (function () {
  'use strict';

  var TOKEN_KEY = 'vaahan_token';
  var REFRESH_KEY = 'vaahan_refresh_token';
  var USER_KEY = 'vaahan_user';

  function getScriptAttr(name) {
    var script = document.currentScript || document.querySelector('script[data-base]');
    return script ? (script.getAttribute(name) || '') : '';
  }

  var baseUrl = getScriptAttr('data-base');
  var isPublic = getScriptAttr('data-public') === '1';
  var requiredPortal = getScriptAttr('data-portal'); // 'superadmin' or 'agency'

  function getToken() {
    return localStorage.getItem(TOKEN_KEY) || '';
  }

  function getRefreshToken() {
    return localStorage.getItem(REFRESH_KEY) || '';
  }

  function getUser() {
    try {
      var raw = localStorage.getItem(USER_KEY);
      return raw ? JSON.parse(raw) : null;
    } catch (e) {
      return null;
    }
  }

  function saveSession(authData) {
    if (authData.token) localStorage.setItem(TOKEN_KEY, authData.token);
    if (authData.refresh_token) localStorage.setItem(REFRESH_KEY, authData.refresh_token);
    if (authData.user) localStorage.setItem(USER_KEY, JSON.stringify(authData.user));
  }

  function clearSession() {
    localStorage.removeItem(TOKEN_KEY);
    localStorage.removeItem(REFRESH_KEY);
    localStorage.removeItem(USER_KEY);
  }

  function getHomeUrl(user) {
    if (!user) return baseUrl + 'login.php';
    if (user.role === 'saas_admin') {
      return baseUrl + 'frontend/superadmin/dashboard/index.php';
    }
    if (user.role === 'driver') {
      return baseUrl + 'login.php?err=driver_mobile_only';
    }
    return baseUrl + 'frontend/modules/dashboard/index.php';
  }

  function guardPage() {
    var token = getToken();
    var user = getUser();

    if (isPublic) {
      return;
    }

    if (!token || !user) {
      clearSession();
      location.href = baseUrl + 'login.php';
      return;
    }

    if (user.role === 'driver') {
      clearSession();
      location.href = baseUrl + 'login.php?err=driver_mobile_only';
      return;
    }

    if (requiredPortal === 'superadmin' && user.role !== 'saas_admin') {
      location.href = getHomeUrl(user);
      return;
    }
    if (requiredPortal === 'agency' && user.role === 'saas_admin') {
      location.href = getHomeUrl(user);
    }
  }

  function logout() {
    var token = getToken();
    if (token) {
      fetch(baseUrl + 'api/index.php/auth/logout', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Authorization': 'Bearer ' + token
        },
        body: '{}'
      }).catch(function () {});
    }
    clearSession();
    location.href = baseUrl + 'login.php';
  }

  guardPage();

  return {
    getToken: getToken,
    getRefreshToken: getRefreshToken,
    getUser: getUser,
    saveSession: saveSession,
    clearSession: clearSession,
    getHomeUrl: getHomeUrl,
    logout: logout
  };
})();

