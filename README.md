# Prof. Designs Guardian

Lightweight WordPress monitoring and maintenance plugin.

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
- REST API lockdown (authenticated users only by default; optional allowlist)
- User enumeration and author privacy protection (author archives off by default)
- Application Passwords disabled by default (optionally allowed for named users, e.g. an MCP account)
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
define('PROFDESIGNS_GUARDIAN_REST_ALLOW', [
   'contact-form-7/v1', // Contact Form 7 submissions
   // 'wc/store',       // WooCommerce cart/checkout blocks
   // 'oembed/1.0',     // Embeds of this site's posts on other sites
]);

// Uncomment only if the site needs it:
// define('PROFDESIGNS_GUARDIAN_AUTO_UPDATE_EXCLUDE', ['woocommerce']);
// define('PROFDESIGNS_GUARDIAN_APP_PASSWORDS', ['mcp-bot']);
// define('PROFDESIGNS_GUARDIAN_XMLRPC', 'restricted');
// define('PROFDESIGNS_GUARDIAN_AUTHOR_ARCHIVES', true);
```

Everything else is on by default. After setup, submit the site's forms while logged out: if one fails, look for a `wp-json` request returning `403` in the browser's network tab and add its route to `PROFDESIGNS_GUARDIAN_REST_ALLOW`.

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

// REST API lockdown mode: 'private', 'restricted' or 'open'
// Default: 'private' (every REST request needs a logged-in user; visitors get 403)
define('PROFDESIGNS_GUARDIAN_REST_MODE', 'restricted');

// REST routes that stay public (namespace or route prefix, array or comma-separated string)
// Default: none
define('PROFDESIGNS_GUARDIAN_REST_ALLOW', ['contact-form-7/v1', 'wc/store']);

// Keep author archives (/author/{slug}/)
// Default: false (author archives return 404)
define('PROFDESIGNS_GUARDIAN_AUTHOR_ARCHIVES', true);

// Turn off all privacy / user-enumeration protection
// Default: true
define('PROFDESIGNS_GUARDIAN_PRIVACY', false);

// Application Passwords: false (disabled), true (WordPress default) or a list of allowed users (IDs or logins)
// Default: false (disabled for everyone)
define('PROFDESIGNS_GUARDIAN_APP_PASSWORDS', ['mcp-bot', 5]);

// XML-RPC (xmlrpc.php): false (disabled), 'restricted' (enabled without pingbacks) or true (WordPress default)
// Default: false (disabled, 403)
define('PROFDESIGNS_GUARDIAN_XMLRPC', 'restricted');

// Block all SVG uploads (users without unfiltered_upload)
// Default: true (SVG files with no scripts in them are allowed; SVG itself must be enabled by a plugin)
define('PROFDESIGNS_GUARDIAN_ALLOW_SVG', false);
```

### REST API Lockdown

By default the REST API is locked: every request without a logged-in user gets `403`, including the API index (`/wp-json/`) and oEmbed.

| Mode | Visitors (not logged in) | Logged-in users |
|------|--------------------------|-----------------|
| `private` (default) | `403` on every route except allowlisted ones | All routes; `/wp/v2/users*` only for users who can `edit_posts` or `list_users` (own profile `/wp/v2/users/me` for any user) |
| `restricted` | `403` on `/wp/v2/users*` only | Same as `private` |
| `open` | No change | No change |

- Blocked requests get `403` with the error code `prof_guardian_rest_forbidden`.
- Cookie + nonce (block editor) and Application Password requests are checked as the logged-in user, so the editor, API clients and MCP integrations keep working.
- **Front-end features that call the REST API for visitors stop working until allowlisted**: Contact Form 7 submissions (`contact-form-7/v1`), WooCommerce cart/checkout blocks (`wc/store`), public forms of custom plugins, embeds of your posts on other sites (`oembed/1.0`), headless front ends. Look in the browser's network tab for `wp-json` requests returning `403`.
- Allowlisted prefixes match whole path segments: `wc/store` allows `/wc/store/v1/cart` but not `/wc/storefront`. An allowlisted prefix also opens user routes when it covers them (for example `wp/v2`), so keep entries narrow.
- `private` mode also removes the REST discovery `<link>` tag and `Link:` header from the front end.
- On multisite, a network account must be a member of the current site (or a super admin) to count as logged in.
- Only real REST requests are filtered (including `/batch/v1` sub-requests and `_embed`). Server-side `rest_do_request()` calls made while rendering a normal page are not affected.

Filters for finer control:

