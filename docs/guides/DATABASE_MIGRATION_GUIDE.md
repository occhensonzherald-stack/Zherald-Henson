# Database Migration Guide — QUADRO HUB

## Before upgrading

1. Stop staff from creating transactions and cashiers from receiving payments during the maintenance window.
2. In phpMyAdmin, select `washhub_db` and choose **Export → Quick → SQL → Go**. Keep the backup outside the web root.
3. Copy the existing project directory and preserve `config/config.php` plus uploaded QR/logo files.
4. Test the upgrade against a restored backup before applying it to the live database.

## Automatic upgrade

On application startup, `SchemaMigrator::ensureCurrent()` checks for the assignment fields and history table. The migration is additive and guarded by information-schema existence checks. It adds:

- `transactions.accommodated_by_id`
- `transactions.original_assigned_staff_id`
- `washing_assignment_history`

It also backfills null attribution fields for submitted legacy transactions using the existing `staff_id`. Existing non-null assignment values are preserved.

## Manual upgrade

If automatic migration is not suitable for your deployment:

1. Select the existing QUADRO HUB database in phpMyAdmin.
2. Open the SQL tab.
3. Run `database/migrations/upgrade_staff_assignment.sql`.
4. Confirm that `transactions` has `accommodated_by_id`, `original_assigned_staff_id`, and `assigned_staff_id`, and that `washing_assignment_history` exists.
5. Confirm existing customer, transaction, and payment row counts match the backup.

The script is an upgrade migration, not a fresh-install schema. It uses conditional column/index/foreign-key creation and `CREATE TABLE IF NOT EXISTS`. It does not use `DROP TABLE`, `TRUNCATE`, or delete business records.

## Fresh install versus upgrade

- **Fresh install:** `database/schema/washhub_db.sql` (drops/recreates the application's tables; use only with a new/empty database).
- **Upgrade:** built-in `SchemaMigrator` or `database/migrations/upgrade_staff_assignment.sql` (additive; preserve existing data).

Never import the fresh-install SQL over a live database.

## Rollback

Do not attempt an automatic destructive rollback. If an upgrade fails, preserve the error log and restore the pre-upgrade database backup and project copy. Reconcile any transactions created after the backup before restoring production data.
