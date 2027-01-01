---
title: Installation
weight: 1
---

## Requirements

Use the latest patched release of Laravel 12 or 13 and a [supported PHP version](https://www.php.net/supported-versions.php).

| Laravel | Authentication Log | PHP versions tested in CI |
| --- | --- | --- |
| 12.x | 6.x | 8.2–8.5 |
| 13.x | 6.1+ | 8.3–8.6 |

Authentication Log 6.1+ still accepts Laravel 11 with PHP 8.2 or later. Laravel 11 has reached the end of [security support](https://laravel.com/docs/releases#support-policy). CI no longer tests it. If Composer blocks installation on Laravel 11, upgrade Laravel and keep Composer's security checks enabled.

For legacy Laravel 10 applications, see Authentication Log 3.x. Upgrade Laravel before installing 6.x.

## Installation

You can install the package via composer:

```bash
composer require rappasoft/laravel-authentication-log
```

## Optional Dependencies

### Location Features

If you want location tracking features, you must also install `torann/geoip`:

```bash
composer require torann/geoip
```

### SMS Notifications

For SMS notifications via Vonage (formerly Nexmo), install the Vonage package:

```bash
composer require laravel/vonage-notification-channel
```

### Slack Notifications

For Slack notifications, ensure you have the Slack notification channel configured in your Laravel application.

## Next Steps

After installation, you should:

1. [Configure the package](https://rappasoft.com/docs/laravel-authentication-log/v6/start/configuration)
2. Add the `AuthenticationLoggable` trait to your User model
3. Publish and run migrations
4. (Optional) Configure notifications and webhooks
