<?php
/**
 * Option storage for the header navigation and the footer link columns.
 *
 * Shape:
 *   array(
 *     'header_mode' => 'off' | 'replace' | 'prepend',
 *     'footer_mode' => 'off' | 'replace' | 'prepend',
 *     'header'      => array( array( 'label_en', 'label_it', 'home', 'key', 'rental', 'page', 'url' ), ... ),
 *     'footer'      => array( array( 'label_en', 'label_it', 'home', 'key', 'rental', 'page', 'url', 'column' ), ... ),
 *   )
 *
 * A target is the home page, a theme page key, a published rental, a page, or
 * a custom URL. The theme key, the rental and the page are stored as
 * identifiers so their link follows the visitor's language on both the English
 * and the Italian site.
 *
 * @package MHS_Navigation
 */

defined( 'ABSPATH' ) || exit;

const MHS_NAV_OPTION     = 'mhs_navigation';
const MHS_NAV_MAX_HEADER = 12;
const MHS_NAV_MAX_FOOTER = 24;

/**
 * Allowed modes: key, title and one-line hint for the settings screen.
 *
 * @return array<string,array{title:string,hint:string}>
 */
function mhs_nav_modes(): array {
	return array(
		'off'     => array(
			'title' => __( 'Default del tema', 'mhs-navigation' ),
			'hint'  => __( 'Il menu e i link che mostra adesso il tema.', 'mhs-navigation' ),
		),
		'replace' => array(
			'title' => __( 'Sostituisci tutto', 'mhs-navigation' ),
			'hint'  => __( 'Solo le voci scritte qui.', 'mhs-navigation' ),
		),
		'prepend' => array(
			'title' => __( 'Aggiungi in testa', 'mhs-navigation' ),
			'hint'  => __( 'Prima le tue voci, poi quelle del tema.', 'mhs-navigation' ),
		),
	);
}

/**
 * Footer columns: slug and label.
 *
 * @return array<string,string>
 */
function mhs_nav_columns(): array {
	return array(
		'explore' => __( 'Explore', 'mhs-navigation' ),
		'legal'   => __( 'Informazioni', 'mhs-navigation' ),
		'contact' => __( 'Contatti', 'mhs-navigation' ),
	);
}

/**
 * Stored option, normalised so callers never have to guess the shape.
 *
 * @return array{header_mode:string,footer_mode:string,header:array<int,array<string,mixed>>,footer:array<int,array<string,mixed>>}
 */
function mhs_nav_get(): array {
	$stored = get_option( MHS_NAV_OPTION, array() );
	$stored = is_array( $stored ) ? $stored : array();

	$header_mode = (string) ( $stored['header_mode'] ?? 'off' );
	$footer_mode = (string) ( $stored['footer_mode'] ?? 'off' );

	return array(
		'header_mode' => array_key_exists( $header_mode, mhs_nav_modes() ) ? $header_mode : 'off',
		'footer_mode' => array_key_exists( $footer_mode, mhs_nav_modes() ) ? $footer_mode : 'off',
		'header'      => mhs_nav_normalise_rows( (array) ( $stored['header'] ?? array() ), false ),
		'footer'      => mhs_nav_normalise_rows( (array) ( $stored['footer'] ?? array() ), true ),
	);
}

/**
 * Normalise one list of rows.
 *
 * @param array<int,mixed> $rows   Raw rows.
 * @param bool             $footer Whether the rows carry a footer column.
 * @return array<int,array<string,mixed>>
 */
function mhs_nav_normalise_rows( array $rows, bool $footer ): array {
	$out = array();

	foreach ( $rows as $row ) {
		$row = is_array( $row ) ? $row : array();

		$out[] = array(
			'label_en' => (string) ( $row['label_en'] ?? '' ),
			'label_it' => (string) ( $row['label_it'] ?? '' ),
			'home'     => empty( $row['home'] ) ? 0 : 1,
			'key'      => mhs_nav_valid_key( (string) ( $row['key'] ?? '' ) ),
			'rental'   => (int) ( $row['rental'] ?? 0 ),
			'page'     => (int) ( $row['page'] ?? 0 ),
			'url'      => (string) ( $row['url'] ?? '' ),
			'column'   => $footer ? mhs_nav_valid_column( (string) ( $row['column'] ?? 'explore' ) ) : '',
		);
	}

	return $out;
}

