# Database migrations

## 1.3.0 -> 1.4.0

Purpose: add `OFF` as a third document type for unofficial invoices. Existing `INV` (invoice) and `PRO` (proforma) rows are not rewritten. Their sequence counters are preserved.

Run `sql/migrations/1.3.0_to_1.4.0.sql` once, after a database backup.

Expected resulting types:
- `INV`: official invoice (existing behavior; payment workflow enabled)
- `PRO`: proforma (existing behavior)
- `OFF`: unofficial invoice (separate `OFF-YYYY-XXXXXX` sequence; no payment workflow)

The migration changes only the enum and the sequence-type check constraint. It does not delete or update invoice/customer/payment rows.

Do not import `sql/schema.sql` into an existing database. It is the fresh-install schema.


## Fresh install schema (1.11.3)

`sql/schema.sql` is the canonical fresh-install structure for 1.11.3. It defines all 23 application tables, including `app_migrations`, and seeds the default RBAC roles, permissions, and grants. The installer executes this file only against a new/empty database. **Do not import it over an existing production database.**

For an existing 1.11.2 database matching the supplied export, no schema migration is required for 1.11.3: its 23 tables and column sets already match the corrected schema. Keep the existing data and settings.


## 1.11.4

Version 1.11.4 adds the self-service account password page and completes the SMS OTP recovery UX. It does not change database structure or seed data. No migration is required for existing 1.11.3 databases. Keep the existing user records, `password_reset_tokens`, `sms_logs`, `system_settings`, and all financial data.
