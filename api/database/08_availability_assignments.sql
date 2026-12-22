USE vehicle_agency;

INSERT IGNORE INTO permissions (code) VALUES
  ('availability.view'),
  ('availability.manage'),
  ('assignments.manage');

INSERT IGNORE INTO role_permissions
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.code = 'admin' AND p.code IN ('availability.view', 'availability.manage', 'assignments.manage');

CREATE TABLE driver_unavailability (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  driver_id INT UNSIGNED NOT NULL,
  type VARCHAR(20) NOT NULL DEFAULT 'unavailable',
  start_datetime DATETIME NOT NULL,
  end_datetime DATETIME NOT NULL,
  reason VARCHAR(255) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'approved',
  requested_by INT UNSIGNED NULL,
  approved_by INT UNSIGNED NULL,
  approved_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  KEY idx_driver_unavail_window (driver_id, status, start_datetime, end_datetime),
  FOREIGN KEY (driver_id) REFERENCES drivers(id)
) ENGINE=InnoDB;

CREATE TABLE vehicle_unavailability (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  vehicle_id INT UNSIGNED NOT NULL,
  type VARCHAR(20) NOT NULL DEFAULT 'maintenance',
  start_datetime DATETIME NOT NULL,
  end_datetime DATETIME NOT NULL,
  reason VARCHAR(255) NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  KEY idx_vehicle_unavail_window (vehicle_id, start_datetime, end_datetime),
  FOREIGN KEY (vehicle_id) REFERENCES vehicles(id)
) ENGINE=InnoDB;

CREATE TABLE assignments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL,
  driver_id INT UNSIGNED NOT NULL,
  vehicle_id INT UNSIGNED NOT NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'Pending',
  window_start DATETIME NOT NULL,
  window_end DATETIME NOT NULL,
  driver_payment_rule_id INT UNSIGNED NULL,
  driver_fixed_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  payment_rule_snapshot_json TEXT NULL,
  assigned_by INT UNSIGNED NOT NULL,
  assigned_at DATETIME NOT NULL,
  responded_at DATETIME NULL,
  rejection_reason VARCHAR(500) NULL,
  cancelled_by INT UNSIGNED NULL,
  cancelled_at DATETIME NULL,
  cancel_reason VARCHAR(500) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_assign_booking (booking_id, status),
  KEY idx_assign_driver_window (driver_id, status, window_start, window_end),
  KEY idx_assign_vehicle_window (vehicle_id, status, window_start, window_end),
  FOREIGN KEY (booking_id) REFERENCES bookings(id),
  FOREIGN KEY (driver_id) REFERENCES drivers(id),
  FOREIGN KEY (vehicle_id) REFERENCES vehicles(id),
  FOREIGN KEY (driver_payment_rule_id) REFERENCES driver_payment_rules(id)
) ENGINE=InnoDB;

CREATE TABLE trips (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL,
  assignment_id INT UNSIGNED NOT NULL UNIQUE,
  driver_id INT UNSIGNED NOT NULL,
  vehicle_id INT UNSIGNED NOT NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'Assigned',
  start_odometer INT UNSIGNED NULL,
  end_odometer INT UNSIGNED NULL,
  actual_distance_km DECIMAL(10,2) NULL,
  started_at DATETIME NULL,
  completed_at DATETIME NULL,
  cancelled_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_trips_driver_status (driver_id, status),
  FOREIGN KEY (booking_id) REFERENCES bookings(id),
  FOREIGN KEY (assignment_id) REFERENCES assignments(id),
  FOREIGN KEY (driver_id) REFERENCES drivers(id),
  FOREIGN KEY (vehicle_id) REFERENCES vehicles(id)
) ENGINE=InnoDB;

