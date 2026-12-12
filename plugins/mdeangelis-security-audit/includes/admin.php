<?php
/**
 * WP-Admin UI (admin.php?page=mdeangelis-security-audit), form/fix/test-email/export handlers, and assets.
 *
 * @package MHS_Security_Audit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Redirect legacy bookmark ?page=mhs-security-audit to ?page=mdeangelis-security-audit.
 */
function mhs_sec_audit_legacy_slug_redirect(): void {
	if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect for legacy admin page slug.
	$page = isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : '';
	if ( 'mhs-security-audit' === $page ) {
		wp_safe_redirect( mhs_sec_audit_admin_url() );
		exit;
	}
}
add_action( 'admin_init', 'mhs_sec_audit_legacy_slug_redirect', 1 );

/**
 * Register top-level sidebar menu page: admin.php?page=mdeangelis-security-audit.
 */
function mhs_sec_audit_register_menu(): void {
	add_menu_page(
		__( 'mdeangelis-security-audit', 'mhs-security-audit' ),
		__( 'Security Audit', 'mhs-security-audit' ),
		'manage_options',
		MHS_SEC_AUDIT_PAGE_SLUG,
		'mhs_sec_audit_render_page',
		'dashicons-shield-alt',
		60
	);
}
add_action( 'admin_menu', 'mhs_sec_audit_register_menu' );

/**
 * Enqueue plugin CSS/JS only on the Security Audit admin screen.
 *
 * @param string $hook_suffix Current admin screen hook suffix.
 */
function mhs_sec_audit_enqueue_assets( string $hook_suffix ): void {
	if ( 'toplevel_page_' . MHS_SEC_AUDIT_PAGE_SLUG !== $hook_suffix ) {
		return;
	}

	wp_enqueue_style(
		'mhs-sec-audit-admin',
		MHS_SEC_AUDIT_URL . 'assets/admin.css',
		array(),
		MHS_SEC_AUDIT_VERSION
	);

	wp_enqueue_script(
		'mhs-sec-audit-admin',
		MHS_SEC_AUDIT_URL . 'assets/admin.js',
		array(),
		MHS_SEC_AUDIT_VERSION,
		true
	);
}
add_action( 'admin_enqueue_scripts', 'mhs_sec_audit_enqueue_assets' );

/**
 * Handle manual scan trigger (POST).
 */
function mhs_sec_audit_handle_run_scan(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permessi insufficienti.', 'mhs-security-audit' ), 403 );
	}

	check_admin_referer( 'mhs_sec_audit_run_scan' );

	$report = mhs_sec_audit_run_all( 'manual' );

	mhs_sec_audit_set_flash(
		'success',
		sprintf(
			'Scansione completata in %d ms: punteggio %d/100 (Grado %s) — %d PASS, %d WARN, %d FAIL.',
			(int) ( $report['duration_ms'] ?? 0 ),
			(int) ( $report['score'] ?? 0 ),
			(string) ( $report['grade'] ?? '?' ),
			(int) ( $report['counts']['pass'] ?? 0 ),
			(int) ( $report['counts']['warn'] ?? 0 ),
			(int) ( $report['counts']['fail'] ?? 0 )
		)
	);

	wp_safe_redirect( mhs_sec_audit_admin_url() );
	exit;
}
add_action( 'admin_post_mhs_sec_audit_run_scan', 'mhs_sec_audit_handle_run_scan' );

/**
 * Handle whitelisted 1-click fix submission (POST).
 */
function mhs_sec_audit_handle_apply_fix(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permessi insufficienti.', 'mhs-security-audit' ), 403 );
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified immediately with check_admin_referer below.
	$fix_id = isset( $_POST['fix_id'] ) ? sanitize_key( (string) wp_unslash( $_POST['fix_id'] ) ) : '';
	check_admin_referer( 'mhs_sec_audit_fix_' . $fix_id );

	$result = mhs_sec_audit_apply_fix( $fix_id );

	// Re-run audit so dashboard immediately reflects post-fix state.
	mhs_sec_audit_run_all( 'fix' );

	mhs_sec_audit_set_flash(
		! empty( $result['ok'] ) ? 'success' : 'error',
		(string) ( $result['message'] ?? '' )
	);

	wp_safe_redirect( mhs_sec_audit_admin_url() );
	exit;
}
add_action( 'admin_post_mhs_sec_audit_apply_fix', 'mhs_sec_audit_handle_apply_fix' );

/**
 * Handle schedule, multi-email recipients, and notification language save (POST).
 */
