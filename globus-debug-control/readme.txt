=== GLOBUS Debug Control ===
Contributors: globusstudio
Tags: debug, error-log, cron, wp-config, transients
Requires at least: 5.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.7.0
License: MIT
License URI: https://opensource.org/license/mit

Filter PHP debug noise, toggle WP_DEBUG, read logs, and inspect cron, transients, HTTP calls, and constants from one dashboard.

== Description ==

Turn `WP_DEBUG` into a focused debug dashboard - without SSH, SQL, or editing files. Filter noisy PHP error types, toggle debug constants, read `debug.log`, and inspect cron, transients, autoloaded options, outgoing HTTP calls, and runtime constants from the WordPress admin.

You enable `WP_DEBUG` to track down a bug in your code - and immediately get buried under hundreds of notices and deprecation warnings from third-party plugins and themes. Things you did not write. Things you cannot fix. The real error you are looking for is lost in the noise.

GLOBUS Debug Control solves this. Pick exactly which PHP error types you want to see, silence the rest, and get a full debug dashboard - error logs, cron health, transients, database bloat, outgoing HTTP calls, and wp-config constants - all in one place, all from the admin panel.

No SSH. No file editing. No installing five separate plugins for five separate problems.

= Why developers keep it installed =

* **One screen instead of five plugins.** Error filtering, log viewer, WP_DEBUG toggle, cron inspector, transient manager, autoloaded options, HTTP logger, and constants view live in one place.
* **Less noise, not less signal.** Notices, deprecations, and warnings are filtered independently. Fatal errors are never hidden.
* **No SSH, no SQL, no wp-config.php edits.** Everything happens on the **GLOBUS Debug** screen, including toggling WP_DEBUG constants.
* **Safe on a live site.** The diagnostic screens are read-only. Every action is protected by capability checks and nonces. No external services, no tracking, no account.
* **Fixes what WP_DEBUG breaks.** Removes the php-error body class and keeps AJAX, REST, WP-Cron, and WP-CLI responses clean.
* **Works with any stack.** Any theme, any plugin set, single site or multisite. No setup wizard and no configuration files.

= Who it is for =

* **Agencies and freelancers** maintaining client sites where WP_DEBUG is enabled for a few minutes and then forgotten.
* **Plugin and theme developers** who need to see their own notices without drowning in deprecations from other code.
* **Support engineers** diagnosing a slow site, a stuck cron, or an unexpected outgoing HTTP request from the admin panel.

= The problems this plugin solves =

* **Error noise** - WP_DEBUG shows everything, including hundreds of notices from code you do not control. This plugin lets you suppress notices, deprecations, warnings, and strict errors independently, so you only see what matters to your own code.
* **Broken layouts in debug mode** - WordPress adds a `php-error` CSS class to `<body>` when a PHP error occurs, which can shift your page layout. This plugin removes it automatically via CSS and JavaScript.
* **Broken AJAX and REST responses** - PHP errors leak into JSON output and break your API calls. This plugin suppresses error display during AJAX, REST, WP-Cron, WP-CLI, XML-RPC, and other non-HTML contexts automatically.
* **Manual wp-config.php editing** - Every time you need to toggle `WP_DEBUG`, you SSH into the server, find wp-config.php, and edit a constant by hand. This plugin does it from a checkbox in the admin panel.
* **No log visibility** - The debug.log file sits on the server, growing silently. You only check it when something is already broken. This plugin shows it in the admin with color-coded lines, pagination, live polling, download, and one-click clear.
* **Invisible cron problems** - Overdue cron events, orphaned hooks, and duplicate schedules silently degrade performance. This plugin surfaces them all with source detection and lets you run or delete events on the spot.
* **Transient and option bloat** - Expired transients and heavy autoloaded options slow down every request but are invisible without raw SQL. This plugin shows them sorted by size with one-click cleanup.
* **Unknown outgoing HTTP calls** - Plugins and themes make external API calls you never asked for, and you have no idea which ones are slow or failing. This plugin captures them with status codes and response times.

= Settings =

**Choose which errors to see**

Turn off specific PHP error types independently:

