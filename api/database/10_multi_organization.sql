USE vehicle_agency;

CREATE TABLE organizations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  status TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL
) ENGINE=InnoDB;

INSERT INTO organizations (id, name, status) VALUES (1, 'Default Agency', 1);

-- Auth & audit
ALTER TABLE users
  ADD COLUMN organization_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  ADD KEY idx_users_org (organization_id),
  ADD CONSTRAINT fk_users_org FOREIGN KEY (organization_id) REFERENCES organizations(id);

ALTER TABLE audit_logs
  ADD COLUMN organization_id INT UNSIGNED NULL AFTER id,
  ADD KEY idx_audit_org (organization_id);

-- Settings & Lookups
ALTER TABLE system_settings
  ADD COLUMN organization_id INT UNSIGNED NOT NULL DEFAULT 1 FIRST,
  DROP PRIMARY KEY,
  ADD PRIMARY KEY (organization_id, setting_key),
  ADD CONSTRAINT fk_settings_org FOREIGN KEY (organization_id) REFERENCES organizations(id);

ALTER TABLE trip_types
  ADD COLUMN organization_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  DROP INDEX name,
  ADD UNIQUE KEY uq_trip_types_org_name (organization_id, name),
  ADD CONSTRAINT fk_trip_types_org FOREIGN KEY (organization_id) REFERENCES organizations(id);

ALTER TABLE expense_categories
  ADD COLUMN organization_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  DROP INDEX name,
  ADD UNIQUE KEY uq_expense_categories_org_name (organization_id, name),
  ADD CONSTRAINT fk_expense_categories_org FOREIGN KEY (organization_id) REFERENCES organizations(id);

ALTER TABLE payment_modes
  ADD COLUMN organization_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  DROP INDEX name,
  ADD UNIQUE KEY uq_payment_modes_org_name (organization_id, name),
  ADD CONSTRAINT fk_payment_modes_org FOREIGN KEY (organization_id) REFERENCES organizations(id);

ALTER TABLE cancellation_reasons
  ADD COLUMN organization_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  DROP INDEX name,
  ADD UNIQUE KEY uq_cancellation_reasons_org_name (organization_id, name),
  ADD CONSTRAINT fk_cancellation_reasons_org FOREIGN KEY (organization_id) REFERENCES organizations(id);

-- Customers
ALTER TABLE customers
  ADD COLUMN organization_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  ADD KEY idx_customers_org (organization_id),
  ADD CONSTRAINT fk_customers_org FOREIGN KEY (organization_id) REFERENCES organizations(id);

-- Vehicles
ALTER TABLE vehicle_categories
  ADD COLUMN organization_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  DROP INDEX name,
  ADD UNIQUE KEY uq_vehicle_categories_org_name (organization_id, name),
  ADD CONSTRAINT fk_vehicle_categories_org FOREIGN KEY (organization_id) REFERENCES organizations(id);

ALTER TABLE vehicles
  ADD COLUMN organization_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  DROP INDEX registration_number,
  ADD UNIQUE KEY uq_vehicles_org_reg (organization_id, registration_number),
  ADD KEY idx_vehicles_org (organization_id),
  ADD CONSTRAINT fk_vehicles_org FOREIGN KEY (organization_id) REFERENCES organizations(id);

-- Drivers
ALTER TABLE drivers
  ADD COLUMN organization_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  DROP INDEX mobile,
  DROP INDEX licence_number,
  ADD UNIQUE KEY uq_drivers_org_mobile (organization_id, mobile),
  ADD UNIQUE KEY uq_drivers_org_licence (organization_id, licence_number),
  ADD KEY idx_drivers_org (organization_id),
  ADD CONSTRAINT fk_drivers_org FOREIGN KEY (organization_id) REFERENCES organizations(id);

-- Pricing
ALTER TABLE pricing_rules
  ADD COLUMN organization_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  ADD KEY idx_pricing_rules_org (organization_id),
  ADD CONSTRAINT fk_pricing_rules_org FOREIGN KEY (organization_id) REFERENCES organizations(id);

ALTER TABLE driver_payment_rules
  ADD COLUMN organization_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  ADD KEY idx_driver_pay_rules_org (organization_id),
  ADD CONSTRAINT fk_driver_pay_rules_org FOREIGN KEY (organization_id) REFERENCES organizations(id);

-- Bookings, Availability, Assignments, Trips
ALTER TABLE bookings
  ADD COLUMN organization_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  DROP INDEX booking_number,
  ADD UNIQUE KEY uq_bookings_org_num (organization_id, booking_number),
  ADD KEY idx_bookings_org (organization_id),
  ADD CONSTRAINT fk_bookings_org FOREIGN KEY (organization_id) REFERENCES organizations(id);

ALTER TABLE driver_unavailability
  ADD COLUMN organization_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  ADD KEY idx_driver_unavail_org (organization_id),
  ADD CONSTRAINT fk_driver_unavail_org FOREIGN KEY (organization_id) REFERENCES organizations(id);

ALTER TABLE vehicle_unavailability
  ADD COLUMN organization_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  ADD KEY idx_vehicle_unavail_org (organization_id),
  ADD CONSTRAINT fk_vehicle_unavail_org FOREIGN KEY (organization_id) REFERENCES organizations(id);

ALTER TABLE assignments
  ADD COLUMN organization_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  ADD KEY idx_assignments_org (organization_id),
  ADD CONSTRAINT fk_assignments_org FOREIGN KEY (organization_id) REFERENCES organizations(id);

ALTER TABLE trips
  ADD COLUMN organization_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  ADD KEY idx_trips_org (organization_id),
  ADD CONSTRAINT fk_trips_org FOREIGN KEY (organization_id) REFERENCES organizations(id);

