# cPanel deployment

For the unified development + cPanel package, follow [`docs/CPANEL-DEPLOYMENT.md`](docs/CPANEL-DEPLOYMENT.md).

- Fresh install: use `install.php` only with a new, empty database.
- Existing installation: preserve the real config and uploads, replace only application source files, then run the matching one-time SQL migration.
- Never import `sql/schema.sql` into a database that already contains data.
