=== mdeangelis-rentals ===
Contributors: mdeangelis
Author URI: https://mdeangelis.me
Contact: mic.deangelis@gmail.com
Tags: rentals, real estate, custom post type, rest api, import
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 1.0.12
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Rental listings as a custom post type, with bilingual content, a REST payload that matches the static front-end data file, and a resumable bundle importer.

== Description ==

My Home Rentals turns the holiday homes of My Home Sorrento into native WordPress content.

* **Rental post type** — public, REST enabled, archive at `/rentals/`, single listing at `/rentals/<slug>/`.
* **Zones and features** — two non-hierarchical taxonomies. Zones live under `/area/`, features under `/feature/`. The three canonical zones (Sorrento, Sant'Agnello, Capri) are created on activation with their palette and photo pointer as term meta.
* **Bilingual meta** — English copy sits in the post title, content and excerpt; Italian copy is stored in the `_mhs_i18n` meta key. Structured details (features, kitchen, bathroom, schedules, bedrooms) are stored as JSON per language.
* **REST payload** — `GET /wp-json/mhs/v1/listings` returns the same object shape the static site loads from `data.js`, so the existing listing scripts (filters, sorting, map, favourites) keep working unchanged. `GET /wp-json/mhs/v1/zones` returns the zone cards.
* **Bundle importer** — Settings → My Home importer, or `wp mhs import`. It reads a `content.json` plus an `media/<external_id>/<index>-800.webp` folder tree, upserts rentals by external id and pages/posts by slug, and sideloads up to N images per listing. Re-running is safe: imported images are remembered per index.
* **Rental editor** - the rental screens use the classic editor: a **Content** panel (names, towns, descriptions, type, zone, photos, optional list texts) and a collapsed **Advanced** panel with prices and dates, amenities (one collapsible block per group, Italian and English side by side) and details/links. Photos get a one-click cover and drag reordering; edits invalidate the REST payload cache. The admin follows the install language: the plugin bundles an Italian catalog in `languages/`.
* **Media groups** — imported photos are filed under Media → Media groups, one folder per rental. The library shows a "Media groups" column and a rental filter in list view; the photo picker of the editor opens on the current rental unless "Show all media" is ticked.

== Installation ==

1. Copy the `mdeangelis-rentals` folder into `wp-content/plugins/`.
2. Activate the plugin. Zone terms are created and rewrite rules are flushed.
3. Put the bundle in `wp-content/uploads/mhs-bundle/` (or any other path) and run the importer.

== Usage ==

Import from the admin:

1. Go to *Settings → My Home importer*.
2. Enter the bundle directory and the maximum number of photos per listing (0 = all).
3. Tick **Dry run** first to see the counts without writing.
4. Run the import. The summary table reports created, updated and skipped items.

Import with WP-CLI:

`wp mhs import --bundle=wp-content/uploads/mhs-bundle --photos=6`

Add `--dry-run` to preview.

Edit a listing:

1. Open **Rentals → All rentals** and edit a home.
2. The **Rental data** box has two panels:
   * **Content** (open) — name, town and description for Italian and English, type, zone, photos, and an optional **List texts** group (type labels and the Italian list teaser).
   * **Advanced** (click to open) - **Prices and dates** (weekly periods and unavailable ranges), **Amenities** (one collapsible block per group with the Italian and English lists side by side, live counts, plus check-in/check-out and bedrooms) and **Details and links** (numbers, address, coordinates, registration codes, OTA URLs).
3. Update the post. The REST payload cache is cleared automatically. The four amenity chips of the list come from the imported `_mhs_ix_amen`, not from the main features edited here.

Fetch the payload:

`curl https://example.com/wp-json/mhs/v1/listings`

The response is cached in a transient. Add `?fresh=1` to bypass the cache; the cache is also cleared on every rental save, deletion and zone change.

== Bundle format ==

`content.json`:

`{"listings": [...], "pages": [...], "posts": [...]}`

* `listings` — entries shaped like one item of the static `listings.json`: `id`, `slug`, `zone`, `cover`, `kind`, `name{en,it}`, `town{en,it}`, `guests`, `beds`, `bedrooms`, `bathrooms`, `area`, `reg`, `cin`, `address`, `lat`, `lng`, `nightlyFrom`, `photos`, `rates`, `availability`, `ix_amen`, `ix_desc_it`, `ix_order`, plus `en` and `it` objects with `description`, `mainFeatures`, `general`, `kitchen`, `kitchenTitle`, `bathroomItems`, `notSupplied`, `mandatory`, `optional`, `comments`, `schedules`, `bedroomsDetail`, `kindLabel`.
* `pages` — `slug`, `title_en`, `content_en`, `title_it`, `content_it`, `parent` (slug or slash separated path).
* `posts` — `slug`, `title_en`, `content_en`, `date`, `title_it`, `content_it`.

Photos are read from `media/<external_id>/<index>-800.webp`, starting at index 0.

== Frequently Asked Questions ==

= Why does the payload contain `rates` and `live` data? =

The static front-end expects them. `rates` is the per-listing weekly table imported from the bundle (and editable in the rental editor); when a listing has none, it falls back to one open-ended band derived from the "nightly price from" meta. `live` is a reduced card list rebuilt from the listing meta (teaser, price per person, amenity icons).

= Where do the interface strings come from? =

The plugin reuses `inc/copy.php` from the active theme when that file exists, so the ~200 labels are not duplicated. Otherwise a small English/Italian core set is used. Both are filterable with `mhs_rentals_ui_strings`.

= Which hooks exist? =

`mhs_rentals_listing_rates`, `mhs_rentals_availability`, `mhs_rentals_paths`, `mhs_rentals_whatsapp`, `mhs_rentals_ui_strings`.

== Changelog ==

= 1.0.12 =
* The importer now brings in every photo by default (max photos 0 = all) and the bundle also carries the registration/CIN codes, the full address and the nearby places for each home.
* `mhs_rental_data()` exposes `places` and `placesSource`, so templates can print the distance list without reading the bundle.

= 1.0.11 =
* New bulk action **Set price to 0** on the rentals list: the "from" price and every weekly rate become 0. The rate periods are kept, so filling the amounts back in restores the old prices. The editor no longer drops rate rows whose amount is 0.

= 1.0.9 =
* Amenities editor: one collapsible block per group with the Italian and English lists side by side, live line counts in each block and in the panel title, the kitchen section title next to the kitchen list, and blank or duplicate lines dropped on save.

= 1.0.8 =
* Italian admin: the plugin ships `languages/mhs-rentals-it_IT.po` and `.mo`, so every label, message and editor string follows the install language. Strings created by JavaScript (cover, photo removal) are passed through `wp_localize_script`.

= 1.0.7 =
* Rental editor reduced to two panels: **Content** (names, towns, descriptions, type, zone, photos and a collapsible list-texts group) and **Advanced** (prices and dates, amenities, details and links).
* Amenities are now one textarea per group, one item per line, instead of one input per amenity.
* "Make cover" only shows on hover; the advanced box stays collapsed until needed.

= 1.0.6 =
* Simpler rental editor: one screen with collapsible panels instead of tabs. Photos get a "Make cover" button, the rate and availability tables scroll instead of stretching the page, and the duplicated Zones/Features sidebar boxes are gone.

= 1.0.5 =
* Media groups: a `media_rental` taxonomy files every imported photo under Media → Media groups, one folder per rental. Adds the "Media groups" column, a rental filter in list view, and a photo picker that opens on the current rental unless "Show all media" is ticked.
* New or reused photos are filed automatically on import and on save.

= 1.0.4 =
* Naming: two rentals with the same title get the site reference in their media group.

= 1.0.3 =
* Use the classic editor for rentals: the block editor hid the Rental data metabox behind its "Meta Boxes" panel. The unused content, excerpt, featured image and menu order controls are no longer shown.

= 1.0.2 =
* Rental editor: tabbed metabox with bilingual text, photo picker with drag reordering, repeatable amenity and bedroom rows, weekly rates, unavailable dates, booking links and coordinates. Saving clears the REST cache.
* Fixed the editor reading array meta (`_mhs_photos`, `_mhs_rates`, `_mhs_availability`) as strings, which emptied them on save.
* New photos take the next free source index, so reordering never remaps the bundle URLs.

= 1.0.1 =
* Import weekly rates, availability, live-index order, list amenity labels and the Italian teaser.

= 1.0.0 =
* First release: rental post type, zone and feature taxonomies, bilingual meta, REST payload, admin and WP-CLI bundle importer.