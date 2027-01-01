## Changelog

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/), and this project adheres
to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

**Types of changes**
- `Added` for new features.
- `Changed` for changes in existing functionality.
- `Fixed` for any bug fixes.
- `Security` in case of vulnerabilities.
- `Deprecated` for soon-to-be removed features.
- `Removed` for now removed features.

## 1.2.0 - 04.01.2027
- `Added` Exclude plugins from auto-updates: `PROFDESIGNS_GUARDIAN_AUTO_UPDATE_EXCLUDE`, filter `prof_guardian_auto_update_excluded_plugins` (#11)
- `Added` Health check detects a broken front page (5xx except 503, blank, or not loading) and re-checks every 5 minutes before the alert
- `Changed` Activation email lists only active features
- `Changed` Fewer database queries per request; `Requires at least: 5.7` header
- `Fixed` Fatal-error alert crash when `wp_mail()` isn't loaded yet
- `Fixed` Fatal-error alert could stop WordPress from undoing a plugin auto-update that crashes the site
- `Fixed` Fatal-error alert often not sent when the site ran out of memory
- `Fixed` Fatal-error alert floods: errors that differ only by numbers count as one; max 25 emails / 24 h
- `Fixed` Hourly health check lost if Action Scheduler could not save it
- `Fixed` Alerts slowing down the site while the mail server is down: one email at a time, 15 s timeout, 15 min pause after a failure
- `Fixed` Auto-updates overriding `WP_AUTO_UPDATE_CORE` and WordPress's own safety stops
- `Fixed` Auto-update emails: success emails sent anyway if another plugin changed them; crash if its filter returned nothing
- `Fixed` `PROFDESIGNS_GUARDIAN_AUTO_UPDATES` set to `0` not turning updates off
- `Fixed` `E_STRICT` deprecation on PHP 8.4; HTML entities in email subjects/bodies
- `Fixed` Site going down when the plugin folder is missing or damaged; administrators see a notice instead
- `Fixed` New installs giving administrators back capabilities the site owner had removed
- `Fixed` `upload_plugins` / `upload_themes` caps added to administrators by 1.1.x; now removed
- `Security` Lock mode now binds multisite super admins too (core `file_mod_allowed`)
- `Security` Lock mode bypass via `wp-activate.php`; replace `prof-designs-guardian-loader.php` in `mu-plugins/` when updating
- `Security` File editors stay blocked even if `wp-config.php` or another plugin allows them
- `Security` Function arguments and URL query strings (passwords, reset keys) removed from fatal-error emails
- `Security` Log forging via control characters
- `Removed` Health endpoint `/wp-json/prof-guardian/v1/health`; the hourly check and its emails stay
- `Removed` Hourly checks of PHP version, core files, database and memory, which could not show a problem with the site
- `Removed` Upload file name checks and PHP block in the uploads folder; existing `.htaccess` / `index.php` files stay
- `Removed` Lock-mode and Site Health workarounds already covered by WordPress core
- `Removed` Unused `PROF_GUARDIAN_VERSION` and `PROF_GUARDIAN_PLUGIN_DIR` constants

## 1.1.1 - 08.07.2026
- `Fixed` `auto_update_*` hooks registered at priority 999 to override plugin/theme opt-out filters
- `Fixed` `$item` never received by update callbacks; `add_filter` arg count corrected to 2
- `Fixed` `enablePluginUpdates`, `enableThemeUpdates`, `enableCoreUpdates` unconditionally return `true`
- `Added` `logAutoUpdateResults` on `automatic_updates_complete` — logs failed items only; silent on a clean run

## 1.1.0 - 27.06.2026
- `Added` vendor directory to repository for Composer dependencies
- `Changed` `LOCK_BLOCKED_CAPS` visibility from `protected` to `public`
- `Changed` Capability migration key bumped to `prof_guardian_caps_restored_v3`
- `Fixed` Log timezone mismatch on early-bootstrap `error_log` calls
- `Fixed` Fatal `TypeError` in `filterPluginThemeUpdateEmail`
- `Fixed` Success-only auto-update email suppression via `pre_wp_mail`
- `Fixed` Administrator role missing theme and plugin modification caps after plugin removal
- `Removed` Per-request auto-update log noise
- `Removed` Recoverable error handler (`set_error_handler`)
- `Removed` Dead `filterPluginUpdateEmail` and `filterThemeUpdateEmail` methods
- `Removed` Unused `PROF_GUARDIAN_PLUGIN_FILE` constant
- `Removed` `PROFDESIGNS_GUARDIAN_CAPTURE_DEPRECATED` and `PROFDESIGNS_GUARDIAN_LOG_THIRD_PARTY_WARNINGS` constants

## 1.0.0 - 01.06.2026
- `Added` Laravel/Sage-inspired architecture with service providers and dependency injection
- `Added` PSR-4 autoloading and modern namespaced plugin structure
- `Added` Automatic WordPress core, plugin, and theme updates
- `Added` Fatal PHP error monitoring with email notifications
- `Added` REST API health check endpoint with consecutive failure tracking
- `Added` HTTP 503 health-check response for unhealthy status
- `Added` File editor protection (disables theme/plugin editors)
- `Added` Plugin and theme installation lockdown with capability-level enforcement
- `Added` Upload directory security hardening and malicious file prevention
- `Added` Smart email alert throttling and auto-update filtering
- `Added` Performance optimizations (health checks, capability filters)
- `Added` Configuration constants and security logging notifications