* Notices - informational messages that rarely indicate a real problem
* Deprecated - warnings about outdated functions, usually from third-party code
* Warnings - optional, keep them on if you are actively debugging
* Strict - PHP 7 strict standards messages (not applicable in PHP 8+)

**Control error display**

Three modes for showing errors on screen:

* **Inherit** - follows your `wp-config.php` settings (default, non-intrusive)
* **On** - always show errors, useful during active development
* **Off** - hide all errors from screen even if `WP_DEBUG_DISPLAY` is on

Errors are always hidden automatically during AJAX requests, REST API calls, WP-Cron, and WP-CLI, so your API responses stay clean regardless of the display setting.

**Error logging**

Enable logging to capture errors in a file instead of (or in addition to) showing them on screen:

* Set a custom log file path (absolute or relative to `wp-content/`)
* Set a maximum log file size (1-100 MB); the file rotates automatically when the limit is reached
* Choose how often Live tail polls the Error Log: off, 3, 5 or 10 seconds
* Defaults to `wp-content/debug.log` if no path is specified
* Optionally email a fatal-error alert to the administrator or a custom address; identical errors are deduplicated and capped per hour, three consecutive failures disable alerts automatically, and the Send test button verifies mail delivery

**Remove the php-error CSS class**

WordPress adds a `php-error` class to the `<body>` tag whenever a PHP error occurs. This shifts margins and breaks your page layout - both on the front-end and in the admin. This option removes it via both CSS and JavaScript so your site looks normal even with errors present.

**Early error interception (optional)**

WordPress loads plugins in alphabetical order. If another plugin throws an error before GLOBUS Debug Control initialises, those errors will not be filtered. Enabling the **MU-plugin dropin** installs a small helper file into `wp-content/mu-plugins/` that runs before any regular plugin, ensuring your filter settings apply from the very start of the request. The dropin is removed automatically when the plugin is deactivated or uninstalled.

= WP_DEBUG =

Normally, toggling `WP_DEBUG` means SSH access, finding wp-config.php, and editing PHP constants by hand. This screen lets you flip the debug and hardening constants from the admin panel:

* `WP_DEBUG` - master debug switch
* `WP_DEBUG_LOG` - write errors to a log file (supports a custom log path)
* `WP_DEBUG_DISPLAY` - show errors on screen
* `SCRIPT_DEBUG` - use unminified core JS/CSS
* `SAVEQUERIES` - log all database queries
* `WP_DISABLE_FATAL_ERROR_HANDLER` - skip the core recovery-mode screen
* `DISALLOW_FILE_EDIT` - remove the plugin and theme file editor
* `DISALLOW_FILE_MODS` - block plugin and theme installs and updates

The plugin locates your `wp-config.php` automatically and patches it in place, adding the constant if it is missing or updating the existing value. A timestamped backup copy of `wp-config.php` is created before the first write, and the newest copies are listed on the same screen with a one-click restore. Commented-out defines and block-comment sections are never touched. The current status of `WP_DEBUG` is always visible as a badge in the plugin header.

= Export and import =

The Settings screen downloads the current options as a JSON file and imports them on another site. Import only applies keys that exist in the current plugin version; unknown keys are ignored and every value passes the same sanitizer as the form.

= Site Health =

The plugin adds four checks to Tools - Site Health: whether the debug log is writable, whether it is larger than 10 MB, whether PHP errors can be displayed on a production site, and whether `WP_DEBUG` is still enabled in production. Each result links back to the plugin screen where it can be fixed.

= MCP and REST abilities =

On WordPress 6.9+ the plugin registers abilities for MCP and REST clients:

