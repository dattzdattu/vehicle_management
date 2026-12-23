<?php
$base   = '../../../';
$title  = 'New Agency';
$portal = 'superadmin';
$active = 'organizations';
include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
include __DIR__ . '/../../includes/topbar.php';
?>
<div class="pageintro between">
  <div>
    <div class="eyebrow">INFIPRE SAAS</div>
    <h2>Create Agency</h2>
  </div>
  <a class="btn soft" href="list.php">Back to List</a>
</div>

<section class="card pad">
  <form id="newOrgForm" novalidate>
    <div class="form-alert" data-form-alert hidden></div>

    <div class="fieldgrid">
      <label><span class="lbl">Agency Name <span class="req">*</span></span>
        <input type="text" name="name" placeholder="e.g. Coastal Fleet Services" required>
      </label>
      <label><span class="lbl">Plan <span class="req">*</span></span>
        <select name="plan_name" required>
          <option value="trial">Trial (14 Days)</option>
          <option value="standard" selected>Standard</option>
          <option value="pro">Pro</option>
          <option value="enterprise">Enterprise</option>
        </select>
      </label>
      <label><span class="lbl">Owner Full Name <span class="req">*</span></span>
        <input type="text" name="owner_name" placeholder="e.g. Rohan Naik" required>
      </label>
      <label><span class="lbl">Owner Mobile <span class="req">*</span></span>
        <input type="text" name="owner_mobile" placeholder="10-digit mobile" required>
      </label>
      <label><span class="lbl">Owner Email</span>
        <input type="email" name="owner_email" placeholder="owner@agency.com">
      </label>
      <label><span class="lbl">Initial Password (min 8 chars) <span class="req">*</span></span>
        <input type="password" name="password" placeholder="Set login password" required>
      </label>
      <label><span class="lbl">License Start Date</span>
        <input type="date" name="license_start_date" value="<?= gmdate('Y-m-d') ?>">
      </label>
      <label><span class="lbl">License End Date</span>
        <input type="date" name="license_end_date" value="<?= gmdate('Y-m-d', strtotime('+1 year')) ?>">
      </label>
      <label><span class="lbl">Max Drivers Limit <span class="req">*</span></span>
        <input type="number" name="max_drivers" value="10" min="1" required>
      </label>
    </div>

    <label><span class="lbl">Notes</span>
      <textarea name="notes" placeholder="Optional onboarding or billing notes"></textarea>
    </label>

    <div class="form-actions">
      <a class="btn soft" href="list.php">Cancel</a>
      <button type="submit" class="primary">Create Agency</button>
    </div>
  </form>
</section>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
<script>
(function () {
  var form = document.getElementById('newOrgForm');
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var ok = VaahanValidate.checkForm(form, {
      name: { required: true, label: 'Agency Name' },
      plan_name: { required: true, label: 'Plan' },
      owner_name: { required: true, label: 'Owner Name' },
      owner_mobile: { required: true, mobile: true, label: 'Owner Mobile' },
      owner_email: { email: true, label: 'Owner Email' },
      password: { required: true, minLength: 8, label: 'Password' },
      max_drivers: { required: true, label: 'Max Drivers' }
    });
    if (!ok) return;

    var payload = {
      name: form.name.value.trim(),
      plan_name: form.plan_name.value,
      owner_name: form.owner_name.value.trim(),
      owner_mobile: form.owner_mobile.value.trim(),
      owner_email: form.owner_email.value.trim(),
      password: form.password.value,
      license_start_date: form.license_start_date.value,
      license_end_date: form.license_end_date.value,
      max_drivers: form.max_drivers.value,
      notes: form.notes.value.trim()
    };

    VaahanApi.post('superadmin/agencies', payload).then(function (res) {
      if (!res.ok) {
        VaahanValidate.showErrors(form, res.errors, res.message || 'Could not create agency');
        return;
      }
      Vaahan.toast('Agency created');
      location.href = 'view.php?id=' + res.data.id;
    });
  });
})();
</script>
