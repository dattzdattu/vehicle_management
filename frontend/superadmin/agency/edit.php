<?php
$base   = '../../../';
$title  = 'Edit Agency';
$portal = 'superadmin';
$active = 'organizations';
include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
include __DIR__ . '/../../includes/topbar.php';
?>
<div class="pageintro between">
  <div>
    <div class="eyebrow">INFIPRE SAAS</div>
    <h2 id="editHeading">Edit Agency</h2>
  </div>
  <div class="flex">
    <a class="btn soft small" id="viewBackLink" href="list.php">View Agency</a>
    <a class="btn outline small" href="list.php">Back to List</a>
  </div>
</div>

<section class="card pad">
  <form id="editOrgForm" novalidate>
    <div class="form-alert" data-form-alert hidden></div>
    <div class="fieldgrid">
      <label><span class="lbl">Agency Name <span class="req">*</span></span>
        <input type="text" name="name" required>
      </label>
      <label><span class="lbl">Plan <span class="req">*</span></span>
        <select name="plan_name" required>
          <option value="trial">Trial</option>
          <option value="standard">Standard</option>
          <option value="pro">Pro</option>
          <option value="enterprise">Enterprise</option>
        </select>
      </label>
      <label><span class="lbl">License Start Date</span>
        <input type="date" name="license_start_date">
      </label>
      <label><span class="lbl">License End Date</span>
        <input type="date" name="license_end_date">
      </label>
      <label><span class="lbl">Max Drivers <span class="req">*</span></span>
        <input type="number" name="max_drivers" min="1" required>
      </label>
      <label><span class="lbl">Subscription Status</span>
        <select name="subscription_status">
          <option value="trial">Trial</option>
          <option value="active">Active</option>
          <option value="grace">Grace</option>
          <option value="suspended">Suspended</option>
          <option value="expired">Expired</option>
        </select>
      </label>
      <label><span class="lbl">Owner Name</span>
        <input type="text" name="owner_name">
      </label>
      <label><span class="lbl">Owner Mobile</span>
        <input type="text" name="owner_mobile">
      </label>
      <label><span class="lbl">Owner Email</span>
        <input type="email" name="owner_email">
      </label>
    </div>

    <label><span class="lbl">Notes</span>
      <textarea name="notes"></textarea>
    </label>

    <div class="form-actions">
      <a class="btn soft" id="cancelLink" href="list.php">Cancel</a>
      <button type="submit" class="primary">Save Changes</button>
    </div>
  </form>
</section>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
<script>
(function () {
  var params = new URLSearchParams(location.search);
  var orgId = params.get('id');
  if (!orgId) {
    location.href = 'list.php';
    return;
  }

  document.getElementById('viewBackLink').href = 'view.php?id=' + encodeURIComponent(orgId);
  document.getElementById('cancelLink').href = 'view.php?id=' + encodeURIComponent(orgId);

  var form = document.getElementById('editOrgForm');

  function setSelectVal(sel, val) {
    sel.value = val;
    if (window.jQuery && jQuery.fn.select2) {
      jQuery(sel).trigger('change.select2');
    }
  }

  function setDateVal(input, val) {
    if (input._flatpickr) {
      input._flatpickr.setDate(val || '', false);
    } else {
      input.value = val || '';
    }
  }

  VaahanApi.get('superadmin/agencies/' + encodeURIComponent(orgId)).then(function (res) {
    if (!res.ok || !res.data) {
      Vaahan.toast(res.message || 'Agency not found', 'error');
      return;
    }
    var o = res.data;
    document.getElementById('editHeading').textContent = 'Edit · ' + o.name;
    form.name.value = o.name || '';
    setSelectVal(form.plan_name, o.plan_name || 'standard');
    setDateVal(form.license_start_date, o.license_start_date);
    setDateVal(form.license_end_date, o.license_end_date);
    form.max_drivers.value = o.max_drivers || 10;
    setSelectVal(form.subscription_status, o.subscription_status || 'active');
    form.owner_name.value = o.owner_name || '';
    form.owner_mobile.value = o.owner_mobile || '';
    form.owner_email.value = o.owner_email || '';
    form.notes.value = o.notes || '';
  });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (!VaahanValidate.checkForm(form, {
      name: { required: true, label: 'Agency Name' },
      plan_name: { required: true, label: 'Plan' },
      max_drivers: { required: true, label: 'Max Drivers' },
      owner_email: { email: true, label: 'Owner Email' }
    })) return;

    VaahanApi.put('superadmin/agencies/' + encodeURIComponent(orgId), {
      name: form.name.value.trim(),
      plan_name: form.plan_name.value,
      license_start_date: form.license_start_date.value,
      license_end_date: form.license_end_date.value,
      max_drivers: form.max_drivers.value,
      subscription_status: form.subscription_status.value,
      owner_name: form.owner_name.value.trim(),
      owner_mobile: form.owner_mobile.value.trim(),
      owner_email: form.owner_email.value.trim(),
      notes: form.notes.value.trim()
    }).then(function (res) {
      if (!res.ok) {
        VaahanValidate.showErrors(form, res.errors, res.message || 'Update failed');
        return;
      }
      Vaahan.toast('Agency updated', 'success');
      setTimeout(function () { location.href = 'view.php?id=' + encodeURIComponent(orgId); }, 900);
    });
  });
})();
</script>

