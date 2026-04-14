=== Header Fortress ===
Contributors: rafy-co
Donate link: https://www.linkedin.com/in/rafy-co/
Tags: security headers, csp, hsts, permissions policy, hardening
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 2.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Configure modern security headers for WordPress with CSP nonce support, presets, live scanning, and built-in reporting tools.

== Description ==

Header Fortress helps WordPress sites manage security headers from a dedicated admin screen without editing server configuration files.

The plugin can send:

* Content-Security-Policy (CSP)
* Strict-Transport-Security (HSTS)
* X-Frame-Options
* X-Content-Type-Options
* Referrer-Policy
* Permissions-Policy
* Cross-Origin-Opener-Policy (COOP)
* Cross-Origin-Embedder-Policy (COEP)
* Cross-Origin-Resource-Policy (CORP)
* Clear-Site-Data
* Report-To
* Network Error Logging (NEL)

Header Fortress also includes:

* Dynamic nonce injection for WordPress-generated script tags and inline scripts
* Presets for common hardening strategies
* A built-in scanner to compare plugin-managed headers with the live site response
* A reporting screen for recent CSP and network error reports
* Import, export, and reset tools

Important notes:

* This plugin manages headers at the WordPress layer. If your server, CDN, reverse proxy, or another plugin overrides the same headers, the final response may differ.
* HSTS is only sent on HTTPS requests.
* Report-To and NEL are public browser-facing reporting features and should be reviewed before enabling in production environments.

== Installation ==

1. Upload the `header-fortress` folder to the `/wp-content/plugins/` directory, or install the plugin through the WordPress plugins screen.
2. Activate the plugin through the `Plugins` screen in WordPress.
3. Go to `Settings > Header Fortress`.
4. Start with a preset or configure headers individually.
5. Use the `Scanner` tab to compare expected headers with the live response.

== Frequently Asked Questions ==

= Does this plugin edit `.htaccess`, `wp-config.php`, or server files? =

No. Header Fortress does not modify Apache, Nginx, LiteSpeed, `.htaccess`, or `wp-config.php` files.

= Does this plugin create custom database tables? =

No. The plugin stores its settings, scanner cache, and recent reports in WordPress options and transients.

= Will this work behind Cloudflare or another CDN? =

Yes, but the final response may be affected by headers added or removed by your CDN, reverse proxy, or server configuration. The scanner is designed to help surface that difference.

= Can I use CSP with a nonce? =

Yes. If nonce injection is enabled, use `{nonce}` in your CSP policy where the runtime nonce should be inserted.

= Can I use this plugin as my only security layer? =

No. Security headers are only one part of site hardening. You should still keep WordPress updated, use strong authentication, review plugins, and maintain secure server and CDN settings.

== Screenshots ==

1. Main settings screen with grouped header controls
2. CSP editor with addable directives and quick presets
3. Scanner screen showing plugin-managed and live response status
4. Reports screen with reporting controls and recent stored reports

== Changelog ==

= 2.1.0 =

* Redesigned the scanner score to reflect the final live response delivered to visitors
* Replaced separate Plugin and Live scanner states with a single visible status per header
* Added best-effort source attribution such as Header Fortress, Cloudflare, and external source
* Updated scanner summary cards and translations for the live-response model

= 2.0.0 =

* Rebuilt the plugin structure with a dedicated admin architecture
* Added grouped settings pages and security presets
* Added scanner score cards and live header comparison
* Added CSP nonce support with a richer directive editor
* Added built-in report storage for CSP and NEL-related reporting flows
* Added import, export, and reset tools
* Added translations and WordPress readme structure

== Upgrade Notice ==

= 2.1.0 =

This release updates the scanner to score the final live response and adds source attribution for headers delivered by the plugin, Cloudflare, or another external layer.

= 2.0.0 =

This version introduces the current plugin architecture, settings UI, scanner, reports workflow, and modern header coverage.
