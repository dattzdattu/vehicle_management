USE vehicle_agency;

INSERT IGNORE INTO permissions (code) VALUES
  ('bookings.view'),
  ('bookings.manage'),
  ('bookings.discount_override');

INSERT IGNORE INTO role_permissions
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.code = 'admin' AND p.code IN ('bookings.view', 'bookings.manage');

CREATE TABLE bookings (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  booking_number VARCHAR(40) NOT NULL UNIQUE,
  customer_id INT UNSIGNED NOT NULL,
  contact_id INT UNSIGNED NULL,
  booking_source VARCHAR(30) NOT NULL DEFAULT 'phone',
  trip_type_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'Confirmed',
  pickup_datetime DATETIME NOT NULL,
  return_datetime DATETIME NULL,
  package_hours DECIMAL(6,2) NULL,
  package_km DECIMAL(8,2) NULL,
  pickup_address VARCHAR(500) NOT NULL,
  pickup_lat DECIMAL(10,7) NULL,
  pickup_lng DECIMAL(10,7) NULL,
  destination_address VARCHAR(500) NOT NULL,
  destination_lat DECIMAL(10,7) NULL,
  destination_lng DECIMAL(10,7) NULL,
  flight_train_number VARCHAR(60) NULL,
  passenger_count INT UNSIGNED NOT NULL DEFAULT 1,
  luggage_details VARCHAR(255) NULL,
  special_requirements TEXT NULL,
  customer_instructions TEXT NULL,
  emergency_contact VARCHAR(30) NULL,
  estimated_distance_km DECIMAL(10,2) NOT NULL DEFAULT 0,
  estimated_duration_min INT UNSIGNED NOT NULL DEFAULT 0,
  estimated_fare DECIMAL(10,2) NOT NULL DEFAULT 0,
  discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  final_quoted_fare DECIMAL(10,2) NOT NULL DEFAULT 0,
  confirmed_at DATETIME NULL,
  confirmed_by INT UNSIGNED NULL,
  cancelled_at DATETIME NULL,
  cancelled_by INT UNSIGNED NULL,
  cancellation_reason_id INT UNSIGNED NULL,
  cancellation_notes TEXT NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  KEY idx_bookings_status (status, pickup_datetime),
  KEY idx_bookings_customer (customer_id),
  FOREIGN KEY (customer_id) REFERENCES customers(id),
  FOREIGN KEY (contact_id) REFERENCES customer_contacts(id),
  FOREIGN KEY (trip_type_id) REFERENCES trip_types(id),
  FOREIGN KEY (category_id) REFERENCES vehicle_categories(id),
  FOREIGN KEY (cancellation_reason_id) REFERENCES cancellation_reasons(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE booking_stops (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL,
  stop_order INT UNSIGNED NOT NULL,
  stop_address VARCHAR(500) NOT NULL,
  lat DECIMAL(10,7) NULL,
  lng DECIMAL(10,7) NULL,
  notes VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  KEY idx_booking_stops_booking (booking_id, stop_order),
  FOREIGN KEY (booking_id) REFERENCES bookings(id)
) ENGINE=InnoDB;

CREATE TABLE booking_fare_breakdown (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL,
  pricing_rule_id INT UNSIGNED NOT NULL,
  rule_snapshot_json TEXT NOT NULL,
  distance_km DECIMAL(10,2) NOT NULL DEFAULT 0,
  duration_min INT UNSIGNED NOT NULL DEFAULT 0,
  distance_source VARCHAR(30) NOT NULL DEFAULT 'manual',
  base_fare DECIMAL(10,2) NOT NULL DEFAULT 0,
  included_km DECIMAL(10,2) NOT NULL DEFAULT 0,
  extra_km DECIMAL(10,2) NOT NULL DEFAULT 0,
  extra_km_charge DECIMAL(10,2) NOT NULL DEFAULT 0,
  hourly_charge DECIMAL(10,2) NOT NULL DEFAULT 0,
  driver_allowance DECIMAL(10,2) NOT NULL DEFAULT 0,
  night_surcharge DECIMAL(10,2) NOT NULL DEFAULT 0,
  hill_surcharge DECIMAL(10,2) NOT NULL DEFAULT 0,
  extra_stop_charge DECIMAL(10,2) NOT NULL DEFAULT 0,
  waiting_charge DECIMAL(10,2) NOT NULL DEFAULT 0,
  toll_parking_assumption DECIMAL(10,2) NOT NULL DEFAULT 0,
  subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
  minimum_fare_applied TINYINT(1) NOT NULL DEFAULT 0,
  discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  discount_reason VARCHAR(255) NULL,
  tax_percent DECIMAL(10,2) NOT NULL DEFAULT 0,
  tax_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  total_fare DECIMAL(10,2) NOT NULL DEFAULT 0,
  created_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_fare_booking (booking_id),
  FOREIGN KEY (booking_id) REFERENCES bookings(id),
  FOREIGN KEY (pricing_rule_id) REFERENCES pricing_rules(id)
) ENGINE=InnoDB;

CREATE TABLE booking_attachments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NULL,
  file_name VARCHAR(255) NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  mime_type VARCHAR(100) NOT NULL,
  uploaded_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  KEY idx_booking_attachments (booking_id),
  FOREIGN KEY (booking_id) REFERENCES bookings(id)
) ENGINE=InnoDB;

