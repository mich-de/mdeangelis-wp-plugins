<?php
/**
 * Plugin Name: mdeangelis-print-studio
 * Plugin URI: https://mdeangelis.me
 * Description: Generatore stampa e PDF in admin per Biglietti da visita (85x55 mm o A4 x8), Brochure Alloggi, Welcome Book Casa, Cartelli Wi-Fi QR e Preventivi Soggiorno.
 * Version: 1.0.0
 * Update URI:        https://github.com/mich-de/mdeangelis-wp-plugins
 * Author: mdeangelis
 * Author URI: https://mdeangelis.me
 * Text Domain: mhs-print-studio
 *
 * @author mdeangelis <mic.deangelis@gmail.com>
 * @link   https://mdeangelis.me
 */

defined( 'ABSPATH' ) || exit;

/**
 * Redirect legacy ?page=sms-print-studio to ?page=mdeangelis-print-studio.
 */
function sms_print_legacy_slug_redirect(): void {
	if ( ! is_admin() || ! current_user_can( 'edit_posts' ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$page = isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : '';
	if ( 'sms-print-studio' === $page ) {
		wp_safe_redirect( admin_url( 'admin.php?page=mdeangelis-print-studio' ) );
		exit;
	}
}
add_action( 'admin_init', 'sms_print_legacy_slug_redirect', 1 );

/**
 * Register the "Stampa & PDF" admin page.
 */
function sms_print_admin_menu(): void {
	add_menu_page(
		__( 'Stampa & PDF — Materiali e Documenti', 'sorrento-modern' ),
		__( 'Stampa & PDF', 'sorrento-modern' ),
		'edit_posts',
		'mdeangelis-print-studio',
		'sms_print_studio_page',
		'dashicons-printer',
		59
	);
}
add_action( 'admin_menu', 'sms_print_admin_menu' );

/**
 * Render the Stampa & PDF admin page.
 */
function sms_print_studio_page(): void {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$raw_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'card';
	$tab     = in_array( $raw_tab, array( 'card', 'brochure', 'welcome', 'wifi', 'quote' ), true ) ? $raw_tab : 'card';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$lang    = isset( $_GET['plang'] ) && 'en' === $_GET['plang'] ? 'en' : 'it';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$home_id = isset( $_GET['home_id'] ) ? max( 0, (int) $_GET['home_id'] ) : 0;

	$biz      = function_exists( 'sms_business' ) ? sms_business() : array();
	$phone    = (string) ( $biz['phone'] ?? '+39 339 4031459' );
	$wa_num   = function_exists( 'sms_whatsapp' ) ? sms_whatsapp() : preg_replace( '/\D+/', '', $phone );
	$email    = (string) ( $biz['email'] ?? 'info@myhomesorrento.com' );
	$vat      = (string) ( $biz['vat'] ?? '' );
	$street   = trim( (string) ( $biz['street'] ?? 'Via San Renato 19 B' ) );
	$town     = trim( (string) ( ( $biz['postal_code'] ?? '80067' ) . ' ' . ( $biz['locality'] ?? 'Sorrento' ) . ' (' . ( $biz['region'] ?? 'NA' ) . ')' ) );
	$address  = trim( $street . ( '' !== $town ? ', ' . $town : '' ) );
	$site_url = untrailingslashit( home_url( 'it' === $lang ? '/it/' : '/' ) );

	$logo_white = ( defined( 'SMS_URI' ) ? SMS_URI : get_template_directory_uri() ) . '/assets/brand/logo-bianco.png';
	$logo_blue  = ( defined( 'SMS_URI' ) ? SMS_URI : get_template_directory_uri() ) . '/assets/brand/logo-blu.png';
	$rentals    = function_exists( 'sms_rentals' ) ? sms_rentals() : array();

	$selected_rental = null;
	if ( $home_id > 0 && function_exists( 'sms_rental' ) ) {
		$selected_rental = sms_rental( $home_id );
	} elseif ( ! empty( $rentals[0] ) && function_exists( 'sms_rental' ) ) {
		$selected_rental = sms_rental( $rentals[0] );
	}

	$pdf_names = array(
		'card'     => 'biglietto-da-visita-myhomesorrento.pdf',
		'brochure' => 'brochure-myhomesorrento-' . $lang . '.pdf',
		'welcome'  => 'welcome-book-' . ( $selected_rental['slug'] ?? 'alloggio' ) . '-' . $lang . '.pdf',
		'wifi'     => 'cartello-wifi-' . ( $selected_rental['slug'] ?? 'alloggio' ) . '.pdf',
		'quote'    => 'preventivo-myhomesorrento-' . $lang . '.pdf',
	);
	$pdf_filename = $pdf_names[ $tab ] ?? 'documento-myhomesorrento.pdf';
	?>
	<div class="wrap sms-print-wrap">
		<div class="sms-print-toolbar no-print">
			<div>
				<h1 style="margin:0 0 4px;">Stampa &amp; Generatore PDF</h1>
				<p class="description" style="margin:0;">Genera, stampa o scarica in PDF biglietti da visita, brochure, welcome book, cartelli Wi-Fi e preventivi.</p>
			</div>
			<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
				<button type="button" class="button button-secondary button-hero" onclick="window.print()">
					<span class="dashicons dashicons-printer" style="vertical-align:middle;margin-right:4px;"></span>
					Stampa
				</button>
				<button type="button" class="button button-primary button-hero" id="sms-pdf-btn" onclick="smsDownloadPdf('<?php echo esc_js( $pdf_filename ); ?>')">
					<span class="dashicons dashicons-pdf" style="vertical-align:middle;margin-right:4px;"></span>
					Scarica PDF
				</button>
			</div>
		</div>

		<nav class="nav-tab-wrapper no-print" style="margin:14px 0 18px;">
			<?php
			$tabs = array(
				'card'     => '1. Biglietto da visita',
				'brochure' => '2. Brochure Alloggi (A4)',
				'welcome'  => '3. Welcome Book Casa',
				'wifi'     => '4. Cartello Wi-Fi & QR',
				'quote'    => '5. Preventivo Soggiorno',
			);
			foreach ( $tabs as $tkey => $tlabel ) :
				$turl = admin_url( 'admin.php?page=mdeangelis-print-studio&tab=' . $tkey . '&plang=' . $lang . ( $home_id ? '&home_id=' . $home_id : '' ) );
				?>
				<a href="<?php echo esc_url( $turl ); ?>" class="nav-tab <?php echo $tkey === $tab ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $tlabel ); ?></a>
			<?php endforeach; ?>
		</nav>

		<div id="sms-printable-area">
		<?php if ( 'card' === $tab ) : ?>
			<div class="sms-print-controls no-print">
				<div class="sms-print-grid-ctrl">
					<label>
						<span>Intestazione / Nome</span>
						<input type="text" id="pc-name" value="My Home Sorrento" oninput="smsPrintSyncCard()">
					</label>
					<label>
						<span>Sottotitolo / Ruolo</span>
						<input type="text" id="pc-role" value="<?php echo esc_attr( 'it' === $lang ? 'Case Vacanza · Gestione Diretta' : 'Holiday Homes · Direct Hospitality' ); ?>" oninput="smsPrintSyncCard()">
					</label>
					<label>
						<span>Telefono / WhatsApp</span>
						<input type="text" id="pc-phone" value="<?php echo esc_attr( $phone ); ?>" oninput="smsPrintSyncCard()">
					</label>
					<label>
						<span>Email</span>
						<input type="text" id="pc-email" value="<?php echo esc_attr( $email ); ?>" oninput="smsPrintSyncCard()">
					</label>
					<label>
						<span>Indirizzo</span>
						<input type="text" id="pc-addr" value="<?php echo esc_attr( $address ); ?>" oninput="smsPrintSyncCard()">
					</label>
					<label>
						<span>Destinazione QR Code</span>
						<select id="pc-qr-preset" onchange="smsApplyQrPreset()">
							<option value="<?php echo esc_attr( $site_url ); ?>">Sito Web (<?php echo esc_html( preg_replace( '#^https?://#', '', $site_url ) ); ?>)</option>
							<option value="<?php echo esc_attr( 'https://wa.me/' . $wa_num ); ?>">Chat WhatsApp diretta</option>
							<option value="<?php echo esc_attr( trailingslashit( $site_url ) . ( 'it' === $lang ? 'affitti/' : 'rentals/' ) ); ?>">Lista Alloggi</option>
						</select>
					</label>
					<label>
						<span>URL personalizzato QR</span>
						<input type="url" id="pc-url" value="<?php echo esc_attr( $site_url ); ?>" oninput="smsPrintSyncCard()">
					</label>
					<label>
						<span>Layout stampa</span>
						<select id="pc-layout" onchange="smsToggleCardLayout()">
							<option value="single">Singolo (Fronte + Retro)</option>
							<option value="a4grid">Foglio A4 (8 biglietti fronte/retro)</option>
						</select>
					</label>
				</div>
			</div>

			<div class="sms-card-sheet" id="sms-card-sheet">
				<div class="sms-bcard sms-bcard--front">
					<div class="sms-bcard__rings" aria-hidden="true"></div>
					<img class="sms-bcard__logo" src="<?php echo esc_url( $logo_white ); ?>" alt="My Home Sorrento">
					<p class="sms-bcard__tagline">Sorrento · Sant’Agnello · Capri</p>
					<span class="sms-bcard__accent"></span>
				</div>

				<div class="sms-bcard sms-bcard--back">
					<div class="sms-bcard__back-main">
						<img class="sms-bcard__logo-sm" src="<?php echo esc_url( $logo_blue ); ?>" alt="My Home Sorrento">
						<h2 class="sms-bcard__name" id="pv-name">My Home Sorrento</h2>
						<p class="sms-bcard__role" id="pv-role"><?php echo esc_html( 'it' === $lang ? 'Case Vacanza · Gestione Diretta' : 'Holiday Homes · Direct Hospitality' ); ?></p>
						<ul class="sms-bcard__info">
							<li><strong>Tel / WA:</strong> <span id="pv-phone"><?php echo esc_html( $phone ); ?></span></li>
							<li><strong>Email:</strong> <span id="pv-email"><?php echo esc_html( $email ); ?></span></li>
							<li><strong>Web:</strong> <span id="pv-web"><?php echo esc_html( preg_replace( '#^https?://#', '', $site_url ) ); ?></span></li>
							<li id="pv-addr"><?php echo esc_html( $address ); ?></li>
						</ul>
					</div>
					<div class="sms-bcard__qr">
						<img id="pv-qr" crossorigin="anonymous" src="<?php echo esc_url( 'https://api.qrserver.com/v1/create-qr-code/?size=160x160&margin=4&color=002547&data=' . rawurlencode( $site_url ) ); ?>" width="72" height="72" alt="QR Code">
						<span><?php echo esc_html( 'it' === $lang ? 'Prenota diretto' : 'Book direct' ); ?></span>
					</div>
				</div>
			</div>
			<div id="sms-card-a4-grid" class="sms-card-a4-grid" hidden></div>

			<script>
			function smsApplyQrPreset() {
				var sel = document.getElementById('pc-qr-preset');
				document.getElementById('pc-url').value = sel.value;
				smsPrintSyncCard();
			}
			function smsPrintSyncCard() {
				var g = function(id) { return document.getElementById(id); };
				g('pv-name').textContent = g('pc-name').value;
				g('pv-role').textContent = g('pc-role').value;
				g('pv-phone').textContent = g('pc-phone').value;
				g('pv-email').textContent = g('pc-email').value;
				g('pv-addr').textContent = g('pc-addr').value;
				var url = g('pc-url').value.trim() || 'https://www.myhomesorrento.com';
				g('pv-web').textContent = url.replace(/^https?:\/\//, '');
				g('pv-qr').src = 'https://api.qrserver.com/v1/create-qr-code/?size=160x160&margin=4&color=002547&data=' + encodeURIComponent(url);
				if (!document.getElementById('sms-card-a4-grid').hidden) {
					smsBuildCardA4Grid();
				}
			}
			function smsBuildCardA4Grid() {
				var sheet = document.getElementById('sms-card-sheet');
				var grid = document.getElementById('sms-card-a4-grid');
				var front = sheet.querySelector('.sms-bcard--front').outerHTML;
				var back = sheet.querySelector('.sms-bcard--back').outerHTML;
				var html = '<div class="sms-a4-page">';
				for (var i = 0; i < 8; i++) html += front;
				html += '</div><div class="sms-a4-page">';
				for (var j = 0; j < 8; j++) html += back;
				html += '</div>';
				grid.innerHTML = html;
			}
			function smsToggleCardLayout() {
				var mode = document.getElementById('pc-layout').value;
				var single = document.getElementById('sms-card-sheet');
				var grid = document.getElementById('sms-card-a4-grid');
				if (mode === 'a4grid') {
					single.hidden = true;
					grid.hidden = false;
					smsBuildCardA4Grid();
				} else {
					single.hidden = false;
					grid.hidden = true;
				}
			}
			</script>

		<?php elseif ( 'brochure' === $tab ) : ?>
			<form method="get" class="sms-print-controls no-print" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap;">
				<input type="hidden" name="page" value="mdeangelis-print-studio">
				<input type="hidden" name="tab" value="brochure">
				<label style="display:flex;flex-direction:column;gap:4px;">
					<span style="font-weight:600;">Contenuto Brochure</span>
					<select name="home_id" onchange="this.form.submit()">
						<option value="0"<?php selected( $home_id, 0 ); ?>>Tutte le case (Catalogo completo — <?php echo esc_html( (string) count( $rentals ) ); ?>)</option>
						<?php foreach ( $rentals as $rpost ) : ?>
							<option value="<?php echo (int) $rpost->ID; ?>"<?php selected( $home_id, (int) $rpost->ID ); ?>><?php echo esc_html( get_the_title( $rpost ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label style="display:flex;flex-direction:column;gap:4px;">
					<span style="font-weight:600;">Lingua</span>
					<select name="plang" onchange="this.form.submit()">
						<option value="it"<?php selected( $lang, 'it' ); ?>>Italiano</option>
						<option value="en"<?php selected( $lang, 'en' ); ?>>English</option>
					</select>
				</label>
			</form>

			<?php
			$list = $rentals;
			if ( $home_id > 0 ) {
				$list = array_values( array_filter( $rentals, static fn( $p ): bool => (int) $p->ID === $home_id ) );
			}
			?>
			<div class="sms-brochure-sheet">
				<header class="sms-brochure-head">
					<div>
						<img src="<?php echo esc_url( $logo_blue ); ?>" width="150" height="59" alt="My Home Sorrento">
						<h2 style="margin:10px 0 4px;font-size:22px;color:#002547;">
							<?php echo esc_html( 'it' === $lang ? 'Case Vacanza in Penisola Sorrentina e Capri' : 'Holiday Homes in Sorrento, Sant’Agnello & Capri' ); ?>
						</h2>
						<p style="margin:0;color:#475569;font-size:13px;">
							<?php echo esc_html( 'it' === $lang ? 'Gestione diretta dal 2016 · Prenotazione diretta senza commissioni' : 'Direct local hospitality since 2016 · Book direct with no platform fees' ); ?>
						</p>
					</div>
					<div class="sms-brochure-contact">
						<div><strong>WhatsApp / Tel:</strong> <?php echo esc_html( $phone ); ?></div>
						<div><strong>Email:</strong> <?php echo esc_html( $email ); ?></div>
						<div><strong>Web:</strong> <?php echo esc_html( preg_replace( '#^https?://#', '', $site_url ) ); ?></div>
						<div><?php echo esc_html( $address ); ?></div>
					</div>
				</header>

				<div class="sms-brochure-list">
					<?php
					foreach ( $list as $rpost ) :
						$r = function_exists( 'sms_rental' ) ? sms_rental( $rpost ) : null;
						if ( ! $r ) {
							continue;
						}
						$rname = (string) ( $r[ $lang ]['name'] ?? $r['name'] ?? get_the_title( $rpost ) );
						$rdesc = wp_trim_words( wp_strip_all_tags( (string) ( $r[ $lang ]['description'] ?? '' ) ), 34, '…' );
						$rurl  = function_exists( 'sms_rental_url' ) ? sms_rental_url( $rpost, $lang ) : get_permalink( $rpost );
						$rimg  = '';
						$pids  = function_exists( 'sms_photo_ids' ) ? sms_photo_ids( $r ) : array();
						if ( ! empty( $pids[0] ) ) {
							$rimg = (string) wp_get_attachment_image_url( (int) $pids[0], 'medium_large' );
						}
						$rspecs = sprintf(
							'%d %s · %d %s · %d %s',
							(int) ( $r['guests'] ?? 0 ),
							'it' === $lang ? 'ospiti' : 'guests',
							(int) ( $r['bedrooms'] ?? 0 ),
							'it' === $lang ? 'camere' : 'bedrooms',
							(int) ( $r['bathrooms'] ?? 0 ),
							'it' === $lang ? 'bagni' : 'bathrooms'
						);
						?>
						<article class="sms-brochure-item">
							<?php if ( '' !== $rimg ) : ?>
								<img class="sms-brochure-item__img" crossorigin="anonymous" src="<?php echo esc_url( $rimg ); ?>" alt="">
							<?php endif; ?>
							<div class="sms-brochure-item__body">
								<div class="sms-brochure-item__meta"><?php echo esc_html( ucfirst( (string) ( $r['zone'] ?? 'Sorrento' ) ) . ' · ' . $rspecs ); ?></div>
								<h3 class="sms-brochure-item__title"><?php echo esc_html( $rname ); ?></h3>
								<?php if ( '' !== $rdesc ) : ?>
									<p class="sms-brochure-item__desc"><?php echo esc_html( $rdesc ); ?></p>
								<?php endif; ?>
								<div class="sms-brochure-item__foot">
									<span><?php echo esc_html( preg_replace( '#^https?://#', '', $rurl ) ); ?></span>
									<?php if ( (int) ( $r['nightlyFrom'] ?? 0 ) > 0 ) : ?>
										<strong><?php echo esc_html( ( 'it' === $lang ? 'Da € ' : 'From € ' ) . (int) $r['nightlyFrom'] . ( 'it' === $lang ? ' / notte' : ' / night' ) ); ?></strong>
									<?php endif; ?>
								</div>
							</div>
							<img class="sms-brochure-item__qr" crossorigin="anonymous" src="<?php echo esc_url( 'https://api.qrserver.com/v1/create-qr-code/?size=110x110&margin=2&color=002547&data=' . rawurlencode( $rurl ) ); ?>" width="56" height="56" alt="QR">
						</article>
					<?php endforeach; ?>
				</div>
			</div>

		<?php elseif ( 'welcome' === $tab ) : ?>
			<?php
			$w_name     = $selected_rental ? (string) ( $selected_rental[ $lang ]['name'] ?? $selected_rental['name'] ?? 'My Home Sorrento' ) : 'My Home Sorrento';
			$w_addr     = $selected_rental ? trim( (string) ( $selected_rental['address'] ?? $address ) ) : $address;
			$w_url      = $selected_rental ? get_permalink( (int) $selected_rental['post_id'] ) : $site_url;
			$w_sched    = (array) ( $selected_rental[ $lang ]['schedules'] ?? array() );
			$w_checkin  = (string) ( $w_sched['checkin'] ?? '15:00 – 20:00' );
			$w_checkout = (string) ( $w_sched['checkout'] ?? '10:00' );
			$w_cin      = trim( (string) ( $selected_rental['cin'] ?? '' ) );
			?>
			<form method="get" class="sms-print-controls no-print">
				<input type="hidden" name="page" value="mdeangelis-print-studio">
				<input type="hidden" name="tab" value="welcome">
				<div class="sms-print-grid-ctrl">
					<label>
						<span>Alloggio</span>
						<select name="home_id" onchange="this.form.submit()">
							<?php foreach ( $rentals as $rpost ) : ?>
								<option value="<?php echo (int) $rpost->ID; ?>"<?php selected( $selected_rental ? (int) $selected_rental['post_id'] : 0, (int) $rpost->ID ); ?>><?php echo esc_html( get_the_title( $rpost ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label>
						<span>Lingua</span>
						<select name="plang" onchange="this.form.submit()">
							<option value="it"<?php selected( $lang, 'it' ); ?>>Italiano</option>
							<option value="en"<?php selected( $lang, 'en' ); ?>>English</option>
						</select>
					</label>
					<label>
						<span>Rete Wi-Fi</span>
						<input type="text" id="wb-ssid" value="MyHomeSorrento_Guest" oninput="smsSyncWelcome()">
					</label>
					<label>
						<span>Password Wi-Fi</span>
						<input type="text" id="wb-pass" value="Sorrento2026" oninput="smsSyncWelcome()">
					</label>
					<label>
						<span>Check-in / Codice accesso</span>
						<input type="text" id="wb-checkin" value="<?php echo esc_attr( $w_checkin ); ?>" oninput="smsSyncWelcome()">
					</label>
					<label>
						<span>Check-out</span>
						<input type="text" id="wb-checkout" value="<?php echo esc_attr( $w_checkout ); ?>" oninput="smsSyncWelcome()">
					</label>
					<label style="grid-column:1 / -1;">
						<span>Note extra per gli ospiti (spazzatura, aria condizionata, parcheggio...)</span>
						<input type="text" id="wb-notes" value="<?php echo esc_attr( 'it' === $lang ? 'Si prega di spegnere aria condizionata e luci quando si esce di casa. Raccolta differenziata negli appositi contenitori in cucina.' : 'Please switch off air conditioning and lights when leaving the home. Waste sorting bins are located in the kitchen.' ); ?>" oninput="smsSyncWelcome()">
					</label>
				</div>
			</form>

			<div class="sms-brochure-sheet sms-welcome-sheet">
				<header class="sms-brochure-head">
					<div>
						<img src="<?php echo esc_url( $logo_blue ); ?>" width="140" height="55" alt="My Home Sorrento">
						<p style="margin:10px 0 2px;font-size:11px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:#00519E;">
							<?php echo esc_html( 'it' === $lang ? 'Guida di Benvenuto' : 'Guest Welcome Guide' ); ?>
						</p>
						<h2 style="margin:0 0 4px;font-size:24px;color:#002547;"><?php echo esc_html( $w_name ); ?></h2>
						<p style="margin:0;color:#475569;font-size:12.5px;"><?php echo esc_html( $w_addr ); ?></p>
						<?php if ( '' !== $w_cin ) : ?>
							<p style="margin:4px 0 0;color:#64748b;font-size:11px;">CIN: <?php echo esc_html( $w_cin ); ?></p>
						<?php endif; ?>
					</div>
					<div style="text-align:center;">
						<img crossorigin="anonymous" src="<?php echo esc_url( 'https://api.qrserver.com/v1/create-qr-code/?size=140x140&margin=2&color=002547&data=' . rawurlencode( $w_url . '#nearby' ) ); ?>" width="78" height="78" alt="QR Nei Dintorni">
						<div style="font-size:10px;font-weight:700;color:#00519E;margin-top:3px;">
							<?php echo esc_html( 'it' === $lang ? 'Mappa & Dintorni' : 'Local Map & Tips' ); ?>
						</div>
					</div>
				</header>

				<div class="sms-welcome-grid">
					<div class="sms-welcome-box">
						<h3><?php echo esc_html( 'it' === $lang ? 'Orari & Accesso' : 'Check-in & Check-out' ); ?></h3>
						<p><strong>Check-in:</strong> <span id="wv-checkin"><?php echo esc_html( $w_checkin ); ?></span></p>
						<p><strong>Check-out:</strong> <span id="wv-checkout"><?php echo esc_html( $w_checkout ); ?></span></p>
					</div>
					<div class="sms-welcome-box">
						<h3><?php echo esc_html( 'it' === $lang ? 'Connessione Wi-Fi' : 'Wi-Fi Access' ); ?></h3>
						<p><strong><?php echo esc_html( 'it' === $lang ? 'Rete:' : 'Network:' ); ?></strong> <span id="wv-ssid">MyHomeSorrento_Guest</span></p>
						<p><strong>Password:</strong> <span id="wv-pass">Sorrento2026</span></p>
					</div>
					<div class="sms-welcome-box">
						<h3><?php echo esc_html( 'it' === $lang ? 'Assistenza 24/7' : 'Host Support 24/7' ); ?></h3>
						<p><strong>WhatsApp / Tel:</strong> <?php echo esc_html( $phone ); ?></p>
						<p><strong>Email:</strong> <?php echo esc_html( $email ); ?></p>
					</div>
					<div class="sms-welcome-box">
						<h3><?php echo esc_html( 'it' === $lang ? 'Numeri Utili Sorrento' : 'Useful Numbers' ); ?></h3>
						<p><strong><?php echo esc_html( 'it' === $lang ? 'Emergenze UE:' : 'EU Emergency:' ); ?></strong> 112</p>
						<p><strong>Taxi Sorrento:</strong> +39 081 878 2204</p>
					</div>
				</div>

				<div class="sms-welcome-box" style="margin-top:12px;">
					<h3><?php echo esc_html( 'it' === $lang ? 'Regole & Consigli per la Casa' : 'House Notes & Care' ); ?></h3>
					<p id="wv-notes" style="margin:0;"><?php echo esc_html( 'it' === $lang ? 'Si prega di spegnere aria condizionata e luci quando si esce di casa. Raccolta differenziata negli appositi contenitori in cucina.' : 'Please switch off air conditioning and lights when leaving the home. Waste sorting bins are located in the kitchen.' ); ?></p>
				</div>
			</div>
			<script>
			function smsSyncWelcome() {
				['ssid','pass','checkin','checkout','notes'].forEach(function(k) {
					var src = document.getElementById('wb-' + k);
					var dst = document.getElementById('wv-' + k);
					if (src && dst) dst.textContent = src.value;
				});
			}
			</script>

		<?php elseif ( 'wifi' === $tab ) : ?>
			<?php
			$wf_name = $selected_rental ? (string) ( $selected_rental[ $lang ]['name'] ?? $selected_rental['name'] ?? 'My Home Sorrento' ) : 'My Home Sorrento';
			$wf_url  = $selected_rental ? get_permalink( (int) $selected_rental['post_id'] ) : $site_url;
			?>
			<form method="get" class="sms-print-controls no-print">
				<input type="hidden" name="page" value="mdeangelis-print-studio">
				<input type="hidden" name="tab" value="wifi">
				<div class="sms-print-grid-ctrl">
					<label>
						<span>Alloggio</span>
						<select name="home_id" onchange="this.form.submit()">
							<?php foreach ( $rentals as $rpost ) : ?>
								<option value="<?php echo (int) $rpost->ID; ?>"<?php selected( $selected_rental ? (int) $selected_rental['post_id'] : 0, (int) $rpost->ID ); ?>><?php echo esc_html( get_the_title( $rpost ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label>
						<span>Nome Rete Wi-Fi (SSID)</span>
						<input type="text" id="wf-ssid" value="MyHomeSorrento_Guest" oninput="smsSyncWifi()">
					</label>
					<label>
						<span>Password Wi-Fi</span>
						<input type="text" id="wf-pass" value="Sorrento2026" oninput="smsSyncWifi()">
					</label>
				</div>
			</form>

			<div class="sms-wifi-card">
				<img src="<?php echo esc_url( $logo_white ); ?>" width="160" height="63" alt="My Home Sorrento">
				<div class="sms-wifi-card__home"><?php echo esc_html( $wf_name ); ?></div>
				<h2>Benvenuti · Welcome!</h2>
				<p>Inquadra il QR Code con la fotocamera per connetterti al Wi-Fi<br><em>Scan the QR code with your camera to join Wi-Fi automatically</em></p>
				<div class="sms-wifi-card__qrbox">
					<img id="wf-qr" crossorigin="anonymous" src="<?php echo esc_url( 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&margin=6&color=002547&data=' . rawurlencode( 'WIFI:T:WPA;S:MyHomeSorrento_Guest;P:Sorrento2026;;' ) ); ?>" width="180" height="180" alt="Wi-Fi QR">
				</div>
				<div class="sms-wifi-card__creds">
					<div><span>NETWORK / RETE</span><strong id="wf-v-ssid">MyHomeSorrento_Guest</strong></div>
					<div><span>PASSWORD</span><strong id="wf-v-pass">Sorrento2026</strong></div>
				</div>
				<div class="sms-wifi-card__foot">
					<span>WhatsApp Host: <?php echo esc_html( $phone ); ?></span>
					<span><?php echo esc_html( preg_replace( '#^https?://#', '', $wf_url ) ); ?></span>
				</div>
			</div>
			<script>
			function smsSyncWifi() {
				var s = document.getElementById('wf-ssid').value;
				var p = document.getElementById('wf-pass').value;
				document.getElementById('wf-v-ssid').textContent = s;
				document.getElementById('wf-v-pass').textContent = p;
				var payload = 'WIFI:T:WPA;S:' + s.replace(/([\\;,:"])/g, '\\$1') + ';P:' + p.replace(/([\\;,:"])/g, '\\$1') + ';;';
				document.getElementById('wf-qr').src = 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&margin=6&color=002547&data=' + encodeURIComponent(payload);
			}
			</script>

		<?php elseif ( 'quote' === $tab ) : ?>
			<?php
			$q_name = $selected_rental ? (string) ( $selected_rental[ $lang ]['name'] ?? $selected_rental['name'] ?? 'My Home Sorrento' ) : 'My Home Sorrento';
			$q_url  = $selected_rental ? get_permalink( (int) $selected_rental['post_id'] ) : $site_url;
			?>
			<form method="get" class="sms-print-controls no-print">
				<input type="hidden" name="page" value="mdeangelis-print-studio">
				<input type="hidden" name="tab" value="quote">
				<div class="sms-print-grid-ctrl">
					<label>
						<span>Alloggio</span>
						<select name="home_id" onchange="this.form.submit()">
							<?php foreach ( $rentals as $rpost ) : ?>
								<option value="<?php echo (int) $rpost->ID; ?>"<?php selected( $selected_rental ? (int) $selected_rental['post_id'] : 0, (int) $rpost->ID ); ?>><?php echo esc_html( get_the_title( $rpost ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label>
						<span>Lingua documento</span>
						<select name="plang" onchange="this.form.submit()">
							<option value="it"<?php selected( $lang, 'it' ); ?>>Italiano</option>
							<option value="en"<?php selected( $lang, 'en' ); ?>>English</option>
						</select>
					</label>
					<label>
						<span>Nome Ospite / Cliente</span>
						<input type="text" id="qt-guest" value="Mario Rossi" oninput="smsSyncQuote()">
					</label>
					<label>
						<span>Date soggiorno</span>
						<input type="text" id="qt-dates" value="10/12/2026 → 16/12/2026 (6 notti)" oninput="smsSyncQuote()">
					</label>
					<label>
						<span>Ospiti</span>
						<input type="text" id="qt-pax" value="2 adulti" oninput="smsSyncQuote()">
					</label>
					<<label>
						<span>Quota Soggiorno (€)</span>
						<input type="number" step="0.01" min="0" id="qt-stay" value="720" oninput="smsSyncQuote()">
					</label>
					<label>
						<span>Tassa di soggiorno (€)</span>
						<input type="number" step="0.01" min="0" id="qt-tax" value="24" oninput="smsSyncQuote()">
					</label>
					<label>
						<span>Modalità tassa di soggiorno</span>
						<select id="qt-tax-mode" onchange="smsSyncQuote()">
							<option value="onsite"><?php echo esc_html( 'it' === $lang ? 'Da saldare in loco (esclusa dal totale)' : 'Payable on arrival (excluded from total)' ); ?></option>
							<option value="included"><?php echo esc_html( 'it' === $lang ? 'Inclusa nel totale finale' : 'Included in total price' ); ?></option>
						</select>
					</label>
					<label>
						<span>Note / Condizioni</span>
						<input type="text" id="qt-notes" value="<?php echo esc_attr( 'it' === $lang ? 'Cancellazione gratuita fino a 7 giorni prima dell’arrivo.' : 'Free cancellation up to 7 days before arrival.' ); ?>" oninput="smsSyncQuote()">
					</label>
				</div>

				<div style="margin-top:14px;padding-top:12px;border-top:1px solid #e2e8f0;">
					<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
						<strong style="font-size:12px;color:#1d2327;">Spese varie / Extra (pulizie, transfer, culla, ecc.)</strong>
						<button type="button" class="button button-small" onclick="smsAddQuoteExpense('', '')">+ Aggiungi spesa</button>
					</div>
					<div id="qt-expenses-list" style="display:grid;gap:8px;">
						<div class="sms-exp-row" style="display:grid;grid-template-columns:1fr 130px auto;gap:8px;align-items:center;">
							<input type="text" class="qt-exp-label" value="<?php echo esc_attr( 'it' === $lang ? 'Pulizie finali' : 'Final cleaning' ); ?>" placeholder="Descrizione spesa" oninput="smsSyncQuote()">
							<input type="number" step="0.01" min="0" class="qt-exp-amount" value="0" placeholder="€" oninput="smsSyncQuote()">
							<button type="button" class="button button-small" onclick="this.parentElement.remove();smsSyncQuote();">×</button>
						</div>
					</div>
				</div>
			</form>

			<div class="sms-brochure-sheet">
				<header class="sms-brochure-head">
					<div>
						<img src="<?php echo esc_url( $logo_blue ); ?>" width="145" height="57" alt="My Home Sorrento">
						<h2 style="margin:10px 0 2px;font-size:22px;color:#002547;">
							<?php echo esc_html( 'it' === $lang ? 'Preventivo Soggiorno Diretto' : 'Direct Stay Quote' ); ?>
						</h2>
						<p style="margin:0;color:#64748b;font-size:12px;">
							<?php echo esc_html( 'it' === $lang ? 'Data emissione: ' : 'Issued: ' ) . esc_html( wp_date( 'd/m/Y' ) ); ?>
						</p>
					</div>
					<div class="sms-brochure-contact">
						<div><strong>My Home Sorrento</strong></div>
						<div><?php echo esc_html( $address ); ?></div>
						<div>Tel / WA: <?php echo esc_html( $phone ); ?> · <?php echo esc_html( $email ); ?></div>
						<?php if ( '' !== $vat ) : ?>
							<div>P.IVA: <?php echo esc_html( $vat ); ?></div>
						<?php endif; ?>
					</div>
				</header>

				<table class="sms-quote-table">
					<tbody id="qv-tbody">
						<tr><th><?php echo esc_html( 'it' === $lang ? 'Ospite' : 'Guest' ); ?></th><td id="qv-guest">Mario Rossi</td></tr>
						<tr><th><?php echo esc_html( 'it' === $lang ? 'Alloggio' : 'Property' ); ?></th><td><strong><?php echo esc_html( $q_name ); ?></strong></td></tr>
						<tr><th><?php echo esc_html( 'it' === $lang ? 'Periodo' : 'Dates' ); ?></th><td id="qv-dates">10/12/2026 → 16/12/2026 (6 notti)</td></tr>
						<tr><th><?php echo esc_html( 'it' === $lang ? 'Ospiti' : 'Party size' ); ?></th><td id="qv-pax">2 adulti</td></tr>
						<tr><th><?php echo esc_html( 'it' === $lang ? 'Quota soggiorno' : 'Stay rate' ); ?></th><td id="qv-stay">€ 720,00</td></tr>
					</tbody>
					<tbody id="qv-expenses-rows"></tbody>
					<tbody>
						<tr id="qv-tax-row">
							<th><?php echo esc_html( 'it' === $lang ? 'Tassa di soggiorno' : 'Tourist / City tax' ); ?></th>
							<td id="qv-tax">€ 24,00 (<?php echo esc_html( 'it' === $lang ? 'da saldare in loco' : 'payable on arrival' ); ?>)</td>
						</tr>
						<tr id="qv-notes-row">
							<th><?php echo esc_html( 'it' === $lang ? 'Note' : 'Notes' ); ?></th>
							<td id="qv-notes"><?php echo esc_html( 'it' === $lang ? 'Cancellazione gratuita fino a 7 giorni prima dell’arrivo.' : 'Free cancellation up to 7 days before arrival.' ); ?></td>
						</tr>
						<tr class="sms-quote-total">
							<th><?php echo esc_html( 'it' === $lang ? 'Totale Finale' : 'Total Price' ); ?></th>
							<td id="qv-total">€ 720,00</td>
						</tr>
					</tbody>
				</table>

				<div style="display:flex;justify-content:space-between;align-items:center;margin-top:18px;padding-top:14px;border-top:1px solid #e2e8f0;gap:16px;">
					<p style="margin:0;font-size:12px;color:#475569;max-width:460px;">
						<?php echo esc_html( 'it' === $lang ? 'Tariffa diretta senza commissioni di intermediazione. Per confermare rispondi su WhatsApp o scansiona il QR code per prenotare online.' : 'Direct rate with zero platform fees. Reply on WhatsApp to confirm or scan the QR code to book online.' ); ?>
					</p>
					<img crossorigin="anonymous" src="<?php echo esc_url( 'https://api.qrserver.com/v1/create-qr-code/?size=120x120&margin=2&color=002547&data=' . rawurlencode( $q_url ) ); ?>" width="64" height="64" alt="QR">
				</div>
			</div>
			<script>
			function smsFmtEur(n) {
				var num = parseFloat(n) || 0;
				return '€ ' + num.toLocaleString('it-IT', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
			}
			function smsAddQuoteExpense(label, amount) {
				var wrap = document.getElementById('qt-expenses-list');
				var row = document.createElement('div');
				row.className = 'sms-exp-row';
				row.style.cssText = 'display:grid;grid-template-columns:1fr 130px auto;gap:8px;align-items:center;';
				row.innerHTML = '<input type="text" class="qt-exp-label" placeholder="Descrizione spesa" oninput="smsSyncQuote()">' +
					'<input type="number" step="0.01" min="0" class="qt-exp-amount" placeholder="€" oninput="smsSyncQuote()">' +
					'<button type="button" class="button button-small" onclick="this.parentElement.remove();smsSyncQuote();">×</button>';
				row.querySelector('.qt-exp-label').value = label || '';
				row.querySelector('.qt-exp-amount').value = amount || '';
				wrap.appendChild(row);
			}
			function smsSyncQuote() {
				var isIt = '<?php echo 'it' === $lang ? '1' : '0'; ?>' === '1';
				['guest','dates','pax','notes'].forEach(function(k) {
					var src = document.getElementById('qt-' + k);
					var dst = document.getElementById('qv-' + k);
					if (src && dst) dst.textContent = src.value;
				});
				var notesRow = document.getElementById('qv-notes-row');
				if (notesRow) notesRow.style.display = (document.getElementById('qt-notes').value.trim() === '') ? 'none' : '';

				var stay = parseFloat(document.getElementById('qt-stay').value) || 0;
				document.getElementById('qv-stay').textContent = smsFmtEur(stay);

				var expSum = 0;
				var expHtml = '';
				document.querySelectorAll('#qt-expenses-list .sms-exp-row').forEach(function(row) {
					var lbl = (row.querySelector('.qt-exp-label').value || '').trim();
					var amt = parseFloat(row.querySelector('.qt-exp-amount').value) || 0;
					if (lbl && amt > 0) {
						expSum += amt;
						var safeLbl = lbl.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
						expHtml += '<tr><th>' + safeLbl + '</th><td>' + smsFmtEur(amt) + '</td></tr>';
					}
				});
				document.getElementById('qv-expenses-rows').innerHTML = expHtml;

				var tax = parseFloat(document.getElementById('qt-tax').value) || 0;
				var taxMode = document.getElementById('qt-tax-mode').value;
				var taxRow = document.getElementById('qv-tax-row');
				if (tax <= 0) {
					taxRow.style.display = 'none';
				} else {
					taxRow.style.display = '';
					var modeLbl = taxMode === 'included'
						? (isIt ? 'inclusa nel totale' : 'included in total')
						: (isIt ? 'da saldare in loco' : 'payable on arrival');
					document.getElementById('qv-tax').textContent = smsFmtEur(tax) + ' (' + modeLbl + ')';
				}

				var total = stay + expSum + (taxMode === 'included' ? tax : 0);
				document.getElementById('qv-total').textContent = smsFmtEur(total);
			}
			smsSyncQuote();
			</script>
		<?php endif; ?>
		</div>
	</div>

	<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js" defer></script>
	<script>
	function smsDownloadPdf(filename) {
		var btn = document.getElementById('sms-pdf-btn');
		var area = document.getElementById('sms-printable-area');
		if (!area || typeof window.html2pdf === 'undefined') {
			window.print();
			return;
		}
		var clone = area.cloneNode(true);
		clone.querySelectorAll('.no-print, script').forEach(function(el) { el.remove(); });
		clone.style.background = '#ffffff';
		clone.style.padding = '8mm';
		if (btn) btn.disabled = true;
		window.html2pdf().set({
			margin: 6,
			filename: filename,
			image: { type: 'jpeg', quality: 0.96 },
			html2canvas: { scale: 2, useCORS: true, logging: false },
			jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }
		}).from(clone).save().then(function() {
			if (btn) btn.disabled = false;
		}).catch(function() {
			if (btn) btn.disabled = false;
			window.print();
		});
	}
	</script>

	<style>
		.sms-print-toolbar { display:flex; justify-content:space-between; align-items:center; gap:16px; background:#fff; padding:16px 20px; border:1px solid #dcdcde; border-radius:8px; }
		.sms-print-controls { background:#fff; padding:16px 20px; border:1px solid #dcdcde; border-radius:8px; margin-bottom:20px; }
		.sms-print-grid-ctrl { display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:12px; }
		.sms-print-grid-ctrl label { display:flex; flex-direction:column; gap:4px; font-weight:600; font-size:12px; color:#1d2327; }
		.sms-print-grid-ctrl input, .sms-print-grid-ctrl select { width:100%; }

		.sms-card-sheet { display:flex; flex-wrap:wrap; gap:24px; padding:16px 0; }
		.sms-a4-page { display:grid; grid-template-columns:repeat(2, 85mm); gap:6mm; justify-content:center; padding:10mm; background:#fff; border:1px solid #dcdcde; margin-bottom:16px; page-break-after:always; }
		.sms-bcard { width:85mm; height:55mm; border-radius:4mm; box-sizing:border-box; position:relative; overflow:hidden; box-shadow:0 8px 24px rgba(0,37,71,0.12); print-color-adjust:exact; -webkit-print-color-adjust:exact; }
		.sms-bcard--front { background:#00519E; color:#fff; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:8px; padding:6mm; }
		.sms-bcard__rings { position:absolute; width:76mm; height:76mm; border-radius:50%; border:1px solid rgba(255,255,255,0.16); box-shadow:0 0 0 12mm rgba(255,255,255,0.06); pointer-events:none; }
		.sms-bcard__logo { position:relative; width:40mm; height:auto; }
		.sms-bcard__tagline { position:relative; margin:0; font-size:8.5pt; letter-spacing:0.08em; text-transform:uppercase; color:rgba(255,255,255,0.9); }
		.sms-bcard__accent { position:relative; width:14mm; height:2px; background:#3BDC8D; border-radius:2px; }

		.sms-bcard--back { background:#fff; color:#002547; border:1px solid #d8dee7; padding:5mm 5.5mm; display:flex; align-items:center; justify-content:space-between; gap:4mm; }
		.sms-bcard__logo-sm { width:22mm; height:auto; margin-bottom:2mm; }
		.sms-bcard__name { margin:0; font-size:10.5pt; font-weight:700; color:#002547; line-height:1.15; }
		.sms-bcard__role { margin:0 0 2.5mm; font-size:7.5pt; color:#00519E; font-weight:600; }
		.sms-bcard__info { margin:0; padding:0; list-style:none; font-size:7.3pt; line-height:1.45; color:#334155; }
		.sms-bcard__qr { display:flex; flex-direction:column; align-items:center; gap:1.5mm; flex:none; }
		.sms-bcard__qr span { font-size:6.5pt; font-weight:700; color:#00519E; text-transform:uppercase; letter-spacing:0.04em; }

		.sms-brochure-sheet { max-width:210mm; background:#fff; padding:12mm; border:1px solid #dcdcde; border-radius:8px; box-shadow:0 6px 20px rgba(0,37,71,0.06); }
		.sms-brochure-head { display:flex; justify-content:space-between; align-items:flex-end; gap:16px; padding-bottom:14px; border-bottom:2px solid #00519E; margin-bottom:16px; }
		.sms-brochure-contact { text-align:right; font-size:12px; line-height:1.5; color:#334155; }
		.sms-brochure-list { display:grid; gap:12px; }
		.sms-brochure-item { display:grid; grid-template-columns:120px 1fr 56px; gap:12px; align-items:center; padding:10px; border:1px solid #e2e8f0; border-radius:8px; break-inside:avoid; page-break-inside:avoid; }
		.sms-brochure-item__img { width:120px; height:84px; object-fit:cover; border-radius:6px; display:block; }
		.sms-brochure-item__meta { font-size:11px; font-weight:700; text-transform:uppercase; color:#00519E; letter-spacing:0.04em; margin-bottom:2px; }
		.sms-brochure-item__title { margin:0 0 4px; font-size:15px; color:#002547; }
		.sms-brochure-item__desc { margin:0 0 6px; font-size:11.5px; line-height:1.4; color:#475569; }
		.sms-brochure-item__foot { display:flex; justify-content:space-between; align-items:center; font-size:11px; color:#64748b; }
		.sms-brochure-item__foot strong { color:#002547; font-size:12px; }
		.sms-brochure-item__qr { display:block; }

		.sms-welcome-grid { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
		.sms-welcome-box { padding:12px 14px; border:1px solid #dbe4f0; border-radius:8px; background:#f8fafc; }
		.sms-welcome-box h3 { margin:0 0 8px; font-size:13px; text-transform:uppercase; letter-spacing:0.04em; color:#00519E; }
		.sms-welcome-box p { margin:0 0 4px; font-size:13px; color:#1e293b; }

		.sms-wifi-card { max-width:135mm; margin:8px auto; padding:12mm; border-radius:14px; background:linear-gradient(155deg,#00519E 0%,#002547 100%); color:#fff; text-align:center; box-shadow:0 14px 36px rgba(0,37,71,0.2); print-color-adjust:exact; -webkit-print-color-adjust:exact; }
		.sms-wifi-card__home { margin-top:10px; font-size:12px; font-weight:700; letter-spacing:0.08em; text-transform:uppercase; color:#3BDC8D; }
		.sms-wifi-card h2 { margin:6px 0 8px; font-size:24px; color:#fff; }
		.sms-wifi-card p { margin:0 0 16px; font-size:12.5px; color:rgba(255,255,255,0.88); line-height:1.45; }
		.sms-wifi-card__qrbox { display:inline-block; background:#fff; padding:12px; border-radius:14px; box-shadow:0 8px 20px rgba(0,0,0,0.2); }
		.sms-wifi-card__creds { display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-top:16px; background:rgba(255,255,255,0.1); border-radius:10px; padding:10px 14px; text-align:left; }
		.sms-wifi-card__creds span { display:block; font-size:10px; letter-spacing:0.06em; color:rgba(255,255,255,0.75); }
		.sms-wifi-card__creds strong { font-size:14px; color:#fff; word-break:break-all; }
		.sms-wifi-card__foot { display:flex; justify-content:space-between; margin-top:14px; font-size:11px; color:rgba(255,255,255,0.8); }

		.sms-quote-table { width:100%; border-collapse:collapse; margin-top:8px; }
		.sms-quote-table th, .sms-quote-table td { padding:10px 12px; border-bottom:1px solid #e2e8f0; text-align:left; font-size:13.5px; }
		.sms-quote-table th { width:34%; color:#475569; font-weight:600; background:#f8fafc; }
		.sms-quote-table td { color:#0f172a; }
		.sms-quote-total th, .sms-quote-total td { background:#eef6ff; color:#002547; font-size:16px; font-weight:700; border-top:2px solid #00519E; border-bottom:0; }

		@media print {
			#adminmenumain, #wpadminbar, #wpfooter, .no-print { display:none !important; }
			#wpcontent, #wpbody-content { margin:0 !important; padding:0 !important; }
			body, #wpwrap { background:#fff !important; }
			.sms-print-wrap { margin:0 !important; }
			.sms-bcard { box-shadow:none; border:1px dashed #cbd5e1; }
			.sms-a4-page { border:0; padding:4mm; margin:0; }
			.sms-brochure-sheet { border:0; box-shadow:none; padding:0; max-width:none; }
		}
	</style>
	<?php
}

/**
 * Show author email link in WP-Admin Plugins list.
 *
 * @param array<int,string> $links Existing row meta links.
 * @param string            $file  Plugin basename.
 * @return array<int,string>
 */
function mdeangelis_print_studio_row_meta( array $links, string $file ): array {
	if ( plugin_basename( __FILE__ ) === $file ) {
		$links[] = '<a href="' . esc_url( 'mailto:mic.deangelis@gmail.com', array( 'mailto' ) ) . '">mic.deangelis@gmail.com</a>';
	}
	return $links;
}
add_filter( 'plugin_row_meta', 'mdeangelis_print_studio_row_meta', 10, 2 );

require_once __DIR__ . '/includes/github-updater.php';
mdeangelis_github_updater_register( __FILE__, 'mdeangelis-print-studio', '1.0.0' );
