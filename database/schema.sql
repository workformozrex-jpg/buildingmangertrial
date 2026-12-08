-- ============================================================
-- Building Manager — MySQL 8 schema
-- Same structure as backend/database/migrations (use one or the other).
-- Money is DECIMAL(12,2) in Indian Rupees.
-- ============================================================

CREATE DATABASE IF NOT EXISTS building_manager CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE building_manager;

SET FOREIGN_KEY_CHECKS = 0;

-- ---------- Users & access ----------
CREATE TABLE users (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name             VARCHAR(255) NOT NULL,
  email            VARCHAR(255) NOT NULL UNIQUE,
  password         VARCHAR(255) NOT NULL,
  role             ENUM('admin','manager','accountant','ca','tenant') NOT NULL DEFAULT 'manager',
  tenant_id        BIGINT UNSIGNED NULL,           -- tenant logins: the tenant record they belong to
  company_id       BIGINT UNSIGNED NULL,           -- or: every premises of this company
  is_active        TINYINT(1) NOT NULL DEFAULT 1,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  last_login_at    TIMESTAMP NULL,
  remember_token   VARCHAR(100) NULL,
  created_at       TIMESTAMP NULL,
  updated_at       TIMESTAMP NULL
) ENGINE=InnoDB;

-- Laravel Sanctum API tokens
CREATE TABLE personal_access_tokens (
  id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tokenable_type VARCHAR(255) NOT NULL,
  tokenable_id   BIGINT UNSIGNED NOT NULL,
  name           TEXT NOT NULL,
  token          VARCHAR(64) NOT NULL UNIQUE,
  abilities      TEXT NULL,
  last_used_at   TIMESTAMP NULL,
  expires_at     TIMESTAMP NULL,
  created_at     TIMESTAMP NULL,
  updated_at     TIMESTAMP NULL,
  INDEX (tokenable_type, tokenable_id)
) ENGINE=InnoDB;

-- ---------- Buildings (parent) ----------
CREATE TABLE buildings (
  id                        BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name                      VARCHAR(255) NOT NULL,
  code                      VARCHAR(10)  NOT NULL UNIQUE,        -- used in invoice numbers
  address                   VARCHAR(500) NOT NULL,
  city                      VARCHAR(100) NOT NULL,
  state                     VARCHAR(100) NOT NULL,
  pincode                   VARCHAR(10)  NULL,
  total_floors              SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  total_area                DECIMAL(12,2) NULL,                  -- sq ft
  owner_name                VARCHAR(255) NOT NULL,               -- printed on invoices
  gstin                     VARCHAR(20)  NULL,
  bank_details              TEXT NULL,                           -- account, IFSC, UPI
  invoice_day               TINYINT UNSIGNED NOT NULL DEFAULT 1, -- day of month invoices are generated
  auto_send_invoices        TINYINT(1) NOT NULL DEFAULT 1,
  electricity_rate          DECIMAL(8,2) NOT NULL DEFAULT 10.00, -- ₹ per unit
  bill_electricity_with_rent TINYINT(1) NOT NULL DEFAULT 1,
  status                    ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at                TIMESTAMP NULL,
  updated_at                TIMESTAMP NULL
) ENGINE=InnoDB;

