<?php if (empty($public)): ?>
  <nav aria-label="Primary navigation">
    <?php if (($portal ?? 'agency') === 'superadmin'): ?>
      <a href="<?= $base ?>frontend/superadmin/dashboard/index.php" class="<?= $active === 'dashboard' ? 'active' : '' ?>">Overview</a>
      <a href="<?= $base ?>frontend/superadmin/agency/list.php" class="<?= $active === 'organizations' || $active === 'agency' ? 'active' : '' ?>">Agencies</a>
      <a href="<?= $base ?>frontend/superadmin/licenses/list.php" class="<?= $active === 'licenses' ? 'active' : '' ?>">Licenses</a>
      <a href="<?= $base ?>frontend/superadmin/subscriptions/list.php" class="<?= $active === 'subscriptions' ? 'active' : '' ?>">Subscriptions</a>
    <?php else: ?>
      <a href="<?= $base ?>frontend/modules/dashboard/index.php" class="<?= $active === 'dashboard' ? 'active' : '' ?>">Dashboard</a>
      <a href="<?= $base ?>frontend/modules/bookings/list.php" class="<?= $active === 'bookings' ? 'active' : '' ?>">Bookings</a>
      <a href="<?= $base ?>frontend/modules/customers/list.php" class="<?= $active === 'customers' ? 'active' : '' ?>">Customers</a>
      <a href="<?= $base ?>frontend/modules/drivers/list.php" class="<?= $active === 'drivers' ? 'active' : '' ?>">Drivers</a>
      <a href="<?= $base ?>frontend/modules/vehicles/list.php" class="<?= $active === 'vehicles' ? 'active' : '' ?>">Vehicles</a>
      <a href="<?= $base ?>frontend/modules/trips/tracking.php" class="<?= $active === 'tracking' ? 'active' : '' ?>">Live Tracking</a>
      <a href="<?= $base ?>frontend/modules/trips/list.php" class="<?= $active === 'trips' ? 'active' : '' ?>">Trips</a>
      <a href="<?= $base ?>frontend/modules/reports/bookings.php" class="<?= $active === 'reports' ? 'active' : '' ?>">Reports</a>
      <a href="<?= $base ?>frontend/modules/users/list.php" class="<?= $active === 'users' ? 'active' : '' ?>">Users</a>
      <a href="<?= $base ?>frontend/modules/settings/index.php" class="<?= $active === 'settings' ? 'active' : '' ?>">Settings</a>
    <?php endif; ?>
  </nav>
<?php endif; ?>

