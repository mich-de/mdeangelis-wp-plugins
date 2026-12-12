<?php
/**
 * Option storage: one option holds the mode and the ordered slides.
 *
 * Shape:
 *   array(
 *     'mode'   => 'off' | 'replace' | 'prepend',
 *     'slides' => array( array( 'id', 'label_en', 'label_it', 'rental', 'page', 'url' ), ... ),
 *   )
 *
 * The target of a slide tag is one of: a published rental, a page, or a custom
 * URL. Storing the rental/page instead of a URL keeps the link in the visitor's
 * language on both the English and the Italian home.
 *
 * @package MHS_Hero_Carousel
 */

defined( 'ABSPATH' ) || exit;

const MHS_HC_OPTION = 'mhs_hero_carousel';
const MHS_HC_MAX_SLIDES = 8;

/**
 * Allowed modes: key, title and one-line hint for the settings screen.
 *
 * @return array<string,array{title:string,hint:string}>
 */
function mhs_hc_modes(): array {
	return array(
		'off'     => array(
			'title' => __( 'Default del tema', 'mhs-hero-carousel' ),
			'hint'  => __( 'Piazza Tasso e le prime quattro case, come adesso.', 'mhs-hero-carousel' ),
		),
		'replace' => array(
			'title' => __( 'Sostituisci tutto', 'mhs-hero-carousel' ),
			'hint'  => __( 'Il carosello mostra solo le foto qui sotto.', 'mhs-hero-carousel' ),
		),
		'prepend' => array(
			'title' => __( 'Aggiungi in testa', 'mhs-hero-carousel' ),
			'hint'  => __( 'Prima le tue foto, poi le slide del tema.', 'mhs-hero-carousel' ),
		),
	);
}

/**
 * Stored option, normalised so callers never have to guess the shape.
 *
 * @return array{mode:string,slides:array<int,array{id:int,label_en:string,label_it:string,url:string}>}
 */
function mhs_hc_get(): array {
	$stored = get_option( MHS_HC_OPTION, array() );
	$stored = is_array( $stored ) ? $stored : array();

	$mode   = (string) ( $stored['mode'] ?? 'off' );
	$mode   = array_key_exists( $mode, mhs_hc_modes() ) ? $mode : 'off';
	$slides = array();

	foreach ( (array) ( $stored['slides'] ?? array() ) as $slide ) {
		$slide = is_array( $slide ) ? $slide : array();
		$id    = (int) ( $slide['id'] ?? 0 );

		if ( $id <= 0 ) {
			continue;
		}

		$slides[] = array(
			'id'       => $id,
			'label_en' => (string) ( $slide['label_en'] ?? '' ),
			'label_it' => (string) ( $slide['label_it'] ?? '' ),
			'rental'   => (int) ( $slide['rental'] ?? 0 ),
			'page'     => (int) ( $slide['page'] ?? 0 ),
			'url'      => (string) ( $slide['url'] ?? '' ),
		);
	}

	return array(
		'mode'   => $mode,
		'slides' => $slides,
	);
}

/**
 * Slides that can actually render: the attachment must still be an image.
 *
 * @return array<int,array{id:int,label_en:string,label_it:string,url:string}>
 */
function mhs_hc_usable_slides(): array {
	$slides = array();

	foreach ( mhs_hc_get()['slides'] as $slide ) {
		if ( wp_attachment_is_image( $slide['id'] ) ) {
			$slides[] = $slide;
		}
	}

	return $slides;
}

/**
 * Register the option. The sanitize callback also enforces the slide cap.
 */
function mhs_hc_register(): void {
	register_setting(
		'mhs_hero_carousel',
		MHS_HC_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'mhs_hc_sanitize',
			'default'           => array(
				'mode'   => 'off',
				'slides' => array(),
			),
			'show_in_rest'      => false,
		)
	);
}
add_action( 'admin_init', 'mhs_hc_register' );

/**
 * Sanitize the submitted carousel.
 *
 * Rows without an image are dropped, which is also how "remove" lands: the
 * browser removes the row, but a truncated POST must not save junk either.
 *
 * @param mixed $raw Submitted value.
 * @return array{mode:string,slides:array<int,array{id:int,label_en:string,label_it:string,url:string}>}
 */
