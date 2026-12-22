USE vehicle_agency;

CREATE TABLE trip_types (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL
) ENGINE=InnoDB;

CREATE TABLE expense_categories (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL
) ENGINE=InnoDB;

CREATE TABLE payment_modes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL
) ENGINE=InnoDB;

CREATE TABLE cancellation_reasons (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL
) ENGINE=InnoDB;

CREATE TABLE system_settings (setting_key VARCHAR(80) NOT NULL PRIMARY KEY, setting_value VARCHAR(500) NOT NULL DEFAULT '') ENGINE=InnoDB;

INSERT INTO system_settings VALUES ('company_name',''), ('company_address',''), ('company_gstin',''), ('currency','INR'),
 ('timezone','Asia/Kolkata'), ('financial_year_start','04-01'), ('invoice_prefix','INV'), ('booking_prefix','BKG'),
 ('gps_interval_seconds','30'), ('gps_stale_minutes','5'), ('location_retention_days','90'), ('turnaround_buffer_minutes','30');
INSERT INTO trip_types (name) VALUES ('One Way'), ('Round Trip'), ('Local / Hourly Rental'), ('Airport Transfer'), ('Multi-stop / Custom');
INSERT INTO payment_modes (name) VALUES ('Cash'), ('UPI'), ('Bank Transfer'), ('Card'), ('Cheque'), ('Other');
INSERT INTO expense_categories (name) VALUES ('Toll'), ('Parking'), ('Fuel'), ('Food / Allowance'), ('Other');
