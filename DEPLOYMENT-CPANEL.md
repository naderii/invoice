# cPanel deployment

For the unified development + cPanel package, follow [`docs/CPANEL-DEPLOYMENT.md`](docs/CPANEL-DEPLOYMENT.md).

- Back up application files and the database before every upgrade.
- Fresh install: use `install.php` only with a new, empty database.
- Existing installation: preserve the real config and uploads, replace only the files listed for the matching upgrade path, then run only the documented migration for that path.
- Never import `sql/schema.sql` into a database that already contains data.
- The 1.5.1 to 1.5.2 upgrade requires no database migration.


## Upgrade 1.6.1 → 1.7.0

No database migration is required. Back up files and database, then replace `public/app.php`, `assets/app.css`, `sw.js`, `manifest.webmanifest`, and the documentation files. Preserve real config files and `uploads/`. Do not import `sql/schema.sql`. Verify the Reports page, date range filter, CSV export, and browser print after deployment. The PWA cache namespace is now `invoice-static-v4`.
