-- Invoice Core v1.4.0 schema. MySQL 8 / MariaDB 10.5+, InnoDB, utf8mb4.
SET NAMES utf8mb4;

-- Migration ledger used by repeatable upgrade scripts.
CREATE TABLE app_migrations (
    version VARCHAR(32) NOT NULL PRIMARY KEY,
    applied_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(190) NOT NULL,
    mobile VARCHAR(30) NULL,
    national_id VARCHAR(20) NULL,
    email VARCHAR(190) NULL,
    address TEXT NULL,
    postal_code VARCHAR(20) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    customer_type VARCHAR(12) NOT NULL DEFAULT 'individual',
    company_name VARCHAR(190) NULL,
    registration_number VARCHAR(40) NULL,
    economic_code VARCHAR(30) NULL,
    contact_person VARCHAR(190) NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NULL,
    INDEX idx_customers_mobile (mobile),
    INDEX idx_customers_name (name),
    INDEX idx_customers_type (customer_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE catalog_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    item_type ENUM('product','service') NOT NULL,
    name VARCHAR(190) NOT NULL,
    sku VARCHAR(50) NULL,
    category VARCHAR(100) NULL,
    unit VARCHAR(30) NOT NULL DEFAULT 'عدد',
    purchase_price BIGINT NOT NULL DEFAULT 0,
    sale_price BIGINT NOT NULL DEFAULT 0,
    stock_quantity DECIMAL(14,3) NOT NULL DEFAULT 0,
    min_stock DECIMAL(14,3) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NULL,
    UNIQUE KEY uq_catalog_sku (sku),
    INDEX idx_catalog_type_active (item_type,is_active),
    INDEX idx_catalog_name (name),
    CONSTRAINT chk_catalog_prices CHECK (purchase_price >= 0 AND sale_price >= 0),
    CONSTRAINT chk_catalog_stock CHECK (stock_quantity >= 0 AND min_stock >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE company_profile (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    company_name VARCHAR(190) NOT NULL DEFAULT '',
    brand_name VARCHAR(190) NULL,
    national_id VARCHAR(20) NULL,
    economic_code VARCHAR(30) NULL,
    registration_number VARCHAR(40) NULL,
    tax_id VARCHAR(40) NULL,
    phone VARCHAR(30) NULL,
    mobile VARCHAR(30) NULL,
    email VARCHAR(190) NULL,
    website VARCHAR(190) NULL,
    postal_code VARCHAR(20) NULL,
    address TEXT NULL,
    bank_name VARCHAR(100) NULL,
    iban VARCHAR(34) NULL,
    account_number VARCHAR(40) NULL,
    footer_message VARCHAR(1000) NULL,
    logo_path VARCHAR(255) NULL,
    updated_at DATETIME NULL,
    CONSTRAINT chk_company_profile_singleton CHECK (id = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE invoice_sequences (
    doc_type CHAR(3) NOT NULL,
    jalali_year SMALLINT UNSIGNED NOT NULL,
    last_seq INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (doc_type, jalali_year),
    CONSTRAINT chk_sequence_type CHECK (doc_type IN ('INV','PRO','OFF')),
    CONSTRAINT chk_sequence_range CHECK (last_seq <= 999999)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(60) NOT NULL UNIQUE,
    full_name VARCHAR(120) NULL,
    mobile VARCHAR(20) NULL,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(60) NOT NULL DEFAULT 'admin',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    session_version INT UNSIGNED NOT NULL DEFAULT 1,
    last_login_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_users_mobile (mobile)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE invoices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_user_id BIGINT UNSIGNED NOT NULL,
    doc_type ENUM('INV','PRO','OFF') NOT NULL,
    number VARCHAR(20) NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    source_proforma_id BIGINT UNSIGNED NULL,
    customer_snapshot JSON NOT NULL,
    seller_snapshot JSON NULL,
    state ENUM('draft','issued','cancelled') NOT NULL DEFAULT 'draft',
    global_discount BIGINT NOT NULL DEFAULT 0,
    extra_cost BIGINT NOT NULL DEFAULT 0,
    sum_net BIGINT NOT NULL DEFAULT 0,
    sum_after_discount BIGINT NOT NULL DEFAULT 0,
    sum_tax BIGINT NOT NULL DEFAULT 0,
    grand_total BIGINT NOT NULL DEFAULT 0,
    notes TEXT NULL,
    cancellation_reason VARCHAR(500) NULL,
    issued_at DATETIME NULL,
    cancelled_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NULL,
    UNIQUE KEY uq_invoices_number (number),
    INDEX idx_invoices_customer (customer_id),
    UNIQUE KEY uq_invoice_source_proforma (source_proforma_id),
    INDEX idx_invoices_state (state),
    INDEX idx_invoices_issued_at (issued_at),
    INDEX idx_invoices_owner_created (owner_user_id, created_at),
    CONSTRAINT fk_invoices_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_invoices_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_invoice_source_proforma FOREIGN KEY (source_proforma_id) REFERENCES invoices(id) ON DELETE RESTRICT,
    CONSTRAINT chk_invoice_amounts CHECK (
        global_discount >= 0 AND extra_cost >= 0 AND sum_net >= 0 AND
        sum_after_discount >= 0 AND sum_tax >= 0 AND grand_total >= 0
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE invoice_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id BIGINT UNSIGNED NOT NULL,
    sort_order INT UNSIGNED NOT NULL,
    description VARCHAR(500) NOT NULL DEFAULT '',
    quantity_milli BIGINT UNSIGNED NOT NULL,
    unit_price BIGINT NOT NULL,
    gross BIGINT NOT NULL,
    line_discount BIGINT NOT NULL,
    net BIGINT NOT NULL,
    global_discount_share BIGINT NOT NULL,
    final BIGINT NOT NULL,
    taxable TINYINT(1) NOT NULL DEFAULT 0,
    tax_rate_bp INT UNSIGNED NOT NULL DEFAULT 0,
    tax BIGINT NOT NULL,
    total BIGINT NOT NULL,
    INDEX idx_items_invoice (invoice_id, sort_order),
    CONSTRAINT fk_items_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
    CONSTRAINT chk_item_values CHECK (
        quantity_milli > 0 AND unit_price >= 0 AND gross >= 0 AND line_discount >= 0 AND
        net >= 0 AND global_discount_share >= 0 AND final >= 0 AND tax >= 0 AND total >= 0
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A payment records the full amount received. Only payment_allocations count as invoice settlement.
CREATE TABLE payments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    invoice_id BIGINT UNSIGNED NULL,
    amount BIGINT NOT NULL,
    method VARCHAR(40) NOT NULL DEFAULT 'cash',
    tracking_code VARCHAR(100) NULL,
    notes VARCHAR(500) NULL,
    idempotency_key VARCHAR(80) NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_payment_idempotency (idempotency_key),
    INDEX idx_payments_customer (customer_id, created_at),
    INDEX idx_payments_invoice (invoice_id),
    CONSTRAINT fk_payments_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_payments_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE RESTRICT,
    CONSTRAINT chk_payment_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Signed rows: positive = allocate to invoice, negative = release/reverse allocation.
CREATE TABLE payment_allocations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payment_id BIGINT UNSIGNED NOT NULL,
    invoice_id BIGINT UNSIGNED NOT NULL,
    amount BIGINT NOT NULL,
    operation ENUM('allocate','release','reverse') NOT NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_pa_invoice (invoice_id),
    INDEX idx_pa_payment (payment_id),
    CONSTRAINT fk_pa_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE RESTRICT,
    CONSTRAINT fk_pa_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE RESTRICT,
    CONSTRAINT chk_pa_amount CHECK ((operation='allocate' AND amount>0) OR (operation IN ('release','reverse') AND amount<0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Immutable credit ledger. Each positive row is a credit lot; linked rows adjust that lot.
CREATE TABLE credit_ledger (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    amount BIGINT NOT NULL,
    reason ENUM('overpayment','cancel_to_credit','cancel_return_credit','apply_to_invoice','refund','payment_reversal','credit_replacement','manual_credit') NOT NULL,
    invoice_id BIGINT UNSIGNED NULL,
    payment_id BIGINT UNSIGNED NULL,
    source_credit_id BIGINT UNSIGNED NULL,
    notes VARCHAR(500) NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_credit_customer (customer_id, created_at),
    INDEX idx_credit_invoice (invoice_id),
    INDEX idx_credit_payment (payment_id),
    INDEX idx_credit_source (source_credit_id),
    CONSTRAINT fk_credit_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_credit_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE RESTRICT,
    CONSTRAINT fk_credit_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE RESTRICT,
    CONSTRAINT fk_credit_source FOREIGN KEY (source_credit_id) REFERENCES credit_ledger(id) ON DELETE RESTRICT,
    CONSTRAINT chk_credit_amount CHECK (
        (reason IN ('overpayment','cancel_to_credit','cancel_return_credit','credit_replacement','manual_credit') AND amount>0) OR
        (reason IN ('apply_to_invoice','refund','payment_reversal') AND amount<0)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Signed source-lot allocations: positive = consumed, negative = consumption released.
CREATE TABLE credit_allocations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    credit_entry_id BIGINT UNSIGNED NOT NULL,
    invoice_id BIGINT UNSIGNED NOT NULL,
    amount BIGINT NOT NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_ca_invoice (invoice_id),
    INDEX idx_ca_credit_entry (credit_entry_id),
    CONSTRAINT fk_ca_credit_entry FOREIGN KEY (credit_entry_id) REFERENCES credit_ledger(id) ON DELETE RESTRICT,
    CONSTRAINT fk_ca_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE RESTRICT,
    CONSTRAINT chk_ca_amount CHECK (amount <> 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE refunds (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    payment_id BIGINT UNSIGNED NULL,
    invoice_id BIGINT UNSIGNED NULL,
    amount BIGINT NOT NULL,
    method VARCHAR(40) NOT NULL,
    reason VARCHAR(500) NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_refunds_customer (customer_id, created_at),
    INDEX idx_refunds_payment (payment_id),
    CONSTRAINT fk_refunds_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_refunds_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE RESTRICT,
    CONSTRAINT fk_refunds_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE RESTRICT,
    CONSTRAINT chk_refund_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE financial_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    idempotency_key VARCHAR(80) NOT NULL,
    action VARCHAR(40) NOT NULL,
    entity_id BIGINT UNSIGNED NOT NULL,
    amount BIGINT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    CONSTRAINT chk_financial_request_amount CHECK (amount >= 0),
    UNIQUE KEY uq_financial_request_key (idempotency_key),
    INDEX idx_financial_request_entity (action, entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_user_id BIGINT UNSIGNED NULL,
    action VARCHAR(60) NOT NULL,
    entity VARCHAR(40) NOT NULL,
    entity_id BIGINT NOT NULL,
    detail JSON NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_audit_entity (entity, entity_id),
    INDEX idx_audit_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_activity_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NULL,
    username VARCHAR(60) NOT NULL DEFAULT '',
    event_type VARCHAR(40) NOT NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(512) NULL,
    details JSON NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_user_activity_user_created (user_id, created_at),
    INDEX idx_user_activity_created (created_at),
    INDEX idx_user_activity_event (event_type, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_profiles (
    user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    company_name VARCHAR(190) NOT NULL DEFAULT '',
    brand_name VARCHAR(190) NULL,
    national_id VARCHAR(20) NULL,
    economic_code VARCHAR(30) NULL,
    registration_number VARCHAR(40) NULL,
    tax_id VARCHAR(40) NULL,
    phone VARCHAR(30) NULL,
    mobile VARCHAR(30) NULL,
    email VARCHAR(190) NULL,
    website VARCHAR(190) NULL,
    postal_code VARCHAR(20) NULL,
    address TEXT NULL,
    bank_name VARCHAR(100) NULL,
    iban VARCHAR(34) NULL,
    account_number VARCHAR(40) NULL,
    footer_message VARCHAR(1000) NULL,
    logo_path VARCHAR(255) NULL,
    updated_at DATETIME NULL,
    CONSTRAINT fk_user_profiles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_attempts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username_key CHAR(64) NOT NULL,
    ip_key CHAR(64) NOT NULL,
    attempted_at DATETIME NOT NULL,
    INDEX idx_login_username_time (username_key, attempted_at),
    INDEX idx_login_ip_time (ip_key, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE roles (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(60) NOT NULL UNIQUE,
    title VARCHAR(100) NOT NULL,
    is_system TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE permissions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(80) NOT NULL UNIQUE,
    title VARCHAR(120) NOT NULL,
    group_name VARCHAR(60) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE role_permissions (
    role_id BIGINT UNSIGNED NOT NULL,
    permission_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY(role_id,permission_id),
    CONSTRAINT fk_role_permissions_role FOREIGN KEY(role_id) REFERENCES roles(id) ON DELETE CASCADE,
    CONSTRAINT fk_role_permissions_permission FOREIGN KEY(permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE password_reset_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    mobile VARCHAR(20) NOT NULL,
    code_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    used_at DATETIME NULL,
    requested_ip_hash CHAR(64) NOT NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_password_reset_user_time(user_id,created_at),
    INDEX idx_password_reset_mobile_time(mobile,created_at),
    CONSTRAINT fk_password_reset_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE system_settings (
    setting_key VARCHAR(80) NOT NULL PRIMARY KEY,
    setting_value TEXT NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sms_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_user_id BIGINT UNSIGNED NULL,
    purpose VARCHAR(40) NOT NULL,
    recipient_masked VARCHAR(24) NOT NULL,
    provider_message_id VARCHAR(100) NULL,
    status VARCHAR(24) NOT NULL,
    error_code VARCHAR(60) NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_sms_logs_created(created_at),
    INDEX idx_sms_logs_purpose(purpose,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE invoice_share_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    request_key CHAR(64) NULL,
    expires_at DATETIME NULL,
    revoked_at DATETIME NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    last_viewed_at DATETIME NULL,
    view_count INT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uq_invoice_share_request_key (request_key),
    INDEX idx_invoice_share_invoice(invoice_id,revoked_at),
    CONSTRAINT fk_invoice_share_invoice FOREIGN KEY(invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default RBAC catalog for a clean installation. INSERT IGNORE preserves later customizations.
INSERT IGNORE INTO roles (id, slug, title, is_system, created_at) VALUES
(1, 'admin', 'مدیر کل', 1, NOW()),
(2, 'manager', 'مدیر', 1, NOW()),
(3, 'accountant', 'حسابدار', 1, NOW()),
(4, 'sales', 'فروشنده', 1, NOW()),
(5, 'operator', 'اپراتور', 1, NOW()),
(6, 'viewer', 'مشاهده‌گر', 1, NOW());

INSERT IGNORE INTO permissions (id, code, title, group_name) VALUES
(1, 'dashboard.view', 'مشاهده داشبورد', 'داشبورد'),
(2, 'reports.view', 'مشاهده گزارش‌های مالی', 'گزارش‌ها'),
(3, 'customers.view', 'مشاهده مشتریان', 'مشتریان'),
(4, 'customers.manage', 'ثبت و ویرایش مشتریان', 'مشتریان'),
(5, 'catalog.view', 'مشاهده کالاها و خدمات', 'کالا و خدمات'),
(6, 'catalog.manage', 'مدیریت کالاها و خدمات', 'کالا و خدمات'),
(7, 'invoices.view', 'مشاهده فاکتورها', 'فاکتورها'),
(8, 'invoices.create', 'ایجاد فاکتور', 'فاکتورها'),
(9, 'invoices.edit', 'ویرایش پیش‌نویس', 'فاکتورها'),
(10, 'invoices.delete', 'حذف پیش‌نویس', 'فاکتورها'),
(11, 'invoices.issue', 'صدور فاکتور', 'فاکتورها'),
(12, 'invoices.pay', 'ثبت پرداخت و اعتبار', 'فاکتورها'),
(13, 'invoices.cancel', 'ابطال فاکتور', 'فاکتورها'),
(14, 'invoices.share', 'ایجاد و ارسال لینک فاکتور', 'فاکتورها'),
(15, 'settings.manage', 'مدیریت اطلاعات فروشنده', 'تنظیمات'),
(16, 'users.manage', 'مدیریت کاربران', 'مدیریت'),
(17, 'roles.manage', 'مدیریت نقش‌ها و مجوزها', 'مدیریت'),
(18, 'sms.manage', 'مدیریت پیامک', 'مدیریت');

-- Default role grants mirror the application's 1.10.0 migration policy.
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.slug = 'admin';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.slug = 'manager' AND p.code NOT IN ('users.manage','roles.manage','sms.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.slug = 'accountant' AND p.code IN
('dashboard.view','reports.view','customers.view','catalog.view','invoices.view','invoices.create','invoices.edit','invoices.issue','invoices.pay','invoices.cancel','invoices.share');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.slug = 'sales' AND p.code IN
('dashboard.view','customers.view','customers.manage','catalog.view','invoices.view','invoices.create','invoices.edit','invoices.share');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.slug = 'operator' AND p.code IN
('dashboard.view','customers.view','customers.manage','catalog.view','invoices.view','invoices.create');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.slug = 'viewer' AND p.code IN
('dashboard.view','reports.view','customers.view','catalog.view','invoices.view');

