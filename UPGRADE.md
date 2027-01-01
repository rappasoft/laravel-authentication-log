# Upgrade Guide

## Upgrading an existing 6.x installation to 6.1.4

When several suspicious activity checks trigger on one login, the encoded reasons can exceed the original 255-character limit. Version 6.1.4 stores them as nullable long text. Existing applications need the new migration even if earlier migrations have already run.

Back up the authentication log and check `authentication-log.table_name` and `authentication-log.db_connection`. Update the package and publish without `--force` to preserve existing migrations.

```bash
composer require "rappasoft/laravel-authentication-log:^6.1.4"
php artisan vendor:publish --provider="Rappasoft\LaravelAuthenticationLog\LaravelAuthenticationLogServiceProvider" --tag="authentication-log-migrations"
php artisan migrate:status
```

Review the pending migrations before running `php artisan migrate`. On an up-to-date 6.x database, expect `*_widen_suspicious_reason_in_authentication_log_table.php`. If you renamed a published migration, check for a duplicate create or feature migration first. Schedule the column change during a maintenance window if your database needs to lock a large table.

The widening migration preserves existing reasons and nulls. Rolling back this migration leaves the column wide so older code can still read long reasons. It cannot recover data previously truncated by the database.

## Upgrading from v5.x (or earlier) to v6.x

Version 6.x introduces new features that require additional database columns. This guide will help you upgrade your existing installation.

### What's New in v6.x

- Device fingerprinting
- Suspicious activity detection
- Session management
- Device trust management
- Webhook support
- Export functionality
- Enhanced query scopes

### Upgrade Steps

1. **Update the package:**
   ```bash
   composer require "rappasoft/laravel-authentication-log:^6.1.4"
   ```

2. **Publish the upgrade migration:**
   ```bash
   php artisan vendor:publish --provider="Rappasoft\LaravelAuthenticationLog\LaravelAuthenticationLogServiceProvider" --tag="authentication-log-migrations"
   ```

3. **Run the migrations:**
   ```bash
   php artisan migrate
   ```

   The upgrade migration (`*_add_new_features_to_authentication_log_table.php`) will:
   - Check if each new column already exists
   - Only add columns that don't exist
   - Preserve all existing data
   - Set safe default values for new columns

### New Database Columns

The following columns will be added to your `authentication_log` table:

- `device_id` (string, nullable, indexed) - Unique device fingerprint
- `device_name` (string, nullable) - Human-readable device name
- `is_trusted` (boolean, default: false) - Whether the device is trusted
- `last_activity_at` (timestamp, nullable) - Last activity timestamp
- `is_suspicious` (boolean, default: false) - Suspicious activity flag
- `suspicious_reason` (long text, nullable) - Reason for suspicious flag

### Requirements

Authentication Log 6.1+ requires PHP 8.2 or later with Laravel 11 or 12, or PHP 8.3 or later with Laravel 13. Use the latest patched Laravel 12 or 13 release. Laravel 11 has reached the end of security support.

If you use Laravel 10, see Authentication Log 3.x. Upgrade Laravel before installing 6.x.

### Rollback

The 6.1.4 widening migration intentionally leaves the column wide on rollback. Rolling back the earlier feature migration drops its columns and their contents. Back up the table and review the migration batch before rolling back. Older application code can use the widened column without a schema rollback.

### Troubleshooting

**Issue: Migration fails with "Column already exists"**

This shouldn't happen as the migration checks for column existence. If it does, you can manually check and skip adding existing columns.

**Issue: Existing logs don't have device_id**

This is expected. Only new authentication logs will have device fingerprints. Existing logs receive `false` for new boolean flags and `null` for other new columns.

**Issue: Features not working after upgrade**

- Ensure you're running Laravel 11.x, 12.x, or 13.x for new features
- Check that migrations ran successfully: `php artisan migrate:status`
- Clear config cache: `php artisan config:clear`

### Need Help?

If you encounter any issues during the upgrade, please:
1. Check the [documentation](https://rappasoft.com/docs/laravel-authentication-log)
2. Review the [changelog](CHANGELOG.md)
3. Open an issue on [GitHub](https://github.com/rappasoft/laravel-authentication-log/issues)

