<?php
$base   = '../../../';
$title  = 'Agency Details';
$portal = 'superadmin';
$active = 'agency';
include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
include __DIR__ . '/../../includes/topbar.php';
?>
<div class="pageintro between">
  <div>
    <div class="eyebrow">AGENCY DETAILS</div>
    <h2 id="orgHeading">Loading Agency...</h2>
  </div>
  <div class="flex">
    <a class="btn teal small" id="editLink" href="#">Edit Agency</a>
    <a class="btn outline small" id="licenseLink" href="#">Configure License</a>
    <button type="button" class="danger small" id="suspendBtn" hidden>Suspend</button>
    <button type="button" class="primary small" id="activateBtn" hidden>Activate</button>
    <a class="btn soft small" href="list.php">Back to List</a>
  </div>
</div>

<div class="stack">
  <section class="cols3">
    <div class="card kpi">
      <span class="eyebrow">Licensed Drivers</span>
      <strong id="statMaxDrivers">-</strong>
      <div class="progress"><i id="driverProgress" style="width:0%"></i></div>
    </div>
    <div class="card kpi">
      <span class="eyebrow">Drivers Used</span>
      <strong id="statDriversUsed">-</strong>
      <span class="tiny" id="statDriversAvail">-</span>
    </div>
    <div class="card kpi">
      <span class="eyebrow">Account State</span>
      <strong id="statStatus" style="font-size:20px">-</strong>
      <span class="tiny" id="statRenewal">Renewal: -</span>
    </div>
  </section>

  <section class="card pad">
    <h3 class="panel-title">Agency Profile</h3>
    <hr class="divider">
    <div class="tablewrap">
      <table>
        <thead>
          <tr><th>Property</th><th>Value</th></tr>
        </thead>
        <tbody id="profileTableBody">
          <tr><td colspan="2" class="muted">Loading...</td></tr>
        </tbody>
      </table>
    </div>
  </section>

  <section class="card">
    <div class="pad between">
      <div>
        <h3 class="panel-title">Subscription History</h3>
        <div class="tiny">Manual renewal &amp; payment records for this agency</div>
      </div>
      <a class="btn soft small" id="recordSubLink" href="../subscriptions/new.php">+ Record Subscription</a>
    </div>
    <div class="tablewrap">
      <table>
        <thead>
          <tr><th>ID</th><th>Plan</th><th>Period</th><th>Amount</th><th>Mode / Reference</th><th>Recorded On</th></tr>
        </thead>
        <tbody id="subsBody">
          <tr><td colspan="6" class="muted">Loading...</td></tr>
        </tbody>
      </table>
    </div>
  </section>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
<script>
(function () {
  var params = new URLSearchParams(location.search);
  var orgId = params.get('id');
  if (!orgId) {
    location.href = 'list.php';
    return;
  }

  document.getElementById('editLink').href = 'edit.php?id=' + encodeURIComponent(orgId);
  document.getElementById('licenseLink').href = '../licenses/edit.php?id=' + encodeURIComponent(orgId);
  document.getElementById('recordSubLink').href = '../subscriptions/new.php?organization_id=' + encodeURIComponent(orgId);

  var suspendBtn = document.getElementById('suspendBtn');
  var activateBtn = document.getElementById('activateBtn');

  function loadAgency() {
    VaahanApi.get('superadmin/agencies/' + encodeURIComponent(orgId)).then(function (res) {
      if (!res.ok || !res.data) {
        Vaahan.toast(res.message || 'Agency not found', 'error');
        return;
      }
      var o = res.data;
      document.getElementById('orgHeading').textContent = o.name;

      var maxD = Math.max(1, Number(o.max_drivers) || 1);
      var usedD = Number(o.driver_count) || 0;
      var pct = Math.min(100, Math.round((usedD / maxD) * 100));

      document.getElementById('statMaxDrivers').textContent = maxD;
      document.getElementById('driverProgress').style.width = pct + '%';
      document.getElementById('statDriversUsed').textContent = usedD;
      document.getElementById('statDriversAvail').textContent = Math.max(0, maxD - usedD) + ' available';
      document.getElementById('statStatus').innerHTML = Vaahan.pill(o.subscription_status);
      document.getElementById('statRenewal').textContent = 'Renewal: ' + Vaahan.formatDate(o.license_end_date);

      suspendBtn.hidden = (o.subscription_status === 'suspended');
      activateBtn.hidden = (o.subscription_status === 'active');

      var props = [
        ['Agency ID', '#' + o.id],
        ['Agency Name', o.name],
        ['Plan', o.plan_name],
        ['License Start', Vaahan.formatDate(o.license_start_date)],
        ['License End', Vaahan.formatDate(o.license_end_date)],
        ['Owner Name', o.owner_name || '-'],
        ['Owner Mobile', o.owner_mobile || '-'],
        ['Owner Email', o.owner_email || '-'],
        ['Total Bookings', o.booking_count],
        ['Notes', o.notes || '-']
      ];
      document.getElementById('profileTableBody').innerHTML = props.map(function (row) {
        return '<tr><td><strong>' + Vaahan.esc(row[0]) + '</strong></td><td>' + Vaahan.esc(row[1]) + '</td></tr>';
      }).join('');
    });

    VaahanApi.get('superadmin/subscriptions?organization_id=' + encodeURIComponent(orgId) + '&per_page=50').then(function (res) {
      var subsBody = document.getElementById('subsBody');
      var subs = (res.ok && Array.isArray(res.data)) ? res.data : [];
      if (subs.length === 0) {
        subsBody.innerHTML = '<tr><td colspan="6" class="empty">No subscription records yet.</td></tr>';
        return;
      }
      subsBody.innerHTML = subs.map(function (s) {
        return '<tr>' +
          '<td>#' + s.id + '</td>' +
          '<td>' + Vaahan.esc(s.plan_name) + '</td>' +
          '<td>' + Vaahan.formatDate(s.start_date) + ' → ' + Vaahan.formatDate(s.end_date) + '</td>' +
          '<td>₹' + Vaahan.esc(s.amount) + '</td>' +
          '<td>' + Vaahan.esc(s.payment_mode || '-') + ' ' + Vaahan.esc(s.reference_number || '') + '</td>' +
          '<td>' + Vaahan.formatDate(s.created_at) + '</td>' +
        '</tr>';
      }).join('');
    });
  }

  suspendBtn.addEventListener('click', function () {
    Vaahan.confirmAction('Suspend this agency?', 'Their users will not be able to log in until reactivated.').then(function (yes) {
      if (!yes) return;
      VaahanApi.post('superadmin/agencies/' + encodeURIComponent(orgId) + '/suspend', {}).then(function (res) {
        if (res.ok) { Vaahan.toast('Agency suspended', 'success'); loadAgency(); }
      });
    });
  });

  activateBtn.addEventListener('click', function () {
    VaahanApi.post('superadmin/agencies/' + encodeURIComponent(orgId) + '/activate', {}).then(function (res) {
      if (res.ok) { Vaahan.toast('Agency activated', 'success'); loadAgency(); }
    });
  });

  loadAgency();
})();
</script>