function mhs_sec_audit_handle_save_settings(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permessi insufficienti.', 'mhs-security-audit' ), 403 );
	}

	check_admin_referer( 'mhs_sec_audit_save_settings' );

	// phpcs:disable WordPress.Security.NonceVerification.Missing -- Already verified by check_admin_referer above.
	$schedule_raw = isset( $_POST['schedule'] ) ? sanitize_key( (string) wp_unslash( $_POST['schedule'] ) ) : 'weekly';
	$schedule     = in_array( $schedule_raw, array( 'disabled', 'daily', 'weekly' ), true ) ? $schedule_raw : 'weekly';
	$email_alerts = ! empty( $_POST['email_alerts'] );
	$only_fails   = ! empty( $_POST['alert_only_fails'] );
	$lang_raw     = isset( $_POST['alert_lang'] ) ? sanitize_key( (string) wp_unslash( $_POST['alert_lang'] ) ) : 'it';
	$alert_lang   = in_array( $lang_raw, array( 'it', 'en' ), true ) ? $lang_raw : 'it';
	$emails_raw   = isset( $_POST['alert_emails'] ) ? sanitize_textarea_field( (string) wp_unslash( $_POST['alert_emails'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Missing

	$alert_emails = mhs_sec_audit_parse_emails( $emails_raw );
	if ( empty( $alert_emails ) ) {
		$fallback = sanitize_email( (string) get_option( 'admin_email', '' ) );
		if ( '' !== $fallback && is_email( $fallback ) ) {
			$alert_emails = array( $fallback );
		}
	}

	update_option(
		MHS_SEC_AUDIT_OPT_SETTINGS,
		array(
			'schedule'         => $schedule,
			'email_alerts'     => $email_alerts,
			'alert_emails'     => $alert_emails,
			'alert_lang'       => $alert_lang,
			'alert_only_fails' => $only_fails,
		),
		false
	);

	mhs_sec_audit_sync_schedule();

	mhs_sec_audit_set_flash(
		'success',
		sprintf(
			'Impostazioni salvate: %d destinatario/i email, lingua notifiche %s.',
			count( $alert_emails ),
			'en' === $alert_lang ? 'English (EN)' : 'Italiano (IT)'
		)
	);

	wp_safe_redirect( mhs_sec_audit_admin_url() );
	exit;
}
add_action( 'admin_post_mhs_sec_audit_save_settings', 'mhs_sec_audit_handle_save_settings' );

/**
 * Handle manual test email send to all configured recipients (POST).
 */
function mhs_sec_audit_handle_test_email(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permessi insufficienti.', 'mhs-security-audit' ), 403 );
	}

	check_admin_referer( 'mhs_sec_audit_test_email' );

	$report = mhs_sec_audit_get_last_report();
	if ( ! is_array( $report ) ) {
		$report = mhs_sec_audit_run_all( 'manual' );
	}

	$res = mhs_sec_audit_send_alert_email( $report, true );

	if ( ! empty( $res['ok'] ) ) {
		mhs_sec_audit_set_flash(
			'success',
			sprintf(
				'Email di test inviata in %s a %d destinatario/i: %s.',
				'en' === $res['lang'] ? 'English (EN)' : 'Italiano (IT)',
				count( $res['sent_to'] ),
				implode( ', ', $res['sent_to'] )
			)
		);
	} else {
		mhs_sec_audit_set_flash(
			'error',
			'Invio email di test non riuscito: verifica che siano configurati indirizzi email validi e il recapito SMTP/wp_mail del server.'
		);
	}

	wp_safe_redirect( mhs_sec_audit_admin_url() );
	exit;
}
add_action( 'admin_post_mhs_sec_audit_test_email', 'mhs_sec_audit_handle_test_email' );

/**
 * Handle report export in Markdown, JSON, or AI Prompt (POST with nonce).
 */
function mhs_sec_audit_handle_export(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permessi insufficienti.', 'mhs-security-audit' ), 403 );
	}

	check_admin_referer( 'mhs_sec_audit_export' );

	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Already verified by check_admin_referer above.
	$format = isset( $_POST['format'] ) ? sanitize_key( (string) wp_unslash( $_POST['format'] ) ) : 'markdown';
	$report = mhs_sec_audit_get_last_report();

	if ( ! is_array( $report ) ) {
		$report = mhs_sec_audit_run_all( 'manual' );
	}

	$host = preg_replace( '/[^a-z0-9.-]/i', '', (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
	$date = gmdate( 'Y-m-d-His' );

	nocache_headers();
	header( 'X-Content-Type-Options: nosniff' );

	if ( 'json' === $format ) {
		$filename = sprintf( 'security-audit-%s-%s.json', $host, $date );
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		echo wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	if ( 'ai_prompt' === $format || 'ai_prompt_urgent' === $format ) {
		$include_warn = ( 'ai_prompt' === $format );
		$suffix       = $include_warn ? 'ai-prompt' : 'ai-prompt-urgenti';
		$filename     = sprintf( 'security-%s-%s-%s.md', $suffix, $host, $date );
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text Markdown file download with attachment disposition.
		echo mhs_sec_audit_build_ai_prompt( $report, $include_warn );
		exit;
	}

	$filename = sprintf( 'security-audit-%s-%s.md', $host, $date );
	header( 'Content-Type: text/markdown; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text Markdown file download with attachment disposition.
	echo mhs_sec_audit_format_markdown( $report );
	exit;
}
add_action( 'admin_post_mhs_sec_audit_export', 'mhs_sec_audit_handle_export' );

/**
 * Store a short-lived per-user flash notice.
 *
 * @param string $type    'success' or 'error'.
 * @param string $message Notice text.
 */
function mhs_sec_audit_set_flash( string $type, string $message ): void {
	set_transient(
		'mhs_sec_audit_flash_' . get_current_user_id(),
		array(
			'type'    => 'error' === $type ? 'error' : 'success',
			'message' => $message,
		),
		60
	);
}

/**
 * Retrieve and clear the per-user flash notice.
 *
 * @return array{type:string,message:string}|null
 */
function mhs_sec_audit_pop_flash(): ?array {
	$key   = 'mhs_sec_audit_flash_' . get_current_user_id();
	$flash = get_transient( $key );
	if ( is_array( $flash ) && isset( $flash['message'] ) ) {
		delete_transient( $key );
		return array(
			'type'    => (string) ( $flash['type'] ?? 'success' ),
			'message' => (string) $flash['message'],
		);
	}
	return null;
}

/**
 * Render the Security Audit admin dashboard.
 */
function mhs_sec_audit_render_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permessi insufficienti.', 'mhs-security-audit' ), 403 );
	}

	$report       = mhs_sec_audit_get_last_report();
	$settings     = mhs_sec_audit_get_settings();
	$history      = mhs_sec_audit_get_history();
	$categories   = mhs_sec_audit_categories();
	$fixes_meta   = mhs_sec_audit_available_fixes();
	$flash        = mhs_sec_audit_pop_flash();
	$ht_backup    = get_option( MHS_SEC_AUDIT_OPT_HTACCESS_BACKUP, null );
	$next_cron    = wp_next_scheduled( MHS_SEC_AUDIT_CRON_HOOK );
	$alert_emails = is_array( $settings['alert_emails'] ?? null ) ? $settings['alert_emails'] : array();

	$score  = is_array( $report ) ? (int) ( $report['score'] ?? 0 ) : null;
	$grade  = is_array( $report ) ? (string) ( $report['grade'] ?? '—' ) : '—';
	$counts = is_array( $report ) && is_array( $report['counts'] ?? null )
		? $report['counts']
		: array(
			'pass' => 0,
			'warn' => 0,
			'fail' => 0,
			'skip' => 0,
			'info' => 0,
		);
	$checks = is_array( $report ) && is_array( $report['checks'] ?? null ) ? $report['checks'] : array();

	$grade_class = 'is-neutral';
	$ring_offset = 289;
	if ( null !== $score ) {
		$ring_offset = (int) round( 289 - ( 289 * max( 0, min( 100, $score ) ) / 100 ) );
		if ( 0 === (int) $counts['fail'] && $score >= 90 ) {
			$grade_class = 'is-good';
		} elseif ( 0 === (int) $counts['fail'] ) {
			$grade_class = 'is-warn';
		} else {
			$grade_class = 'is-fail';
		}
	}

	$cat_short = array(
		'core' => 'Core & File',
		'http' => 'HTTP & CSP',
		'mhs'  => 'MHS / Kross',
		'code' => 'Codice OWASP',
		'dns'  => 'DNS & Email',
	);
	?>
	<div class="wrap mhs-audit">
		<header class="mhs-audit-hero">
			<div class="mhs-audit-hero-brand">
				<div class="mhs-audit-hero-title">
					<span class="dashicons dashicons-shield-alt" aria-hidden="true"></span>
					<h1><?php esc_html_e( 'mdeangelis-security-audit', 'mhs-security-audit' ); ?></h1>
					<span class="mhs-audit-ver">v<?php echo esc_html( MHS_SEC_AUDIT_VERSION ); ?></span>
				</div>
				<p class="mhs-audit-intro">
					<?php esc_html_e( 'Audit cyber non distruttivo: Core WordPress, Header HTTP/CSP, analisi statica OWASP, hardening MHS/Kross/MCP, DNS/Email, prompt per Agente AI e fix 1-click sicuri.', 'mhs-security-audit' ); ?>
					<span class="mhs-audit-credit">
						· by <a href="<?php echo esc_url( 'https://mdeangelis.me' ); ?>" target="_blank" rel="noopener noreferrer">mdeangelis.me</a>
					</span>
				</p>
			</div>

			<div class="mhs-audit-actions">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-mhs-scan-form>
					<input type="hidden" name="action" value="mhs_sec_audit_run_scan">
					<?php wp_nonce_field( 'mhs_sec_audit_run_scan' ); ?>
					<button type="submit" class="button button-primary button-hero mhs-audit-scan-btn">
						<span class="dashicons dashicons-update" aria-hidden="true"></span>
						<span><?php esc_html_e( 'Esegui scansione ora', 'mhs-security-audit' ); ?></span>
					</button>
				</form>
				<?php if ( is_array( $report ) ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mhs-audit-export-form">
						<input type="hidden" name="action" value="mhs_sec_audit_export">
						<?php wp_nonce_field( 'mhs_sec_audit_export' ); ?>
						<button type="submit" name="format" value="ai_prompt" class="button">
							<?php esc_html_e( 'Prompt AI (.md)', 'mhs-security-audit' ); ?>
						</button>
						<button type="submit" name="format" value="markdown" class="button">
							<?php esc_html_e( 'Report .md', 'mhs-security-audit' ); ?>
						</button>
						<button type="submit" name="format" value="json" class="button">
							<?php esc_html_e( 'JSON', 'mhs-security-audit' ); ?>
						</button>
					</form>
				<?php endif; ?>
			</div>
		</header>

		<?php if ( is_array( $flash ) ) : ?>
			<div class="notice notice-<?php echo esc_attr( $flash['type'] ); ?> is-dismissible">
				<p><?php echo esc_html( $flash['message'] ); ?></p>
			</div>
		<?php endif; ?>

		<div class="mhs-audit-layout">
			<div class="mhs-audit-main">
				<?php if ( ! is_array( $report ) ) : ?>
					<div class="mhs-audit-card mhs-audit-empty">
						<h2><?php esc_html_e( 'Pronto per la prima scansione', 'mhs-security-audit' ); ?></h2>
						<p><?php esc_html_e( 'Premi "Esegui scansione ora" in alto per lanciare tutti i 37 controlli cyber (read-only, zero impatti sul sito) e generare subito il prompt per il tuo agente AI.', 'mhs-security-audit' ); ?></p>
					</div>
				<?php else : ?>
					<div class="mhs-audit-card mhs-audit-summary">
						<div class="mhs-audit-ring-wrap <?php echo esc_attr( $grade_class ); ?>" aria-label="<?php echo esc_attr( sprintf( 'Punteggio %d su 100, Grado %s', (int) $score, $grade ) ); ?>">
							<svg viewBox="0 0 112 112" class="mhs-audit-ring" aria-hidden="true">
								<circle class="mhs-ring-track" cx="56" cy="56" r="46" />
								<circle class="mhs-ring-fill" cx="56" cy="56" r="46" stroke-dasharray="289" stroke-dashoffset="<?php echo esc_attr( (string) $ring_offset ); ?>" />
							</svg>
							<div class="mhs-audit-ring-text">
								<span class="mhs-audit-score-grade"><?php echo esc_html( $grade ); ?></span>
								<span class="mhs-audit-score-num"><?php echo esc_html( (string) $score ); ?>/100</span>
							</div>
						</div>

						<div class="mhs-audit-kpis">
							<button type="button" class="mhs-audit-kpi is-pass" data-mhs-kpi-filter="pass">
								<strong><?php echo esc_html( (string) ( $counts['pass'] ?? 0 ) ); ?></strong>
								<span>PASS</span>
							</button>
							<button type="button" class="mhs-audit-kpi is-warn" data-mhs-kpi-filter="warn">
								<strong><?php echo esc_html( (string) ( $counts['warn'] ?? 0 ) ); ?></strong>
								<span>WARN</span>
							</button>
							<button type="button" class="mhs-audit-kpi is-fail" data-mhs-kpi-filter="fail">
								<strong><?php echo esc_html( (string) ( $counts['fail'] ?? 0 ) ); ?></strong>
								<span>FAIL</span>
							</button>
							<button type="button" class="mhs-audit-kpi is-skip" data-mhs-kpi-filter="all">
								<strong><?php echo esc_html( (string) count( $checks ) ); ?></strong>
								<span>TOTALE</span>
							</button>
						</div>

						<div class="mhs-audit-meta">
							<span><strong><?php esc_html_e( 'Ultima scansione:', 'mhs-security-audit' ); ?></strong> <?php echo esc_html( wp_date( 'd/m/Y H:i:s', (int) ( $report['timestamp'] ?? time() ) ) ); ?></span>
							<span><strong><?php esc_html_e( 'Origine:', 'mhs-security-audit' ); ?></strong> <?php echo esc_html( (string) ( $report['trigger'] ?? 'manual' ) ); ?></span>
							<span><strong><?php esc_html_e( 'Durata:', 'mhs-security-audit' ); ?></strong> <?php echo esc_html( (string) ( $report['duration_ms'] ?? 0 ) ); ?> ms</span>
							<span><strong><?php esc_html_e( 'Dominio:', 'mhs-security-audit' ); ?></strong> <?php echo esc_html( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ); ?></span>
						</div>
					</div>

					<?php
					$prompt_all    = mhs_sec_audit_build_ai_prompt( $report, true );
					$prompt_urgent = mhs_sec_audit_build_ai_prompt( $report, false );
					?>
					<section class="mhs-audit-card mhs-audit-prompt-card" aria-labelledby="mhs-ai-prompt-heading">
						<div class="mhs-audit-prompt-head">
							<div>
								<h2 id="mhs-ai-prompt-heading">
									<span class="dashicons dashicons-superhero-alt" aria-hidden="true"></span>
									<?php esc_html_e( 'Prompt dettagliato per Agente AI', 'mhs-security-audit' ); ?>
								</h2>
								<p class="description">
									<?php esc_html_e( 'Copia e incolla direttamente al tuo agente AI (Antigravity, Claude, Codex, ChatGPT): include errori urgenti, consigliati, evidenze live, file/endpoint e criteri di verifica.', 'mhs-security-audit' ); ?>
								</p>
							</div>
							<div class="mhs-audit-prompt-controls">
								<button type="button" class="button is-active" data-mhs-prompt-mode="all">
									<?php echo esc_html( sprintf( 'Urgenti + Consigliati (%d)', (int) ( $counts['fail'] ?? 0 ) + (int) ( $counts['warn'] ?? 0 ) ) ); ?>
								</button>
								<button type="button" class="button" data-mhs-prompt-mode="urgent">
									<?php echo esc_html( sprintf( 'Solo Urgenti (%d)', (int) ( $counts['fail'] ?? 0 ) ) ); ?>
								</button>
								<button type="button" class="button button-primary" data-mhs-copy-prompt>
									<?php esc_html_e( 'Copia Prompt AI', 'mhs-security-audit' ); ?>
								</button>
							</div>
						</div>
						<textarea
							id="mhs-audit-ai-prompt"
							class="mhs-audit-prompt-box"
							rows="11"
							readonly
							data-prompt-all="<?php echo esc_attr( $prompt_all ); ?>"
							data-prompt-urgent="<?php echo esc_attr( $prompt_urgent ); ?>"
						><?php echo esc_textarea( $prompt_all ); ?></textarea>
					</section>

					<div class="mhs-audit-card mhs-audit-toolbar">
						<div class="mhs-audit-toolbar-row">
							<div class="mhs-audit-search-wrap">
								<span class="dashicons dashicons-search" aria-hidden="true"></span>
								<input
									type="search"
									id="mhs-audit-search"
									class="mhs-audit-search"
									placeholder="<?php esc_attr_e( 'Cerca controllo, F-08, CSP, DMARC, wp-config...', 'mhs-security-audit' ); ?>"
									aria-label="<?php esc_attr_e( 'Cerca nei controlli di sicurezza', 'mhs-security-audit' ); ?>"
								>
							</div>
							<div class="mhs-audit-filters" role="toolbar" aria-label="<?php esc_attr_e( 'Filtra per stato', 'mhs-security-audit' ); ?>">
								<button type="button" class="button is-active" data-mhs-filter="all">
									<?php echo esc_html( sprintf( 'Tutti (%d)', count( $checks ) ) ); ?>
								</button>
								<button type="button" class="button" data-mhs-filter="fail">
									<?php echo esc_html( sprintf( 'FAIL (%d)', (int) ( $counts['fail'] ?? 0 ) ) ); ?>
								</button>
								<button type="button" class="button" data-mhs-filter="warn">
									<?php echo esc_html( sprintf( 'WARN (%d)', (int) ( $counts['warn'] ?? 0 ) ) ); ?>
								</button>
								<button type="button" class="button" data-mhs-filter="pass">
									<?php echo esc_html( sprintf( 'PASS (%d)', (int) ( $counts['pass'] ?? 0 ) ) ); ?>
								</button>
							</div>
						</div>
						<div class="mhs-audit-toolbar-row mhs-audit-toolbar-cats">
							<div class="mhs-audit-cat-pills" role="toolbar" aria-label="<?php esc_attr_e( 'Filtra per categoria', 'mhs-security-audit' ); ?>">
								<button type="button" class="mhs-pill is-active" data-mhs-cat="all"><?php esc_html_e( 'Tutte le categorie', 'mhs-security-audit' ); ?></button>
								<?php foreach ( $categories as $cat_key => $cat_meta ) : ?>
									<button type="button" class="mhs-pill" data-mhs-cat="<?php echo esc_attr( $cat_key ); ?>">
										<?php echo esc_html( $cat_short[ $cat_key ] ?? $cat_meta['label'] ); ?>
									</button>
								<?php endforeach; ?>
							</div>
							<button type="button" class="button button-small" data-mhs-toggle-details>
								<?php esc_html_e( 'Espandi tutti i dettagli', 'mhs-security-audit' ); ?>
							</button>
						</div>
					</div>

					<?php foreach ( $categories as $cat_key => $cat_meta ) : ?>
						<?php
						$cat_checks = array_values(
							array_filter(
								$checks,
								static function ( $c ) use ( $cat_key ): bool {
									return ( $c['category'] ?? '' ) === $cat_key;
								}
							)
						);
						if ( empty( $cat_checks ) ) {
							continue;
						}
						$cat_fails = count( array_filter( $cat_checks, static function ( $c ): bool { return 'fail' === ( $c['status'] ?? '' ); } ) );
						$cat_warns = count( array_filter( $cat_checks, static function ( $c ): bool { return 'warn' === ( $c['status'] ?? '' ); } ) );
						?>
						<section class="mhs-audit-card mhs-audit-section" data-mhs-section="<?php echo esc_attr( $cat_key ); ?>">
							<div class="mhs-audit-section-head">
								<div>
									<h2><?php echo esc_html( $cat_meta['label'] ); ?></h2>
									<p class="description"><?php echo esc_html( $cat_meta['description'] ); ?></p>
								</div>
								<div class="mhs-audit-section-badges">
									<?php if ( $cat_fails > 0 ) : ?>
										<span class="mhs-badge mhs-badge-fail"><?php echo esc_html( $cat_fails . ' FAIL' ); ?></span>
									<?php endif; ?>
									<?php if ( $cat_warns > 0 ) : ?>
										<span class="mhs-badge mhs-badge-warn"><?php echo esc_html( $cat_warns . ' WARN' ); ?></span>
									<?php endif; ?>
									<span class="mhs-audit-count"><?php echo esc_html( sprintf( '%d controlli', count( $cat_checks ) ) ); ?></span>
								</div>
							</div>

							<div class="mhs-audit-list">
								<?php foreach ( $cat_checks as $c ) : ?>
									<?php
									$status     = sanitize_key( (string) ( $c['status'] ?? 'info' ) );
									$severity   = sanitize_key( (string) ( $c['severity'] ?? 'medium' ) );
									$fix_id     = sanitize_key( (string) ( $c['fix_id'] ?? '' ) );
									$has_fix    = '' !== $fix_id && isset( $fixes_meta[ $fix_id ] ) && in_array( $status, array( 'fail', 'warn' ), true );
									$open_by_df = in_array( $status, array( 'fail', 'warn' ), true );
									$search_hay = strtolower(
										implode(
											' ',
											array(
												(string) ( $c['id'] ?? '' ),
												(string) ( $c['title'] ?? '' ),
												(string) ( $c['ref'] ?? '' ),
												(string) ( $c['summary'] ?? '' ),
												(string) ( $c['evidence'] ?? '' ),
												(string) ( $c['target'] ?? '' ),
											)
										)
									);
									?>
									<details
										class="mhs-audit-item is-status-<?php echo esc_attr( $status ); ?>"
										data-mhs-status="<?php echo esc_attr( $status ); ?>"
										data-mhs-cat-item="<?php echo esc_attr( $cat_key ); ?>"
										data-mhs-search-text="<?php echo esc_attr( $search_hay ); ?>"
										<?php echo $open_by_df ? 'open' : ''; ?>
									>
										<summary class="mhs-audit-item-head">
											<span class="mhs-badge mhs-badge-<?php echo esc_attr( $status ); ?>">
												<?php echo esc_html( strtoupper( $status ) ); ?>
											</span>
											<div class="mhs-audit-item-title">
												<strong><?php echo esc_html( (string) ( $c['title'] ?? '' ) ); ?></strong>
												<span class="mhs-audit-item-short"><?php echo esc_html( (string) ( $c['summary'] ?? '' ) ); ?></span>
											</div>
											<div class="mhs-audit-item-tags">
												<span class="mhs-sev mhs-sev-<?php echo esc_attr( $severity ); ?>">
													<?php echo esc_html( strtoupper( $severity ) ); ?>
												</span>
												<?php if ( ! empty( $c['ref'] ) ) : ?>
													<code class="mhs-ref"><?php echo esc_html( (string) $c['ref'] ); ?></code>
												<?php endif; ?>
											</div>
										</summary>

										<div class="mhs-audit-item-body">
											<?php if ( ! empty( $c['evidence'] ) ) : ?>
												<p class="mhs-audit-item-evidence">
													<strong><?php esc_html_e( 'Evidenza:', 'mhs-security-audit' ); ?></strong>
													<code><?php echo esc_html( (string) $c['evidence'] ); ?></code>
												</p>
											<?php endif; ?>

											<?php if ( ! empty( $c['target'] ) ) : ?>
												<p class="mhs-audit-item-evidence">
													<strong><?php esc_html_e( 'Target:', 'mhs-security-audit' ); ?></strong>
													<code><?php echo esc_html( (string) $c['target'] ); ?></code>
												</p>
											<?php endif; ?>

											<?php if ( ! empty( $c['remediation'] ) && 'pass' !== $status ) : ?>
												<p class="mhs-audit-item-remediation">
													<strong><?php esc_html_e( 'Rimedio consigliato:', 'mhs-security-audit' ); ?></strong>
													<?php echo esc_html( (string) $c['remediation'] ); ?>
												</p>
											<?php endif; ?>

											<?php if ( $has_fix ) : ?>
												<?php $fix = $fixes_meta[ $fix_id ]; ?>
												<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mhs-audit-fix-form" data-mhs-confirm="<?php echo esc_attr( $fix['confirm'] ); ?>">
													<input type="hidden" name="action" value="mhs_sec_audit_apply_fix">
													<input type="hidden" name="fix_id" value="<?php echo esc_attr( $fix_id ); ?>">
													<?php wp_nonce_field( 'mhs_sec_audit_fix_' . $fix_id ); ?>
													<button type="submit" class="button button-secondary">
														<?php echo esc_html( 'Fix 1-click: ' . $fix['label'] ); ?>
													</button>
													<span class="description"><?php echo esc_html( $fix['description'] ); ?></span>
												</form>
											<?php endif; ?>
										</div>
									</details>
								<?php endforeach; ?>
							</div>
						</section>
					<?php endforeach; ?>

					<div class="mhs-audit-card mhs-audit-no-results" id="mhs-audit-no-results" hidden>
						<p><?php esc_html_e( 'Nessun controllo corrisponde ai filtri o alla ricerca selezionata.', 'mhs-security-audit' ); ?></p>
					</div>
				<?php endif; ?>
			</div>

			<aside class="mhs-audit-side">
				<div class="mhs-audit-card">
					<h2>
						<span class="dashicons dashicons-email-alt" aria-hidden="true"></span>
						<?php esc_html_e( 'Scansione automatica & Alert', 'mhs-security-audit' ); ?>
					</h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mhs-audit-settings-form">
						<input type="hidden" name="action" value="mhs_sec_audit_save_settings">
						<?php wp_nonce_field( 'mhs_sec_audit_save_settings' ); ?>

						<p>
							<label for="mhs-audit-schedule"><strong><?php esc_html_e( 'Frequenza WP-Cron', 'mhs-security-audit' ); ?></strong></label>
							<select id="mhs-audit-schedule" name="schedule" class="widefat">
								<option value="weekly" <?php selected( $settings['schedule'], 'weekly' ); ?>><?php esc_html_e( 'Settimanale (consigliata)', 'mhs-security-audit' ); ?></option>
								<option value="daily" <?php selected( $settings['schedule'], 'daily' ); ?>><?php esc_html_e( 'Giornaliera', 'mhs-security-audit' ); ?></option>
								<option value="disabled" <?php selected( $settings['schedule'], 'disabled' ); ?>><?php esc_html_e( 'Disattivata (solo manuale)', 'mhs-security-audit' ); ?></option>
							</select>
						</p>

						<p class="mhs-audit-next-run">
							<?php if ( $next_cron ) : ?>
								<?php
								printf(
									/* translators: %s: next scheduled run date/time. */
									esc_html__( 'Prossima scansione: %s', 'mhs-security-audit' ),
									'<strong>' . esc_html( wp_date( 'd/m/Y H:i', (int) $next_cron ) ) . '</strong>'
								);
								?>
							<?php else : ?>
								<?php esc_html_e( 'Nessuna scansione automatica attiva.', 'mhs-security-audit' ); ?>
							<?php endif; ?>
						</p>

						<p>
							<label for="mhs-audit-lang"><strong><?php esc_html_e( 'Lingua email di notifica', 'mhs-security-audit' ); ?></strong></label>
							<select id="mhs-audit-lang" name="alert_lang" class="widefat">
								<option value="it" <?php selected( $settings['alert_lang'], 'it' ); ?>><?php esc_html_e( 'Italiano (IT)', 'mhs-security-audit' ); ?></option>
								<option value="en" <?php selected( $settings['alert_lang'], 'en' ); ?>><?php esc_html_e( 'English (EN)', 'mhs-security-audit' ); ?></option>
							</select>
						</p>

						<p>
							<label for="mhs-audit-emails"><strong><?php esc_html_e( 'Destinatari email (anche multipli)', 'mhs-security-audit' ); ?></strong></label>
							<textarea
								id="mhs-audit-emails"
								name="alert_emails"
								rows="3"
								class="widefat"
								placeholder="mic.deangelis@gmail.com&#10;info@myhomesorrento.com"
							><?php echo esc_textarea( implode( "\n", $alert_emails ) ); ?></textarea>
							<span class="description">
								<?php esc_html_e( 'Inserisci uno o più indirizzi (uno per riga o separati da virgola, max 20).', 'mhs-security-audit' ); ?>
							</span>
						</p>

						<?php if ( ! empty( $alert_emails ) ) : ?>
							<div class="mhs-email-chips" aria-label="<?php esc_attr_e( 'Destinatari attivi', 'mhs-security-audit' ); ?>">
								<?php foreach ( $alert_emails as $em ) : ?>
									<span class="mhs-email-chip"><?php echo esc_html( $em ); ?></span>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>

						<p>
							<label>
								<input type="checkbox" name="email_alerts" value="1" <?php checked( ! empty( $settings['email_alerts'] ) ); ?>>
								<?php esc_html_e( 'Abilita invio notifiche email automatiche', 'mhs-security-audit' ); ?>
							</label>
						</p>

						<p>
							<label>
								<input type="checkbox" name="alert_only_fails" value="1" <?php checked( ! empty( $settings['alert_only_fails'] ) ); ?>>
								<?php esc_html_e( 'Invia solo se emergono nuovi FAIL o calo punteggio (anti-spam)', 'mhs-security-audit' ); ?>
							</label>
						</p>

						<div class="mhs-audit-settings-btns">
							<button type="submit" class="button button-primary">
								<?php esc_html_e( 'Salva impostazioni', 'mhs-security-audit' ); ?>
							</button>
						</div>
					</form>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mhs-audit-test-email-form">
						<input type="hidden" name="action" value="mhs_sec_audit_test_email">
						<?php wp_nonce_field( 'mhs_sec_audit_test_email' ); ?>
						<button type="submit" class="button widefat">
							<?php
							printf(
								/* translators: 1: language code, 2: recipients count. */
								esc_html__( 'Invia email di test ora (%1$s → %2$d dest.)', 'mhs-security-audit' ),
								'en' === ( $settings['alert_lang'] ?? 'it' ) ? 'EN' : 'IT',
								count( $alert_emails )
							);
							?>
						</button>
					</form>
				</div>

				<?php if ( is_array( $ht_backup ) && isset( $ht_backup['saved_at'] ) ) : ?>
					<div class="mhs-audit-card">
						<h2>
							<span class="dashicons dashicons-backup" aria-hidden="true"></span>
							<?php esc_html_e( 'Backup .htaccess root', 'mhs-security-audit' ); ?>
						</h2>
						<p class="description">
							<?php
							printf(
								/* translators: %s: backup date/time. */
								esc_html__( 'Salvato prima dell’ultimo fix: %s', 'mhs-security-audit' ),
								esc_html( wp_date( 'd/m/Y H:i:s', (int) $ht_backup['saved_at'] ) )
							);
							?>
						</p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mhs-audit-fix-form" data-mhs-confirm="<?php echo esc_attr( $fixes_meta['restore_root_htaccess']['confirm'] ); ?>">
							<input type="hidden" name="action" value="mhs_sec_audit_apply_fix">
							<input type="hidden" name="fix_id" value="restore_root_htaccess">
							<?php wp_nonce_field( 'mhs_sec_audit_fix_restore_root_htaccess' ); ?>
							<button type="submit" class="button">
								<?php esc_html_e( 'Ripristina .htaccess precedente', 'mhs-security-audit' ); ?>
							</button>
						</form>
					</div>
				<?php endif; ?>

				<div class="mhs-audit-card">
					<h2>
						<span class="dashicons dashicons-chart-area" aria-hidden="true"></span>
						<?php esc_html_e( 'Storico scansioni', 'mhs-security-audit' ); ?>
					</h2>
					<?php if ( empty( $history ) ) : ?>
						<p class="description"><?php esc_html_e( 'Lo storico apparirà dopo la prima scansione.', 'mhs-security-audit' ); ?></p>
					<?php else : ?>
						<ul class="mhs-audit-history">
							<?php foreach ( $history as $entry ) : ?>
								<?php
								$ec     = (array) ( $entry['counts'] ?? array() );
								$escore = max( 0, min( 100, (int) ( $entry['score'] ?? 0 ) ) );
								$efails = (int) ( $ec['fail'] ?? 0 );
								$ebar   = $efails > 0 ? 'is-fail' : ( $escore >= 90 ? 'is-good' : 'is-warn' );
								?>
								<li>
									<div class="mhs-hist-top">
										<span class="mhs-hist-score"><?php echo esc_html( $escore . '/100 (' . (string) ( $entry['grade'] ?? '?' ) . ')' ); ?></span>
										<span class="mhs-hist-meta">
											<?php echo esc_html( wp_date( 'd/m H:i', (int) ( $entry['timestamp'] ?? 0 ) ) ); ?>
											· <?php echo esc_html( (string) ( $entry['trigger'] ?? 'manual' ) ); ?>
											· F:<?php echo esc_html( (string) $efails ); ?>
											W:<?php echo esc_html( (string) ( $ec['warn'] ?? 0 ) ); ?>
										</span>
									</div>
									<div class="mhs-hist-bar" aria-hidden="true">
										<span class="<?php echo esc_attr( $ebar ); ?>" style="width:<?php echo esc_attr( (string) $escore ); ?>%"></span>
									</div>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			</aside>
		</div>
	</div>
	<?php
}