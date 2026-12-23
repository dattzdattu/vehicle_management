<?php
$base   = '../';
$title  = 'My Profile';
$portal = 'any';
$active = '';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';
include __DIR__ . '/includes/topbar.php';
?>
<div class="pageintro between">
  <div>
    <div class="eyebrow">Account</div>
    <h2>My Profile &amp; Security</h2>
  </div>
  <a class="btn soft" href="../index.php">Back to Dashboard</a>
</div>

<div class="cols2">
  <section class="card pad">
    <h3 class="panel-title">Profile Details</h3>
    <hr class="divider">
    <div id="profileInfo" class="stack">
      <p class="muted">Loading profile...</p>
    </div>
  </section>

  <section class="card pad">
    <h3 class="panel-title">Change Password</h3>
    <hr class="divider">
    <form id="changePasswordForm" novalidate>
      <div class="form-alert" data-form-alert hidden></div>
      <label><span class="lbl">Current Password <span class="req">*</span></span>
        <input type="password" name="current_password" required>
      </label>
      <label><span class="lbl">New Password (min 8 characters) <span class="req">*</span></span>
        <input type="password" name="new_password" required>
      </label>
      <label><span class="lbl">Confirm New Password <span class="req">*</span></span>
        <input type="password" name="confirm_password" required>
      </label>
      <div class="form-actions">
        <button type="submit" class="primary">Update Password</button>
      </div>
    </form>
  </section>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
<script>
(function () {
  VaahanApi.get('auth/me').then(function (res) {
    var box = document.getElementById('profileInfo');
    if (!res.ok || !res.data) {
      box.innerHTML = '<p class="muted">Could not load profile.</p>';
      return;
    }
    var u = res.data;
    box.innerHTML =
      '<div><span class="eyebrow">Name</span><div><strong>' + Vaahan.esc(u.name) + '</strong></div></div>' +
      '<div><span class="eyebrow">Mobile</span><div>' + Vaahan.esc(u.mobile) + '</div></div>' +
      '<div><span class="eyebrow">Email</span><div>' + Vaahan.esc(u.email || '-') + '</div></div>' +
      '<div><span class="eyebrow">Role</span><div>' + Vaahan.pill(u.role) + '</div></div>' +
      (u.organization_name ? '<div><span class="eyebrow">Organization</span><div>' + Vaahan.esc(u.organization_name) + '</div></div>' : '');
  });

  var form = document.getElementById('changePasswordForm');
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var ok = VaahanValidate.checkForm(form, {
      current_password: { required: true, label: 'Current Password' },
      new_password: { required: true, minLength: 8, label: 'New Password' },
      confirm_password: { required: true, match: 'new_password', label: 'Confirm Password' }
    });
    if (!ok) return;

    VaahanApi.post('auth/change-password', {
      current_password: form.current_password.value,
      new_password: form.new_password.value
    }).then(function (res) {
      if (!res.ok) {
        VaahanValidate.showErrors(form, res.errors, res.message || 'Password update failed');
        return;
      }
      form.reset();
      VaahanValidate.clearErrors(form);
      VaahanValidate.showAlert(form, 'Password changed successfully', 'success');
      Vaahan.toast('Password updated');
    });
  });
})();
</script>
