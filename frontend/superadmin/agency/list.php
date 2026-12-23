<?php
$base   = '../../../';
$title  = 'Agencies';
$portal = 'superadmin';
$active = 'organizations';
include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
include __DIR__ . '/../../includes/topbar.php';
?>
<div class="pageintro between">
  <div>
    <div class="eyebrow">INFIPRE SAAS</div>
    <h2>Agencies</h2>
  </div>
  <a class="btn primary" href="new.php">+ New Agency</a>
</div>

<section class="card">
  <div class="filterbar">
    <input type="search" id="searchInput" placeholder="Search agency, owner, mobile, email...">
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
          <th>ID</th>
          <th>Agency</th>
          <th>Owner</th>
          <th>Plan</th>
          <th>License Period</th>
          <th>Drivers</th>
          <th>Status</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody id="orgsBody">
        <tr><td colspan="8" class="muted">Loading...</td></tr>
      </tbody>
    </table>
  </div>

  <div id="pagination"></div>
</section>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
<script>
(function () {
  var currentPage = 1;
  var searchInput = document.getElementById('searchInput');
  var statusFilter = document.getElementById('statusFilter');

  function loadAgencies(page) {
    currentPage = page || 1;
    var query = 'superadmin/agencies?page=' + currentPage + '&per_page=10';
    if (searchInput.value.trim() !== '') {
      query += '&search=' + encodeURIComponent(searchInput.value.trim());
    }
    if (statusFilter.value !== '') {
      query += '&subscription_status=' + encodeURIComponent(statusFilter.value);
    }

    var tbody = document.getElementById('orgsBody');
    tbody.innerHTML = '<tr><td colspan="8" class="muted">Loading...</td></tr>';

    VaahanApi.get(query).then(function (res) {
      if (!res.ok) {
        tbody.innerHTML = '<tr><td colspan="8" class="empty">' + Vaahan.esc(res.message || 'Failed to load') + '</td></tr>';
        return;
      }
      var list = Array.isArray(res.data) ? res.data : [];
      if (list.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="empty">No matching agencies found.</td></tr>';
        Vaahan.renderPagination('#pagination', null, loadAgencies);
        return;
      }

      tbody.innerHTML = list.map(function (org) {
        return '<tr>' +
          '<td>#' + org.id + '</td>' +
          '<td><strong>' + Vaahan.esc(org.name) + '</strong></td>' +
          '<td>' + Vaahan.esc(org.owner_name || '-') + '<div class="tiny">' + Vaahan.esc(org.owner_mobile || '') + '</div></td>' +
          '<td>' + Vaahan.esc(org.plan_name) + '</td>' +
          '<td>' + Vaahan.formatDate(org.license_start_date) + ' → ' + Vaahan.formatDate(org.license_end_date) + '</td>' +
          '<td>' + org.driver_count + ' / ' + org.max_drivers + '</td>' +
          '<td>' + Vaahan.pill(org.subscription_status) + '</td>' +
          '<td><a class="btn soft small" href="view.php?id=' + org.id + '">View</a> <a class="btn outline small" href="edit.php?id=' + org.id + '">Edit</a></td>' +
        '</tr>';
      }).join('');

      Vaahan.renderPagination('#pagination', res.meta, loadAgencies);
    });
  }

  document.getElementById('searchBtn').addEventListener('click', function () { loadAgencies(1); });
  jQuery('#statusFilter').on('change', function () { loadAgencies(1); });
  searchInput.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') loadAgencies(1);
  });

  loadAgencies(1);
})();
</script>
