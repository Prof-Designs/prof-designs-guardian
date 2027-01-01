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
- `Added` Per-plugin auto-update exclusions: `PROFDESIGNS_GUARDIAN_AUTO_UPDATE_EXCLUDE`, filter `prof_guardian_auto_update_excluded_plugins` (#11)
- `Added` Health check detects a broken front page (5xx except 503, or blank) and checks again every 5 minutes before the alert
- `Changed` Activation email lists only the features that are switched on
- `Changed` Plugin description now starts with "Lightweight WordPress Maintenance & Monitoring"
- `Changed` Fewer DB queries per request (health-check scheduling, autoloaded timestamps and setup flags); `Requires at least: 5.7` header
- `Fixed` Fatal-error alert crash when `wp_mail()` isn't loaded yet
- `Fixed` Fatal-error anti-flood bypass via changing numbers; capped at 25 emails / 24 h
- `Fixed` Alert emails tying up PHP workers while the mail server is down: one email is sent at a time, SMTP timeout is 15 seconds, and a failed send pauses all Guardian emails for 15 minutes
- `Fixed` Auto-updates staying on when `PROFDESIGNS_GUARDIAN_AUTO_UPDATES` is `0` instead of `false`
- `Fixed` Core auto-updates overriding `WP_AUTO_UPDATE_CORE`
- `Fixed` Forced auto-updates overriding WordPress's safety stops: releases with `disable_autoupdate` and core updates that already failed
- `Fixed` `E_STRICT` deprecation on PHP 8.4; HTML entities in email subjects/bodies
- `Fixed` Capability migration adding meta caps `upload_plugins` / `upload_themes` to administrators; ones left by 1.1.x are removed (key bumped to `prof_guardian_caps_restored_v4`)
- `Security` Guardian also loads on `wp-activate.php`, which skipped all protection; replace `prof-designs-guardian-loader.php` in `mu-plugins/` when updating
- `Security` Lock mode via core `file_mod_allowed` (like `DISALLOW_FILE_MODS`); now binds multisite super admins too
- `Security` Control characters stripped from log messages (log forging)
- `Security` Fatal-error emails no longer contain function arguments or URL query strings, which could include passwords and reset keys
- `Removed` Health endpoint `/wp-json/prof-guardian/v1/health`; the hourly health check and its emails stay
- `Removed` Upload file name checks
- `Removed` PHP block in the uploads folder (`.htaccess`, `index.php`); files written by earlier versions stay in place
- `Removed` Lock-mode filters for the Delete links and the toolbar updates icon: WordPress already hides them
- `Removed` Old capability-lock and Site Health workaround methods, per-theme action-link hooks, dead Action Scheduler fallback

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
