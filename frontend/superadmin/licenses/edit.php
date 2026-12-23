<?php
$base   = '../../../';
$title  = 'Configure License';
$portal = 'superadmin';
$active = 'licenses';
include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
include __DIR__ . '/../../includes/topbar.php';
?>
<div class="pageintro between">
  <div>
    <div class="eyebrow">LICENSE ALLOCATION</div>
    <h2 id="licHeading">Configure License</h2>
  </div>
  <a class="btn soft" href="list.php">Back to Licenses</a>
</div>

<div class="cols3" style="margin-bottom:16px">
  <div class="card kpi"><span class="eyebrow">Agency</span><strong id="kpiAgency" style="font-size:18px">-</strong></div>
  <div class="card kpi"><span class="eyebrow">Active Drivers</span><strong id="kpiActiveDrivers">-</strong><span class="tiny">Cannot set limit below this</span></div>
  <div class="card kpi"><span class="eyebrow">Current Status</span><strong id="kpiStatus" style="font-size:18px">-</strong></div>
</div>

<section class="card pad">
  <form id="licenseForm" novalidate>
    <div class="form-alert" data-form-alert hidden></div>
    <div class="fieldgrid">
      <label><span class="lbl">Plan <span class="req">*</span></span>
        <select name="plan_name" required>
          <option value="trial">Trial</option>
          <option value="standard">Standard</option>
          <option value="pro">Pro</option>
          <option value="enterprise">Enterprise</option>
        </select>
      </label>
      <label><span class="lbl">Max Drivers (Seat Limit) <span class="req">*</span></span>
        <input type="number" name="max_drivers" min="1" required>
      </label>
      <label><span class="lbl">License Start Date</span>
        <input type="date" name="license_start_date">
      </label>
      <label><span class="lbl">License End Date</span>
        <input type="date" name="license_end_date">
      </label>
      <label><span class="lbl">Subscription Status <span class="req">*</span></span>
        <select name="subscription_status" required>
          <option value="trial">Trial</option>
          <option value="active">Active</option>
          <option value="grace">Grace</option>
          <option value="expired">Expired</option>
          <option value="suspended">Suspended</option>
        </select>
      </label>
    </div>

    <div class="form-actions">
      <a class="btn soft" href="list.php">Cancel</a>
      <button type="submit" class="primary">Update License</button>
    </div>
  </form>
</section>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
<script>
(function () {
  var params = new URLSearchParams(location.search);
  var agencyId = params.get('id');
  if (!agencyId) {
    location.href = 'list.php';
    return;
  }

  var form = document.getElementById('licenseForm');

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

  VaahanApi.get('superadmin/licenses/' + encodeURIComponent(agencyId)).then(function (res) {
    if (!res.ok || !res.data) {
      Vaahan.toast(res.message || 'License not found', 'error');
      return;
    }
    var l = res.data;
    document.getElementById('licHeading').textContent = 'License · ' + l.name;
    document.getElementById('kpiAgency').textContent = l.name;
    document.getElementById('kpiActiveDrivers').textContent = l.driver_count;
    document.getElementById('kpiStatus').innerHTML = Vaahan.pill(l.subscription_status);

    setSelectVal(form.plan_name, l.plan_name || 'standard');
    form.max_drivers.value = l.max_drivers || 10;
    setDateVal(form.license_start_date, l.license_start_date);
    setDateVal(form.license_end_date, l.license_end_date);
    setSelectVal(form.subscription_status, l.subscription_status || 'active');
  });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (!VaahanValidate.checkForm(form, {
      plan_name: { required: true, label: 'Plan' },
      max_drivers: { required: true, label: 'Max Drivers' },
      subscription_status: { required: true, label: 'Subscription Status' }
    })) return;

    VaahanApi.put('superadmin/licenses/' + encodeURIComponent(agencyId), {
      plan_name: form.plan_name.value,
      max_drivers: form.max_drivers.value,
      license_start_date: form.license_start_date.value,
      license_end_date: form.license_end_date.value,
      subscription_status: form.subscription_status.value
    }).then(function (res) {
      if (!res.ok) {
        VaahanValidate.showErrors(form, res.errors, res.message || 'Update failed');
        return;
      }
      Vaahan.toast('License updated', 'success');
      setTimeout(function () { location.href = 'list.php'; }, 900);
    });
  });
})();
</script>

