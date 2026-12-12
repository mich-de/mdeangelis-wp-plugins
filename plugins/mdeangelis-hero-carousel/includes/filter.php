<?php
/**
 * Hands the chosen slides to the theme carousel.
 *
 * The theme builds its own list in sms_hero_slides() and passes it through the
 * `sms_hero_slides` filter. Nothing here touches the theme files.
 *
 * @package MHS_Hero_Carousel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Replace or prepend the plugin slides.
 *
 * With no usable slide, or with the mode off, the theme list is returned
 * untouched: the carousel can never end up empty by accident.
 *
 * @param array<int,array{id:int,url:string,label:string}> $slides  Theme slides.
 * @param array<int,WP_Post>                               $rentals Published rentals.
 * @return array<int,array{id:int,url:string,label:string}>
 */
function mhs_hc_filter_slides( $slides, $rentals = array() ): array {
	$slides = is_array( $slides ) ? $slides : array();
	$option = mhs_hc_get();

	if ( 'off' === $option['mode'] ) {
		return $slides;
	}

	$mine = array();

	foreach ( mhs_hc_usable_slides() as $slide ) {
		$mine[] = array(
			'id'    => $slide['id'],
			'url'   => mhs_hc_url( $slide ),
			'label' => mhs_hc_label( $slide ),
		);
	}

	if ( ! $mine ) {
		return $slides;
	}

	return 'replace' === $option['mode'] ? $mine : array_merge( $mine, $slides );
}
add_filter( 'sms_hero_slides', 'mhs_hc_filter_slides', 20, 2 );