/**
 * One of the footer columns, defaulting to "explore".
 *
 * @param string $column Submitted column.
 */
function mhs_nav_valid_column( string $column ): string {
	return array_key_exists( $column, mhs_nav_columns() ) ? $column : 'explore';
}

/**
 * Theme page keys offered as targets, home excluded.
 *
 * The listings archive and the blog are theme routes without a WordPress
 * page, so a key is the only way to link them in both languages.
 *
 * @return array<string,array{en:string,it:string}>
 */
function mhs_nav_theme_keys(): array {
	if ( ! function_exists( 'sms_pages' ) ) {
		return array();
	}

	$keys = sms_pages();
	unset( $keys['home'] );

	return $keys;
}

/**
 * A valid theme page key, or an empty string.
 *
 * @param string $key Submitted key.
 */
function mhs_nav_valid_key( string $key ): string {
	$key = sanitize_key( $key );

	return '' !== $key && array_key_exists( $key, mhs_nav_theme_keys() ) ? $key : '';
}

/**
 * Register the option. The sanitize callback also enforces the row caps.
 */
function mhs_nav_register(): void {
	register_setting(
		'mhs_navigation',
		MHS_NAV_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'mhs_nav_sanitize',
			'default'           => array(
				'header_mode' => 'off',
				'footer_mode' => 'off',
				'header'      => array(),
				'footer'      => array(),
			),
			'show_in_rest'      => false,
		)
	);
}
add_action( 'admin_init', 'mhs_nav_register' );

/**
 * Sanitize the submitted screen.
 *
 * Rows without a label or a target are dropped, which is also how "remove"
 * lands: the browser removes the row, but a truncated POST must not save junk.
 *
 * @param mixed $raw Submitted value.
 * @return array{header_mode:string,footer_mode:string,header:array<int,array<string,mixed>>,footer:array<int,array<string,mixed>>}
 */
function mhs_nav_sanitize( $raw ): array {
	$raw = is_array( $raw ) ? $raw : array();

	$header_mode = (string) ( $raw['header_mode'] ?? 'off' );
	$footer_mode = (string) ( $raw['footer_mode'] ?? 'off' );

	return array(
		'header_mode' => array_key_exists( $header_mode, mhs_nav_modes() ) ? $header_mode : 'off',
		'footer_mode' => array_key_exists( $footer_mode, mhs_nav_modes() ) ? $footer_mode : 'off',
		'header'      => mhs_nav_sanitize_rows( (array) ( $raw['header'] ?? array() ), false ),
		'footer'      => mhs_nav_sanitize_rows( (array) ( $raw['footer'] ?? array() ), true ),
	);
}

/**
 * Sanitize one list of rows.
 *
 * @param array<int,mixed> $rows   Raw rows.
 * @param bool             $footer Whether the rows carry a footer column.
 * @return array<int,array<string,mixed>>
 */