function mhs_hc_sanitize( $raw ): array {
	$raw    = is_array( $raw ) ? $raw : array();
	$mode   = (string) ( $raw['mode'] ?? 'off' );
	$slides = array();

	foreach ( (array) ( $raw['slides'] ?? array() ) as $slide ) {
		$slide = is_array( $slide ) ? $slide : array();
		$id    = (int) ( $slide['id'] ?? 0 );

		if ( $id <= 0 || ! wp_attachment_is_image( $id ) ) {
			continue;
		}

		$url    = trim( (string) ( $slide['url'] ?? '' ) );
		$rental = mhs_hc_valid_rental( (int) ( $slide['rental'] ?? 0 ) );
		$page   = mhs_hc_valid_page( (int) ( $slide['page'] ?? 0 ) );

		// One target only: a rental or a page wins over a leftover URL.
		if ( $rental > 0 || $page > 0 ) {
			$url = '';
		}

		$slides[] = array(
			'id'       => $id,
			'label_en' => sanitize_text_field( (string) ( $slide['label_en'] ?? '' ) ),
			'label_it' => sanitize_text_field( (string) ( $slide['label_it'] ?? '' ) ),
			'rental'   => $rental,
			'page'     => $page,
			'url'      => '' === $url ? '' : esc_url_raw( $url, array( 'http', 'https' ) ),
		);

		if ( count( $slides ) >= MHS_HC_MAX_SLIDES ) {
			break;
		}
	}

	return array(
		'mode'   => array_key_exists( $mode, mhs_hc_modes() ) ? $mode : 'off',
		'slides' => $slides,
	);
}

/**
 * Human label for one slide: the per-language caption, then the image alt,
 * then the attachment title, then a neutral fallback.
 *
 * @param array{id:int,label_en:string,label_it:string,url:string} $slide Slide.
 */
function mhs_hc_label( array $slide ): string {
	$lang  = function_exists( 'sms_lang' ) ? sms_lang() : 'en';
	$label = 'it' === $lang ? $slide['label_it'] : $slide['label_en'];

	if ( '' === $label ) {
		$label = 'it' === $lang ? $slide['label_en'] : $slide['label_it'];
	}

	if ( '' === $label ) {
		$label = (string) get_post_meta( $slide['id'], '_wp_attachment_image_alt', true );
	}

	if ( '' === $label ) {
		$label = (string) get_the_title( $slide['id'] );
	}

	if ( '' === $label ) {
		$label = 'it' === $lang
			? __( 'Le nostre case', 'mhs-hero-carousel' )
			: __( 'Our homes', 'mhs-hero-carousel' );
	}

	return $label;
}

/**
 * A published rental ID, or 0.
 *
 * @param int $id Candidate.
 */
function mhs_hc_valid_rental( int $id ): int {
	if ( $id <= 0 ) {
		return 0;
	}

	$post = get_post( $id );

	return $post && 'rental' === $post->post_type && 'publish' === $post->post_status ? $id : 0;
}

/**
 * A published page ID, or 0.
 *
 * @param int $id Candidate.
 */
function mhs_hc_valid_page( int $id ): int {
	if ( $id <= 0 ) {
		return 0;
	}

	$post = get_post( $id );

	return $post && 'page' === $post->post_type && 'publish' === $post->post_status ? $id : 0;
}

/**
 * Rentals offered as tag targets, with the name and town shown in the admin.
 *
 * @return array<int,array{id:int,label:string}>
 */
