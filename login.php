<?php
$base   = '';
$title  = 'Sign In';
$public = true;
include __DIR__ . '/frontend/includes/header.php';
?>
<div class="auth-split">
  <div class="auth-hero">
    <b>Vaahan</b>
    <small>DRIVER &amp; FLEET OPERATIONS CLOUD</small>
    <h1>Manage every team.<br>Keep every fleet independent.</h1>
    <p>Infipre SaaS Administration &amp; Head Driver Operations Portal. Team drivers use the Vaahan mobile app.</p>
    <img src="frontend/assets/images/login-goa-fleet.jpg" alt="Vaahan Fleet">
  </div>

  <div class="auth-box">
    <form class="auth-panel" id="loginForm" novalidate>
      <div class="eyebrow">VAAHAN PORTAL</div>
      <h2>Sign in to Vaahan</h2>
      <p class="auth-sub">Enter your registered mobile number or email and password.</p>
      <div class="form-alert" data-form-alert hidden></div>

      <label><span class="lbl">Mobile or Email <span class="req">*</span></span>
        <input type="text" name="login" placeholder="Mobile or email" autocomplete="username" required>
      </label>
      <label><span class="lbl">Password <span class="req">*</span></span>
        <input type="password" name="password" placeholder="Enter password" autocomplete="current-password" required>
      </label>

      <button type="submit" class="primary" style="width:100%;margin-top:6px">Sign In</button>

      <div class="auth-links">
        <a class="link" href="forgot-password.php">Forgot password?</a>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/frontend/includes/footer.php'; ?>
<script>
(function () {
  var params = new URLSearchParams(location.search);
  var form = document.getElementById('loginForm');
  if (params.get('err') === 'driver_mobile_only') {
    VaahanValidate.showAlert(form, 'Team drivers must sign in using the Vaahan mobile app.', 'error');
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var ok = VaahanValidate.checkForm(form, {
      login: { required: true, label: 'Mobile or Email' },
      password: { required: true, label: 'Password' }
    });
    if (!ok) return;

    VaahanApi.post('auth/login', {
      login: form.login.value.trim(),
      password: form.password.value,
      device_name: 'Web Portal'
    }).then(function (res) {
      if (!res.ok || !res.data || !res.data.token) {
        VaahanValidate.showErrors(form, res.errors, res.message || 'Invalid login or password');
        return;
      }
      if (res.data.user && res.data.user.role === 'driver') {
        VaahanValidate.showAlert(form, 'Team drivers must sign in using the Vaahan mobile app.', 'error');
        return;
      }
      VaahanAuth.saveSession(res.data);
      location.href = VaahanAuth.getHomeUrl(res.data.user);
    });
  });
})();
</script>

