-- =============================================================================
-- ePalmHaul
-- Web-Based Palm Harvest Hauling and Logistics Management System
-- Kenram Palm Oil Industry Incorporation (KPII)
--
-- Stack: MySQL + plain PHP (mysqli) + jQuery + Bootstrap. No framework, no ORM.
-- Import in phpMyAdmin, or: mysql -u root < database/epalmhaul.sql
--
-- Design
-- ------
-- One login table (users) with role: admin, farmer, driver, weighbridge.
-- Farmers and drivers keep a profile row (1:1 with users) for farm and
-- availability data. Trucks are vehicles, not user accounts.
--
-- Flow
--   1. Farmer submits hauling_requests.
--   2. Admin approves and creates one hauling_schedules row, assigning a
--      driver and a truck. driver_schedules and truck_schedules record that
--      assignment so driver and truck calendars can be listed on their own.
--   3. A deliveries row tracks the trip (dispatch, ETA, arrival, status).
--   4. tracking stores every status change (Scheduled, In Transit, Arrived,
--      Delivered, Completed, Cancelled).
--   5. Weighbridge operator confirms arrival, then encodes scale_tickets.
--      payment_computations stores the peso breakdown for that ticket.
--   6. harvest_cycles stores last harvest and the next date (last + cycle days,
--      default 20) so farmers can see the next cycle.
--   7. notifications is the inbox for new requests, schedules, conflicts,
--      next-harvest reminders, and scale-ticket results.
--
-- Money is calculated in PHP and saved. Rates live in system_settings and
-- grade_rates so a later price change does not rewrite old tickets.
--
-- Haulage deduction (applied in PHP, then stored):
--   delivery_tons = net_weight_kg / 1000
--   haulage_deduction = delivery_tons * distance_km * haulage_rate_per_ton_per_km
--   gross_payment = net_weight_kg * ffb_price_per_kg
--   total_incentives = loyalty_bonus + quality_bonus
--   total_deductions = haulage_deduction
--   net_payable = gross_payment + total_incentives - total_deductions
--
-- The system records the payable amount only. It does not pay the farmer.
--
-- Thesis data-dictionary types that cannot store the real values were corrected:
--   driver contact is VARCHAR, not INT
--   weights, tons, distance, and money are DECIMAL, not INT/VARCHAR/DATETIME
--   driver availability is available | assigned | unavailable | inactive
--   truck availability is available | assigned | under_maintenance
-- =============================================================================

CREATE DATABASE IF NOT EXISTS epalmhaul
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE epalmhaul;

-- -----------------------------------------------------------------------------
-- Accounts
-- -----------------------------------------------------------------------------

