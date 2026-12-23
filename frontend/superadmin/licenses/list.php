<?php
$base   = '../../../';
$title  = 'Licenses';
$portal = 'superadmin';
$active = 'licenses';
include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
include __DIR__ . '/../../includes/topbar.php';
?>
<div class="pageintro between">
  <div>
    <div class="eyebrow">INFIPRE SAAS</div>
    <h2>Driver Licenses &amp; Seat Allocation</h2>
  </div>
</div>

<section class="card">
  <div class="filterbar">
    <input type="search" id="searchInput" placeholder="Search agency or owner...">
    <select id="planFilter">
      <option value="">All Plans</option>
      <option value="trial">Trial</option>
      <option value="standard">Standard</option>
      <option value="pro">Pro</option>
      <option value="enterprise">Enterprise</option>
    </select>
    <select id="statusFilter">
      <option value="">All Statuses</option>
      <option value="trial">Trial</option>
      <option value="active">Active</option>
      <option value="grace">Grace</option>
      <option value="suspended">Suspended</option>
      <option value="expired">Expired</option>
    </select>
    <button type="button" class="soft" id="searchBtn">Filter</button>
  </div>

  <div class="tablewrap">
    <table>
      <thead>
        <tr>
          <th>Agency</th>
          <th>Plan</th>
          <th>Seats Used</th>
          <th>Utilisation</th>
          <th>License Period</th>
          <th>Status</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody id="licensesBody">
        <tr><td colspan="7" class="muted">Loading...</td></tr>
      </tbody>
    </table>
  </div>

  <div id="pagination"></div>
</section>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
<script>
(function () {
  var searchInput = document.getElementById('searchInput');
  var planFilter = document.getElementById('planFilter');
  var statusFilter = document.getElementById('statusFilter');

  function loadLicenses(page) {
    var p = page || 1;
    var query = 'superadmin/licenses?page=' + p + '&per_page=10';
    if (searchInput.value.trim() !== '') query += '&search=' + encodeURIComponent(searchInput.value.trim());
    if (planFilter.value !== '') query += '&plan_name=' + encodeURIComponent(planFilter.value);
    if (statusFilter.value !== '') query += '&subscription_status=' + encodeURIComponent(statusFilter.value);

    var tbody = document.getElementById('licensesBody');
    tbody.innerHTML = '<tr><td colspan="7" class="muted">Loading...</td></tr>';

    VaahanApi.get(query).then(function (res) {
      if (!res.ok) {
        tbody.innerHTML = '<tr><td colspan="7" class="empty">' + Vaahan.esc(res.message || 'Failed to load') + '</td></tr>';
        return;
      }
      var list = Array.isArray(res.data) ? res.data : [];
      if (list.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" class="empty">No matching licenses found.</td></tr>';
        Vaahan.renderPagination('#pagination', null, loadLicenses);
        return;
      }

      tbody.innerHTML = list.map(function (row) {
        var maxD = Math.max(1, Number(row.max_drivers) || 1);
        var usedD = Number(row.driver_count) || 0;
        var pct = Math.min(100, Math.round((usedD / maxD) * 100));
        return '<tr>' +
          '<td><strong>' + Vaahan.esc(row.name) + '</strong><div class="tiny">' + Vaahan.esc(row.owner_name || '') + '</div></td>' +
          '<td>' + Vaahan.esc(row.plan_name) + '</td>' +
          '<td>' + usedD + ' / ' + maxD + '</td>' +
          '<td style="min-width:120px"><div class="progress"><i style="width:' + pct + '%"></i></div><div class="tiny">' + pct + '% used</div></td>' +
          '<td>' + Vaahan.formatDate(row.license_start_date) + ' → ' + Vaahan.formatDate(row.license_end_date) + '</td>' +
          '<td>' + Vaahan.pill(row.subscription_status) + '</td>' +
          '<td><a class="btn soft small" href="edit.php?id=' + row.id + '">Configure</a></td>' +
        '</tr>';
      }).join('');

      Vaahan.renderPagination('#pagination', res.meta, loadLicenses);
    });
  }

  document.getElementById('searchBtn').addEventListener('click', function () { loadLicenses(1); });
  jQuery('#planFilter, #statusFilter').on('change', function () { loadLicenses(1); });
  searchInput.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') loadLicenses(1);
  });

  loadLicenses(1);
})();
</script>