* `gdc/get-schema` - every option with its type, default and allowed values, plus supported wp-config constants
* `gdc/get-options` - all plugin options and the effective runtime state (`error_reporting`, `display_errors`, `log_errors`, `error_log`, resolved log file, mu-plugin status, API context)
* `gdc/update-options` - patch any option by key; values are sanitised and applied immediately
* `gdc/reset-options` - restore defaults, requires `confirm=true`
* `gdc/get-log` - tail of the error log with severity levels, optional substring filter
* `gdc/clear-log` - truncate the log file, requires `confirm=true`
* `gdc/get-wp-config` - current values of `WP_DEBUG`, `WP_DEBUG_LOG`, `WP_DEBUG_DISPLAY`, `SCRIPT_DEBUG`, `SAVEQUERIES`
* `gdc/update-wp-config` - write those constants into `wp-config.php`, requires `confirm=true`
* `gdc/enable-debug-logging` - one-click enable `WP_DEBUG` + `WP_DEBUG_LOG`, requires `confirm=true`
* `gdc/get-transients` - database transients with summary and storage diagnostics
* `gdc/purge-expired-transients` - delete expired transients, requires `confirm=true`
* `gdc/get-cron-events` - scheduled cron events with schedule, next run, arguments and orphan flag
* `gdc/get-http-log` - captured outgoing HTTP requests and the current capturing state
* `gdc/get-autoloaded-options` - the largest autoloaded options with size totals
* `gdc/get-constants` - every runtime constant grouped by category, with secrets masked

All abilities require the `manage_options` capability. The early-loader dropin is regenerated automatically after a plugin update - no manual re-save is needed. `gdc/update-wp-config` keeps a timestamped backup of `wp-config.php` before writing.

= Error Log =

Your debug.log file can grow to hundreds of megabytes without you noticing. This screen displays it directly in the admin panel using a CodeMirror editor with line numbers. Lines are color-coded by severity: fatal/parse errors, warnings, notices, deprecations, and cron-related messages. A search box highlights every match, severity plus date-range filters narrow the view before pagination, repeated lines can be grouped with a count and first/last seen, and clicking a `file:line` location opens ten lines of source around it. The log is paginated (200 lines per page), supports live polling for new entries, and can be downloaded or cleared with one click. Large log files (over 2 MB) are read from the tail to keep memory usage low. Database passwords, auth keys, bearer tokens and secret query parameters are masked in the viewer and the CSV export; the file on disk is never modified. The filtered set exports to CSV for tickets and reports, and the last 50 fatal errors are kept in a collapsible history with configurable retention. The admin bar shows the current `WP_DEBUG` state and a badge with the number of lines added since you last opened the log, with quick links to open, download or clear it. When `WP_DEBUG` is off, the screen explains why no new lines arrive, disables the test-error generator, and offers a one-click fix that writes the debug constants to `wp-config.php`.

= Cron Tasks =

WordPress cron runs silently. When events are overdue, hooks are orphaned, or schedules are duplicated, there is no built-in way to see it. This screen lists all scheduled cron events with hook name, next run time, recurrence interval, and arguments. Summary cards show total events, overdue count, orphaned hooks, and duplicates. Overdue events are highlighted. You can run any event immediately, delete orphaned hooks directly from the table, or export the event list to CSV. Cron run logging records what actually happened during each run - duration, fatal errors, and the number of outgoing HTTP and mail calls - for both real WP-Cron executions and events triggered from this screen. Failed runs are highlighted with the captured error, and capture can be started or stopped at any time; entries are stored in a transient (50-2000, default 100, 6-hour TTL).

= Transients =

Expired transients pile up in the database, and without raw SQL you have no way to see or clean them. This screen displays database-stored WordPress transients from the options table with key name, data size, and expiration time. On multisite, network transients from the sitemeta table are included too. Transients stored in an external object cache (Redis, Memcached) are not shown; when such a cache is detected, the screen says so instead of showing a bare empty state. Database errors and unexpected transient-like rows are also surfaced in the notice area. Expired transients are highlighted. You can delete individual transients or purge all expired ones in one click, including network site transients. Summary cards show total count, expired count, and total data size.

= Autoloaded Options =

Every autoloaded option is fetched on every single page load. When plugins leave behind large serialised blobs, your site slows down and there is no obvious way to find the culprit. This screen lists autoloaded options from `wp_options` sorted by data size (top 200). Summary cards display total autoloaded row count and total payload size with warnings when thresholds are exceeded (over 800 KB or over 100 rows).

= HTTP Log =

