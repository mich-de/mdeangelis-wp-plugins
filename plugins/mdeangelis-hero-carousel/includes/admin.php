<?php
/**
 * Appearance → Hero carousel.
 *
 * @package MHS_Hero_Carousel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Redirect legacy ?page=mhs-hero-carousel to ?page=mdeangelis-hero-carousel.
 */
function mhs_hc_legacy_slug_redirect(): void {
	if ( ! is_admin() || ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$page = isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : '';
	if ( 'mhs-hero-carousel' === $page ) {
		wp_safe_redirect( admin_url( 'admin.php?page=mdeangelis-hero-carousel' ) );
		exit;
	}
}
add_action( 'admin_init', 'mhs_hc_legacy_slug_redirect', 1 );

/**
 * Menu entry, right next to the other theme pages.
 */
function mhs_hc_menu(): void {
	add_menu_page(
		esc_html__( 'Carosello della home', 'mhs-hero-carousel' ),
		esc_html__( 'Carosello home', 'mhs-hero-carousel' ),
		'edit_theme_options',
		'mdeangelis-hero-carousel',
		'mhs_hc_render_page',
		'dashicons-images-alt2',
		62
	);
}
add_action( 'admin_menu', 'mhs_hc_menu' );

/**
 * Media frame, script and styles, only on this screen.
 *
 * @param string $hook Current admin page hook.
 */
function mhs_hc_assets( string $hook ): void {
	if ( ! in_array( $hook, array( 'toplevel_page_mdeangelis-hero-carousel', 'toplevel_page_mhs-hero-carousel', 'appearance_page_mhs-hero-carousel', 'admin_page_mhs-hero-carousel' ), true ) ) {
		return;
	}

	wp_enqueue_media();

	wp_enqueue_style(
		'mhs-hero-carousel',
		MHS_HC_URL . 'assets/admin.css',
		array(),
		MHS_HC_VERSION
	);

	wp_enqueue_script(
		'mhs-hero-carousel',
		MHS_HC_URL . 'assets/admin.js',
		array(),
		MHS_HC_VERSION,
		true
	);

	wp_localize_script(
		'mhs-hero-carousel',
		'mhsHeroCarousel',
		array(
			'choose'   => esc_html__( 'Scegli foto', 'mhs-hero-carousel' ),
			'replace'  => esc_html__( 'Cambia foto', 'mhs-hero-carousel' ),
			'title'    => esc_html__( 'Scegli una foto per il carosello', 'mhs-hero-carousel' ),
			'button'   => esc_html__( 'Usa questa foto', 'mhs-hero-carousel' ),
			'noPhoto'  => esc_html__( 'Senza foto', 'mhs-hero-carousel' ),
			'titleMany' => esc_html__( 'Scegli le foto per il carosello', 'mhs-hero-carousel' ),
			'buttonMany' => esc_html__( 'Aggiungi le foto scelte', 'mhs-hero-carousel' ),
			'filterLabel' => esc_html__( 'Filtra per casa', 'mhs-hero-carousel' ),
			'filterAll' => esc_html__( 'Tutte le case', 'mhs-hero-carousel' ),
			'usedLabel' => esc_html__( 'in uso', 'mhs-hero-carousel' ),
			'rentals'  => array_map(
				static fn( array $choice ): array => array(
					'id'    => (int) $choice['id'],
					'label' => $choice['label'],
				),
				mhs_hc_rental_choices()
			),
			'defaultsLabel' => esc_html__( 'Default del tema', 'mhs-hero-carousel' ),
			'defaults' => array_map(
				static fn( array $slide ): array => array(
					'id'     => $slide['id'],
					'label'  => $slide['label'],
					'rental' => (int) ( $slide['rental'] ?? 0 ),
					'url'    => $slide['url'],
					'thumb'  => $slide['thumb'],
				),
				mhs_hc_theme_defaults()
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'mhs_hc_assets' );

/**
 * One repeater row. Also serves as the JS template: pass `__i__` as index and
 * empty values, then fill the fields from the media frame.
 *
 * @param int|string                                                              $index Row index or the `__i__` placeholder.
 * @param array{id:int,label_en:string,label_it:string,rental:int,page:int,url:string} $slide Slide values.
 */
function mhs_hc_row( $index, array $slide = array() ): string {
	$id     = (int) ( $slide['id'] ?? 0 );
	$thumb  = $id > 0 ? (string) wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
	$rental = (int) ( $slide['rental'] ?? 0 );
	$page   = (int) ( $slide['page'] ?? 0 );
	$url    = (string) ( $slide['url'] ?? '' );
	$link   = $rental > 0
		? 'rental:' . (string) $rental
		: ( $page > 0 ? 'page:' . (string) $page : ( '' !== $url ? 'custom' : '' ) );
	$name   = static fn( string $field ): string => sprintf( 'mhs_hero_carousel[slides][%s][%s]', (string) $index, $field );

	ob_start();
	?>
	<div class="mhs-hc-row" data-row>
		<input type="hidden" data-id name="<?php echo esc_attr( $name( 'id' ) ); ?>" value="<?php echo $id > 0 ? esc_attr( (string) $id ) : ''; ?>">

		<span class="mhs-hc-row__num" data-num aria-hidden="true"></span>

		<div class="mhs-hc-thumb" data-thumb>
			<img src="<?php echo esc_url( $thumb ); ?>" alt=""<?php echo '' === $thumb ? ' hidden' : ''; ?>>
			<span class="mhs-hc-thumb__empty"<?php echo '' === $thumb ? '' : ' hidden'; ?>><?php esc_html_e( 'Nessuna foto', 'mhs-hero-carousel' ); ?></span>
			<button type="button" class="button mhs-hc-pick" data-pick><?php echo esc_html( '' === $thumb ? esc_html__( 'Scegli foto', 'mhs-hero-carousel' ) : esc_html__( 'Cambia foto', 'mhs-hero-carousel' ) ); ?></button>
		</div>

		<div class="mhs-hc-fields">
			<p class="mhs-hc-field">
				<label for="<?php echo esc_attr( 'mhs-hc-it-' . (string) $index ); ?>"><?php esc_html_e( 'Didascalia in italiano', 'mhs-hero-carousel' ); ?></label>
				<input type="text" id="<?php echo esc_attr( 'mhs-hc-it-' . (string) $index ); ?>" name="<?php echo esc_attr( $name( 'label_it' ) ); ?>" value="<?php echo esc_attr( (string) ( $slide['label_it'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Sorrento · Piazza Tasso', 'mhs-hero-carousel' ); ?>">
			</p>
			<p class="mhs-hc-field">
				<label for="<?php echo esc_attr( 'mhs-hc-en-' . (string) $index ); ?>"><?php esc_html_e( 'Didascalia in inglese', 'mhs-hero-carousel' ); ?></label>
				<input type="text" id="<?php echo esc_attr( 'mhs-hc-en-' . (string) $index ); ?>" name="<?php echo esc_attr( $name( 'label_en' ) ); ?>" value="<?php echo esc_attr( (string) ( $slide['label_en'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Sorrento · Piazza Tasso', 'mhs-hero-carousel' ); ?>">
			</p>
			<p class="mhs-hc-field mhs-hc-field--wide">
				<label for="<?php echo esc_attr( 'mhs-hc-link-' . (string) $index ); ?>"><?php esc_html_e( 'Link della targhetta', 'mhs-hero-carousel' ); ?></label>
				<select id="<?php echo esc_attr( 'mhs-hc-link-' . (string) $index ); ?>" data-link>
					<option value=""><?php esc_html_e( 'Nessun link (pagina delle case)', 'mhs-hero-carousel' ); ?></option>
					<?php if ( mhs_hc_rental_choices() ) : ?>
						<optgroup label="<?php esc_attr_e( 'Case', 'mhs-hero-carousel' ); ?>">
							<?php foreach ( mhs_hc_rental_choices() as $mhs_hc_choice ) : ?>
								<option value="<?php echo esc_attr( 'rental:' . (string) $mhs_hc_choice['id'] ); ?>"<?php selected( $link, 'rental:' . (string) $mhs_hc_choice['id'] ); ?>><?php echo esc_html( $mhs_hc_choice['label'] ); ?></option>
							<?php endforeach; ?>
						</optgroup>
					<?php endif; ?>
					<?php if ( mhs_hc_page_choices() ) : ?>
						<optgroup label="<?php esc_attr_e( 'Pagine', 'mhs-hero-carousel' ); ?>">
							<?php foreach ( mhs_hc_page_choices() as $mhs_hc_choice ) : ?>
								<option value="<?php echo esc_attr( 'page:' . (string) $mhs_hc_choice['id'] ); ?>"<?php selected( $link, 'page:' . (string) $mhs_hc_choice['id'] ); ?>><?php echo esc_html( $mhs_hc_choice['label'] ); ?></option>
							<?php endforeach; ?>
						</optgroup>
					<?php endif; ?>
					<option value="custom"<?php selected( $link, 'custom' ); ?>><?php esc_html_e( 'Link personalizzato…', 'mhs-hero-carousel' ); ?></option>
				</select>
				<input type="url" data-custom-url name="<?php echo esc_attr( $name( 'url' ) ); ?>" value="<?php echo esc_attr( $url ); ?>" placeholder="https://…"<?php echo 'custom' === $link ? '' : ' hidden'; ?>>
				<input type="hidden" data-rental name="<?php echo esc_attr( $name( 'rental' ) ); ?>" value="<?php echo $rental > 0 ? esc_attr( (string) $rental ) : ''; ?>">
				<input type="hidden" data-page name="<?php echo esc_attr( $name( 'page' ) ); ?>" value="<?php echo $page > 0 ? esc_attr( (string) $page ) : ''; ?>">
				<span class="description"><?php esc_html_e( 'La targhetta apre la casa scelta, una pagina o l’indirizzo che scrivi. Con una casa o una pagina il link segue la lingua della home.', 'mhs-hero-carousel' ); ?></span>
			</p>
		</div>

		<div class="mhs-hc-side">
			<button type="button" class="button mhs-hc-move" data-move="-1">
				<span aria-hidden="true">↑</span>
				<span class="screen-reader-text"><?php esc_html_e( 'Sposta su', 'mhs-hero-carousel' ); ?></span>
			</button>
			<button type="button" class="button mhs-hc-move" data-move="1">
				<span aria-hidden="true">↓</span>
				<span class="screen-reader-text"><?php esc_html_e( 'Sposta giù', 'mhs-hero-carousel' ); ?></span>
			</button>
			<button type="button" class="button-link-delete mhs-hc-remove" data-remove><?php esc_html_e( 'Rimuovi', 'mhs-hero-carousel' ); ?></button>
		</div>
	</div>
	<?php
	return (string) ob_get_clean();
}

/**
 * The screen.
 */
function mhs_hc_render_page(): void {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}

	$option   = mhs_hc_get();
	$slides   = $option['slides'];
	$defaults = mhs_hc_theme_defaults();
	?>
	<div class="wrap mhs-hc">
		<header class="mhs-hc-head">
			<div>
				<h1><?php esc_html_e( 'Carosello della home', 'mhs-hero-carousel' ); ?></h1>
				<p class="mhs-hc-intro">
					<?php esc_html_e( 'Sono le foto che scorrono dietro il titolo della home. Ogni slide mostra una targhetta con il luogo sotto i pulsanti, e la targhetta può portare a una pagina a scelta.', 'mhs-hero-carousel' ); ?>
				</p>
			</div>
			<a class="button mhs-hc-view" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener">
				<?php esc_html_e( 'Vedi la home', 'mhs-hero-carousel' ); ?>
				<span aria-hidden="true">↗</span>
			</a>
		</header>

		<?php if ( isset( $_GET['settings-updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- options.php already verified it. ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Carosello aggiornato.', 'mhs-hero-carousel' ); ?></p></div>
		<?php endif; ?>

		<form method="post" action="options.php">
			<?php settings_fields( 'mhs_hero_carousel' ); ?>

			<div class="mhs-hc-layout">
				<div class="mhs-hc-main">
					<fieldset class="mhs-hc-modes">
						<legend><?php esc_html_e( 'Cosa mostrare', 'mhs-hero-carousel' ); ?></legend>
						<?php foreach ( mhs_hc_modes() as $value => $mode ) : ?>
							<label class="mhs-hc-mode">
								<input type="radio" name="mhs_hero_carousel[mode]" value="<?php echo esc_attr( $value ); ?>"<?php checked( $option['mode'], $value ); ?>>
								<span class="mhs-hc-mode__body">
									<strong><?php echo esc_html( $mode['title'] ); ?></strong>
									<span><?php echo esc_html( $mode['hint'] ); ?></span>
								</span>
							</label>
						<?php endforeach; ?>
					</fieldset>

					<section class="mhs-hc-your" aria-labelledby="mhs-hc-your-title">
						<div class="mhs-hc-section-head">
							<h2 id="mhs-hc-your-title"><?php esc_html_e( 'Le tue foto', 'mhs-hero-carousel' ); ?></h2>
							<span class="mhs-hc-count" id="mhs-hc-count" aria-live="polite"></span>
						</div>
						<p class="description">
							<?php
							printf(
								/* translators: %d: maximum number of slides. */
								esc_html__( 'Fino a %d immagini, nell’ordine che vedi. Vanno bene foto orizzontali intorno ai 1600 px di larghezza.', 'mhs-hero-carousel' ),
								(int) MHS_HC_MAX_SLIDES
							);
							?>
						</p>

						<p class="mhs-hc-warn" id="mhs-hc-warn" hidden></p>

						<div class="mhs-hc-rows" id="mhs-hc-rows" data-max="<?php echo (int) MHS_HC_MAX_SLIDES; ?>">
							<?php
							foreach ( $slides as $i => $slide ) {
								echo mhs_hc_row( $i, $slide ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
							}
							?>
						</div>

						<p class="mhs-hc-empty" id="mhs-hc-empty"<?php echo $slides ? ' hidden' : ''; ?>>
							<?php esc_html_e( 'Nessuna foto tua per ora: qui sotto vedi com’è fatto il default, oppure aggiungi una slide e scegli un’immagine dalla libreria.', 'mhs-hero-carousel' ); ?>
						</p>

						<p class="mhs-hc-add-line">
							<button type="button" class="button button-secondary" id="mhs-hc-add"><?php esc_html_e( '+ Aggiungi una slide', 'mhs-hero-carousel' ); ?></button>
							<button type="button" class="button button-secondary" id="mhs-hc-add-many"><?php esc_html_e( 'Aggiungi più foto', 'mhs-hero-carousel' ); ?></button>
							<span class="description"><?php esc_html_e( 'Con più foto scegli in un colpo solo: una slide per immagine, didascalie da rifinire. L’ordine si cambia con le frecce.', 'mhs-hero-carousel' ); ?></span>
						</p>
					</section>
				</div>

				<aside class="mhs-hc-aside">
					<section class="mhs-hc-preview" aria-labelledby="mhs-hc-preview-title">
						<h2 id="mhs-hc-preview-title"><?php esc_html_e( 'Anteprima', 'mhs-hero-carousel' ); ?></h2>
						<ol class="mhs-hc-preview__list" id="mhs-hc-preview"></ol>
						<p class="mhs-hc-preview__note" id="mhs-hc-preview-note"></p>
					</section>

					<?php if ( $defaults ) : ?>
						<section class="mhs-hc-defaults" aria-labelledby="mhs-hc-defaults-title">
							<h2 id="mhs-hc-defaults-title"><?php esc_html_e( 'Com’è fatto il default', 'mhs-hero-carousel' ); ?></h2>
							<p class="description">
								<?php esc_html_e( 'La foto della home (Piazza Tasso se non ne hai scelta una) e poi le prime quattro case. Copia una slide per cambiarne foto, didascalia o link.', 'mhs-hero-carousel' ); ?>
							</p>

							<ol class="mhs-hc-defaults__list">
								<?php foreach ( $defaults as $mhs_hc_i => $mhs_hc_slide ) : ?>
									<li class="mhs-hc-default">
										<img src="<?php echo esc_url( $mhs_hc_slide['thumb'] ); ?>" alt="" loading="lazy">
										<div class="mhs-hc-default__body">
											<strong><?php echo esc_html( $mhs_hc_slide['label'] ); ?></strong>
											<span class="mhs-hc-default__source"><?php echo esc_html( $mhs_hc_slide['source'] ); ?></span>
										</div>
										<button type="button" class="button-link mhs-hc-copy" data-copy="<?php echo (int) $mhs_hc_i; ?>">
											<?php echo 0 === (int) $mhs_hc_slide['id'] ? esc_html__( 'Copia e usa una mia foto', 'mhs-hero-carousel' ) : esc_html__( 'Copia e modifica', 'mhs-hero-carousel' ); ?>
										</button>
									</li>
								<?php endforeach; ?>
							</ol>

							<p class="mhs-hc-defaults__foot">
								<button type="button" class="button button-secondary" id="mhs-hc-defaults-add"><?php esc_html_e( 'Parti dal default', 'mhs-hero-carousel' ); ?></button>
								<span class="description"><?php esc_html_e( 'Copia tutte le slide qui sopra. La foto del tema diventa uno slot vuoto, pronto per una tua immagine.', 'mhs-hero-carousel' ); ?></span>
							</p>
						</section>
					<?php endif; ?>
				</aside>
			</div>

			<template id="mhs-hc-tpl"><?php echo mhs_hc_row( '__i__' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></template>

			<div class="mhs-hc-actions">
				<?php submit_button( esc_html__( 'Salva il carosello', 'mhs-hero-carousel' ), 'primary', 'submit', false ); ?>
				<span class="mhs-hc-actions__note"><?php esc_html_e( 'Le modifiche si vedono sulla home dopo il salvataggio.', 'mhs-hero-carousel' ); ?></span>
			</div>
		</form>
	</div>
	<?php
}

/**
 * Settings link on the plugins screen.
 *
 * @param array<int,string> $links Action links.
 * @return array<int,string>
 */
function mhs_hc_action_links( array $links ): array {
	$url = admin_url( 'admin.php?page=mdeangelis-hero-carousel' );

	array_unshift(
		$links,
		sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Impostazioni', 'mhs-hero-carousel' ) )
	);

	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( MHS_HC_FILE ), 'mhs_hc_action_links' );