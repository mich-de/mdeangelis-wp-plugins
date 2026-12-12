<?php
/**
 * Media library helpers: narrow the picker to the photos of one rental.
 *
 * The hero carousel is built from rental photos, so when the library opens it
 * can be filtered by rental. The filter travels as a `mhs_rental` query prop
 * and is turned into a `post__in` on the attachments query; the media modal
 * then combines it with the search box and the date filter as usual.
 *
 * @package MHS_Hero_Carousel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Attachment IDs of one rental's photo gallery.
 *
 * @param int $rental Rental post ID.
 * @return int[]
 */
function mhs_hc_rental_photo_ids( int $rental ): array {
	if ( $rental <= 0 || ! function_exists( 'mhs_rental_data' ) ) {
		return array();
	}

	$data = mhs_rental_data( $rental );

	if ( ! is_array( $data ) ) {
		return array();
	}

	$ids = array_map( 'intval', (array) ( $data['photo_ids'] ?? array() ) );

	return array_values( array_filter( $ids ) );
}

/**
 * Restrict the media library query to one rental, when asked.
 *
 * @param array<string,mixed> $args Attachment query args.
 * @return array<string,mixed>
 */
function mhs_hc_media_query( $args ): array {
	$args = is_array( $args ) ? $args : array();

	// Core whitelists the query keys before this filter runs, so `mhs_rental`
	// must be read from the request rather than from $args.
	$rental = 0;

	if ( isset( $_REQUEST['query']['mhs_rental'] ) && is_scalar( $_REQUEST['query']['mhs_rental'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- core already verified the media query.
		$rental = absint( wp_unslash( $_REQUEST['query']['mhs_rental'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	if ( $rental <= 0 ) {
		return $args;
	}

	unset( $args['mhs_rental'] );

	$ids = mhs_hc_rental_photo_ids( $rental );

	// An empty list must return nothing, not everything.
	$args['post__in'] = $ids ? $ids : array( 0 );

	return $args;
}
add_filter( 'ajax_query_attachments_args', 'mhs_hc_media_query' );