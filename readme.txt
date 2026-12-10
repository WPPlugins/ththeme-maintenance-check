=== THTheme Maintenance Check for Site Health ===
Contributors: ththeme
Tags: site-health, maintenance, plugins, php, security
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.0.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Adds a read-only Tools > Site Health test that flags installed WordPress.org plugins with no update in over 1 or 2 years.

== Description ==

THTheme Maintenance Check adds a lightweight direct test to WordPress's built-in **Tools > Site Health** screen. It reads the folder slugs of your installed plugins, queries the official **WordPress.org Plugins API v1.2** directly from your server (cached for 24 hours in a transient), and lists any directory plugins in two bands:

* **Aging:** last updated 1 to 2 years ago
* **Stale:** last updated over 2 years ago

Both external lookups are disabled by default. Enable the update check in **Tools > THTheme Settings**. All Site Health lookups go directly to `api.wordpress.org`. The plugin adds no front-end scripts and cleans up all stored options, transients, and scheduled events on uninstall.

For agency or multi-site use, open **Tools > THTheme Settings** to optionally connect weekly inventory updates to your workspace at `https://ththeme.net/app/`. Defining `THTHEME_WORKSPACE_KEY` in `wp-config.php` also supplies a key for manual sync.

== External services ==

This plugin does not connect to any external service upon activation. Both external integrations below are strictly opt-in and controlled by a site administrator under **Tools > THTheme Settings**.

= 1. WordPress.org Plugins API (`api.wordpress.org`) =

* **What the service is and what it is used for:** The official WordPress.org Plugins Directory API (`https://api.wordpress.org/plugins/info/1.2/`) is used to retrieve public plugin metadata (`last_updated`, `tested`, and `requires_php`) for the Tools > Site Health test.
* **What data is sent and when:** Up to 50 installed plugin folder slugs are sent only after an administrator enables the lookup checkbox in **Tools > THTheme Settings** and opens **Tools > Site Health**. Results are cached locally in a transient for 24 hours.
* **Provider & legal links:** Provided by WordPress.org / the WordPress Foundation. [WordPress.org Privacy Policy](https://wordpress.org/about/privacy/) | [WordPress.org About & Terms](https://wordpress.org/about/).

= 2. THTheme Monitor Workspace Sync (`ththeme.net`) =

* **What the service is and what it is used for:** THTheme Monitor (`https://ththeme.net/app/`, API endpoint `https://ththeme.net/api/workspace`) is an optional, free multi-site WordPress maintenance tracking service used to display plugin freshness, core lag, and autoload size across sites you manage.
* **What data is sent and when:** Nothing is sent unless an administrator explicitly enters a THTheme workspace key (`tht_live_...`) in **Tools > THTheme Settings** (or defines `THTHEME_WORKSPACE_KEY` in `wp-config.php`). When configured, it sends the site URL, site title, WordPress version, PHP version, total `wp_options` autoload byte count, active theme name/slug/version, and up to 80 installed plugin names, slugs, versions, and active states whenever the administrator clicks **Sync Inventory Now** or when the scheduled weekly WP-Cron event (`ththeme_mc_weekly_sync`) runs. Leave the workspace key empty to disable sync completely.
* **Provider & legal links:** Provided by the THTheme Editorial Team (`ththeme.net`). [THTheme Terms of Service](https://ththeme.net/terms/) | [THTheme Privacy Policy](https://ththeme.net/privacy/).

== Installation ==

1. Upload `ththeme-maintenance-check` to `/wp-content/plugins/`.
2. Activate the plugin under **Plugins > Installed Plugins**.
3. Open **Tools > THTheme Settings**, enable WordPress.org lookups, and save.
4. Open **Tools > Site Health** to view the plugin update freshness check.

== Frequently Asked Questions ==

= Does this plugin send my site URL to THTheme? =
No, not by default. The Site Health check sends plugin folder slugs directly to WordPress.org only after you opt in and caches returned dates for 24 hours. Your site URL and plugin inventory are sent to THTheme (`ththeme.net`) only if you explicitly enter a THTheme Monitor workspace key under **Tools > THTheme Settings**.

= Does a Stale notice mean a plugin is vulnerable? =
No. An older update date is only a maintenance signal to check the changelog and test on staging before upgrading WordPress core or PHP.

= Does deleting the plugin clean up its database entries? =
Yes. `uninstall.php` removes all options, transient cache entries, and the scheduled `ththeme_mc_weekly_sync` WP-Cron hook when the plugin is deleted.

== Changelog ==

= 2.0.3 =
* Linked THTheme Terms of Service (`https://ththeme.net/terms/`) and Privacy Policy (`https://ththeme.net/privacy/`) in `readme.txt` and **Tools > THTheme Settings**, clarified external service documentation for both `api.wordpress.org` and `ththeme.net`, added `uninstall.php` cleanup, switched HTTP calls to `wp_safe_remote_*`, added workspace key format validation on save, and completed string internationalization.

= 2.0.2 =
* Added explicit opt-in to WordPress.org maintenance lookups, matched the core Site Health autoload size calculation, and added translator notes.

= 2.0.1 =
* Report an unavailable or empty directory lookup as inconclusive, document the optional workspace payload, and stop rendering the saved workspace key in the settings page.

= 2.0.0 =
* Added strictly opt-in Tools > THTheme Sync connector pushing full backend plugin inventory, PHP version and wp_options autoload byte count to THTheme Monitor (/app/).

= 1.0.0 =
* Initial release.
