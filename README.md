# Prof. Designs Guardian

Lightweight WordPress Maintenance & Monitoring. Keeps WordPress updated, watches for errors and blocks risky changes.

## Features
- Automatic WordPress core updates
- Automatic plugin updates (with optional per-plugin exclusions)
- Automatic theme updates
- Fatal PHP error monitoring
- Hourly health check that alerts when the front page is broken or blank
- Smart email notifications
- Anti-flood protection
- File editor protection (blocks theme/plugin editors)
- Plugin/theme installation lockdown (optional)
- Runs as a must-use (MU) plugin
- Secure local-first architecture

## Philosophy
Guardian is designed around a simple principle:

- no remote control
- no external dependencies
- no unnecessary noise

If the website works correctly, Guardian stays silent.
If problems appear, Guardian notifies administrators intelligently.

## Quick Setup

Minimum setup for most sites. Paste into `wp-config.php`, above the `/* That's all, stop editing! */` line, and change the email:

```php
/* Prof Designs Guardian */
// define('PROFDESIGNS_GUARDIAN_AUTO_UPDATES', false);
// define('PROFDESIGNS_GUARDIAN_LOCK_MODS', false);
define('PROFDESIGNS_GUARDIAN_EMAIL', 'alerts@example.com'); // CHANGE: where alerts are sent

// Uncomment only if the site needs it:
// define('PROFDESIGNS_GUARDIAN_AUTO_UPDATE_EXCLUDE', ['woocommerce']);
```

Everything else is on by default.

## Optional wp-config.php Settings

**By default (no configuration needed):**
- Auto-updates: **ENABLED**
- Manual changes: **BLOCKED**
- Email alerts: sent to site admin email. The same error is emailed once per 24 hours; if sending fails, all Guardian emails pause for 15 minutes
- Health check: **every hour**. If the front page returns a server error (5xx, except 503), is blank or does not load within 15 seconds, Guardian checks again every 5 minutes and sends an email after the third failure. Some hosts do not let a site load its own pages; there, a page that does not load is ignored. The check runs on WP-Cron, so a site that is completely down still needs an outside monitor
- Logging: written to WordPress's debug log when both `WP_DEBUG` and `WP_DEBUG_LOG` are on. Failed emails are always logged

**To customize, add these constants to wp-config.php:**

```php
// Custom email for priority support alerts (optional)
// Default: site admin email from Settings → General
// Set to false (without quotes) to turn off all Guardian emails
define('PROFDESIGNS_GUARDIAN_EMAIL', 'alerts@example.com');

// To DISABLE plugin/theme modification lock (when you need to install/update manually):
// Default: true (locked for security)
define('PROFDESIGNS_GUARDIAN_LOCK_MODS', false);

// To DISABLE automatic updates (not recommended):
// Default: true (auto-updates enabled)
define('PROFDESIGNS_GUARDIAN_AUTO_UPDATES', false);

// To EXCLUDE specific plugins from automatic updates (e.g. plugins holding sensitive data
// that you update manually). Use the plugin folder name or its basename.
// Default: none excluded
define('PROFDESIGNS_GUARDIAN_AUTO_UPDATE_EXCLUDE', ['woocommerce', 'my-plugin/my-plugin.php']);
```

**Security Protection Levels:**
- **File editing** - Always blocked (theme/plugin editors disabled)
- **Plugin/Theme modifications** - Blocked by default via `PROFDESIGNS_GUARDIAN_LOCK_MODS`
- **Editor role** - When Guardian is first set up, it removes plugin and theme rights (install, activate, update, delete) from Editors, in case a role plugin gave them. They stay removed if Guardian is deleted
- **Automatic updates** - Enabled by default via `PROFDESIGNS_GUARDIAN_AUTO_UPDATES`; runs at filter priority 999 to override any per-plugin/theme opt-outs. Core updates (including major versions) are forced too, **unless** `WP_AUTO_UPDATE_CORE` is defined in `wp-config.php` — then WordPress's own setting is respected. Two WordPress safety stops are never overridden: releases flagged as not safe to auto-update, and a core update that already failed. After a critical core failure, automatic core updates stay paused until one manual core update succeeds.
- **Excluded plugins** - Plugins listed in `PROFDESIGNS_GUARDIAN_AUTO_UPDATE_EXCLUDE` (or via the `prof_guardian_auto_update_excluded_plugins` filter) are never auto-updated. While `PROFDESIGNS_GUARDIAN_LOCK_MODS` is `false`, the Plugins screen shows "Auto-updates disabled" for them. All other plugins are still forced. Because the default lock also blocks manual updates, update an excluded plugin by temporarily setting `PROFDESIGNS_GUARDIAN_LOCK_MODS` to `false` (see below).

**Configuration Scenarios:**

