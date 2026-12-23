<?php
$base   = '../../../';
$title  = 'Infipre SaaS Overview';
$portal = 'superadmin';
$active = 'dashboard';
include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
include __DIR__ . '/../../includes/topbar.php';
?>
<div class="stack">
  <section class="hero">
    <div>
      <div class="eyebrow" style="color:#a7f3d0">INFIPRE SAAS CONTROL</div>
      <h1>Vaahan Platform Overview</h1>
      <p>Monitor agencies, active licenses, upcoming renewals, and platform-wide fleet usage.</p>
    </div>
  </section>

  <section class="cols4" id="kpiGrid">
    <div class="card kpi"><span class="eyebrow">Total Agencies</span><strong id="kpiTotalOrgs">-</strong><span class="tiny">Registered agencies</span></div>
    <div class="card kpi"><span class="eyebrow">Active Licenses</span><strong id="kpiActiveOrgs">-</strong><span class="tiny">Currently active</span></div>
    <div class="card kpi"><span class="eyebrow">Expiring (7 Days)</span><strong id="kpiExpiring">-</strong><span class="tiny">Needs renewal follow-up</span></div>
    <div class="card kpi"><span class="eyebrow">Suspended / Expired</span><strong id="kpiSuspended">-</strong><span class="tiny">Blocked access</span></div>
  </section>

  <section class="cols3">
    <div class="card kpi"><span class="eyebrow">Platform Drivers</span><strong id="kpiDrivers">-</strong><span class="tiny">Across all agencies</span></div>
    <div class="card kpi"><span class="eyebrow">Platform Bookings</span><strong id="kpiBookings">-</strong><span class="tiny">Total bookings created</span></div>
    <div class="card kpi"><span class="eyebrow">Live Active Trips</span><strong id="kpiActiveTrips">-</strong><span class="tiny">Currently on road</span></div>
  </section>

  <section class="card">
    <div class="pad between">
      <div>
        <h3 class="panel-title">Recent Agencies</h3>
        <div class="tiny">Latest agencies onboarded on Vaahan</div>
      </div>
      <a class="btn soft small" href="../agency/list.php">View All Agencies</a>
    </div>
    <div class="tablewrap">
      <table>
        <thead>
          <tr>
            <th>Agency</th>
            <th>Owner</th>
            <th>Plan</th>
            <th>License End</th>
            <th>Drivers</th>
            <th>Status</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody id="recentOrgsBody">
          <tr><td colspan="7" class="muted">Loading...</td></tr>
        </tbody>
      </table>
    </div>
  </section>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
<script>
(function () {
  VaahanApi.get('superadmin/dashboard').then(function (res) {
    if (!res.ok || !res.data) {
      Vaahan.toast(res.message || 'Failed to load dashboard', 'error');
      return;
    }
    var d = res.data;
    document.getElementById('kpiTotalOrgs').textContent = d.total_agencies;
    document.getElementById('kpiActiveOrgs').textContent = d.active_agencies;
    document.getElementById('kpiExpiring').textContent = d.expiring_in_7_days;
    document.getElementById('kpiSuspended').textContent = Number(d.suspended_agencies) + ' / ' + Number(d.expired_licenses);
    document.getElementById('kpiDrivers').textContent = d.total_drivers;
    document.getElementById('kpiBookings').textContent = d.total_bookings;
    document.getElementById('kpiActiveTrips').textContent = d.active_trips;
  });

  VaahanApi.get('superadmin/agencies?page=1&per_page=5').then(function (res) {
    var tbody = document.getElementById('recentOrgsBody');
    if (!res.ok || !Array.isArray(res.data) || res.data.length === 0) {
      tbody.innerHTML = '<tr><td colspan="7" class="empty">No agencies found.</td></tr>';
      return;
    }
    tbody.innerHTML = res.data.map(function (org) {
      return '<tr>' +
        '<td><strong>' + Vaahan.esc(org.name) + '</strong></td>' +
        '<td>' + Vaahan.esc(org.owner_name || '-') + '<div class="tiny">' + Vaahan.esc(org.owner_mobile || '') + '</div></td>' +
        '<td>' + Vaahan.esc(org.plan_name) + '</td>' +
        '<td>' + Vaahan.formatDate(org.license_end_date) + '</td>' +
        '<td>' + org.driver_count + ' / ' + org.max_drivers + '</td>' +
        '<td>' + Vaahan.pill(org.subscription_status) + '</td>' +
        '<td><a class="btn soft small" href="../agency/view.php?id=' + org.id + '">View</a></td>' +
      '</tr>';
    }).join('');
  });
})();
</script>