Plugins and themes silently make outgoing HTTP calls - license checks, update pings, API syncs - and a slow or failing endpoint can stall your entire page load. This screen captures outgoing WordPress HTTP API requests (`wp_remote_get`, `wp_remote_post`, etc.) via the `http_api_debug` hook. Capturing must be explicitly enabled and stores up to a configurable number of entries (50-2000, default 100, 6-hour TTL). The table filters by URL or domain, status bucket and date range, and the filtered set exports to CSV. Each entry shows the request URL, HTTP method, status code, error message, transport class, and response duration. Sensitive query parameters (`key`, `token`, `secret`, `password`, etc.) are automatically masked before an entry is stored.

= Constants =

When you need to check what debug, performance, or security constants are active at runtime, you normally have to grep through wp-config.php and hope nothing is overridden elsewhere. This screen displays every user-defined PHP constant at runtime, grouped by category: Debug, Performance, Security, Database, Auth and Salts, Paths, Other WP_* constants, and Plugin & Theme constants from plugins, themes and custom code. A name filter and collapsible groups keep large lists manageable. Sensitive values (database password, auth keys, salts, and names containing PASSWORD, SECRET, TOKEN, API_KEY, and similar markers) are automatically masked.

== Screenshots ==

1. Overview - debug readiness score, quick actions, system information, KPIs, cron load and autoload weight on one screen.
2. Settings - stop drowning in debug noise: PHP error types, display mode, log file, live tail and fatal email alerts.
3. WP_DEBUG - toggle eight debug, recovery and hardening constants without editing files.
4. Error Log - color-coded debug.log with search, severity and date filters, grouped repeats, fatal history, source context and CSV export.
5. Cron Tasks - overdue events, orphaned hooks, source detection, immediate runs and CSV export.
6. Transients - database and network transients with size and expiry, plus a bulk purge of expired rows.
7. Autoloaded Options - the heaviest autoloaded options, sorted by size, with warning thresholds.
8. HTTP Log - outgoing WordPress HTTP API calls with filters, status, transport, duration and CSV export.
9. Constants - every runtime constant, including plugin and theme constants, with secrets masked.
10. First run - three one-click steps enable logging, send a test error and prove the log works.

== Installation ==

1. Upload the `globus-debug-control` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Go to **GLOBUS Debug** in the admin menu and configure as needed.

== Frequently Asked Questions ==

= I enabled WP_DEBUG and now my site is full of warnings from other plugins. How do I fix this? =

This is exactly what GLOBUS Debug Control is built for. Open **GLOBUS Debug**, enable the plugin, and uncheck the error types you want to suppress (Notices, Deprecated, Warnings). You will only see the errors that matter to your own code.

= My AJAX calls and REST API responses are broken because of PHP error output. =

The plugin automatically suppresses error display during AJAX requests, REST API calls, WP-Cron, WP-CLI, XML-RPC, and other non-HTML contexts. No configuration needed - it happens as soon as the plugin is active.

= I do not have SSH access. How can I toggle WP_DEBUG? =

Open the **WP_DEBUG** screen. It reads and writes debug constants directly in your `wp-config.php` from the admin panel. No terminal, no file manager, no FTP.

= Does the plugin require WP_DEBUG to be enabled? =

The plugin is always active, but error filtering and test errors only take effect when `WP_DEBUG` is `true`. The **Settings** and **Error Log** screens show the current `WP_DEBUG` and `WP_DEBUG_LOG` state and offer a one-click fix that writes the constants to `wp-config.php` after creating a backup. You can also toggle them from the **WP_DEBUG** screen at any time.

= I still see errors from plugins that load before this one. =

WordPress loads plugins in alphabetical order. Enable the **MU-plugin dropin** on the Settings screen - it installs a small helper into `wp-content/mu-plugins/` that runs before any regular plugin, so your filter settings apply from the very first line of the request. The dropin is removed automatically on deactivation or uninstall.

= My debug.log is huge and I cannot read it on the server. =

The **Error Log** screen shows it in the admin with color-coded lines and pagination. Files over 2 MB are read from the tail so the page loads fast. You can download the full file or clear it with one click.

= My site is slow and I suspect cron or database bloat. =

