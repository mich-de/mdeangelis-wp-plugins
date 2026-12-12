<?php
/**
 * Apply the saved menu to the theme, through the theme's own filters.
 *
 * The theme keeps a hard-coded navigation as fallback; the plugin only replaces
 * or prepends its own rows. With the mode off, or with no usable row, the theme
 * list is returned untouched, so the menu can never end up empty by accident.
 *
 * @package MHS_Navigation
 */

defined( 'ABSPATH' ) || exit;

/**
 * Header and footer navigation.
 *
 * @param array<int,array<string,string>> $items    Theme items.
 * @param string                          $location Menu location slug.
 * @return array<int,array<string,string>>
 */
function mhs_nav_filter_items( $items, $location = 'primary' ): array {
	$items = is_array( $items ) ? $items : array();

	if ( ! in_array( (string) $location, array( 'primary', 'primary_it' ), true ) ) {
		return $items;
	}

	return mhs_nav_compose( 'header', $items );
}
// Priority 40: run after the theme policy filters (sms_without_blog_items at 30),
// so a row the owner saves here is never silently dropped by theme defaults.
add_filter( 'sms_nav_items', 'mhs_nav_filter_items', 40, 2 );

/**
 * One footer link column.
 *
 * @param array<int,array<string,string>> $items  Theme links.
 * @param string                          $column Column slug: explore | legal.
 * @return array<int,array<string,string>>
 */
function mhs_nav_filter_footer( $items, $column = 'explore' ): array {
	$items  = is_array( $items ) ? $items : array();
	$column = (string) $column;

	if ( ! array_key_exists( $column, mhs_nav_columns() ) ) {
		return $items;
	}

	return mhs_nav_compose( 'footer', $items, $column );
}
// Priority 40: see mhs_nav_filter_items().
add_filter( 'sms_footer_links', 'mhs_nav_filter_footer', 40, 2 );

/**
 * Replace or prepend the plugin rows to a theme list.
 *
 * A column with no own row keeps the theme list, even in "replace" mode: the
 * legal links must not disappear because a footer column was left empty.
 *
 * @param string                               $area     "header" or "footer".
 * @param array<int,array<string,string>>      $defaults Theme items.
 * @param string|null                          $column   Footer column, null for the header.
 * @return array<int,array<string,string>>
 */
function mhs_nav_compose( string $area, array $defaults, ?string $column = null ): array {
	$option = mhs_nav_get();
	$mode   = 'header' === $area ? $option['header_mode'] : $option['footer_mode'];

	if ( 'off' === $mode ) {
		return $defaults;
	}

	$own = mhs_nav_render_rows( $area, $column );

	if ( ! $own ) {
		return $defaults;
	}

	return 'replace' === $mode ? $own : array_merge( $own, $defaults );
}