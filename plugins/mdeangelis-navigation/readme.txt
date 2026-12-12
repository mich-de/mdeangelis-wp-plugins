=== mdeangelis-navigation ===
Contributors: mdeangelis
Author URI: https://mdeangelis.me
Contact: mic.deangelis@gmail.com
Tags: menu, footer, navigation, bilingual
Requires at least: 6.5
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Edit the top-bar menu and the footer link columns from Appearance → Menu e footer, in Italian and English.

== Description ==

The Sorrento Modern theme ships a hard-coded navigation for the top bar and
three footer columns (Explore, Information, Contact). This plugin replaces or
extends those lists from one admin screen, without touching the native
WordPress menus, which stay the theme fallback.

* Header items: Italian label, English label, target.
* Footer items: same fields plus the column (Explore, Information or Contact).
* Targets: the home page, a published rental, a page, or a custom URL.
  Contact rows can also be label-only, e.g. the postal address.
* Rentals and pages are stored as IDs, so every link follows the visitor's
  language on both the English and the Italian site.
* Order arrows, copy of the theme defaults, live preview.
* Three modes per area: theme default, replace, prepend.

A row without a label or without a target is ignored on save, and a footer
column left empty keeps the theme links, so a column can never disappear by
accident.

The theme side is two filters: `sms_nav_items` for the header and
`sms_footer_links` for each footer column.

== Installation ==

1. Upload the `mhs-navigation` folder to `wp-content/plugins/`.
2. Activate the plugin in Plugins.
3. Go to Appearance → Menu e footer.

== Changelog ==

= 1.0.0 =
* First release: header menu and footer columns, IT/EN labels, rental/page/URL
  targets, mode cards, order arrows, theme default copy, live preview.