function mhs_hc_rental_choices(): array {
	static $choices = null;

	if ( null !== $choices ) {
		return $choices;
	}

	$choices = array();
	$posts   = function_exists( 'sms_rentals' )
		? (array) sms_rentals()
		: (array) get_posts(
			array(
				'post_type'      => 'rental',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);

	foreach ( $posts as $post ) {
		$id    = $post instanceof WP_Post ? (int) $post->ID : (int) $post;
		$label = (string) get_the_title( $id );
		$data  = function_exists( 'sms_rental' ) ? sms_rental( $id ) : null;

		if ( $data && function_exists( 'sms_rental_name' ) ) {
			$name = sms_rental_name( $data );
			$town = function_exists( 'sms_rental_town' ) ? sms_rental_town( $data ) : '';

			$label = '' !== $name ? $name : $label;

			if ( '' !== $town ) {
				$label .= ' · ' . $town;
			}
		}

		$choices[] = array(
			'id'    => $id,
			'label' => '' !== $label ? $label : '#' . (string) $id,
		);
	}

	return $choices;
}

/**
 * Published top-level pages offered as tag targets.
 *
 * Italian pages are children of the "it" container, so the top level has the
 * English editorial pages only: one entry per page, localised on render.
 *
 * @return array<int,array{id:int,label:string}>
 */
function mhs_hc_page_choices(): array {
	static $choices = null;

	if ( null !== $choices ) {
		return $choices;
	}

	$choices = array();
	$pages   = get_pages(
		array(
			'parent'        => 0,
			'post_status'   => 'publish',
			'sort_column'   => 'post_title',
			'sort_order'    => 'ASC',
			'no_found_rows' => true,
		)
	);

	foreach ( $pages as $page ) {
		if ( in_array( $page->post_name, array( 'it', 'sample-page' ), true ) ) {
			continue;
		}

		$label = (string) get_the_title( $page );
		$path  = trim( (string) wp_parse_url( get_permalink( $page ), PHP_URL_PATH ), '/' );

		if ( '' !== $path ) {
			$label .= ' · /' . $path . '/';
		}

		$choices[] = array(
			'id'    => (int) $page->ID,
			'label' => $label,
		);
	}

	return $choices;
}

/**
 * Theme page key for a page ID, so its link can follow the current language.
 *
 * @param int $id Page ID.
 */
function mhs_hc_page_key( int $id ): string {
	if ( ! function_exists( 'sms_pages' ) ) {
		return '';
	}

	$slug = (string) get_post_field( 'post_name', $id );

	foreach ( sms_pages() as $key => $paths ) {
		if ( '' !== $slug && ( $slug === ( $paths['en'] ?? '' ) || $slug === ( $paths['it'] ?? '' ) ) ) {
			return (string) $key;
		}
	}

	return '';
}

/**
 * Rental ID matching one of the URLs a slide may already carry.
 *
 * Used when copying the theme defaults, whose slides store plain URLs.
 *
 * @param string $url URL to look up.
 */
function mhs_hc_rental_for_url( string $url ): int {
	if ( '' === $url || ! function_exists( 'sms_rental_url' ) ) {
		return 0;
	}

	foreach ( mhs_hc_rental_choices() as $choice ) {
		foreach ( array( 'en', 'it' ) as $lang ) {
			if ( sms_rental_url( $choice['id'], $lang ) === $url ) {
				return (int) $choice['id'];
			}
		}
	}

	return 0;
}

/**
 * Link target for one slide: rental, page, custom URL, else the homes archive.
 * Rentals and pages are resolved in the language of the current request.
 *
 * @param array{id:int,label_en:string,label_it:string,rental:int,page:int,url:string} $slide Slide.
 */
function mhs_hc_url( array $slide ): string {
	$rental = (int) ( $slide['rental'] ?? 0 );
	$page   = (int) ( $slide['page'] ?? 0 );

	if ( $rental > 0 ) {
		if ( function_exists( 'sms_rental_url' ) ) {
			return sms_rental_url( $rental );
		}

		$permalink = get_permalink( $rental );

		if ( $permalink ) {
			return (string) $permalink;
		}
	}

	if ( $page > 0 ) {
		$key = mhs_hc_page_key( $page );

		if ( '' !== $key && function_exists( 'sms_page_url' ) ) {
			return sms_page_url( $key );
		}

		$permalink = get_permalink( $page );

		if ( $permalink ) {
			return (string) $permalink;
		}
	}

	if ( '' !== (string) ( $slide['url'] ?? '' ) ) {
		return (string) $slide['url'];
	}

	return function_exists( 'sms_page_url' ) ? sms_page_url( 'homes' ) : home_url( '/' );
}

/**
 * What the theme would render right now, without any plugin override.
 *
 * Used by the settings screen so the default composition is visible and can be
 * copied into the editable list instead of being a black box.
 *
 * @return array<int,array{id:int,label:string,url:string,thumb:string,source:string}>
 */
function mhs_hc_theme_defaults(): array {
	if ( ! function_exists( 'sms_hero_slides_default' ) ) {
		return array();
	}

	$rentals = function_exists( 'sms_rentals' ) ? (array) sms_rentals() : array();
	$defaults = array();

	foreach ( (array) sms_hero_slides_default( $rentals ) as $slide ) {
		$id    = (int) ( $slide['id'] ?? 0 );
		$thumb = '';

		if ( $id > 0 ) {
			$thumb = (string) wp_get_attachment_image_url( $id, 'medium' );
		} elseif ( defined( 'SMS_URI' ) ) {
			$thumb = SMS_URI . '/assets/img/hero/piazza-tasso-800.webp';
		}

		$defaults[] = array(
			'id'     => $id,
			'label'  => (string) ( $slide['label'] ?? '' ),
			'rental' => mhs_hc_rental_for_url( (string) ( $slide['url'] ?? '' ) ),
			'url'    => (string) ( $slide['url'] ?? '' ),
			'thumb'  => $thumb,
			'source' => $id > 0
				? __( 'Libreria media', 'mhs-hero-carousel' )
				: __( 'Foto del tema (non è nella libreria)', 'mhs-hero-carousel' ),
		);
	}

	return $defaults;
}