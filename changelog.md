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
- `Added` REST API lockdown via `PROFDESIGNS_GUARDIAN_REST_MODE` (`private` default, `restricted`, `open`); allowlist (empty by default) via `PROFDESIGNS_GUARDIAN_REST_ALLOW` constant or `prof_guardian_rest_allowed_routes` filter; per-request `prof_guardian_rest_allow_request` filter
- `Security` REST API requires an authenticated user by default; unauthenticated requests get `403`. Front-end features that call the REST API for visitors (e.g. Contact Form 7, WooCommerce blocks, oEmbed) must be allowlisted
- `Security` `/wp/v2/users*` limited to accounts with `edit_posts`/`list_users` (username enumeration); `/wp/v2/users/me` stays available to any logged-in user
- `Added` Exclude specific plugins from forced auto-updates via `PROFDESIGNS_GUARDIAN_AUTO_UPDATE_EXCLUDE` constant (array or comma-separated string) or `prof_guardian_auto_update_excluded_plugins` filter; matches plugin folder name, basename or slug (#11)
- `Security` Upload checks now also cover `wp_handle_sideload()` (REST raw-body uploads to `/wp/v2/media`, URL sideloads, `media_handle_sideload()`) and `wp_upload_bits()` (XML-RPC media uploads), which previously bypassed `wp_handle_upload_prefilter`
- `Security` Lock mode now enforced via core's `file_mod_allowed` switch (`capability_update_core` context) — same mechanism as `DISALLOW_FILE_MODS`; also binds multisite super admins, which bypassed the old `user_has_cap` filter
- `Security` Uploads `.htaccess` rules written as a marked block via `insert_with_markers()`; rules from other plugins in that file are no longer overwritten
- `Security` Control characters stripped from `prof_guardian_log()` messages (log-forging via upload filenames)
- `Fixed` Fatal-error alert crashing with `Call to undefined function wp_mail()` when the fatal occurs before `pluggable.php` loads (e.g. a broken plugin); handler is now wrapped in `try/catch`
- `Fixed` Fatal-error anti-flood defeated by messages with changing numbers (memory exhaustion); digits normalized in the throttle key and capped at 25 distinct fatal emails per 24 h
- `Fixed` `enableCoreUpdates` overriding an explicit `WP_AUTO_UPDATE_CORE` from `wp-config.php`
- `Fixed` `E_STRICT` deprecation on PHP 8.4 when composing fatal-error emails
- `Fixed` HTML entities (`&amp;`, `&#039;`) in email subjects/bodies; new `MailerService::getSiteName()`
- `Fixed` Upload pattern `cmd.` blocking harmless filenames such as `rcmd.pdf`; now anchored to the start of the name
- `Fixed` Capability migration no longer adds meta caps `upload_plugins` / `upload_themes` to the administrator role
- `Changed` Health-check scheduling is query-free on the WP-Cron path; Action Scheduler throttle and uploads-check timestamps are now autoloaded (no extra `SELECT`s per request)
- `Changed` Added `Requires at least: 5.7` plugin header
- `Removed` `SecurityService::enforceLockModCapabilities()`, `grantSiteHealthCaps()`, `isSiteHealthContext()` — Site Health works natively under the new lock
- `Removed` Per-theme `theme_action_links_{$stylesheet}` registration (generic filter already covers it)
- `Removed` Unreachable Action Scheduler fallback branch and always-suppressed log calls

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