Check the **Cron Tasks** screen for overdue or orphaned events. Check the **Autoloaded Options** screen for oversized options that load on every request. Check the **Transients** screen for expired entries piling up in the database. All three are read-only and safe to use on a live site.

= Can I use this on a production site? =

Yes. The recommended setup: suppress all error types, disable error display, enable logging to a file, and keep the `php-error` class removal active. The diagnostic screens (Cron Tasks, Transients, Autoloaded, HTTP Log, Constants) are read-only and safe at any time.

= Does the plugin change global PHP settings? =

The plugin is a debug control panel, so it intentionally sets `error_reporting`, `display_errors`, `log_errors`, and the `error_log` path for the current request. The changes are scoped to that request and apply only while the plugin is enabled; `wp-config.php` remains the source of truth for the next request. Each change is guarded by `WP_DEBUG` and the plugin options, and can be reverted from the Settings screen or by disabling the plugin.

= Is wp-config.php backed up before changes? =

Yes. Before the plugin writes a debug constant it creates a timestamped `wp-config.php.gdc-backup-YYYYMMDD-HHMMSS-uuuuuu` copy in `wp-content/gdc-backups/` (the five newest copies are kept, and the directory is protected by an `.htaccess` deny rule). Backups are never written next to `wp-config.php`, where a web server could serve them as plain text. The plugin never restores a backup automatically, but every listed copy can be restored with one click on the **WP_DEBUG** screen. The same backup runs for the admin form, the one-click debug fix, and the `gdc/update-wp-config` ability.

= What does the "generate test error" button do? =

It is an admin-only tool on the **Error Log** screen. It requires `manage_options` and a valid nonce, and writes one sample line so you can confirm that logging works. It is not available on the front end and never runs automatically.

== Changelog ==

= 2.7.0 =
* Added: Cron run log records duration, fatal errors and the HTTP and mail calls of each WP-Cron event, for real runs and for events triggered from the Cron Tasks screen
* Added: failed runs are highlighted with the captured error, and every event row shows its last recorded run
* Added: start/stop recording and clear controls on the Cron Tasks screen, plus a configurable retention limit (50-2000 runs)
* Added: `cron_log_max_entries` plugin option, exposed through the settings form and the abilities API
* Added: first-run setup card on Overview with three one-click steps: enable logging, send a test error, open the log
* Added: Overview, the dashboard widget and the empty error log now say plainly when WP_DEBUG is off and offer a one-click fix
* Added: dashboard widget shows how many new log lines arrived since the log was last opened
* Changed: the WP_DEBUG quick-enable form returns to the screen it was opened from
* Fixed: option descriptions are translated lazily, so WordPress 6.7+ no longer logs an early textdomain loading notice
* Tests: 100% line coverage for the cron run log, plus live integration and browser checks
* Compatibility: tested on WordPress 7.2; passes Plugin Check 2.2 with no errors

= 2.6.0 =
* Changed: Overview puts quick actions first, relabels the switch as "GLOBUS handling" and explains what it controls
* Changed: "System health" became "Debug readiness" with behaviour-based score labels
* Changed: System information now lives in full on the Overview screen and was removed from Settings
* Changed: Error Log uses a compact two-row toolbar with a Tools menu for test errors and log clearing
* Changed: Error Log, Cron Tasks and HTTP Log put CSV export in the shared page header
* Changed: HTTP Log uses the same compact workbench and single-row filter bar as the Error Log
* Changed: Cron summary drops the redundant "Unique hooks" card and fits the remaining cards in one row
* Changed: WP_DEBUG header chip is neutral when off and green when on; it links to the WP_DEBUG screen
* Changed: unified button and input heights across every admin screen
* Changed: cross-promo now says "Also from GLOBUS.studio" and matches the sidebar navigation width
* Fixed: filter bars, date inputs and toolbar controls now share one height and align consistently
* Tests: expanded unit coverage for admin rendering, handlers, filters, wp-config parsing and edge cases