CREATE TABLE users (
  user_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name    VARCHAR(100) NOT NULL,
  email        VARCHAR(100) NOT NULL,
  password     VARCHAR(255) NOT NULL,
  role         ENUM('admin', 'farmer', 'driver', 'weighbridge') NOT NULL,
  contact_no   VARCHAR(20)  NOT NULL,
  account_status ENUM('pending', 'active', 'inactive') NOT NULL DEFAULT 'pending',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB;

CREATE TABLE farmers (
  farmer_id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id            INT UNSIGNED NOT NULL,
  fullname           VARCHAR(100) NOT NULL,
  contact_no         VARCHAR(20)  NOT NULL,
  status             ENUM('active', 'inactive', 'pending') NOT NULL DEFAULT 'pending',
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (farmer_id),
  UNIQUE KEY uq_farmers_user (user_id),
  CONSTRAINT fk_farmers_user FOREIGN KEY (user_id) REFERENCES users (user_id)
) ENGINE=InnoDB;

CREATE TABLE farms (
  farm_id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  farmer_id          INT UNSIGNED NOT NULL,
  farm_name          VARCHAR(100) NOT NULL,
  farm_location      VARCHAR(150) NOT NULL,
  distance_to_mill   DECIMAL(8,2) NOT NULL COMMENT 'Kilometers from this farm to the mill',
  estimated_tons     DECIMAL(8,2) NOT NULL COMMENT 'Typical harvest volume in tons',
  last_harvest_date  DATE NULL,
  status             ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (farm_id),
  UNIQUE KEY uq_farm_name (farmer_id, farm_name),
  KEY idx_farms_farmer (farmer_id, status),
  CONSTRAINT fk_farms_farmer FOREIGN KEY (farmer_id) REFERENCES farmers (farmer_id)
) ENGINE=InnoDB;

CREATE TABLE drivers (
  driver_id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id              INT UNSIGNED NOT NULL,
  fullname             VARCHAR(100) NOT NULL,
  contact_no           VARCHAR(20)  NOT NULL,
  availability_status  ENUM('available', 'assigned', 'unavailable', 'inactive') NOT NULL DEFAULT 'available',
  total_monthly_trips  INT UNSIGNED NOT NULL DEFAULT 0,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (driver_id),
  UNIQUE KEY uq_drivers_user (user_id),
  CONSTRAINT fk_drivers_user FOREIGN KEY (user_id) REFERENCES users (user_id)
) ENGINE=InnoDB;

-- -----------------------------------------------------------------------------
-- Trucks
-- -----------------------------------------------------------------------------

CREATE TABLE trucks (
  truck_id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  plate_number         VARCHAR(20)  NOT NULL,
  truck_type           VARCHAR(50)  NOT NULL,
  capacity_tons        DECIMAL(8,2) NOT NULL,
  last_maintenance     DATE NULL,
  total_trips          INT UNSIGNED NOT NULL DEFAULT 0,
  availability_status  ENUM('available', 'assigned', 'under_maintenance') NOT NULL DEFAULT 'available',
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (truck_id),
  UNIQUE KEY uq_trucks_plate (plate_number)
) ENGINE=InnoDB;

CREATE TABLE truck_maintenance (
  maintenance_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  truck_id        INT UNSIGNED NOT NULL,
  maintenance_date DATE NOT NULL,
  description     VARCHAR(255) NOT NULL,
  recorded_by     INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (maintenance_id),
  KEY idx_maintenance_truck (truck_id, maintenance_date),
  CONSTRAINT fk_maintenance_truck FOREIGN KEY (truck_id) REFERENCES trucks (truck_id),
  CONSTRAINT fk_maintenance_user FOREIGN KEY (recorded_by) REFERENCES users (user_id)
) ENGINE=InnoDB;

-- -----------------------------------------------------------------------------
-- Requests, schedules, harvest cycle
-- -----------------------------------------------------------------------------

CREATE TABLE hauling_requests (
  request_id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  farmer_id             INT UNSIGNED NOT NULL,
  farm_id               INT UNSIGNED NOT NULL,
  preferred_date        DATE NOT NULL,
  preferred_time        TIME NOT NULL,
  farm_location         VARCHAR(150) NOT NULL,
  estimated_ffb_weight  DECIMAL(8,2) NOT NULL COMMENT 'Estimated FFB weight in tons',
  requested_truck_type  VARCHAR(50)  NOT NULL,
  distance_to_mill      DECIMAL(8,2) NOT NULL COMMENT 'Kilometers',
  notes                 TEXT NULL,
  status                ENUM('pending', 'approved', 'rejected', 'scheduled', 'completed', 'cancelled') NOT NULL DEFAULT 'pending',
  reviewed_by           INT UNSIGNED NULL,
  review_remarks        VARCHAR(255) NULL,
  created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (request_id),
  KEY idx_requests_farmer (farmer_id, status),
  KEY idx_requests_farm (farm_id),
  KEY idx_requests_date (preferred_date),
  CONSTRAINT fk_requests_farmer FOREIGN KEY (farmer_id) REFERENCES farmers (farmer_id),
  CONSTRAINT fk_requests_farm FOREIGN KEY (farm_id) REFERENCES farms (farm_id),
  CONSTRAINT fk_requests_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (user_id)
) ENGINE=InnoDB;

CREATE TABLE hauling_schedules (
  schedule_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_id        INT UNSIGNED NOT NULL,
  farmer_id         INT UNSIGNED NOT NULL,
  farm_id           INT UNSIGNED NOT NULL,
  driver_id         INT UNSIGNED NOT NULL,
  truck_id          INT UNSIGNED NOT NULL,
  approval_date     DATE NOT NULL,
  harvest_date      DATE NOT NULL,
  hauling_date      DATE NOT NULL,
  hauling_time      TIME NOT NULL,
  farm_location     VARCHAR(150) NOT NULL,
  estimated_volume  DECIMAL(8,2) NOT NULL COMMENT 'Tons',
  distance_to_mill  DECIMAL(8,2) NOT NULL COMMENT 'Kilometers',
  delivery_instructions VARCHAR(255) NULL,
  status            ENUM('scheduled', 'in_transit', 'arrived', 'delivered', 'completed', 'cancelled') NOT NULL DEFAULT 'scheduled',
  conflict_remarks  TEXT NULL,
  assigned_by       INT UNSIGNED NULL,
  created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (schedule_id),
  UNIQUE KEY uq_schedule_request (request_id),
  KEY idx_schedule_driver_slot (driver_id, hauling_date, hauling_time),
  KEY idx_schedule_truck_slot (truck_id, hauling_date, hauling_time),
  KEY idx_schedule_farmer (farmer_id, hauling_date),
  KEY idx_schedule_farm (farm_id),
  CONSTRAINT fk_schedule_request FOREIGN KEY (request_id) REFERENCES hauling_requests (request_id),
  CONSTRAINT fk_schedule_farmer FOREIGN KEY (farmer_id) REFERENCES farmers (farmer_id),
  CONSTRAINT fk_schedule_farm FOREIGN KEY (farm_id) REFERENCES farms (farm_id),
  CONSTRAINT fk_schedule_driver FOREIGN KEY (driver_id) REFERENCES drivers (driver_id),
  CONSTRAINT fk_schedule_truck FOREIGN KEY (truck_id) REFERENCES trucks (truck_id),
  CONSTRAINT fk_schedule_admin FOREIGN KEY (assigned_by) REFERENCES users (user_id)
) ENGINE=InnoDB;

CREATE TABLE harvest_cycles (
  harvest_cycle_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  farmer_id          INT UNSIGNED NOT NULL,
  farm_id            INT UNSIGNED NOT NULL,
  schedule_id        INT UNSIGNED NULL,
  last_harvest_date  DATE NULL,
  next_harvest_date  DATE NULL,
  cycle_days         INT UNSIGNED NOT NULL DEFAULT 20,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (harvest_cycle_id),
  KEY idx_cycle_farmer (farmer_id, next_harvest_date),
  KEY idx_cycle_farm (farm_id, next_harvest_date),
  CONSTRAINT fk_cycle_farmer FOREIGN KEY (farmer_id) REFERENCES farmers (farmer_id),
  CONSTRAINT fk_cycle_farm FOREIGN KEY (farm_id) REFERENCES farms (farm_id),
  CONSTRAINT fk_cycle_schedule FOREIGN KEY (schedule_id) REFERENCES hauling_schedules (schedule_id)
) ENGINE=InnoDB;

CREATE TABLE driver_schedules (
  driver_schedule_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  driver_id              INT UNSIGNED NOT NULL,
  schedule_id            INT UNSIGNED NOT NULL,
  assignment_status      ENUM('assigned', 'completed', 'cancelled') NOT NULL DEFAULT 'assigned',
  assignment_status_date DATE NULL,
  trip_date              DATE NULL,
  created_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (driver_schedule_id),
  UNIQUE KEY uq_driver_schedule (schedule_id),
  KEY idx_driver_schedule_driver (driver_id, trip_date),
  CONSTRAINT fk_ds_driver FOREIGN KEY (driver_id) REFERENCES drivers (driver_id),
  CONSTRAINT fk_ds_schedule FOREIGN KEY (schedule_id) REFERENCES hauling_schedules (schedule_id)
) ENGINE=InnoDB;

CREATE TABLE truck_schedules (
  truck_schedule_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  truck_id               INT UNSIGNED NOT NULL,
  schedule_id            INT UNSIGNED NOT NULL,
  assignment_status      ENUM('assigned', 'completed', 'cancelled') NOT NULL DEFAULT 'assigned',
  assignment_status_date DATE NULL,
  trip_date              DATE NULL,
  created_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (truck_schedule_id),
  UNIQUE KEY uq_truck_schedule (schedule_id),
  KEY idx_truck_schedule_truck (truck_id, trip_date),
  CONSTRAINT fk_ts_truck FOREIGN KEY (truck_id) REFERENCES trucks (truck_id),
  CONSTRAINT fk_ts_schedule FOREIGN KEY (schedule_id) REFERENCES hauling_schedules (schedule_id)
) ENGINE=InnoDB;

-- -----------------------------------------------------------------------------
-- Delivery and tracking
-- -----------------------------------------------------------------------------

CREATE TABLE deliveries (
  delivery_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  schedule_id        INT UNSIGNED NOT NULL,
  departure_time     DATETIME NULL,
  estimated_arrival  DATETIME NULL,
  actual_arrival     DATETIME NULL,
  arrival_recorded_by INT UNSIGNED NULL COMMENT 'Weighbridge operator who logged arrival',
  delivery_status    ENUM('scheduled', 'in_transit', 'arrived', 'delivered', 'completed', 'cancelled') NOT NULL DEFAULT 'scheduled',
  net_weight_kg      DECIMAL(10,2) NULL COMMENT 'Kilograms of FFB from the scale ticket',
  driver_remarks     VARCHAR(255) NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (delivery_id),
  UNIQUE KEY uq_delivery_schedule (schedule_id),
  CONSTRAINT fk_delivery_schedule FOREIGN KEY (schedule_id) REFERENCES hauling_schedules (schedule_id),
  CONSTRAINT fk_delivery_arrival_user FOREIGN KEY (arrival_recorded_by) REFERENCES users (user_id)
) ENGINE=InnoDB;

CREATE TABLE tracking (
  tracking_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  schedule_id  INT UNSIGNED NOT NULL,
  status       ENUM('scheduled', 'in_transit', 'arrived', 'delivered', 'completed', 'cancelled') NOT NULL,
  remarks      VARCHAR(255) NULL,
  updated_by   INT UNSIGNED NULL,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (tracking_id),
  KEY idx_tracking_schedule (schedule_id, updated_at),
  CONSTRAINT fk_tracking_schedule FOREIGN KEY (schedule_id) REFERENCES hauling_schedules (schedule_id),
  CONSTRAINT fk_tracking_user FOREIGN KEY (updated_by) REFERENCES users (user_id)
) ENGINE=InnoDB;

-- -----------------------------------------------------------------------------
-- Scale ticket and payment (computation only, no disbursement)
-- -----------------------------------------------------------------------------

CREATE TABLE scale_tickets (
  ticket_id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  delivery_id           INT UNSIGNED NOT NULL,
  farmer_id             INT UNSIGNED NOT NULL,
  farm_id               INT UNSIGNED NOT NULL,
  ticket_number         VARCHAR(50)  NOT NULL,
  date_time_registered  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  plate_number          VARCHAR(20)  NOT NULL,
  truck_type            VARCHAR(50)  NOT NULL,
  farm_location         VARCHAR(255) NOT NULL,
  date_harvested        DATE NULL,
  grade_class           ENUM('A', 'B', 'C') NULL,
  gross_weight          DECIMAL(10,2) NOT NULL COMMENT 'Kilograms, truck plus load',
  tare_weight           DECIMAL(10,2) NOT NULL COMMENT 'Kilograms, empty truck',
  net_weight            DECIMAL(10,2) AS (gross_weight - tare_weight) STORED COMMENT 'Kilograms of FFB',
  distance              DECIMAL(8,2) NOT NULL COMMENT 'Kilometers, copied from the schedule',
  status                ENUM('draft', 'computed', 'sent') NOT NULL DEFAULT 'draft',
  encoded_by            INT UNSIGNED NULL,
  date_recorded         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (ticket_id),
  UNIQUE KEY uq_ticket_number (ticket_number),
  UNIQUE KEY uq_ticket_delivery (delivery_id),
  KEY idx_ticket_farm (farm_id),
  CONSTRAINT fk_ticket_delivery FOREIGN KEY (delivery_id) REFERENCES deliveries (delivery_id),
  CONSTRAINT fk_ticket_farmer FOREIGN KEY (farmer_id) REFERENCES farmers (farmer_id),
  CONSTRAINT fk_ticket_farm FOREIGN KEY (farm_id) REFERENCES farms (farm_id),
  CONSTRAINT fk_ticket_encoder FOREIGN KEY (encoded_by) REFERENCES users (user_id),
  CONSTRAINT chk_weights CHECK (gross_weight >= tare_weight AND tare_weight >= 0)
) ENGINE=InnoDB;

CREATE TABLE payment_computations (
  payment_id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ticket_id                   INT UNSIGNED NOT NULL,
  ffb_price_per_kg            DECIMAL(10,2) NOT NULL,
  gross_payment               DECIMAL(12,2) NOT NULL,
  loyalty_bonus               DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  quality_bonus               DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_incentives            DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  haulage_rate_per_ton_per_km DECIMAL(10,2) NOT NULL,
  delivery_tons               DECIMAL(10,3) NOT NULL,
  distance_km                 DECIMAL(8,2) NOT NULL,
  haulage_deduction           DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_deductions            DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  net_payable                 DECIMAL(12,2) NOT NULL,
  computed_by                 INT UNSIGNED NULL,
  computed_at                 TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (payment_id),
  UNIQUE KEY uq_payment_ticket (ticket_id),
  CONSTRAINT fk_payment_ticket FOREIGN KEY (ticket_id) REFERENCES scale_tickets (ticket_id),
  CONSTRAINT fk_payment_user FOREIGN KEY (computed_by) REFERENCES users (user_id)
) ENGINE=InnoDB;

-- -----------------------------------------------------------------------------
-- Notifications and rates
-- -----------------------------------------------------------------------------

CREATE TABLE notifications (
  notification_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id         INT UNSIGNED NOT NULL,
  notif_type      ENUM(
                    'new_hauling_request',
                    'next_harvest',
                    'hauling_schedule',
                    'schedule_conflict',
                    'scale_ticket',
                    'delivery_update'
                  ) NOT NULL,
  message         TEXT NOT NULL,
  status          ENUM('unread', 'read') NOT NULL DEFAULT 'unread',
  reference_table VARCHAR(40) NULL,
  reference_id    INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (notification_id),
  KEY idx_notif_user (user_id, status, created_at),
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users (user_id)
) ENGINE=InnoDB;

CREATE TABLE system_settings (
  setting_key   VARCHAR(60) NOT NULL,
  setting_value VARCHAR(100) NOT NULL,
  description   VARCHAR(255) NULL,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB;

CREATE TABLE grade_rates (
  grade_class    ENUM('A', 'B', 'C') NOT NULL,
  price_per_kg   DECIMAL(10,2) NOT NULL,
  quality_bonus  DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (grade_class)
) ENGINE=InnoDB;

-- -----------------------------------------------------------------------------
-- Report views (admin reports are queries, not stored copies)
-- -----------------------------------------------------------------------------

CREATE OR REPLACE VIEW vw_farmer_information AS
SELECT
  f.farmer_id,
  fm.farm_id,
  f.fullname,
  u.email,
  f.contact_no,
  fm.farm_name,
  fm.farm_location,
  fm.distance_to_mill,
  fm.estimated_tons,
  fm.last_harvest_date,
  fm.status AS farm_status,
  f.status,
  hc.next_harvest_date
FROM farms fm
JOIN farmers f ON f.farmer_id = fm.farmer_id
JOIN users u ON u.user_id = f.user_id
LEFT JOIN harvest_cycles hc ON hc.harvest_cycle_id = (
  SELECT h2.harvest_cycle_id
  FROM harvest_cycles h2
  WHERE h2.farm_id = fm.farm_id
  ORDER BY h2.created_at DESC, h2.harvest_cycle_id DESC
  LIMIT 1
);

CREATE OR REPLACE VIEW vw_hauling_delivery_report AS
SELECT
  hs.schedule_id,
  hr.request_id,
  f.fullname AS farmer_name,
  hs.farm_location,
  hs.hauling_date,
  hs.hauling_time,
  hs.estimated_volume,
  hs.distance_to_mill,
  d.fullname AS driver_name,
  t.plate_number,
  t.truck_type,
  hs.status AS schedule_status,
  dv.departure_time,
  dv.estimated_arrival,
  dv.actual_arrival,
  dv.delivery_status
FROM hauling_schedules hs
JOIN hauling_requests hr ON hr.request_id = hs.request_id
JOIN farmers f ON f.farmer_id = hs.farmer_id
JOIN drivers d ON d.driver_id = hs.driver_id
JOIN trucks t ON t.truck_id = hs.truck_id
LEFT JOIN deliveries dv ON dv.schedule_id = hs.schedule_id;

CREATE OR REPLACE VIEW vw_driver_assignments AS
SELECT
  ds.driver_schedule_id,
  d.driver_id,
  d.fullname AS driver_name,
  d.contact_no,
  d.availability_status,
  hs.schedule_id,
  hs.hauling_date,
  hs.hauling_time,
  f.fullname AS farmer_name,
  hs.farm_location,
  t.plate_number,
  ds.assignment_status,
  ds.trip_date
FROM driver_schedules ds
JOIN drivers d ON d.driver_id = ds.driver_id
JOIN hauling_schedules hs ON hs.schedule_id = ds.schedule_id
JOIN farmers f ON f.farmer_id = hs.farmer_id
JOIN trucks t ON t.truck_id = hs.truck_id;

CREATE OR REPLACE VIEW vw_scale_ticket_records AS
SELECT
  st.ticket_id,
  st.ticket_number,
  st.date_time_registered,
  f.fullname AS farmer_name,
  st.plate_number,
  st.truck_type,
  st.farm_location,
  st.date_harvested,
  st.grade_class,
  st.gross_weight,
  st.tare_weight,
  st.net_weight,
  st.distance,
  pc.ffb_price_per_kg,
  pc.gross_payment,
  pc.loyalty_bonus,
  pc.quality_bonus,
  pc.total_incentives,
  pc.haulage_deduction,
  pc.total_deductions,
  pc.net_payable,
  st.status
FROM scale_tickets st
JOIN farmers f ON f.farmer_id = st.farmer_id
LEFT JOIN payment_computations pc ON pc.ticket_id = st.ticket_id;

CREATE OR REPLACE VIEW vw_driver_list AS
SELECT
  d.driver_id,
  d.fullname,
  u.email,
  d.contact_no,
  d.availability_status,
  d.total_monthly_trips,
  u.account_status
FROM drivers d
JOIN users u ON u.user_id = d.user_id;

CREATE OR REPLACE VIEW vw_truck_list AS
SELECT
  truck_id,
  plate_number,
  truck_type,
  capacity_tons,
  last_maintenance,
  total_trips,
  availability_status
FROM trucks;

-- -----------------------------------------------------------------------------
-- Seed: rates and the first logistics admin
-- Login: admin@kpii.local / Admin@123
-- Change this password after import.
-- Sample peso rates are placeholders so the weighbridge form has a starting value.
-- -----------------------------------------------------------------------------

INSERT INTO system_settings (setting_key, setting_value, description) VALUES
  ('harvest_cycle_days', '20', 'Days added to the last harvest date'),
  ('loyalty_bonus', '0.00', 'Default loyalty incentive in pesos per ticket'),
  ('haulage_rate_per_ton_per_km', '1.00', 'Pesos charged per ton per kilometer');

INSERT INTO grade_rates (grade_class, price_per_kg, quality_bonus) VALUES
  ('A', 8.00, 200.00),
  ('B', 7.00, 100.00),
  ('C', 6.00, 0.00);

INSERT INTO users (full_name, email, password, role, contact_no, account_status) VALUES
  ('KPII Logistics Admin', 'admin@kpii.local', '$2y$10$zANLISRec7V6IvxemsQ73e6fCmNO8gkC.oMCEB7VIqoQZhtm5FemS', 'admin', '09000000000', 'active');
