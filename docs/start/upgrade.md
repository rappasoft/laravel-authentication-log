---
title: Upgrade Guide
weight: 3
---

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

Version 6.x introduces new features that require additional database columns. This guide will help you upgrade your existing installation safely.

## What's New in v6.x

- 🔐 **Device Fingerprinting** - Reliable device identification using SHA-256 hashing
- 🚨 **Suspicious Activity Detection** - Automatically detects multiple failed logins, rapid location changes, and unusual login times
- 📊 **Session Management** - View active sessions, revoke specific sessions, or logout all other devices
- 🛡️ **Device Trust Management** - Mark devices as trusted, manage device names, and require trusted devices for sensitive actions
- ⚡ **Rate Limiting** - Prevents notification spam with configurable rate limits
- 🔔 **Webhook Support** - Send webhooks to external services for authentication events
- 📤 **Export Functionality** - Export authentication logs to CSV or JSON format
- 🎯 **Enhanced Query Scopes** - Powerful query scopes for filtering logs

## Upgrade Steps

### 1. Update the Package

```bash
composer require "rappasoft/laravel-authentication-log:^6.1.4"
```

### 2. Publish the Upgrade Migration

```bash
php artisan vendor:publish --provider="Rappasoft\LaravelAuthenticationLog\LaravelAuthenticationLogServiceProvider" --tag="authentication-log-migrations"
```

The package publishes three migrations.
- The main migration (if you haven't published it before)
- The upgrade migration (`*_add_new_features_to_authentication_log_table.php`)
- The widening migration (`*_widen_suspicious_reason_in_authentication_log_table.php`)

### 3. Run the Migrations

```bash
php artisan migrate
```

The upgrade migration will:
- ✅ Check if each new column already exists
- ✅ Only add columns that don't exist
- ✅ Preserve all existing data
- ✅ Set safe default values for new columns

## New Database Columns

The following columns will be added to your `authentication_log` table:

| Column | Type | Default | Description |
|--------|------|---------|-------------|
| `device_id` | string (nullable, indexed) | `null` | Unique device fingerprint |
| `device_name` | string (nullable) | `null` | Human-readable device name |
| `is_trusted` | boolean | `false` | Whether the device is trusted |
| `last_activity_at` | timestamp (nullable) | `null` | Last activity timestamp |
| `is_suspicious` | boolean | `false` | Suspicious activity flag |
| `suspicious_reason` | long text (nullable) | `null` | Reason for suspicious flag |

## Requirements

Authentication Log 6.1+ requires PHP 8.2 or later with Laravel 11 or 12, or PHP 8.3 or later with Laravel 13. Use the latest patched Laravel 12 or 13 release. Laravel 11 has reached the end of security support.

If you use Laravel 10, see Authentication Log 3.x. Upgrade Laravel before installing 6.x.

## What Happens to Existing Data?

- ✅ **All existing authentication logs are preserved**
- ✅ **No data is modified or deleted**
- ✅ **Existing logs receive the defaults above**, including `false` for the two boolean flags
- ✅ **Only new authentication logs created after the upgrade will populate the new columns**

## Rollback

The 6.1.4 widening migration intentionally leaves the column wide on rollback. Rolling back the earlier feature migration drops its columns and their contents. Back up the table and review the migration batch before rolling back. Older application code can use the widened column without a schema rollback.

## Troubleshooting

### Migration Fails with "Column Already Exists"

This shouldn't happen as the migration checks for column existence. If it does:

1. Check which columns already exist:
   ```bash
   php artisan tinker
   >>> Schema::hasColumn('authentication_log', 'device_id')
   ```

2. Run `php artisan migrate:status` and compare the published migrations with the table schema. Resolve duplicate migrations before retrying.

### Existing Logs Don't Have Device IDs

This is **expected behavior**. Only new authentication logs created after the upgrade will have device fingerprints. Existing logs will have `null` values, which is safe.

### Features Not Working After Upgrade

1. **Check Laravel version:**
   ```bash
   php artisan --version
   ```
   New features require Laravel 11.x, 12.x, or 13.x.

2. **Verify migrations ran successfully:**
   ```bash
   php artisan migrate:status
   ```

3. **Clear config cache:**
   ```bash
   php artisan config:clear
   ```

4. **Check that columns exist:**
   ```bash
   php artisan tinker
   >>> Schema::hasColumn('authentication_log', 'device_id')
   >>> Schema::hasColumn('authentication_log', 'is_suspicious')
   ```

### Migration Runs But No Columns Added

1. Check if the table exists:
   ```bash
   php artisan tinker
   >>> Schema::hasTable('authentication_log')
   ```

2. Check the migration file was published correctly:
   ```bash
   ls -la database/migrations/*add_new_features*
   ```

3. Check migration logs:
   ```bash
   php artisan migrate:status
   ```

## Verification

After upgrading, verify everything works:

```php
// In tinker or a test route
$user = \App\Models\User::firstOrFail();

// Basic functionality (works on all Laravel versions)
$user->authentications()->count();
$user->lastLoginAt();

$user->getLoginStats();
$user->getDevices();
$user->getActiveSessions();
```

## Need Help?

If you encounter any issues during the upgrade:

1. Check the [main documentation](https://rappasoft.com/docs/laravel-authentication-log)
2. Review the [changelog](https://github.com/rappasoft/laravel-authentication-log/blob/main/CHANGELOG.md)
3. Open an issue on [GitHub](https://github.com/rappasoft/laravel-authentication-log/issues)

## Next Steps

After upgrading:

1. Review the [configuration options](https://rappasoft.com/docs/laravel-authentication-log/v6/start/configuration) for new features
2. Check out the [usage examples](https://rappasoft.com/docs/laravel-authentication-log/v6/usage/getting-logs) for new features
3. Configure [suspicious activity detection](https://rappasoft.com/docs/laravel-authentication-log/v6/usage/suspicious-activity)
4. Set up [webhooks](https://rappasoft.com/docs/laravel-authentication-log/v6/usage/webhooks) if needed