= 2.5.0 =
* Added: Error Log search, severity and date-range filters, grouped repeated lines with first/last seen, and clickable `file:line` source context
* Added: CSV export of the filtered Error Log, Cron Tasks and HTTP Log tables
* Added: secret masking in the Error Log viewer and CSV export
* Added: fatal error history with configurable retention
* Added: optional fatal-error email alerts with deduplication, hourly rate limit, circuit breaker and Send test button
* Added: HTTP Log search, status and date filters, plus configurable retention (50-2000 entries)
* Added: four Site Health checks for log writability, log size, error display and WP_DEBUG in production
* Added: settings export and import as a JSON file
* Added: admin bar indicator with the current debug state and unread log count
* Added: configurable Live tail refresh interval (off, 3, 5 or 10 seconds)
* Added: list and restore `wp-config.php` backups with one click
* Added: `WP_DISABLE_FATAL_ERROR_HANDLER`, `DISALLOW_FILE_EDIT` and `DISALLOW_FILE_MODS` toggles
* Changed: refreshed admin interface with cards, toasts, clearer destructive-action guards, and better keyboard and screen-reader support
* Fixed: `wp-config.php` backups now use unique names in a protected directory
* Fixed: `wp-config.php` is restored from the backup when a write fails
* Fixed: admin diagnostics refresh immediately after the one-click debug fix
* Fixed: `admin_init` fatal error during the mu-plugin dropin upgrade

= 2.4.0 =
* Changed: the Settings tab now shows live WP_DEBUG and WP_DEBUG_LOG badges next to "Enable debug control", with a warning when error filtering cannot take effect
* Added: one-click "Enable WP_DEBUG + WP_DEBUG_LOG" action that writes the constants to wp-config.php after a timestamped backup; first-time enabling also turns WP_DEBUG_DISPLAY off
* Changed: the Error Log tab explains when WP_DEBUG is off, disables the test-error generator, and offers the same one-click fix
* Fixed: the generate-test-error AJAX endpoint now refuses to run when logging is inactive
* Fixed: WP_DEBUG / wp-config status pills were misaligned with their checkboxes
* Added: Transients tab diagnostics for persistent object caches, database query errors, and transient-like rows that could not be listed
* Fixed: "Purge expired" on multisite now also deletes expired network site transients from sitemeta
* Changed: Constants tab lists every user-defined constant, including plugin and theme constants, with a name filter and collapsible groups
* Added: broader secret masking for constants whose names contain PASSWORD, SECRET, TOKEN, API_KEY and similar markers
* Added abilities: `gdc/enable-debug-logging`, `gdc/get-transients`, `gdc/purge-expired-transients`, and `gdc/get-constants`
* Changed: `gdc/get-log` also returns the effective debug and logging state, so MCP clients can explain an empty log

= 2.3.0 =
* Added MCP and REST abilities: get/update/reset options, read/clear the error log, and read/update wp-config debug constants
* Added complete option schema with types, defaults and allowed values for `gdc/get-schema`
* Added runtime diagnostics to `gdc/get-options`: `error_reporting`, `display_errors`, `log_errors`, `error_log`, log size and API context
* Changed: disabling error logging now also redirects `error_log` to the OS null device, so direct `error_log()` calls stop writing to `debug.log`
* Changed: the early-loader mu-plugin dropin sets the same logging switch before regular plugins load
* Added: the mu-plugin dropin is regenerated automatically after a plugin update, with no user action required
* Added: stored dropin version option for the automatic upgrade check
* Added: `gdc/update-wp-config` creates a timestamped `wp-config.php` backup before writing
* Fixed: uninstall now removes the stored dropin version option

= 2.2.7 =
* Redesigned admin screens: card-based settings groups, two-row toolbars, clearer cron and HTTP tables, and a single grouped constants table
* Improved table readability on narrow screens with horizontal scrolling and capped column widths
* Badges and accents now follow the active WordPress admin color scheme
* Fixed Dashicons alignment inside buttons
* Added translation drafts for Russian, Ukrainian, German, French, and Spanish
* Regenerated the WordPress.org screenshots for the new interface
* Styles and scripts now bust browser cache when the files change
* The .pot template is now generated with WP-CLI (189 strings, up from 172)
* Compatibility: tested on WordPress 7.1.4; passes Plugin Check 2.1 with no errors

