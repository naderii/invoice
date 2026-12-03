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
