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
- `Added` REST API lockdown: `PROFDESIGNS_GUARDIAN_REST_MODE` (`private` default, `restricted`, `open`), allowlist `PROFDESIGNS_GUARDIAN_REST_ALLOW`, filters `prof_guardian_rest_allowed_routes` / `prof_guardian_rest_allow_request`
- `Added` Privacy protection: `PROFDESIGNS_GUARDIAN_PRIVACY` (default on), `PROFDESIGNS_GUARDIAN_AUTHOR_ARCHIVES` (default off)
- `Added` Application Passwords control: `PROFDESIGNS_GUARDIAN_APP_PASSWORDS` (`false` default, `true`, or list of allowed users), filter `prof_guardian_app_passwords_allowed_users`
- `Added` XML-RPC control: `PROFDESIGNS_GUARDIAN_XMLRPC` (`false` default, `'restricted'` without pingbacks, `true`)
- `Added` Per-plugin auto-update exclusions: `PROFDESIGNS_GUARDIAN_AUTO_UPDATE_EXCLUDE`, filter `prof_guardian_auto_update_excluded_plugins` (#11)
- `Changed` Fewer DB queries per request (health-check scheduling, autoloaded timestamps); `Requires at least: 5.7` header
- `Fixed` Fatal-error alert crash when `wp_mail()` isn't loaded yet
- `Fixed` Fatal-error anti-flood bypass via changing numbers; capped at 25 emails / 24 h
- `Fixed` Alert emails tying up PHP workers while the mail server is down: one email is sent at a time, SMTP timeout is 15 seconds, and a failed send pauses all Guardian emails for 15 minutes
- `Fixed` Core auto-updates overriding `WP_AUTO_UPDATE_CORE`
- `Fixed` Forced auto-updates overriding WordPress's safety stops: releases with `disable_autoupdate` and core updates that already failed
- `Fixed` `E_STRICT` deprecation on PHP 8.4; HTML entities in email subjects/bodies
- `Fixed` Upload pattern `cmd.` blocking names like `rcmd.pdf`
- `Fixed` Files named after a website (`www.example.com.png`, `firma.pl.png`) rejected as double extensions
- `Fixed` Capability migration adding meta caps `upload_plugins` / `upload_themes` to administrators; ones left by 1.1.x are removed (key bumped to `prof_guardian_caps_restored_v4`)
- `Security` REST API requires login by default (`403`); visitor-facing routes (Contact Form 7, WooCommerce, oEmbed) must be allowlisted
- `Security` `/wp/v2/users*` limited to `edit_posts`/`list_users` (username enumeration); `/users/me` open to any logged-in user
- `Security` User enumeration closed: author archives and `?author=N` return `404`; author removed from links, core sitemap, oEmbed and comment classes
- `Security` Application Passwords and XML-RPC disabled by default
- `Security` Guardian also loads on `wp-activate.php`, which skipped all protection; replace `prof-designs-guardian-loader.php` in `mu-plugins/` when updating
- `Security` Upload checks also cover sideloads (REST raw-body, URL) and `wp_upload_bits()` (XML-RPC)
- `Security` Uploads scanned for embedded PHP (polyglot images); HTML/JS and scripted SVG blocked without `unfiltered_upload`; script-free SVG up to 5 MB allowed (`PROFDESIGNS_GUARDIAN_ALLOW_SVG` = `false` blocks all SVG); plugin/theme ZIPs from the installer screens are not scanned; filter `prof_guardian_scan_upload_content`
- `Security` Lock mode via core `file_mod_allowed` (like `DISALLOW_FILE_MODS`); now binds multisite super admins too
- `Security` Uploads `.htaccess` written as a marked block; other plugins' rules preserved
- `Security` Control characters stripped from log messages (log forging)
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
