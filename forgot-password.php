<?php
$base   = '';
$title  = 'Forgot Password';
$public = true;
include __DIR__ . '/frontend/includes/header.php';
?>
<div class="auth-split">
  <div class="auth-hero">
    <b>Vaahan</b>
    <small>PASSWORD RECOVERY</small>
    <h1>Reset access securely.</h1>
    <p>Enter your registered mobile or email to receive a 6-digit verification code.</p>
    <img src="frontend/assets/images/login-goa-fleet.jpg" alt="Vaahan Fleet">
  </div>

  <div class="auth-box">
    <form class="auth-panel" id="forgotForm" novalidate>
      <div class="eyebrow">RECOVERY</div>
      <h2>Forgot Password</h2>
      <p class="auth-sub">We will send a reset code to your registered email.</p>
      <div class="form-alert" data-form-alert hidden></div>

      <label><span class="lbl">Registered Mobile or Email <span class="req">*</span></span>
        <input type="text" name="login" placeholder="Mobile or email" required>
      </label>

      <button type="submit" class="primary" style="width:100%;margin-top:6px">Send Reset Code</button>

      <div class="auth-links">
        <a class="link" href="reset-password.php">Already have a code?</a>
        <a class="link" href="login.php">Back to Sign In</a>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/frontend/includes/footer.php'; ?>
<script>
(function () {
  var form = document.getElementById('forgotForm');
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (!VaahanValidate.checkForm(form, { login: { required: true, label: 'Mobile or Email' } })) return;

    VaahanApi.post('auth/forgot-password', { login: form.login.value.trim() }).then(function (res) {
      if (!res.ok) {
        VaahanValidate.showErrors(form, res.errors, res.message || 'Request failed');
        return;
      }
      VaahanValidate.showAlert(form, res.message || 'If your account exists, a reset code was sent.', 'success');
    });
  });
})();
</script>

