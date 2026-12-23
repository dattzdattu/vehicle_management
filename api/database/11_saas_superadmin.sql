USE vehicle_agency;

INSERT IGNORE INTO roles (code, name) VALUES ('saas_admin', 'Infipre SaaS Admin');

-- Grant all agency permissions to the Head Driver ('admin') role
INSERT IGNORE INTO role_permissions
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.code = 'admin'
  AND p.code IN (
    'users.manage', 'settings.manage', 'masters.view', 'masters.manage',
    'bookings.view', 'bookings.manage', 'availability.view', 'availability.manage',
    'assignments.manage', 'trips.view', 'trips.manage', 'customers.override_duplicate'
  );

-- Allow saas_admin users to have organization_id = NULL
ALTER TABLE users
  MODIFY COLUMN organization_id INT UNSIGNED NULL;

-- Extend organizations with licensing & subscription fields
ALTER TABLE organizations
  ADD COLUMN plan_name VARCHAR(60) NOT NULL DEFAULT 'standard' AFTER name,
  ADD COLUMN license_start_date DATE NULL AFTER plan_name,
  ADD COLUMN license_end_date DATE NULL AFTER license_start_date,
  ADD COLUMN max_drivers INT UNSIGNED NOT NULL DEFAULT 10 AFTER license_end_date,
  ADD COLUMN subscription_status VARCHAR(20) NOT NULL DEFAULT 'active' AFTER max_drivers,
  ADD COLUMN owner_name VARCHAR(150) NULL AFTER subscription_status,
  ADD COLUMN owner_mobile VARCHAR(20) NULL AFTER owner_name,
  ADD COLUMN owner_email VARCHAR(150) NULL AFTER owner_mobile,
  ADD COLUMN notes TEXT NULL AFTER owner_email;

-- Manual subscription / renewal records (collection happens outside the app)
CREATE TABLE saas_subscriptions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  organization_id INT UNSIGNED NOT NULL,
  plan_name VARCHAR(60) NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  payment_mode VARCHAR(40) NULL,
  reference_number VARCHAR(100) NULL,
  notes VARCHAR(500) NULL,
  recorded_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_saas_sub_org (organization_id),
  FOREIGN KEY (organization_id) REFERENCES organizations(id),
  FOREIGN KEY (recorded_by) REFERENCES users(id)
) ENGINE=InnoDB;