-- Managers assigned to buildings
CREATE TABLE building_user (
  building_id BIGINT UNSIGNED NOT NULL,
  user_id     BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (building_id, user_id),
  FOREIGN KEY (building_id) REFERENCES buildings(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id)     REFERENCES users(id)     ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- Office spaces ----------
CREATE TABLE offices (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  building_id     BIGINT UNSIGNED NOT NULL,
  unit_no         VARCHAR(50)  NOT NULL,
  floor           VARCHAR(20)  NOT NULL,
  carpet_area     DECIMAL(10,2) NOT NULL,
  super_area      DECIMAL(10,2) NULL,
  seats           SMALLINT UNSIGNED NULL,
  space_type      ENUM('private_office','cabin','coworking','meeting_room','floor') NOT NULL DEFAULT 'private_office',
  asking_rent     DECIMAL(12,2) NOT NULL,
  cam_charge      DECIMAL(12,2) NOT NULL DEFAULT 0,
  furnishing      ENUM('bare_shell','warm_shell','furnished') NULL,
  parking_slots   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  meter_no        VARCHAR(50) NULL,
  amenities       VARCHAR(500) NULL,
  description     TEXT NULL,                       -- shown on the website
  status          ENUM('available','in_process','occupied','notice','maintenance') NOT NULL DEFAULT 'available',
  show_on_website TINYINT(1) NOT NULL DEFAULT 1,
  notes           TEXT NULL,
  created_at      TIMESTAMP NULL,
  updated_at      TIMESTAMP NULL,
  UNIQUE KEY uq_office_unit (building_id, unit_no),
  FOREIGN KEY (building_id) REFERENCES buildings(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Office photos for the public website (files on the "public" disk; sort_order 0 = cover)
CREATE TABLE office_photos (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  office_id   BIGINT UNSIGNED NOT NULL,
  path        VARCHAR(500) NOT NULL,
  caption     VARCHAR(255) NULL,
  sort_order  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  uploaded_by BIGINT UNSIGNED NULL,
  created_at  TIMESTAMP NULL,
  updated_at  TIMESTAMP NULL,
  INDEX (office_id, sort_order),
  FOREIGN KEY (office_id)   REFERENCES offices(id) ON DELETE CASCADE,
  FOREIGN KEY (uploaded_by) REFERENCES users(id)   ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE office_status_history (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  office_id   BIGINT UNSIGNED NOT NULL,
  from_status VARCHAR(20) NULL,
  to_status   VARCHAR(20) NOT NULL,
  changed_by  BIGINT UNSIGNED NULL,
  created_at  TIMESTAMP NULL,
  FOREIGN KEY (office_id)  REFERENCES offices(id) ON DELETE CASCADE,
  FOREIGN KEY (changed_by) REFERENCES users(id)   ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- Companies (group a client's premises across buildings) ----------
CREATE TABLE companies (
  id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name           VARCHAR(255) NOT NULL,
  contact_person VARCHAR(255) NULL,
  email          VARCHAR(255) NULL,
  phone          VARCHAR(20)  NULL,
  gstin          VARCHAR(20)  NULL,
  pan            VARCHAR(10)  NULL,
  notes          TEXT NULL,
  created_at     TIMESTAMP NULL,
  updated_at     TIMESTAMP NULL,
  INDEX (name)
) ENGINE=InnoDB;

-- ---------- Tenants & leases (one tenant record per building / premises) ----------
CREATE TABLE tenants (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  building_id     BIGINT UNSIGNED NOT NULL,
  company_id      BIGINT UNSIGNED NULL,
  moved_from_tenant_id BIGINT UNSIGNED NULL,       -- set when created by "Move to another building"
  name            VARCHAR(255) NOT NULL,
  contact_person  VARCHAR(255) NOT NULL,
  email           VARCHAR(255) NOT NULL,
  phone           VARCHAR(20)  NOT NULL,
  billing_address VARCHAR(500) NOT NULL,
  gstin           VARCHAR(20) NULL,
  pan             VARCHAR(10) NULL,
  is_interstate   TINYINT(1) NOT NULL DEFAULT 0,   -- IGST instead of CGST+SGST
  status          ENUM('active','notice','vacated') NOT NULL DEFAULT 'active',
  created_at      TIMESTAMP NULL,
  updated_at      TIMESTAMP NULL,
  FOREIGN KEY (building_id) REFERENCES buildings(id) ON DELETE CASCADE,
  FOREIGN KEY (company_id)  REFERENCES companies(id) ON DELETE SET NULL,
  FOREIGN KEY (moved_from_tenant_id) REFERENCES tenants(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE leases (
  id                      BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id               BIGINT UNSIGNED NOT NULL,
  start_date              DATE NOT NULL,
  end_date                DATE NOT NULL,
  move_out_date           DATE NULL,
  lock_in_months          SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  monthly_rent            DECIMAL(12,2) NOT NULL,
  cam_charge              DECIMAL(12,2) NOT NULL DEFAULT 0,
  gst_rate                DECIMAL(5,2)  NOT NULL DEFAULT 18.00,
  rent_due_day            TINYINT UNSIGNED NOT NULL DEFAULT 5,
  invoice_day             TINYINT UNSIGNED NULL,          -- NULL = use building.invoice_day
  grace_days              TINYINT UNSIGNED NOT NULL DEFAULT 3,
  late_fee_type           ENUM('none','flat','percent') NOT NULL DEFAULT 'none',
  late_fee_value          DECIMAL(12,2) NOT NULL DEFAULT 0,
  escalation_pct          DECIMAL(5,2)  NOT NULL DEFAULT 0,
  escalation_every_months SMALLINT UNSIGNED NOT NULL DEFAULT 12,
  tds_pct                 DECIMAL(5,2)  NOT NULL DEFAULT 10.00,
  notice_months           TINYINT UNSIGNED NOT NULL DEFAULT 3,
  status                  ENUM('draft','active','ended') NOT NULL DEFAULT 'active',
  created_at              TIMESTAMP NULL,
  updated_at              TIMESTAMP NULL,
  FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE lease_office (
  lease_id  BIGINT UNSIGNED NOT NULL,
  office_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (lease_id, office_id),
  FOREIGN KEY (lease_id)  REFERENCES leases(id)  ON DELETE CASCADE,
  FOREIGN KEY (office_id) REFERENCES offices(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- Invoices & payments ----------
CREATE TABLE invoices (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  building_id  BIGINT UNSIGNED NOT NULL,
  tenant_id    BIGINT UNSIGNED NOT NULL,
  lease_id     BIGINT UNSIGNED NULL,
  invoice_no   VARCHAR(50) NOT NULL UNIQUE,
  period_start DATE NULL,
  period_end   DATE NULL,
  issue_date   DATE NOT NULL,
  due_date     DATE NOT NULL,
  subtotal     DECIMAL(12,2) NOT NULL DEFAULT 0,
  gst_amount   DECIMAL(12,2) NOT NULL DEFAULT 0,
  total        DECIMAL(12,2) NOT NULL DEFAULT 0,
  amount_paid  DECIMAL(12,2) NOT NULL DEFAULT 0,   -- payments + TDS
  balance      DECIMAL(12,2) NOT NULL DEFAULT 0,
  status       ENUM('draft','sent','partly_paid','paid','overdue','cancelled') NOT NULL DEFAULT 'draft',
  is_auto      TINYINT(1) NOT NULL DEFAULT 0,
  sent_at      TIMESTAMP NULL,
  notes        TEXT NULL,
  created_at   TIMESTAMP NULL,
  updated_at   TIMESTAMP NULL,
  UNIQUE KEY uq_invoice_period (lease_id, period_start),   -- never invoice the same month twice
  INDEX idx_invoice_status_due (status, due_date),
  FOREIGN KEY (building_id) REFERENCES buildings(id) ON DELETE CASCADE,
  FOREIGN KEY (tenant_id)   REFERENCES tenants(id)   ON DELETE CASCADE,
  FOREIGN KEY (lease_id)    REFERENCES leases(id)    ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE invoice_lines (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_id  BIGINT UNSIGNED NOT NULL,
  type        ENUM('rent','cam','electricity','late_fee','other') NOT NULL,
  description VARCHAR(255) NOT NULL,
  sac_code    VARCHAR(10) NOT NULL DEFAULT '997212',
  amount      DECIMAL(12,2) NOT NULL,
  gst_rate    DECIMAL(5,2)  NOT NULL DEFAULT 0,
  gst_amount  DECIMAL(12,2) NOT NULL DEFAULT 0,
  FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE payments (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_id  BIGINT UNSIGNED NOT NULL,
  tenant_id   BIGINT UNSIGNED NOT NULL,
  amount      DECIMAL(12,2) NOT NULL,
  tds_amount  DECIMAL(12,2) NOT NULL DEFAULT 0,
  paid_on     DATE NOT NULL,
  mode        ENUM('cash','bank','upi','cheque') NOT NULL,
  reference   VARCHAR(100) NULL,
  notes       VARCHAR(500) NULL,
  recorded_by BIGINT UNSIGNED NULL,
  created_at  TIMESTAMP NULL,
  updated_at  TIMESTAMP NULL,
  FOREIGN KEY (invoice_id)  REFERENCES invoices(id) ON DELETE CASCADE,
  FOREIGN KEY (tenant_id)   REFERENCES tenants(id)  ON DELETE CASCADE,
  FOREIGN KEY (recorded_by) REFERENCES users(id)    ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- Electricity & deposits ----------
CREATE TABLE electricity_bills (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id     BIGINT UNSIGNED NOT NULL,
  office_id     BIGINT UNSIGNED NULL,
  billing_month DATE NOT NULL,                 -- first day of month
  prev_reading  DECIMAL(12,2) NOT NULL DEFAULT 0,
  curr_reading  DECIMAL(12,2) NOT NULL DEFAULT 0,
  units         DECIMAL(12,2) NOT NULL DEFAULT 0,
  rate          DECIMAL(8,2)  NOT NULL DEFAULT 0,
  fixed_charges DECIMAL(12,2) NOT NULL DEFAULT 0,
  amount        DECIMAL(12,2) NOT NULL,
  status        ENUM('unpaid','invoiced','paid') NOT NULL DEFAULT 'unpaid',
  paid_on       DATE NULL,
  invoice_id    BIGINT UNSIGNED NULL,
  created_at    TIMESTAMP NULL,
  updated_at    TIMESTAMP NULL,
  FOREIGN KEY (tenant_id)  REFERENCES tenants(id)  ON DELETE CASCADE,
  FOREIGN KEY (office_id)  REFERENCES offices(id)  ON DELETE SET NULL,
  FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE security_deposits (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id     BIGINT UNSIGNED NOT NULL UNIQUE,
  amount        DECIMAL(12,2) NOT NULL,
  received_on   DATE NULL,
  mode          ENUM('cash','bank','upi','cheque') NULL,
  reference     VARCHAR(100) NULL,
  deductions    JSON NULL,                      -- [{"reason":"Paint","amount":5000}]
  refund_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  refunded_on   DATE NULL,
  status        ENUM('held','partly_refunded','refunded','adjusted') NOT NULL DEFAULT 'held',
  created_at    TIMESTAMP NULL,
  updated_at    TIMESTAMP NULL,
  FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- Vendors & employees ----------
CREATE TABLE contacts (
  id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type           ENUM('vendor','employee') NOT NULL,
  name           VARCHAR(255) NOT NULL,
  category       VARCHAR(100) NOT NULL,         -- vendor category or employee role
  contact_person VARCHAR(255) NULL,
  phone          VARCHAR(20)  NOT NULL,
  alt_phone      VARCHAR(20)  NULL,
  email          VARCHAR(255) NULL,
  address        VARCHAR(500) NULL,
  gstin          VARCHAR(20)  NULL,
  pan            VARCHAR(10)  NULL,
  bank_details   TEXT NULL,
  rate_info      VARCHAR(255) NULL,             -- vendor: e.g. ₹500 per visit
  amc_start      DATE NULL,
  amc_end        DATE NULL,
  amc_amount     DECIMAL(12,2) NULL,
  employee_code  VARCHAR(30) NULL,
  joining_date   DATE NULL,
  leaving_date   DATE NULL,
  shift          VARCHAR(50) NULL,
  salary         DECIMAL(12,2) NULL,
  emergency_contact VARCHAR(100) NULL,
  rating         TINYINT UNSIGNED NULL,
  notes          TEXT NULL,
  status         ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at     TIMESTAMP NULL,
  updated_at     TIMESTAMP NULL,
  INDEX (type, category)
) ENGINE=InnoDB;

CREATE TABLE building_contact (
  building_id BIGINT UNSIGNED NOT NULL,
  contact_id  BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (building_id, contact_id),
  FOREIGN KEY (building_id) REFERENCES buildings(id) ON DELETE CASCADE,
  FOREIGN KEY (contact_id)  REFERENCES contacts(id)  ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- Maintenance expenses with tags ----------
CREATE TABLE tags (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name       VARCHAR(50) NOT NULL UNIQUE,
  color      VARCHAR(7)  NOT NULL DEFAULT '#64748b',
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL
) ENGINE=InnoDB;

CREATE TABLE expenses (
  id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  building_id    BIGINT UNSIGNED NOT NULL,
  office_id      BIGINT UNSIGNED NULL,
  vendor_id      BIGINT UNSIGNED NULL,
  expense_date   DATE NOT NULL,
  description    VARCHAR(255) NOT NULL,
  amount         DECIMAL(12,2) NOT NULL,
  gst_amount     DECIMAL(12,2) NOT NULL DEFAULT 0,
  payment_status ENUM('paid','unpaid') NOT NULL DEFAULT 'paid',
  payment_mode   ENUM('cash','bank','upi','cheque') NULL,
  created_by     BIGINT UNSIGNED NULL,
  created_at     TIMESTAMP NULL,
  updated_at     TIMESTAMP NULL,
  INDEX (building_id, expense_date),
  FOREIGN KEY (building_id) REFERENCES buildings(id) ON DELETE CASCADE,
  FOREIGN KEY (office_id)   REFERENCES offices(id)   ON DELETE SET NULL,
  FOREIGN KEY (vendor_id)   REFERENCES contacts(id)  ON DELETE SET NULL,
  FOREIGN KEY (created_by)  REFERENCES users(id)     ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE expense_tag (
  expense_id BIGINT UNSIGNED NOT NULL,
  tag_id     BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (expense_id, tag_id),
  FOREIGN KEY (expense_id) REFERENCES expenses(id) ON DELETE CASCADE,
  FOREIGN KEY (tag_id)     REFERENCES tags(id)     ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- Uploaded documents (lease docs, IDs, bills) ----------
CREATE TABLE documents (
  id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  documentable_type VARCHAR(50) NOT NULL,       -- tenant | contact | building | expense | electricity_bill
  documentable_id   BIGINT UNSIGNED NOT NULL,
  doc_type          VARCHAR(50) NOT NULL,       -- lease_agreement, aadhaar, pan, bill, ...
  original_name     VARCHAR(255) NOT NULL,
  path              VARCHAR(500) NOT NULL,      -- private storage path
  mime              VARCHAR(100) NULL,
  size              INT UNSIGNED NULL,
  id_number         TEXT NULL,                  -- encrypted by the app
  expiry_date       DATE NULL,
  uploaded_by       BIGINT UNSIGNED NULL,
  created_at        TIMESTAMP NULL,
  updated_at        TIMESTAMP NULL,
  INDEX (documentable_type, documentable_id),
  FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- Reminder log (prevents duplicate reminders) ----------
CREATE TABLE reminder_logs (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type       VARCHAR(50) NOT NULL,              -- upcoming_5, upcoming_1, due_today, overdue_1, overdue_7, overdue_15, manual, lease_expiry_90 ...
  invoice_id BIGINT UNSIGNED NULL,
  tenant_id  BIGINT UNSIGNED NULL,
  channel    VARCHAR(20) NOT NULL DEFAULT 'email',
  sent_to    VARCHAR(255) NULL,
  status     VARCHAR(20) NOT NULL DEFAULT 'sent',
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  INDEX (type, invoice_id),
  FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
  FOREIGN KEY (tenant_id)  REFERENCES tenants(id)  ON DELETE CASCADE
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

-- Tenant logins point at their tenant record
ALTER TABLE users ADD CONSTRAINT fk_users_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE SET NULL;
ALTER TABLE users ADD CONSTRAINT fk_users_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE SET NULL;

-- ---------- Building partners, bank accounts and ledgers ----------
CREATE TABLE partners (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(255) NOT NULL,
  phone        VARCHAR(20) NULL,
  email        VARCHAR(255) NULL,
  pan          VARCHAR(20) NULL,
  address      VARCHAR(500) NULL,
  bank_name    VARCHAR(100) NULL,
  bank_account VARCHAR(40) NULL,
  ifsc         VARCHAR(20) NULL,
  notes        VARCHAR(1000) NULL,
  created_at   TIMESTAMP NULL,
  updated_at   TIMESTAMP NULL
) ENGINE=InnoDB;

CREATE TABLE building_partner (            -- shares of one building add up to 100
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  building_id BIGINT UNSIGNED NOT NULL,
  partner_id  BIGINT UNSIGNED NOT NULL,
  share_pct   DECIMAL(6,3) NOT NULL,
  created_at  TIMESTAMP NULL,
  updated_at  TIMESTAMP NULL,
  UNIQUE (building_id, partner_id),
  FOREIGN KEY (building_id) REFERENCES buildings(id) ON DELETE CASCADE,
  FOREIGN KEY (partner_id)  REFERENCES partners(id)  ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE bank_accounts (               -- company bank account(s) of each building
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  building_id     BIGINT UNSIGNED NOT NULL,
  name            VARCHAR(100) NOT NULL,
  bank_name       VARCHAR(100) NULL,
  account_no      VARCHAR(40) NULL,
  ifsc            VARCHAR(20) NULL,
  opening_balance DECIMAL(14,2) NOT NULL DEFAULT 0,
  opening_date    DATE NULL,
  is_default      TINYINT(1) NOT NULL DEFAULT 0,
  created_at      TIMESTAMP NULL,
  updated_at      TIMESTAMP NULL,
  FOREIGN KEY (building_id) REFERENCES buildings(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Where rent went / who paid an expense: a company bank account OR a partner's own pocket
ALTER TABLE payments
  ADD COLUMN bank_account_id BIGINT UNSIGNED NULL AFTER mode,
  ADD COLUMN partner_id      BIGINT UNSIGNED NULL AFTER bank_account_id,
  ADD FOREIGN KEY (bank_account_id) REFERENCES bank_accounts(id) ON DELETE SET NULL,
  ADD FOREIGN KEY (partner_id)      REFERENCES partners(id)      ON DELETE SET NULL;
ALTER TABLE expenses
  ADD COLUMN bank_account_id BIGINT UNSIGNED NULL AFTER payment_mode,
  ADD COLUMN partner_id      BIGINT UNSIGNED NULL AFTER bank_account_id,
  ADD FOREIGN KEY (bank_account_id) REFERENCES bank_accounts(id) ON DELETE SET NULL,
  ADD FOREIGN KEY (partner_id)      REFERENCES partners(id)      ON DELETE SET NULL;

-- Maintenance bills paid in full or in parts
ALTER TABLE expenses
  ADD COLUMN amount_paid DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER gst_amount,
  MODIFY payment_status ENUM('unpaid','partly_paid','paid') NOT NULL DEFAULT 'unpaid';
CREATE TABLE expense_payments (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  expense_id      BIGINT UNSIGNED NOT NULL,
  paid_on         DATE NOT NULL,
  amount          DECIMAL(12,2) NOT NULL,
  mode            ENUM('cash','bank','upi','cheque') NULL,
  bank_account_id BIGINT UNSIGNED NULL,          -- paid from the building's account
  partner_id      BIGINT UNSIGNED NULL,          -- or by a partner from their own pocket
  reference       VARCHAR(100) NULL,
  notes           VARCHAR(500) NULL,
  recorded_by     BIGINT UNSIGNED NULL,
  created_at      TIMESTAMP NULL,
  updated_at      TIMESTAMP NULL,
  INDEX (expense_id, paid_on),
  FOREIGN KEY (expense_id)      REFERENCES expenses(id)      ON DELETE CASCADE,
  FOREIGN KEY (bank_account_id) REFERENCES bank_accounts(id) ON DELETE SET NULL,
  FOREIGN KEY (partner_id)      REFERENCES partners(id)      ON DELETE SET NULL,
  FOREIGN KEY (recorded_by)     REFERENCES users(id)         ON DELETE SET NULL
) ENGINE=InnoDB;

-- More contact persons per tenant; electricity bills and security deposits paid in parts
ALTER TABLE tenants ADD COLUMN contacts JSON NULL AFTER email;   -- [{name, designation, phone, email, cc_invoices}]
ALTER TABLE electricity_bills
  ADD COLUMN amount_paid DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER amount,
  MODIFY status ENUM('unpaid','partly_paid','invoiced','paid') NOT NULL DEFAULT 'unpaid';
CREATE TABLE electricity_payments (
  id                  BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  electricity_bill_id BIGINT UNSIGNED NOT NULL,
  paid_on             DATE NOT NULL,
  amount              DECIMAL(12,2) NOT NULL,
  mode                ENUM('cash','bank','upi','cheque') NULL,
  bank_account_id     BIGINT UNSIGNED NULL,
  partner_id          BIGINT UNSIGNED NULL,
  reference           VARCHAR(100) NULL,
  recorded_by         BIGINT UNSIGNED NULL,
  created_at          TIMESTAMP NULL,
  updated_at          TIMESTAMP NULL,
  FOREIGN KEY (electricity_bill_id) REFERENCES electricity_bills(id) ON DELETE CASCADE,
  FOREIGN KEY (bank_account_id)     REFERENCES bank_accounts(id)     ON DELETE SET NULL,
  FOREIGN KEY (partner_id)          REFERENCES partners(id)          ON DELETE SET NULL,
  FOREIGN KEY (recorded_by)         REFERENCES users(id)             ON DELETE SET NULL
) ENGINE=InnoDB;
ALTER TABLE security_deposits ADD COLUMN amount_received DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER amount;
CREATE TABLE deposit_receipts (
  id                  BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  security_deposit_id BIGINT UNSIGNED NOT NULL,
  received_on         DATE NOT NULL,
  amount              DECIMAL(12,2) NOT NULL,
  mode                ENUM('cash','bank','upi','cheque') NULL,
  reference           VARCHAR(100) NULL,
  recorded_by         BIGINT UNSIGNED NULL,
  created_at          TIMESTAMP NULL,
  updated_at          TIMESTAMP NULL,
  FOREIGN KEY (security_deposit_id) REFERENCES security_deposits(id) ON DELETE CASCADE,
  FOREIGN KEY (recorded_by)         REFERENCES users(id)             ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE profit_runs (                 -- profit of a period split between partners by share
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  building_id BIGINT UNSIGNED NOT NULL,
  period_from DATE NOT NULL,
  period_to   DATE NOT NULL,
  income      DECIMAL(14,2) NOT NULL DEFAULT 0,
  expenses    DECIMAL(14,2) NOT NULL DEFAULT 0,
  profit      DECIMAL(14,2) NOT NULL,
  notes       VARCHAR(500) NULL,
  created_by  BIGINT UNSIGNED NULL,
  created_at  TIMESTAMP NULL,
  updated_at  TIMESTAMP NULL,
  INDEX (building_id, period_from),
  FOREIGN KEY (building_id) REFERENCES buildings(id) ON DELETE CASCADE,
  FOREIGN KEY (created_by)  REFERENCES users(id)     ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE partner_entries (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  building_id     BIGINT UNSIGNED NOT NULL,
  partner_id      BIGINT UNSIGNED NOT NULL,
  entry_date      DATE NOT NULL,
  type            ENUM('paid_in','payout','profit_share','adjustment') NOT NULL,
  amount          DECIMAL(14,2) NOT NULL,      -- adjustment: + credit to partner, - debit
  bank_account_id BIGINT UNSIGNED NULL,
  profit_run_id   BIGINT UNSIGNED NULL,
  mode            ENUM('cash','bank','upi','cheque') NULL,
  reference       VARCHAR(100) NULL,
  description     VARCHAR(255) NULL,
  created_by      BIGINT UNSIGNED NULL,
  created_at      TIMESTAMP NULL,
  updated_at      TIMESTAMP NULL,
  INDEX (partner_id, entry_date),
  INDEX (building_id, entry_date),
  FOREIGN KEY (building_id)     REFERENCES buildings(id)     ON DELETE CASCADE,
  FOREIGN KEY (partner_id)      REFERENCES partners(id)      ON DELETE CASCADE,
  FOREIGN KEY (bank_account_id) REFERENCES bank_accounts(id) ON DELETE SET NULL,
  FOREIGN KEY (profit_run_id)   REFERENCES profit_runs(id)   ON DELETE CASCADE,
  FOREIGN KEY (created_by)      REFERENCES users(id)         ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- Starter data ----------
-- Admin login: admin@example.com / password   (change it after first login)
INSERT INTO users (name, email, password, role, created_at, updated_at) VALUES
('Admin', 'admin@example.com', '$2y$12$lEAa8i8DK0r/MOKwA/qkuurBmWtoQgxgzCkluMS3QC.xbGT0tn.Wi', 'admin', NOW(), NOW());

INSERT INTO tags (name, color, created_at, updated_at) VALUES
('Electrical','#f59e0b',NOW(),NOW()),('Plumbing','#0ea5e9',NOW(),NOW()),('Carpentry','#a16207',NOW(),NOW()),
('Painting','#ec4899',NOW(),NOW()),('Lift','#6366f1',NOW(),NOW()),('HVAC / AC','#14b8a6',NOW(),NOW()),
('Housekeeping','#22c55e',NOW(),NOW()),('Security','#ef4444',NOW(),NOW()),('Generator / DG','#78716c',NOW(),NOW()),
('Water tank','#3b82f6',NOW(),NOW()),('Pest control','#84cc16',NOW(),NOW()),('Fire safety','#dc2626',NOW(),NOW()),
('Civil','#64748b',NOW(),NOW()),('Property tax','#7c3aed',NOW(),NOW()),('Insurance','#0f766e',NOW(),NOW()),
('Other','#94a3b8',NOW(),NOW());
