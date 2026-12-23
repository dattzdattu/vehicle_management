<?php
$base   = '../../../';
$title  = 'Record Subscription';
$portal = 'superadmin';
$active = 'subscriptions';
include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
include __DIR__ . '/../../includes/topbar.php';
?>
<div class="pageintro between">
  <div>
    <div class="eyebrow">INFIPRE SAAS</div>
    <h2>Record Subscription / Renewal</h2>
  </div>
  <a class="btn soft" href="list.php">Back to List</a>
</div>

<section class="card pad">
  <form id="newSubForm" novalidate>
    <div class="form-alert" data-form-alert hidden></div>

    <div class="fieldgrid">
      <label><span class="lbl">Select Agency <span class="req">*</span></span>
        <select name="organization_id" id="agencySelect" required>
          <option value="">Loading agencies...</option>
        </select>
      </label>
      <label><span class="lbl">Plan <span class="req">*</span></span>
        <select name="plan_name" required>
          <option value="trial">Trial (14 Days)</option>
          <option value="standard" selected>Standard</option>
          <option value="pro">Pro</option>
          <option value="enterprise">Enterprise</option>
        </select>
      </label>
      <label><span class="lbl">Start Date <span class="req">*</span></span>
        <input type="date" name="start_date" value="<?= gmdate('Y-m-d') ?>" required>
      </label>
      <label><span class="lbl">End Date <span class="req">*</span></span>
        <input type="date" name="end_date" value="<?= gmdate('Y-m-d', strtotime('+1 year')) ?>" required>
      </label>
      <label><span class="lbl">Max Drivers <span class="req">*</span></span>
        <input type="number" name="max_drivers" value="25" min="1" required>
      </label>
      <label><span class="lbl">Amount (Manual Collection)</span>
        <input type="number" name="amount" step="0.01" min="0" value="0">
      </label>
      <label><span class="lbl">Payment Mode</span>
        <select name="payment_mode">
          <option value="UPI">UPI</option>
          <option value="Bank Transfer">Bank Transfer</option>
          <option value="Cash">Cash</option>
          <option value="Cheque">Cheque</option>
          <option value="Other">Other</option>
        </select>
      </label>
      <label><span class="lbl">Reference Number</span>
        <input type="text" name="reference_number" placeholder="Transaction / receipt ref">
      </label>
    </div>

    <label><span class="lbl">Notes</span>
      <textarea name="notes" placeholder="Optional renewal or billing note"></textarea>
    </label>

    <div class="form-actions">
      <a class="btn soft" href="list.php">Cancel</a>
      <button type="submit" class="teal">Save &amp; Activate</button>
    </div>
  </form>
</section>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
<script>
(function () {
  var form = document.getElementById('newSubForm');
  var agencySelect = document.getElementById('agencySelect');

  var params = new URLSearchParams(location.search);
  var preselectOrgId = params.get('organization_id') || '';

  VaahanApi.get('superadmin/agencies?page=1&per_page=100').then(function (res) {
    if (!res.ok || !Array.isArray(res.data)) {
      agencySelect.innerHTML = '<option value="">No agencies available</option>';
      return;
    }
    agencySelect.innerHTML = '<option value="">Select agency...</option>' + res.data.map(function (o) {
      return '<option value="' + o.id + '">' + Vaahan.esc(o.name) + ' (' + Vaahan.esc(o.owner_name || o.plan_name) + ')</option>';
    }).join('');
    if (preselectOrgId) {
      agencySelect.value = preselectOrgId;
    }
    if (window.jQuery && jQuery.fn.select2) {
      jQuery(agencySelect).trigger('change.select2');
    }
  });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (!VaahanValidate.checkForm(form, {
      organization_id: { required: true, label: 'Agency' },
      plan_name: { required: true, label: 'Plan' },
      start_date: { required: true, label: 'Start Date' },
      end_date: { required: true, label: 'End Date' },
      max_drivers: { required: true, label: 'Max Drivers' }
    })) return;

    VaahanApi.post('superadmin/subscriptions', {
      organization_id: form.organization_id.value,
      plan_name: form.plan_name.value,
      max_drivers: form.max_drivers.value,
      start_date: form.start_date.value,
      end_date: form.end_date.value,
      amount: form.amount.value || 0,
      payment_mode: form.payment_mode.value,
      reference_number: form.reference_number.value.trim(),
      notes: form.notes.value.trim()
    }).then(function (res) {
      if (!res.ok) {
        VaahanValidate.showErrors(form, res.errors, res.message || 'Could not record subscription');
        return;
      }
      Vaahan.toast('Subscription recorded & activated', 'success');
      setTimeout(function () { location.href = 'list.php'; }, 900);
    });
  });
})();
</script>

