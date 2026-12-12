=== mdeangelis-hero-carousel ===
Contributors: mdeangelis
Author URI: https://mdeangelis.me
Contact: mic.deangelis@gmail.com
Requires at least: 6.5
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later

Choose the photos of the home hero carousel without touching the theme.

== Description ==

The Sorrento Modern theme builds the home carousel from the front-page hero
photo plus the first four homes. This plugin adds a settings screen where those
slides can be replaced or reordered:

* Appearance → Hero carousel (also reachable at wp-admin/admin.php?page=mhs-hero-carousel).
* Up to eight slides, each with an image from the media library, an English and
  Italian caption, and an optional tag link to a rental, a page, or a custom URL.
* Rental and page links are stored as references, so the tag opens the right
  English or Italian URL on both versions of the home.
* Reorder with the up/down buttons; no drag and drop, so it works with a keyboard.
* Media picker opens on the photo library, preselects the current photo when
  changing one, and can add several photos at once ("Aggiungi più foto"), one
  slide per image.
* The picker can be narrowed to one home ("Filtra per casa"); photos already used
  by a slide are marked "in uso".
* Three modes: leave the theme default, replace every slide, or prepend the
  chosen photos before the theme ones.
* A preview of the current theme defaults, with one-click copy, so the default
  composition is visible and editable instead of being hidden.

The plugin only filters the `sms_hero_slides` theme hook. With the mode off, or
with no usable slide, the theme output is returned unchanged: the carousel can
never end up empty by accident.

== Installation ==

1. Activate the plugin.
2. Open Appearance → Hero carousel.
3. Add a slide, choose a photo, fill the captions, pick a mode, save.

== Changelog ==

= 1.0.0 =
* First release: settings screen, media picker, ordering, theme default preview.