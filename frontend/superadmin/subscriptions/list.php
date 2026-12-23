<?php
$base   = '../../../';
$title  = 'Subscriptions';
$portal = 'superadmin';
$active = 'subscriptions';
include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
include __DIR__ . '/../../includes/topbar.php';
?>
<div class="pageintro between">
  <div>
    <div class="eyebrow">INFIPRE SAAS</div>
    <h2>Subscriptions &amp; Renewals</h2>
  </div>
  <a class="btn primary" href="new.php">+ Record Subscription</a>
</div>

<section class="card">
  <div class="filterbar">
    <input type="search" id="searchInput" placeholder="Search agency, reference, payment mode...">
    <select id="planFilter">
      <option value="">All Plans</option>
      <option value="trial">Trial</option>
      <option value="standard">Standard</option>
      <option value="pro">Pro</option>
      <option value="enterprise">Enterprise</option>
    </select>
    <button type="button" class="soft" id="searchBtn">Filter</button>
  </div>

  <div class="tablewrap">
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Agency</th>
          <th>Plan</th>
          <th>Period</th>
          <th>Amount</th>
          <th>Mode / Reference</th>
          <th>Recorded On</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody id="subsBody">
        <tr><td colspan="8" class="muted">Loading...</td></tr>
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

  function loadSubscriptions(page) {
    var p = page || 1;
    var query = 'superadmin/subscriptions?page=' + p + '&per_page=10';
    if (searchInput.value.trim() !== '') {
      query += '&search=' + encodeURIComponent(searchInput.value.trim());
    }
    if (planFilter.value !== '') {
      query += '&plan_name=' + encodeURIComponent(planFilter.value);
    }

    var tbody = document.getElementById('subsBody');
    tbody.innerHTML = '<tr><td colspan="8" class="muted">Loading...</td></tr>';

    VaahanApi.get(query).then(function (res) {
      if (!res.ok) {
        tbody.innerHTML = '<tr><td colspan="8" class="empty">' + Vaahan.esc(res.message || 'Failed to load') + '</td></tr>';
        return;
      }
      var list = Array.isArray(res.data) ? res.data : [];
      if (list.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="empty">No subscription records found.</td></tr>';
        Vaahan.renderPagination('#pagination', null, loadSubscriptions);
        return;
      }

      tbody.innerHTML = list.map(function (s) {
        return '<tr>' +
          '<td>#' + s.id + '</td>' +
          '<td><strong>' + Vaahan.esc(s.organization_name) + '</strong><div>' + Vaahan.pill(s.subscription_status) + '</div></td>' +
          '<td>' + Vaahan.esc(s.plan_name) + '</td>' +
          '<td>' + Vaahan.formatDate(s.start_date) + ' → ' + Vaahan.formatDate(s.end_date) + '</td>' +
          '<td>₹' + Vaahan.esc(s.amount) + '</td>' +
          '<td>' + Vaahan.esc(s.payment_mode || '-') + '<div class="tiny">' + Vaahan.esc(s.reference_number || '') + '</div></td>' +
          '<td>' + Vaahan.formatDate(s.created_at) + '</td>' +
          '<td><a class="btn soft small" href="../agency/view.php?id=' + s.organization_id + '">View Agency</a></td>' +
        '</tr>';
      }).join('');

      Vaahan.renderPagination('#pagination', res.meta, loadSubscriptions);
    });
  }

  document.getElementById('searchBtn').addEventListener('click', function () { loadSubscriptions(1); });
  jQuery('#planFilter').on('change', function () { loadSubscriptions(1); });
  searchInput.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') loadSubscriptions(1);
  });

  loadSubscriptions(1);
})();
</script>

