<?php
/**
 * Appearance → Menu e footer.
 *
 * @package MHS_Navigation
 */

defined( 'ABSPATH' ) || exit;

/**
 * Redirect legacy ?page=mhs-navigation to ?page=mdeangelis-navigation.
 */
function mhs_nav_legacy_slug_redirect(): void {
	if ( ! is_admin() || ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$page = isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : '';
	if ( 'mhs-navigation' === $page ) {
		wp_safe_redirect( admin_url( 'admin.php?page=mdeangelis-navigation' ) );
		exit;
	}
}
add_action( 'admin_init', 'mhs_nav_legacy_slug_redirect', 1 );

/**
 * Menu entry, right next to the other theme pages.
 */
function mhs_nav_menu(): void {
	add_menu_page(
		esc_html__( 'Menu e footer', 'mhs-navigation' ),
		esc_html__( 'Menu e footer', 'mhs-navigation' ),
		'edit_theme_options',
		'mdeangelis-navigation',
		'mhs_nav_render_page',
		'dashicons-menu-alt3',
		63
	);
}
add_action( 'admin_menu', 'mhs_nav_menu' );

/**
 * Script, styles and the data the row builders need, only on this screen.
 *
 * @param string $hook Current admin page hook.
 */
function mhs_nav_assets( string $hook ): void {
	if ( ! in_array( $hook, array( 'toplevel_page_mdeangelis-navigation', 'toplevel_page_mhs-navigation', 'appearance_page_mhs-navigation', 'admin_page_mhs-navigation' ), true ) ) {
		return;
	}

	wp_enqueue_style(
		'mhs-navigation',
		MHS_NAV_URL . 'assets/admin.css',
		array(),
		MHS_NAV_VERSION
	);

	wp_enqueue_script(
		'mhs-navigation',
		MHS_NAV_URL . 'assets/admin.js',
		array(),
		MHS_NAV_VERSION,
		true
	);

	$map_rows = static function ( array $rows ): array {
		return array_map(
			static fn( array $row ): array => array(
				'label_en' => (string) ( $row['label_en'] ?? '' ),
				'label_it' => (string) ( $row['label_it'] ?? '' ),
				'home'     => (int) ( $row['home'] ?? 0 ),
				'key'      => (string) ( $row['key'] ?? '' ),
				'rental'   => (int) ( $row['rental'] ?? 0 ),
				'page'     => (int) ( $row['page'] ?? 0 ),
				'url'      => (string) ( $row['url'] ?? '' ),
				'column'   => (string) ( $row['column'] ?? '' ),
			),
			$rows
		);
	};

	wp_localize_script(
		'mhs-navigation',
		'mhsNavigation',
		array(
			'maxHeader' => MHS_NAV_MAX_HEADER,
			'maxFooter' => MHS_NAV_MAX_FOOTER,
			'defaults'  => array(
				'header' => $map_rows( mhs_nav_theme_defaults( 'header' ) ),
				'footer' => $map_rows( mhs_nav_theme_defaults( 'footer' ) ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'mhs_nav_assets' );

/**
 * Target select for one row.
 *
 * @param string              $index Row index or the `__i__` placeholder.
 * @param array<string,mixed> $row   Row values.
 */
function mhs_nav_target_field( string $area, string $index, array $row ): string {
	$home   = ! empty( $row['home'] );
	$key    = (string) ( $row['key'] ?? '' );
	$rental = (int) ( $row['rental'] ?? 0 );
	$page   = (int) ( $row['page'] ?? 0 );
	$url    = (string) ( $row['url'] ?? '' );
	$value  = $home
		? 'home'
		: ( '' !== $key
			? 'key:' . $key
			: ( $rental > 0
				? 'rental:' . (string) $rental
				: ( $page > 0 ? 'page:' . (string) $page : ( '' !== $url ? 'custom' : '' ) ) ) );
	$name   = static fn( string $field ): string => sprintf( 'mhs_navigation[%s][%s][%s]', $area, $index, $field );

	ob_start();
	?>
	<div class="mhs-nav-field mhs-nav-field--wide">
		<label for="<?php echo esc_attr( 'mhs-nav-target-' . $area . '-' . $index ); ?>"><?php esc_html_e( 'Destinazione', 'mhs-navigation' ); ?></label>
		<select id="<?php echo esc_attr( 'mhs-nav-target-' . $area . '-' . $index ); ?>" data-target>
			<option value=""<?php selected( '', $value ); ?>><?php esc_html_e( 'Nessun link', 'mhs-navigation' ); ?></option>
			<option value="home"<?php selected( 'home', $value ); ?>><?php esc_html_e( 'Home', 'mhs-navigation' ); ?></option>
			<?php if ( mhs_nav_theme_keys() ) : ?>
				<optgroup label="<?php esc_attr_e( 'Pagine del tema', 'mhs-navigation' ); ?>">
					<?php foreach ( mhs_nav_theme_keys() as $theme_key => $theme_paths ) : ?>
						<?php $theme_label = mhs_nav_default_label( $theme_key ); ?>
						<option value="<?php echo esc_attr( 'key:' . $theme_key ); ?>"<?php selected( 'key:' . $theme_key, $value ); ?>><?php echo esc_html( $theme_label['it'] . ' · ' . $theme_label['en'] ); ?></option>
					<?php endforeach; ?>
				</optgroup>
			<?php endif; ?>
			<?php if ( mhs_nav_rental_choices() ) : ?>
				<optgroup label="<?php esc_attr_e( 'Case', 'mhs-navigation' ); ?>">
					<?php foreach ( mhs_nav_rental_choices() as $choice ) : ?>
						<option value="<?php echo esc_attr( 'rental:' . (string) $choice['id'] ); ?>"<?php selected( 'rental:' . (string) $choice['id'], $value ); ?>><?php echo esc_html( $choice['label'] ); ?></option>
					<?php endforeach; ?>
				</optgroup>
			<?php endif; ?>
			<?php if ( mhs_nav_page_choices() ) : ?>
				<optgroup label="<?php esc_attr_e( 'Pagine', 'mhs-navigation' ); ?>">
					<?php foreach ( mhs_nav_page_choices() as $choice ) : ?>
						<option value="<?php echo esc_attr( 'page:' . (string) $choice['id'] ); ?>"<?php selected( 'page:' . (string) $choice['id'], $value ); ?>><?php echo esc_html( $choice['label'] ); ?></option>
					<?php endforeach; ?>
				</optgroup>
			<?php endif; ?>
			<option value="custom"<?php selected( 'custom', $value ); ?>><?php esc_html_e( 'Link personalizzato…', 'mhs-navigation' ); ?></option>
		</select>
		<input type="text" inputmode="url" data-custom-url name="<?php echo esc_attr( $name( 'url' ) ); ?>" value="<?php echo esc_attr( $url ); ?>" placeholder="https://…"<?php echo 'custom' === $value ? '' : ' hidden'; ?>>
		<input type="hidden" data-home name="<?php echo esc_attr( $name( 'home' ) ); ?>" value="<?php echo $home ? '1' : ''; ?>">
		<input type="hidden" data-key name="<?php echo esc_attr( $name( 'key' ) ); ?>" value="<?php echo esc_attr( $key ); ?>">
		<input type="hidden" data-rental name="<?php echo esc_attr( $name( 'rental' ) ); ?>" value="<?php echo $rental > 0 ? esc_attr( (string) $rental ) : ''; ?>">
		<input type="hidden" data-page name="<?php echo esc_attr( $name( 'page' ) ); ?>" value="<?php echo $page > 0 ? esc_attr( (string) $page ) : ''; ?>">
		<span class="description"><?php esc_html_e( 'Con una casa o una pagina il link segue la lingua del sito. Nella colonna Contatti una voce senza link resta testo (es. l’indirizzo).', 'mhs-navigation' ); ?></span>
	</div>
	<?php
	return (string) ob_get_clean();
}

/**
 * One repeater row. Also serves as the JS template: pass `__i__` as index.
 *
 * @param string              $area   "header" or "footer".
 * @param string              $index  Row index or the `__i__` placeholder.
 * @param array<string,mixed> $row    Row values.
 * @param bool                $footer Whether the row carries a footer column.
 */
function mhs_nav_row( string $area, string $index, array $row = array(), bool $footer = false ): string {
	$label_it = (string) ( $row['label_it'] ?? '' );
	$label_en = (string) ( $row['label_en'] ?? '' );
	$column   = mhs_nav_valid_column( (string) ( $row['column'] ?? 'explore' ) );
	$name     = static fn( string $field ): string => sprintf( 'mhs_navigation[%s][%s][%s]', $area, $index, $field );

	ob_start();
	?>
	<div class="mhs-nav-row" data-row>
		<span class="mhs-nav-row__num" data-num aria-hidden="true"></span>

		<div class="mhs-nav-fields">
			<?php if ( $footer ) : ?>
				<div class="mhs-nav-field mhs-nav-field--column">
					<label for="<?php echo esc_attr( 'mhs-nav-column-' . $area . '-' . $index ); ?>"><?php esc_html_e( 'Colonna', 'mhs-navigation' ); ?></label>
					<select id="<?php echo esc_attr( 'mhs-nav-column-' . $area . '-' . $index ); ?>" name="<?php echo esc_attr( $name( 'column' ) ); ?>">
						<?php foreach ( mhs_nav_columns() as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>"<?php selected( $column, $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			<?php endif; ?>

			<div class="mhs-nav-field">
				<label for="<?php echo esc_attr( 'mhs-nav-it-' . $area . '-' . $index ); ?>"><?php esc_html_e( 'Etichetta in italiano', 'mhs-navigation' ); ?></label>
				<input type="text" id="<?php echo esc_attr( 'mhs-nav-it-' . $area . '-' . $index ); ?>" name="<?php echo esc_attr( $name( 'label_it' ) ); ?>" value="<?php echo esc_attr( $label_it ); ?>" placeholder="<?php esc_attr_e( 'Gli alloggi', 'mhs-navigation' ); ?>">
			</div>

			<div class="mhs-nav-field">
				<label for="<?php echo esc_attr( 'mhs-nav-en-' . $area . '-' . $index ); ?>"><?php esc_html_e( 'Etichetta in inglese', 'mhs-navigation' ); ?></label>
				<input type="text" id="<?php echo esc_attr( 'mhs-nav-en-' . $area . '-' . $index ); ?>" name="<?php echo esc_attr( $name( 'label_en' ) ); ?>" value="<?php echo esc_attr( $label_en ); ?>" placeholder="The homes">
			</div>

			<?php echo mhs_nav_target_field( $area, $index, $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped above. ?>
		</div>

		<div class="mhs-nav-side">
			<button type="button" class="button mhs-nav-move" data-move="-1">
				<span aria-hidden="true">↑</span>
				<span class="screen-reader-text"><?php esc_html_e( 'Sposta su', 'mhs-navigation' ); ?></span>
			</button>
			<button type="button" class="button mhs-nav-move" data-move="1">
				<span aria-hidden="true">↓</span>
				<span class="screen-reader-text"><?php esc_html_e( 'Sposta giù', 'mhs-navigation' ); ?></span>
			</button>
			<button type="button" class="button-link-delete mhs-nav-remove" data-remove><?php esc_html_e( 'Rimuovi', 'mhs-navigation' ); ?></button>
		</div>
	</div>
	<?php
	return (string) ob_get_clean();
}

/**
 * One mode fieldset.
 *
 * @param string $area     "header" or "footer".
 * @param string $selected Selected mode.
 */
function mhs_nav_modes_fieldset( string $area, string $selected ): string {
	ob_start();
	?>
	<fieldset class="mhs-nav-modes">
		<legend><?php esc_html_e( 'Cosa mostrare', 'mhs-navigation' ); ?></legend>
		<?php foreach ( mhs_nav_modes() as $value => $mode ) : ?>
			<label class="mhs-nav-mode">
				<input type="radio" name="<?php echo esc_attr( 'mhs_navigation[' . $area . '_mode]' ); ?>" value="<?php echo esc_attr( $value ); ?>"<?php checked( $selected, $value ); ?>>
				<span class="mhs-nav-mode__body">
					<strong><?php echo esc_html( $mode['title'] ); ?></strong>
					<span><?php echo esc_html( $mode['hint'] ); ?></span>
				</span>
			</label>
		<?php endforeach; ?>
	</fieldset>
	<?php
	return (string) ob_get_clean();
}

/**
 * The screen.
 */
function mhs_nav_render_page(): void {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}

	$option = mhs_nav_get();
	?>
	<div class="wrap mhs-nav">
		<header class="mhs-nav-head">
			<div>
				<h1><?php esc_html_e( 'Menu e footer', 'mhs-navigation' ); ?></h1>
				<p class="mhs-nav-intro">
					<?php esc_html_e( 'Le voci della barra superiore e i link del footer, in italiano e in inglese. Un link a una casa o a una pagina segue la lingua del sito; il resto lo scrivi tu.', 'mhs-navigation' ); ?>
				</p>
			</div>
			<a class="button mhs-nav-view" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener">
				<?php esc_html_e( 'Vedi il sito', 'mhs-navigation' ); ?>
				<span aria-hidden="true">↗</span>
			</a>
		</header>

		<?php if ( isset( $_GET['settings-updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- options.php already verified it. ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Menu aggiornato.', 'mhs-navigation' ); ?></p></div>
		<?php endif; ?>

		<form method="post" action="options.php">
			<?php settings_fields( 'mhs_navigation' ); ?>

			<div class="mhs-nav-layout">
				<div class="mhs-nav-main">
					<section class="mhs-nav-section" aria-labelledby="mhs-nav-header-title">
						<?php echo mhs_nav_modes_fieldset( 'header', $option['header_mode'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>

						<div class="mhs-nav-section-head">
							<h2 id="mhs-nav-header-title"><?php esc_html_e( 'Barra superiore', 'mhs-navigation' ); ?></h2>
							<span class="mhs-nav-count" id="mhs-nav-header-count" aria-live="polite"></span>
						</div>
						<p class="description">
							<?php esc_html_e( 'Le voci accanto al logo, in quest’ordine. L’icona viene scelta dal tipo di pagina.', 'mhs-navigation' ); ?>
						</p>

						<div class="mhs-nav-empty" id="mhs-nav-header-empty"><?php esc_html_e( 'Nessuna voce tua: vale il menu del tema.', 'mhs-navigation' ); ?></div>

						<div class="mhs-nav-rows" id="mhs-nav-header-rows" data-rows data-area="header" data-max="<?php echo esc_attr( (string) MHS_NAV_MAX_HEADER ); ?>">
							<?php foreach ( $option['header'] as $index => $row ) : ?>
								<?php echo mhs_nav_row( 'header', (string) $index, $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in mhs_nav_row(). ?>
							<?php endforeach; ?>
						</div>

						<div class="mhs-nav-template" id="mhs-nav-header-template" aria-hidden="true">
							<?php echo mhs_nav_row( 'header', '__i__' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template. ?>
						</div>

						<p class="mhs-nav-add-line">
							<button type="button" class="button button-secondary" id="mhs-nav-header-add"><?php esc_html_e( '+ Aggiungi una voce', 'mhs-navigation' ); ?></button>
							<button type="button" class="button button-secondary" id="mhs-nav-header-copy"><?php esc_html_e( 'Copia le voci del tema', 'mhs-navigation' ); ?></button>
							<span class="description"><?php esc_html_e( 'Le voci senza etichetta o senza destinazione vengono ignorate al salvataggio.', 'mhs-navigation' ); ?></span>
						</p>
					</section>

					<section class="mhs-nav-section" aria-labelledby="mhs-nav-footer-title">
						<?php echo mhs_nav_modes_fieldset( 'footer', $option['footer_mode'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>

						<div class="mhs-nav-section-head">
							<h2 id="mhs-nav-footer-title"><?php esc_html_e( 'Link del footer', 'mhs-navigation' ); ?></h2>
							<span class="mhs-nav-count" id="mhs-nav-footer-count" aria-live="polite"></span>
						</div>
						<p class="description">
							<?php esc_html_e( 'Tre colonne: “Explore” con la navigazione, “Informazioni” con i link legali e “Contatti” con telefono, WhatsApp, email e indirizzo. Una colonna lasciata vuota resta quella del tema.', 'mhs-navigation' ); ?>
						</p>

						<div class="mhs-nav-empty" id="mhs-nav-footer-empty"><?php esc_html_e( 'Nessun link tuo: valgono i link del tema.', 'mhs-navigation' ); ?></div>

						<div class="mhs-nav-rows" id="mhs-nav-footer-rows" data-rows data-area="footer" data-max="<?php echo esc_attr( (string) MHS_NAV_MAX_FOOTER ); ?>">
							<?php foreach ( $option['footer'] as $index => $row ) : ?>
								<?php echo mhs_nav_row( 'footer', (string) $index, $row, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in mhs_nav_row(). ?>
							<?php endforeach; ?>
						</div>

						<div class="mhs-nav-template" id="mhs-nav-footer-template" aria-hidden="true">
							<?php echo mhs_nav_row( 'footer', '__i__', array(), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template. ?>
						</div>

						<p class="mhs-nav-add-line">
							<button type="button" class="button button-secondary" id="mhs-nav-footer-add"><?php esc_html_e( '+ Aggiungi un link', 'mhs-navigation' ); ?></button>
							<button type="button" class="button button-secondary" id="mhs-nav-footer-copy"><?php esc_html_e( 'Copia i link del tema', 'mhs-navigation' ); ?></button>
							<span class="description"><?php esc_html_e( 'Con i link legali il footer mantiene privacy, cookie e condizioni anche in inglese.', 'mhs-navigation' ); ?></span>
						</p>
					</section>

					<p class="mhs-nav-warn" id="mhs-nav-warn" hidden></p>
				</div>

				<aside class="mhs-nav-sidecol" aria-labelledby="mhs-nav-preview-title">
					<div class="mhs-nav-preview">
						<h2 id="mhs-nav-preview-title"><?php esc_html_e( 'Anteprima', 'mhs-navigation' ); ?></h2>
						<p class="description"><?php esc_html_e( 'Etichette italiane: sul sito cambiano con la lingua.', 'mhs-navigation' ); ?></p>

						<div class="mhs-nav-preview__block">
							<span class="mhs-nav-preview__caption"><?php esc_html_e( 'Barra superiore', 'mhs-navigation' ); ?></span>
							<ul class="mhs-nav-preview__chips" id="mhs-nav-preview-header"></ul>
						</div>

						<div class="mhs-nav-preview__block">
							<span class="mhs-nav-preview__caption"><?php esc_html_e( 'Footer', 'mhs-navigation' ); ?></span>
							<div class="mhs-nav-preview__cols">
								<div>
									<strong><?php esc_html_e( 'Explore', 'mhs-navigation' ); ?></strong>
									<ul id="mhs-nav-preview-explore"></ul>
								</div>
								<div>
									<strong><?php esc_html_e( 'Informazioni', 'mhs-navigation' ); ?></strong>
									<ul id="mhs-nav-preview-legal"></ul>
								</div>
								<div>
									<strong><?php esc_html_e( 'Contatti', 'mhs-navigation' ); ?></strong>
									<ul id="mhs-nav-preview-contact"></ul>
								</div>
							</div>
						</div>

						<p class="mhs-nav-preview__note" id="mhs-nav-preview-note"></p>
					</div>

					<div class="mhs-nav-help">
						<h2><?php esc_html_e( 'Come funziona', 'mhs-navigation' ); ?></h2>
						<ul>
							<li><?php esc_html_e( 'Una voce senza etichetta o senza destinazione non viene salvata.', 'mhs-navigation' ); ?></li>
							<li><?php esc_html_e( 'Home, case e pagine aprono l’indirizzo giusto in EN e in IT.', 'mhs-navigation' ); ?></li>
							<li><?php esc_html_e( 'I menu nativi di WordPress (Aspetto → Menu) restano il fallback del tema.', 'mhs-navigation' ); ?></li>
						</ul>
					</div>
				</aside>
			</div>

			<div class="mhs-nav-actions">
				<p class="mhs-nav-status" id="mhs-nav-status" aria-live="polite"></p>
				<?php submit_button( esc_html__( 'Salva il menu', 'mhs-navigation' ), 'primary', 'submit', false ); ?>
			</div>
		</form>
	</div>
	<?php
}