function mhs_nav_sanitize_rows( array $rows, bool $footer ): array {
	$out = array();
	$max = $footer ? MHS_NAV_MAX_FOOTER : MHS_NAV_MAX_HEADER;

	foreach ( $rows as $row ) {
		$row = is_array( $row ) ? $row : array();

		$label_en = sanitize_text_field( (string) ( $row['label_en'] ?? '' ) );
		$label_it = sanitize_text_field( (string) ( $row['label_it'] ?? '' ) );
		$url      = trim( (string) ( $row['url'] ?? '' ) );
		$home     = empty( $row['home'] ) ? 0 : 1;
		$key      = mhs_nav_valid_key( (string) ( $row['key'] ?? '' ) );
		$rental   = mhs_nav_valid_rental( (int) ( $row['rental'] ?? 0 ) );
		$page     = mhs_nav_valid_page( (int) ( $row['page'] ?? 0 ) );
		$column   = $footer ? mhs_nav_valid_column( (string) ( $row['column'] ?? 'explore' ) ) : '';

		// One target only: home, a theme page, a rental, a page, then the URL.
		if ( $home ) {
			$key    = '';
			$rental = 0;
			$page   = 0;
			$url    = '';
		} elseif ( '' !== $key ) {
			$rental = 0;
			$page   = 0;
			$url    = '';
		} elseif ( $rental > 0 ) {
			$page = 0;
			$url  = '';
		} elseif ( $page > 0 ) {
			$url = '';
		}

		// A bare word such as "blog" is a path on this site, not a host: without
		// this the row would lose its target and be dropped silently at save.
		if ( '' !== $url && ! preg_match( '#^(?:[a-z][a-z0-9+.-]*:|//|/)#i', $url ) && ! str_contains( $url, '.' ) ) {
			$url = '/' . trim( $url, '/' ) . '/';
		}

		$url = '' === $url ? '' : esc_url_raw( $url, array( 'http', 'https', 'tel', 'mailto', 'sms' ) );

		// Nothing to show and nowhere to go: skip the row. The contact column
		// also keeps label-only rows, e.g. a postal address.
		if ( '' === $label_en && '' === $label_it ) {
			continue;
		}

		$targetless = $footer && 'contact' === $column;

		if ( ! $home && '' === $key && $rental <= 0 && $page <= 0 && '' === $url && ! $targetless ) {
			continue;
		}

		$clean = array(
			'label_en' => $label_en,
			'label_it' => $label_it,
			'home'     => $home,
			'key'      => $key,
			'rental'   => $rental,
			'page'     => $page,
			'url'      => $url,
		);

		if ( $footer ) {
			$clean['column'] = $column;
		}

		$out[] = $clean;

		if ( count( $out ) >= $max ) {
			break;
		}
	}

	return $out;
}

/**
 * A published rental ID, or 0.
 *
 * @param int $id Submitted ID.
 */
function mhs_nav_valid_rental( int $id ): int {
	return $id > 0 && 'rental' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ? $id : 0;
}

/**
 * A published page ID, or 0.
 *
 * @param int $id Submitted ID.
 */
function mhs_nav_valid_page( int $id ): int {
	return $id > 0 && 'page' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ? $id : 0;
}

/**
 * Theme page key for a page ID, so its link can follow the current language.
 *
 * @param int $id Page ID.
 */