```php
// Add public routes
add_filter('prof_guardian_rest_allowed_routes', function (array $routes) {
   $routes[] = 'my-plugin/v1/public';
   return $routes;
});

// Decide per request (e.g. allow only GET on a route)
add_filter('prof_guardian_rest_allow_request', function (bool $allowed, WP_REST_Request $request, string $mode) {
   if ($request->get_method() === 'GET' && strpos($request->get_route(), '/my-plugin/v1/feed') === 0) {
      return true;
   }
   return $allowed;
}, 10, 3);
```

### Privacy and User Enumeration

Stops visitors from collecting usernames and author details:

| Leak | Protection |
|------|------------|
| Author archives `/author/{slug}/` (slug is usually the login name) | `404` by default; author links point to the home page; users removed from the core XML sitemap |
| `?author=N` redirect to `/author/{slug}/` | `404` (also when archives are enabled, with pretty permalinks; users with `list_users` unaffected) |
| oEmbed `author_name` / `author_url` | Removed |
| Comment CSS class `comment-author-{nicename}` | Removed |

- With author archives disabled, SEO plugins with their own author sitemap (Rank Math, Yoast) should have it turned off, or it will list the home page for every author.
- Login, lost-password and registration messages are left to the login security plugin (Wordfence: *Don't let WordPress reveal valid users in login errors*).

### Application Passwords

Application Passwords let external tools log in to the REST API and XML-RPC with Basic auth. They are **disabled by default**.

| `PROFDESIGNS_GUARDIAN_APP_PASSWORDS` | Effect |
|---|---|
| not defined / `false` (default) | Disabled for everyone: Basic-auth logins fail, the profile section, REST endpoints and `authorize-application.php` are unavailable |
| `true` | WordPress default behaviour |
| `['mcp-bot', 5]` or `'mcp-bot,5'` | Only these users (logins or IDs) can create and use them |

- For MCP or other integrations, create a dedicated user with the lowest role that does the job and allow only that user.
- Existing passwords stay saved and work again when re-enabled. Remove them from **Users → Profile** if they are no longer needed.
- Add users from code with the `prof_guardian_app_passwords_allowed_users` filter (only when the constant is a list).

### XML-RPC

XML-RPC (`xmlrpc.php`) is the older remote API, a common target for password guessing and pingback abuse. It is **disabled by default**.

| `PROFDESIGNS_GUARDIAN_XMLRPC` | Effect |
|---|---|
| not defined / `false` (default) | `xmlrpc.php` returns `403`; discovery link, pingback URL and `X-Pingback` header removed |
| `'restricted'` | XML-RPC works, but without pingbacks |
| `true` | WordPress default behaviour |

- Enable it only on sites that need it, typically Jetpack or older publishing apps. Prefer `'restricted'` over `true`.
- To see whether something still uses it, turn on `WP_DEBUG_LOG`: every blocked request is logged with its user agent.
- Clients that log in with an Application Password also need `PROFDESIGNS_GUARDIAN_APP_PASSWORDS`.
- XML-RPC login protection is left to the login security plugin (Wordfence).

### Upload Checks

Every upload path is checked: Media Library and form uploads, REST media uploads, files fetched from a URL, and XML-RPC media uploads.

- **Name:** executable extensions (`.php`, `.phtml`, `.phar`, `.sh`, `.exe`…), double extensions (`shell.php.jpg`; website addresses like `www.example.com.jpg` are allowed), `.user.ini`, `.htaccess`, known web-shell names.
- **Type:** WordPress's own check that the content matches the extension, also on XML-RPC uploads where core skips it.
- **Scripts in the browser:** HTML and JavaScript are blocked unless the user has `unfiltered_upload` (stops e.g. an editor uploading a file that attacks an admin). SVG files up to 5 MB are allowed when no scripts are found in them (pair with an SVG sanitizer plugin); set `PROFDESIGNS_GUARDIAN_ALLOW_SVG` to `false` to block all SVG.
- **Embedded code:** files are scanned for `<?php` and `__halt_compiler` (all files) and `<?=` / `eval(base64_decode(…` (text files). This catches images with PHP hidden inside, which pass WordPress's image check. Files up to 5 MB are scanned in full, larger ones at the start and end. Plugin and theme ZIPs uploaded on the installer screens (possible only while `PROFDESIGNS_GUARDIAN_LOCK_MODS` is `false`) are not scanned, because they contain PHP by design.

Skip the content scan for specific files (e.g. ZIP archives of code samples):

```php
add_filter('prof_guardian_scan_upload_content', function (bool $scan, array $file) {
   return substr(strtolower($file['name']), -4) === '.zip' ? false : $scan;
}, 10, 2);
```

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