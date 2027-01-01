# Prof. Designs Guardian

Lightweight WordPress Maintenance & Monitoring. Keeps WordPress updated, watches for errors and blocks risky changes.

## Features
- Automatic WordPress core updates
- Automatic plugin updates (with optional per-plugin exclusions)
- Automatic theme updates
- Fatal PHP error monitoring
- Website health checks
- Health endpoint with monitor-friendly HTTP status (200/503)
- Smart email notifications
- Anti-flood protection
- File editor protection (blocks theme/plugin editors)
- Plugin/theme installation lockdown (optional)
- XML-RPC disabled by default (can be enabled per site)
- Upload security hardening
- Malicious file upload prevention
- MU plugin compatible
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
// define('PROFDESIGNS_GUARDIAN_XMLRPC', 'restricted');
```

Everything else is on by default.

## Optional wp-config.php Settings

**By default (no configuration needed):**
- Auto-updates: **ENABLED**
- Manual changes: **BLOCKED**
- Email alerts: sent to site admin email. The same error is emailed once per 24 hours; if sending fails, all Guardian emails pause for 15 minutes

**To customize, add these constants to wp-config.php:**

```php
// Custom email for priority support alerts (optional)
// Default: site admin email from Settings → General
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

// XML-RPC (xmlrpc.php): false (disabled), 'restricted' (enabled without pingbacks) or true (WordPress default)
// Default: false (disabled, 403)
define('PROFDESIGNS_GUARDIAN_XMLRPC', 'restricted');

// Block all SVG uploads (users without unfiltered_upload)
// Default: true (SVG files with no scripts in them are allowed; SVG itself must be enabled by a plugin)
define('PROFDESIGNS_GUARDIAN_ALLOW_SVG', false);
```

### XML-RPC

XML-RPC (`xmlrpc.php`) is the older remote API, a common target for password guessing and pingback abuse. It is **disabled by default**.

| `PROFDESIGNS_GUARDIAN_XMLRPC` | Effect |
|---|---|
| not defined / `false` (default) | `xmlrpc.php` returns `403`; discovery link, pingback URL and `X-Pingback` header removed |
| `'restricted'` | XML-RPC works, but without pingbacks |
| `true` | WordPress default behaviour |

- Enable it only on sites that need it, typically Jetpack or older publishing apps. Prefer `'restricted'` over `true`.
- To see whether something still uses it, turn on `WP_DEBUG_LOG`: every blocked request is logged with its user agent.
- XML-RPC login protection is left to the login security plugin (Wordfence).

### Upload Checks

Every upload path is checked: Media Library and form uploads, REST media uploads, files fetched from a URL, and XML-RPC media uploads.

- **Name:** executable extensions (`.php`, `.phtml`, `.phar`, `.sh`, `.exe`…), double extensions (`shell.php.jpg`; website addresses like `www.example.com.jpg` are allowed), `.user.ini`, `.htaccess`, known web-shell names.
- **Type:** WordPress's own check that the content matches the extension, also on XML-RPC uploads where core skips it.
- **Scripts in the browser:** HTML and JavaScript are blocked unless the user has `unfiltered_upload` (stops e.g. an editor uploading a file that attacks an admin). SVG files up to 5 MB are allowed when no scripts are found in them (pair with an SVG sanitizer plugin); set `PROFDESIGNS_GUARDIAN_ALLOW_SVG` to `false` to block all SVG.

**Security Protection Levels:**
- **File editing** - Always blocked (theme/plugin editors disabled)
- **Plugin/Theme modifications** - Blocked by default via `PROFDESIGNS_GUARDIAN_LOCK_MODS`
- **Automatic updates** - Enabled by default via `PROFDESIGNS_GUARDIAN_AUTO_UPDATES`; runs at filter priority 999 to override any per-plugin/theme opt-outs. Core updates (including major versions) are forced too, **unless** `WP_AUTO_UPDATE_CORE` is defined in `wp-config.php` — then WordPress's own setting is respected. Two WordPress safety stops are never overridden: releases flagged as not safe to auto-update, and a core update that already failed. After a critical core failure, automatic core updates stay paused until one manual core update succeeds.
- **Excluded plugins** - Plugins listed in `PROFDESIGNS_GUARDIAN_AUTO_UPDATE_EXCLUDE` (or via the `prof_guardian_auto_update_excluded_plugins` filter) are never auto-updated and show "Auto-updates disabled" on the Plugins screen. All other plugins are still forced. Because the default lock also blocks manual updates, update an excluded plugin by temporarily setting `PROFDESIGNS_GUARDIAN_LOCK_MODS` to `false` (see below).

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

Admins can still deactivate active plugins for recovery/troubleshooting.

When locked, the UI elements for these actions are automatically hidden to avoid confusion.

This uses the same core mechanism as `DISALLOW_FILE_MODS` (the `file_mod_allowed` filter, `capability_update_core` context), but leaves automatic updates and Site Health working, and can be temporarily disabled for maintenance without deactivating the plugin.

The uploads `.htaccess` protection is written as a `# BEGIN/END Prof Designs Guardian` block, so rules added by other plugins in the same file are preserved.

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

To ensure Guardian is always active and cannot be accidentally deactivated, install it as a Must-Use (MU) plugin.

### Steps:
1. Upload the `prof-designs-guardian` folder to `wp-content/mu-plugins/`
2. Upload the `prof-designs-guardian-loader.php` file to `wp-content/mu-plugins/`
3. (Optional) Run `composer install --no-dev` for optimized autoloading

**Note**: Composer is optional. The plugin includes a fallback autoloader that works without Composer.

The loader file is included in the plugin package for convenience.

## Architecture

Guardian uses a modern Laravel/Sage-inspired architecture with:

- **Service Providers**: Modular bootstrapping of features
- **Dependency Injection**: Container-based service resolution (use closures for complex dependencies)
- **PSR-4 Autoloading**: Modern namespace-based class loading
- **Application Container**: Centralized service management
- **Single Responsibility**: Each service handles one specific concern
- **Health Endpoint**: `/wp-json/prof-guardian/v1/health` (authenticated administrators only)
   Returns HTTP `200` when healthy, HTTP `503` when unhealthy.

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