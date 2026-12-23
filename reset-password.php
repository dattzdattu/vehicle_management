<?php
$base   = '';
$title  = 'Reset Password';
$public = true;
include __DIR__ . '/frontend/includes/header.php';
?>
<div class="auth-split">
  <div class="auth-hero">
    <b>Vaahan</b>
    <small>PASSWORD RECOVERY</small>
    <h1>Set a new password.</h1>
    <p>Enter your mobile/email, the 6-digit code, and your new password.</p>
    <img src="frontend/assets/images/login-goa-fleet.jpg" alt="Vaahan Fleet">
  </div>

  <div class="auth-box">
    <form class="auth-panel" id="resetForm" novalidate>
      <div class="eyebrow">RESET</div>
      <h2>Reset Password</h2>
      <p class="auth-sub">Choose a strong password with at least 8 characters.</p>
      <div class="form-alert" data-form-alert hidden></div>

      <label><span class="lbl">Registered Mobile or Email <span class="req">*</span></span>
        <input type="text" name="login" placeholder="Mobile or email" required>
      </label>
      <label><span class="lbl">6-Digit Code <span class="req">*</span></span>
        <input type="text" name="code" placeholder="Enter reset code" required>
      </label>
      <label><span class="lbl">New Password <span class="req">*</span></span>
        <input type="password" name="new_password" placeholder="Min 8 characters" required>
      </label>

      <button type="submit" class="primary" style="width:100%;margin-top:6px">Reset Password</button>

      <div class="auth-links">
        <a class="link" href="forgot-password.php">Resend code</a>
        <a class="link" href="login.php">Back to Sign In</a>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/frontend/includes/footer.php'; ?>
<script>
(function () {
  var form = document.getElementById('resetForm');
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var ok = VaahanValidate.checkForm(form, {
      login: { required: true, label: 'Mobile or Email' },
      code: { required: true, label: 'Reset Code' },
      new_password: { required: true, minLength: 8, label: 'New Password' }
    });
    if (!ok) return;

    VaahanApi.post('auth/reset-password', {
      login: form.login.value.trim(),
      code: form.code.value.trim(),
      new_password: form.new_password.value
    }).then(function (res) {
      if (!res.ok) {
        VaahanValidate.showErrors(form, res.errors, res.message || 'Reset failed');
        return;
      }
      VaahanValidate.showAlert(form, 'Password reset successful. Redirecting to sign in...', 'success');
      setTimeout(function () { location.href = 'login.php'; }, 1200);
    });
  });
})();
</script>