function mhs_nav_page_key( int $id ): string {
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
 * Link target of one row, in the language of the current request.
 *
 * @param array<string,mixed> $row Row.
 */
function mhs_nav_url( array $row ): string {
	$uses_theme = function_exists( 'sms_page_url' );

	if ( ! empty( $row['home'] ) ) {
		return $uses_theme ? sms_page_url( 'home' ) : home_url( '/' );
	}

	$key = (string) ( $row['key'] ?? '' );

	if ( '' !== $key && $uses_theme ) {
		return sms_page_url( $key );
	}

	$rental = (int) ( $row['rental'] ?? 0 );

	if ( $rental > 0 ) {
		if ( function_exists( 'sms_rental_url' ) ) {
			return sms_rental_url( $rental );
		}

		$permalink = get_permalink( $rental );

		if ( $permalink ) {
			return (string) $permalink;
		}
	}

	$page = (int) ( $row['page'] ?? 0 );

	if ( $page > 0 ) {
		$key = mhs_nav_page_key( $page );

		if ( '' !== $key && $uses_theme ) {
			return sms_page_url( $key );
		}

		$permalink = get_permalink( $page );

		if ( $permalink ) {
			return (string) $permalink;
		}
	}

	return (string) ( $row['url'] ?? '' );
}

/**
 * Label of one row in a language.
 *
 * @param array<string,mixed> $row  Row.
 * @param string              $lang Language code.
 */
function mhs_nav_label( array $row, string $lang ): string {
	$preferred = 'it' === $lang ? (string) ( $row['label_it'] ?? '' ) : (string) ( $row['label_en'] ?? '' );
	$fallback  = 'it' === $lang ? (string) ( $row['label_en'] ?? '' ) : (string) ( $row['label_it'] ?? '' );

	return '' !== $preferred ? $preferred : $fallback;
}

/**
 * Icon for one row, from its URL and footer column.
 *
 * @param string $url    Row URL, empty for a label-only contact row.
 * @param string $column Footer column slug, empty for header rows.
 */
function mhs_nav_icon_for( string $url, string $column ): string {
	if ( 'contact' === $column ) {
		if ( str_starts_with( $url, 'https://wa.me/' ) || str_starts_with( $url, 'https://api.whatsapp.com/' ) ) {
			return 'i-whatsapp';
		}

		if ( str_starts_with( $url, 'tel:' ) ) {
			return 'i-phone';
		}

		if ( str_starts_with( $url, 'mailto:' ) ) {
			return 'i-mail';
		}

		return '' === $url ? 'i-pin' : ( function_exists( 'sms_nav_icon' ) ? sms_nav_icon( $url ) : 'i-arrow-right' );
	}

	return function_exists( 'sms_nav_icon' ) ? sms_nav_icon( $url ) : 'i-arrow-right';
}

/**
 * Rows that can actually render in the current language.
 *
 * @param string      $area   "header" or "footer".
 * @param string|null $column Footer column to keep, or null for all.
 * @return array<int,array{label:string,url:string,icon:string}>
 */
function mhs_nav_render_rows( string $area, ?string $column = null ): array {
	$option = mhs_nav_get();
	$lang   = function_exists( 'sms_lang' ) ? sms_lang() : 'en';
	$out    = array();

	foreach ( $option[ $area ] as $row ) {
		$row_column = mhs_nav_valid_column( (string) ( $row['column'] ?? 'explore' ) );

		if ( null !== $column && $row_column !== $column ) {
			continue;
		}

		$label = mhs_nav_label( $row, $lang );
		$url   = mhs_nav_url( $row );

		if ( '' === $label ) {
			continue;
		}

		// Only the contact column can render a label with no link.
		$targetless = null !== $column && 'contact' === $column;

		if ( '' === $url && ! $targetless ) {
			continue;
		}

		$out[] = array(
			'label' => $label,
			'url'   => $url,
			'icon'  => mhs_nav_icon_for( $url, null === $column ? '' : $row_column ),
		);
	}

	return $out;
}

/**
 * Rentals offered as targets, with the name and town shown in the admin.
 *
 * @return array<int,array{id:int,label:string}>
 */
function mhs_nav_rental_choices(): array {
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
 * Published top-level pages offered as targets.
 *
 * Italian pages are children of the "it" container, so the top level has the
 * English editorial pages only: one entry per page, localised on render.
 *
 * @return array<int,array{id:int,label:string}>
 */
function mhs_nav_page_choices(): array {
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
 * English and Italian label for a theme page key.
 *
 * @param string $key Key of sms_pages().
 * @return array{en:string,it:string}
 */
function mhs_nav_default_label( string $key ): array {
	$map = array(
		'home'         => array( 'en' => 'Home', 'it' => 'Home' ),
		'destinations' => array( 'en' => 'Destinations', 'it' => 'Destinazioni' ),
		'homes'        => array( 'en' => 'The homes', 'it' => 'Gli alloggi' ),
		'offers'       => array( 'en' => 'Offers', 'it' => 'Offerte' ),
		'about'        => array( 'en' => 'About', 'it' => 'Chi siamo' ),
		'blog'         => array( 'en' => 'Blog', 'it' => 'Blog' ),
		'contact'      => array( 'en' => 'Contact', 'it' => 'Contatti' ),
		'privacy'      => array( 'en' => 'Privacy policy', 'it' => 'Privacy policy' ),
		'cookies'      => array( 'en' => 'Cookies policy', 'it' => 'Cookie policy' ),
		'conditions'   => array( 'en' => 'General conditions', 'it' => 'Condizioni generali' ),
		'legal'        => array( 'en' => 'Legal notice', 'it' => 'Note legali' ),
	);

	return $map[ $key ] ?? array( 'en' => $key, 'it' => $key );
}

/**
 * One row seeded from a theme page key.
 *
 * @param string $key    Key of sms_pages().
 * @param string $column Footer column, empty for header rows.
 * @return array<string,mixed>
 */
function mhs_nav_default_row( string $key, string $column = '' ): array {
	$label   = mhs_nav_default_label( $key );
	$pages   = function_exists( 'sms_pages' ) ? sms_pages() : array();
	$slug    = trim( (string) ( $pages[ $key ]['en'] ?? '' ), '/' );
	$page    = '' !== $slug ? get_page_by_path( $slug ) : null;
	$page_id = $page instanceof WP_Post ? (int) $page->ID : 0;
	$home    = 'home' === $key ? 1 : 0;
	$key     = $home || $page_id > 0 ? '' : $key;
	$url     = '';

	$row = array(
		'label_en' => $label['en'],
		'label_it' => $label['it'],
		'home'     => $home,
		'key'      => $key,
		'rental'   => 0,
		'page'     => $page_id,
		'url'      => $url,
	);

	if ( '' !== $column ) {
		$row['column'] = $column;
	}

	return $row;
}

/**
 * Contact rows seeded from the business details: WhatsApp, phone, email and
 * the postal address as a label-only row.
 *
 * @return array<int,array<string,mixed>>
 */
function mhs_nav_contact_defaults(): array {
	if ( ! function_exists( 'sms_business' ) ) {
		return array();
	}

	$biz     = sms_business();
	$wa      = function_exists( 'sms_whatsapp' ) ? sms_whatsapp() : '';
	$phone   = (string) ( $biz['phone'] ?? '' );
	$mail    = (string) ( $biz['email'] ?? get_option( 'admin_email' ) );
	$address = trim( (string) ( $biz['street'] ?? '' ) . ', ' . (string) ( $biz['postal_code'] ?? '' ) . ' ' . (string) ( $biz['locality'] ?? '' ), ', ' );
	$rows    = array();

	$add = static function ( string $label, string $url ) use ( &$rows ): void {
		$rows[] = array(
			'label_en' => $label,
			'label_it' => $label,
			'home'     => 0,
			'key'      => '',
			'rental'   => 0,
			'page'     => 0,
			'url'      => $url,
			'column'   => 'contact',
		);
	};

	if ( '' !== $wa ) {
		$add( '' !== $phone ? $phone : $wa, 'https://wa.me/' . $wa );
	}

	if ( '' !== $phone ) {
		$add( $phone, 'tel:+' . (string) preg_replace( '/\D+/', '', $phone ) );
	}

	if ( '' !== $mail ) {
		$add( $mail, 'mailto:' . $mail );
	}

	if ( '' !== $address ) {
		$add( $address, '' );
	}

	return $rows;
}

/**
 * What the theme would render with the plugin off, rows ready to be copied.
 *
 * @param string $area "header" or "footer".
 * @return array<int,array<string,mixed>>
 */
function mhs_nav_theme_defaults( string $area = 'header' ): array {
	$keys = array( 'home', 'destinations', 'homes', 'offers', 'about', 'blog', 'contact' );
	$rows = array();

	if ( 'header' === $area ) {
		foreach ( $keys as $key ) {
			$rows[] = mhs_nav_default_row( $key );
		}

		return $rows;
	}

	foreach ( $keys as $key ) {
		$rows[] = mhs_nav_default_row( $key, 'explore' );
	}

	foreach ( array( 'privacy', 'cookies', 'conditions', 'legal' ) as $key ) {
		$rows[] = mhs_nav_default_row( $key, 'legal' );
	}

	foreach ( mhs_nav_contact_defaults() as $row ) {
		$rows[] = $row;
	}

	return $rows;
}