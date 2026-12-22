USE vehicle_agency;

INSERT IGNORE INTO permissions (code) VALUES
  ('trips.view'),
  ('trips.manage');

INSERT IGNORE INTO role_permissions
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.code = 'admin' AND p.code IN ('trips.view', 'trips.manage');

ALTER TABLE trips
  ADD COLUMN last_lat DECIMAL(10,7) NULL AFTER actual_distance_km,
  ADD COLUMN last_lng DECIMAL(10,7) NULL AFTER last_lat,
  ADD COLUMN last_location_at DATETIME NULL AFTER last_lng,
  ADD COLUMN cancel_reason VARCHAR(500) NULL AFTER cancelled_at,
  ADD COLUMN completion_notes VARCHAR(500) NULL AFTER cancel_reason;

CREATE TABLE trip_status_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trip_id INT UNSIGNED NOT NULL,
  status VARCHAR(40) NOT NULL,
  notes VARCHAR(500) NULL,
  lat DECIMAL(10,7) NULL,
  lng DECIMAL(10,7) NULL,
  actor_id INT UNSIGNED NOT NULL,
  recorded_at DATETIME NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_trip_status_logs_trip (trip_id, recorded_at),
  FOREIGN KEY (trip_id) REFERENCES trips(id)
) ENGINE=InnoDB;

CREATE TABLE trip_locations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trip_id INT UNSIGNED NOT NULL,
  lat DECIMAL(10,7) NOT NULL,
  lng DECIMAL(10,7) NOT NULL,
  accuracy DECIMAL(8,2) NULL,
  speed DECIMAL(8,2) NULL,
  heading DECIMAL(6,2) NULL,
  recorded_at DATETIME NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_trip_locations_trip_time (trip_id, recorded_at),
  FOREIGN KEY (trip_id) REFERENCES trips(id)
) ENGINE=InnoDB;

