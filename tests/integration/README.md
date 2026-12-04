# Database integration tests

These tests exercise `InvoiceService` against a real MySQL/MariaDB database. They are deliberately separate from `tests/run.php` and **never create, migrate, truncate, or drop tables**.

## 1. Create a disposable database

Create a fresh database whose name contains a separate `test` segment, for example `invoice_test`, with the same MySQL/MariaDB major version and SQL mode intended for production. Import `sql/schema.sql` into that database using phpMyAdmin or the MySQL client:

```bash
mysql -u invoice_test_user -p invoice_test < sql/schema.sql
```

Grant the test account only the privileges needed by the schema and test runner. Do not point this runner at the production database. The runner refuses database names that do not contain a separate `test` segment.

## 2. Configure environment variables

```bash
export INVOICE_TEST_DB_DSN='mysql:host=127.0.0.1;dbname=invoice_test;charset=utf8mb4'
export INVOICE_TEST_DB_USER='invoice_test_user'
export INVOICE_TEST_DB_PASSWORD='replace-with-test-password'
export INVOICE_TEST_ALLOW_WRITE=1
```

`INVOICE_TEST_ALLOW_WRITE=1` is a second explicit opt-in because tests insert customers, invoices, payments, sequence rows, and audit rows. A fresh disposable database is strongly recommended. Tests intentionally retain generated rows for diagnosis; recreate the test database when a clean run is required.

## 3. Run

```bash
php tests/integration/run.php
```

The current integration suite verifies OFF tax suppression, issue-and-payment settlement, idempotency protection, and financial operations for an inactive historical customer. It does not yet simulate concurrent sessions or test every cancellation/refund/reversal path.


## 4. Multi-process concurrency checks (1.8.8)

After completing the same isolated database setup above, run:

```bash
php tests/integration/concurrency.php
```

This separate runner forks independent PHP workers and verifies:

- Two simultaneous requests with the same payment idempotency key produce exactly one payment.
- Two simultaneous credit-consumption requests on separate invoices of the same customer cannot spend more than the customer's available credit.

Requirements: `pdo_mysql`, `pcntl`, and `sockets`. The test writes fixture rows and retains them for diagnosis. Run it only against a disposable database whose name contains a separate `test` segment and only after setting `INVOICE_TEST_ALLOW_WRITE=1`.
