SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ------------------------------------------------------------------
-- Customers (minimal but usable for v1)
-- ------------------------------------------------------------------
CREATE TABLE customers (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(190) NOT NULL,
    mobile          VARCHAR(20)  NULL,
    national_id     VARCHAR(20)  NULL,
    is_active       TINYINT(1)   NOT NULL DEFAULT 1,
    created_at      DATETIME     NOT NULL,
    updated_at      DATETIME     NULL,
    INDEX idx_mobile (mobile),
    INDEX idx_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------
-- Sequence for document numbers (row-locked)
-- ------------------------------------------------------------------
CREATE TABLE invoice_sequences (
    doc_type        CHAR(3)      NOT NULL,          -- INV / PRO
    jalali_year     SMALLINT     NOT NULL,
    last_seq        INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (doc_type, jalali_year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------
-- Invoices
-- ------------------------------------------------------------------
CREATE TABLE invoices (
    id                      BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    doc_type                ENUM('INV','PRO') NOT NULL,
    number                  VARCHAR(20)  NULL,
    customer_id             BIGINT UNSIGNED NOT NULL,
    state                   ENUM('draft','issued','cancelled') NOT NULL DEFAULT 'draft',

    global_discount         BIGINT NOT NULL DEFAULT 0,
    extra_cost              BIGINT NOT NULL DEFAULT 0,
    sum_net                 BIGINT NOT NULL DEFAULT 0,
    sum_after_discount      BIGINT NOT NULL DEFAULT 0,
    sum_tax                 BIGINT NOT NULL DEFAULT 0,
    grand_total             BIGINT NOT NULL DEFAULT 0,

    notes                   TEXT NULL,
    cancellation_reason     VARCHAR(500) NULL,

    issued_at               DATETIME NULL,
    cancelled_at            DATETIME NULL,
    created_at              DATETIME NOT NULL,
    updated_at              DATETIME NULL,

    UNIQUE KEY uq_number (number),
    INDEX idx_customer (customer_id),
    INDEX idx_state (state),
    INDEX idx_issued_at (issued_at),
    CONSTRAINT fk_invoices_customer
        FOREIGN KEY (customer_id) REFERENCES customers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------
-- Invoice line items (snapshot of prices & tax at creation time)
-- ------------------------------------------------------------------
CREATE TABLE invoice_items (
    id                      BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id              BIGINT UNSIGNED NOT NULL,
    sort_order              INT NOT NULL,

    description             VARCHAR(500) NOT NULL DEFAULT '',
    quantity_milli          BIGINT NOT NULL,          -- quantity * 1000
    unit_price              BIGINT NOT NULL,

    gross                   BIGINT NOT NULL,
    line_discount           BIGINT NOT NULL,
    net                     BIGINT NOT NULL,
    global_discount_share   BIGINT NOT NULL,
    final                   BIGINT NOT NULL,          -- after all discounts

    taxable                 TINYINT(1) NOT NULL,
    tax_rate_bp             INT NOT NULL,             -- basis points (1000 = 10%)
    tax                     BIGINT NOT NULL,
    total                   BIGINT NOT NULL,          -- final + tax

    CONSTRAINT fk_items_invoice
        FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
    INDEX idx_invoice (invoice_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------
-- Payments
-- ------------------------------------------------------------------
CREATE TABLE payments (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id     BIGINT UNSIGNED NOT NULL,
    invoice_id      BIGINT UNSIGNED NULL,             -- NULL = unallocated / pure credit
    amount          BIGINT NOT NULL,
    kind            ENUM('payment','refund') NOT NULL DEFAULT 'payment',
    tracking_code   VARCHAR(100) NULL,
    notes           VARCHAR(500) NULL,
    created_at      DATETIME NOT NULL,

    INDEX idx_invoice (invoice_id),
    INDEX idx_customer (customer_id),
    CONSTRAINT fk_payments_customer
        FOREIGN KEY (customer_id) REFERENCES customers(id),
    CONSTRAINT fk_payments_invoice
        FOREIGN KEY (invoice_id) REFERENCES invoices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------
-- Customer credit ledger (immutable history)
-- ------------------------------------------------------------------
CREATE TABLE credit_ledger (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id     BIGINT UNSIGNED NOT NULL,
    amount          BIGINT NOT NULL COMMENT '+ = credit added, - = credit used/refunded',
    reason          ENUM(
                        'overpayment',
                        'cancel_to_credit',
                        'cancel_return_credit',
                        'apply_to_invoice',
                        'refund'
                    ) NOT NULL,
    invoice_id      BIGINT UNSIGNED NULL,
    payment_id      BIGINT UNSIGNED NULL,
    notes           VARCHAR(500) NULL,
    created_at      DATETIME NOT NULL,

    INDEX idx_customer (customer_id),
    INDEX idx_invoice (invoice_id),
    CONSTRAINT fk_credit_customer
        FOREIGN KEY (customer_id) REFERENCES customers(id),
    CONSTRAINT fk_credit_invoice
        FOREIGN KEY (invoice_id) REFERENCES invoices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------
-- Audit log
-- ------------------------------------------------------------------
CREATE TABLE audit_logs (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    action          VARCHAR(60)  NOT NULL,
    entity          VARCHAR(40)  NOT NULL,
    entity_id       BIGINT       NOT NULL,
    detail          JSON         NULL,
    created_at      DATETIME     NOT NULL,

    INDEX idx_entity (entity, entity_id),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