1. **Maximum Security (Default)**
   ```php
   // No constants needed - both default to true
   // - Auto-updates: ENABLED
   // - Manual changes: BLOCKED
   ```

2. **Disable Auto-Updates, Keep Security**
   ```php
   define('PROFDESIGNS_GUARDIAN_AUTO_UPDATES', false);
   // - Auto-updates: DISABLED
   // - Manual changes: BLOCKED (you'll need LOCK_MODS=false to update manually)
   ```

3. **Allow Manual Changes, Keep Auto-Updates**
   ```php
   define('PROFDESIGNS_GUARDIAN_LOCK_MODS', false);
   // - Auto-updates: ENABLED
   // - Manual changes: ALLOWED
   ```

4. **Disable Everything**
   ```php
   define('PROFDESIGNS_GUARDIAN_AUTO_UPDATES', false);
   define('PROFDESIGNS_GUARDIAN_LOCK_MODS', false);
   // - Auto-updates: DISABLED
   // - Manual changes: ALLOWED
   ```

When `PROFDESIGNS_GUARDIAN_LOCK_MODS` is `true` (default), no admin user (including multisite super admins) can:
- Install plugins from repository or upload .zip files
- Install or upload themes
- Delete plugins or themes
- Manually update plugins or themes via admin dashboard
- Manually update WordPress itself

Admins can still deactivate active plugins for recovery/troubleshooting.

When locked, the UI elements for these actions are automatically hidden to avoid confusion.

This uses the same core mechanism as `DISALLOW_FILE_MODS` (the `file_mod_allowed` filter, `capability_update_core` context), but leaves automatic updates and Site Health working, and can be temporarily disabled for maintenance without deactivating the plugin.

### Temporarily Enable Manual Changes
When you need to manually install/update plugins or themes:

1. Add to `wp-config.php`:
   ```php
   define('PROFDESIGNS_GUARDIAN_LOCK_MODS', false);
   ```
2. Perform your maintenance work
3. Remove the line or set it back to `true`

The changes take effect automatically on the next admin page load. No need to deactivate the plugin.

## Installation as Must-Use Plugin

Guardian is made to run only as a Must-Use (MU) plugin, so it is always active and cannot be accidentally deactivated. Do not install it as a normal plugin.

If it is already active as a normal plugin, deactivate and delete it first. With both copies active, the whole site goes down, including the login page.

### Steps:
1. Upload the `prof-designs-guardian` folder to `wp-content/mu-plugins/`
2. Upload the `prof-designs-guardian-loader.php` file to `wp-content/mu-plugins/`

The loader file is included in the plugin package for convenience.

### Updating
Do not upload the new files over the old ones: while old and new files are mixed, the site can go down. Swap the folders instead:

1. Replace `prof-designs-guardian-loader.php` in `wp-content/mu-plugins/` with the new one
2. Upload the new folder next to the old one as `prof-designs-guardian-new`
3. Rename the old folder to `prof-designs-guardian-old`, then the new one to `prof-designs-guardian`
4. Check that the site works and delete `prof-designs-guardian-old`

If the plugin folder is missing or damaged, the site keeps running without Guardian and administrators see a notice in the dashboard. On PHP 7.4 some missing files can still take the site down.

### Removing Guardian
1. Delete `prof-designs-guardian-loader.php` and then the `prof-designs-guardian` folder from `wp-content/mu-plugins/`
2. Delete the `PROFDESIGNS_GUARDIAN_*` lines from `wp-config.php`

The `prof_guardian_*` options and the hourly event `prof_guardian_run_health_check` stay in the database, but do nothing without Guardian. To remove the event, run `wp cron event delete prof_guardian_run_health_check`. On sites with Action Scheduler (for example WooCommerce), also cancel `prof_guardian_run_health_check_action` under Tools → Scheduled Actions. Otherwise it is listed there as failed.

## Architecture

Guardian uses a modern Laravel/Sage-inspired architecture with:

- **Service Providers**: Modular bootstrapping of features
- **Dependency Injection**: Container-based service resolution (use closures for complex dependencies)
- **PSR-4 Autoloading**: Modern namespace-based class loading
- **Application Container**: Centralized service management
- **Single Responsibility**: Each service handles one specific concern

### For Developers

If you're extending Guardian or integrating it with other plugins:

```php
// Access the application container
$app = guardian();

// Resolve services
$security = $app->make(\ProfDesigns\Guardian\Services\SecurityService::class);
$mailer = $app->make(\ProfDesigns\Guardian\Services\MailerService::class);

// Exclude plugins from Guardian's forced auto-updates (folder name or basename)
add_filter('prof_guardian_auto_update_excluded_plugins', function (array $excluded) {
   $excluded[] = 'my-data-plugin';
   return $excluded;
});

// Register custom services
$app->singleton(MyCustomService::class, function ($app) {
   return new MyCustomService($app->make(SomeDependency::class));
});
```