= 2.2.6 =
* Fix: WP_Filesystem failures no longer cause fatal errors in the mu-plugin dropin management (direct file fallback added)
* Fix: cron events with falsy arguments (0, false, empty string) can now be deleted correctly
* Fix: log path no longer accepts parent-traversal ("..") values that could point at critical files
* Fix: uninstall no longer relies on wp_delete_file() which is not available in the uninstall context
* Fix: front-end php-error removal no longer depends on jQuery being loaded
* Fix: cron source names are HTML-escaped before being rendered in the admin table
* Fix: removed ineffective enable_wp_debug_mode_checks registration (core runs wp_debug_mode() before any plugin loads)
* Added: transport class and response duration columns in the HTTP Log, plus automatic masking of sensitive query parameters
* Added: notice in the Error Log tab when only the last 2 MB of a larger file are shown
* Added: timestamped backup of wp-config.php before the WP_DEBUG tab writes to it
* Added: custom log path field for WP_DEBUG_LOG in the WP_DEBUG tab
* Added: cron source lookups are cached in a 24 h transient to avoid repeated full-tree scans
* Added: plugin options are no longer autoloaded
* Added: README and version consistency are enforced by tests

= 2.2.5 =
* Added WP_DEBUG tab: toggle WP_DEBUG, WP_DEBUG_LOG, WP_DEBUG_DISPLAY, SCRIPT_DEBUG, SAVEQUERIES directly from the admin panel
* WP_DEBUG status indicator badge shown in plugin header
* Added Error Log viewer with color-coded lines, pagination, live polling, download, and one-click clear
* Added Cron Tasks viewer with summary cards, overdue highlighting, immediate run, and orphan cleanup
* Added Transients viewer with size/expiry info, per-row delete, and bulk purge of expired entries
* Added Autoloaded Options viewer showing the heaviest autoloaded rows with size warnings
* Added HTTP Log tab for capturing outgoing WordPress HTTP API requests with status codes and timing
* Added Constants viewer displaying all WP-related PHP constants grouped by category with sensitive value masking
* Plugin settings UI reorganised into eight tabs: Settings, WP_DEBUG, Error Log, Cron Tasks, Transients, Autoloaded, HTTP Log, Constants
* Improved error log rendering for large files (tail-read for files over 2 MB)
* Added nonce verification to log status polling endpoint
* Switched log download to streaming output for lower memory usage

= 2.2.4 =
* Replaced inline style/script output with wp_add_inline_style() and wp_add_inline_script()
* Renamed option key from gdc_options to globus_debug_control_options with automatic migration
* Updated Author URI

= 2.2.3 =
* Fixed minor bugs

= 2.2.2 =
* Removed deprecated load_plugin_textdomain() call (auto-loaded since WP 4.6)
* Improved output escaping
* Added singleton protection
* Added index.php files for directory listing protection

= 2.2.1 =
* Fixed minor bugs

= 2.2.0 =
* Added optional MU-plugin dropin for early error interception
* Improved log file management
* Added automatic log file rotation

== Upgrade Notice ==

= 2.6.0 =
Admin UX refresh: clearer GLOBUS/WordPress handling switch, debug-readiness wording, compact log toolbars, CSV export in page headers, unified control sizes, and full system information on the Overview screen.

= 2.5.0 =
Major update: error-log search, filters, grouping and CSV export, fatal history and email alerts, Site Health checks, JSON settings portability, wp-config backup restore, and a refreshed admin interface.

= 2.4.0 =
Clearer debug-state handling: live WP_DEBUG badges, a one-click wp-config fix, transient-cache diagnostics, and a complete constants viewer with plugin and theme constants.

= 2.3.0 =
Adds MCP/REST abilities for options, log and wp-config constants. The early-loader dropin updates itself after the upgrade.

= 2.2.7 =
Refreshed admin interface, aligned button icons, five translation drafts, regenerated screenshots, and updated developer tooling.

= 2.2.5 =
Major update: eight admin tabs including WP_DEBUG toggle, error log viewer, cron monitor, transient manager, autoloaded options inspector, HTTP request logger, and constants viewer.

= 2.2.0 =
Added optional MU-plugin dropin to catch errors from plugins that load before GLOBUS Debug Control.
