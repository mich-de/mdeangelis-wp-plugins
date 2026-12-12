<?php
/**
 * Category 1 checks: WordPress Core, PHP, configuration, users, themes/plugins, and filesystem.
 *
 * @package MHS_Security_Audit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Run all Core & Configuration checks.
 *
 * @return array<int,array<string,mixed>>
 */
function mhs_sec_audit_run_core_checks(): array {
	return array(
		mhs_sec_audit_check_https(),
		mhs_sec_audit_check_debug_mode(),
		mhs_sec_audit_check_file_edit(),
		mhs_sec_audit_check_php_version(),
		mhs_sec_audit_check_wp_updates(),
		mhs_sec_audit_check_inactive_themes(),
		mhs_sec_audit_check_inactive_plugins(),
		mhs_sec_audit_check_admin_users_and_db(),
		mhs_sec_audit_check_wp_config_perms(),
		mhs_sec_audit_check_uploads_htaccess_file(),
		mhs_sec_audit_check_root_htaccess_file(),
	);
}

/**
 * Build a standardized check result array.
 *
 * @param array<string,mixed> $data Check result fields.
 * @return array<string,mixed>
 */
function mhs_sec_audit_result( array $data ): array {
	$defaults = array(
		'id'          => '',
		'category'    => 'core',
		'title'       => '',
		'status'      => 'info', // pass, warn, fail, skip, info.
		'severity'    => 'medium', // high, medium, low, info.
		'summary'     => '',
		'evidence'    => '',
		'target'      => '',
		'remediation' => '',
		'verify'      => '',
		'fix_id'      => '',
		'ref'         => '',
	);

	return array_merge( $defaults, $data );
}

/**
 * Check 1: HTTPS / SSL configuration.
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_https(): array {
	$home       = (string) home_url( '/' );
	$site       = (string) site_url( '/' );
	$home_https = 0 === strpos( $home, 'https://' );
	$site_https = 0 === strpos( $site, 'https://' );
	$is_ssl     = is_ssl();
	$force_adm  = defined( 'FORCE_SSL_ADMIN' ) && FORCE_SSL_ADMIN;

	$issues = array();
	if ( ! $home_https ) {
		$issues[] = 'home_url non usa https://';
	}
	if ( ! $site_https ) {
		$issues[] = 'site_url non usa https://';
	}
	if ( ! $is_ssl && ! wp_doing_cron() ) {
		$issues[] = 'la richiesta corrente non è HTTPS';
	}

	if ( empty( $issues ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'core_https',
				'category' => 'core',
				'title'    => 'HTTPS & SSL configurati',
				'status'   => 'pass',
				'severity' => 'high',
				'summary'  => 'Home URL e Site URL usano HTTPS.',
				'evidence' => sprintf(
					'home_url=%s | site_url=%s | FORCE_SSL_ADMIN=%s',
					$home,
					$site,
					$force_adm ? 'true' : 'default'
				),
				'ref'      => 'OWASP-A02',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'core_https',
			'category'    => 'core',
			'title'       => 'HTTPS & SSL configurati',
			'status'      => 'fail',
			'severity'    => 'high',
			'summary'     => 'Configurazione HTTPS incompleta: ' . implode( '; ', $issues ) . '.',
			'evidence'    => sprintf( 'home_url=%s | site_url=%s', $home, $site ),
			'remediation' => 'Imposta sia Indirizzo WordPress che Indirizzo sito su https:// e attiva FORCE_SSL_ADMIN in wp-config.php.',
			'ref'         => 'OWASP-A02',
		)
	);
}

/**
 * Check 2: Debug flags and exposed debug.log.
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_debug_mode(): array {
	$wp_debug         = defined( 'WP_DEBUG' ) && WP_DEBUG;
	$wp_debug_display = defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY;
	$php_display      = (string) ini_get( 'display_errors' );
	$php_display_on   = in_array( strtolower( $php_display ), array( '1', 'on', 'true', 'yes' ), true );
	$debug_log_path   = WP_CONTENT_DIR . '/debug.log';
	$debug_log_exists = file_exists( $debug_log_path );

	$evidence = sprintf(
		'WP_DEBUG=%s | WP_DEBUG_DISPLAY=%s | php display_errors=%s | wp-content/debug.log=%s',
		$wp_debug ? 'true' : 'false',
		$wp_debug_display ? 'true' : 'false',
		'' === $php_display ? 'Off' : $php_display,
		$debug_log_exists ? 'presente (' . size_format( (int) filesize( $debug_log_path ) ) . ')' : 'assente'
	);

	if ( ( $wp_debug && $wp_debug_display ) || $php_display_on ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'core_debug',
				'category'    => 'core',
				'title'       => 'Debug & esposizione errori PHP',
				'status'      => 'fail',
				'severity'    => 'high',
				'summary'     => 'Gli errori PHP/WordPress risultano visibili in produzione.',
				'evidence'    => $evidence,
				'remediation' => 'Imposta WP_DEBUG=false, WP_DEBUG_DISPLAY=false in wp-config.php e display_errors=Off in PHP.',
				'ref'         => 'F-20',
			)
		);
	}

	if ( $wp_debug || $debug_log_exists ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'core_debug',
				'category'    => 'core',
				'title'       => 'Debug & esposizione errori PHP',
				'status'      => 'warn',
				'severity'    => 'medium',
				'summary'     => $debug_log_exists
					? 'Esiste il file wp-content/debug.log: verifica che non sia leggibile via HTTP o rimuovilo.'
					: 'WP_DEBUG è attivo (anche se nascosto a schermo).',
				'evidence'    => $evidence,
				'remediation' => 'Disattiva WP_DEBUG in produzione e rimuovi eventuali file wp-content/debug.log residui.',
				'ref'         => 'F-20',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'       => 'core_debug',
			'category' => 'core',
			'title'    => 'Debug & esposizione errori PHP',
			'status'   => 'pass',
			'severity' => 'medium',
			'summary'  => 'Debug disabilitato e nessun debug.log presente.',
			'evidence' => $evidence,
			'ref'      => 'F-20',
		)
	);
}

/**
 * Check 3: DISALLOW_FILE_EDIT / DISALLOW_FILE_MODS.
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_file_edit(): array {
	$file_edit = defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT;
	$file_mods = defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS;

	if ( $file_edit || $file_mods ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'core_file_edit',
				'category' => 'core',
				'title'    => 'Editor file temi/plugin disabilitato',
				'status'   => 'pass',
				'severity' => 'medium',
				'summary'  => 'La modifica PHP da WP-Admin è bloccata.',
				'evidence' => sprintf(
					'DISALLOW_FILE_EDIT=%s | DISALLOW_FILE_MODS=%s',
					$file_edit ? 'true' : 'false',
					$file_mods ? 'true' : 'false'
				),
				'ref'      => 'F-20',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'core_file_edit',
			'category'    => 'core',
			'title'       => 'Editor file temi/plugin disabilitato',
			'status'      => 'warn',
			'severity'    => 'medium',
			'summary'     => 'DISALLOW_FILE_EDIT non è attivo: un account admin compromesso può modificare codice PHP da dashboard.',
			'evidence'    => 'DISALLOW_FILE_EDIT=false | DISALLOW_FILE_MODS=false',
			'remediation' => "Aggiungi define( 'DISALLOW_FILE_EDIT', true ); in wp-config.php o in un mu-plugin di hardening.",
			'ref'         => 'F-20',
		)
	);
}

/**
 * Check 4: PHP runtime version.
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_php_version(): array {
	$version = PHP_VERSION;

	if ( version_compare( $version, '8.2.0', '>=' ) ) {
		$status  = 'pass';
		$summary = sprintf( 'PHP %s è supportato e aggiornato.', $version );
	} elseif ( version_compare( $version, '8.1.0', '>=' ) ) {
		$status  = 'warn';
		$summary = sprintf( 'PHP %s è in fase di fine supporto di sicurezza: pianifica l’aggiornamento a PHP 8.3+.', $version );
	} else {
		$status  = 'fail';
		$summary = sprintf( 'PHP %s non riceve più patch di sicurezza ufficiali.', $version );
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'core_php_version',
			'category'    => 'core',
			'title'       => 'Versione PHP',
			'status'      => $status,
			'severity'    => 'fail' === $status ? 'high' : 'low',
			'summary'     => $summary,
			'evidence'    => sprintf( 'PHP %s (%s)', $version, PHP_SAPI ),
			'remediation' => 'pass' === $status ? '' : 'Aggiorna la versione PHP dal pannello Hostinger hPanel (consigliato PHP 8.3).',
			'ref'         => 'F-20',
		)
	);
}

/**
 * Check 5: Pending WordPress core, plugin, and theme updates.
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_wp_updates(): array {
	$core_updates   = get_site_transient( 'update_core' );
	$plugin_updates = get_site_transient( 'update_plugins' );
	$theme_updates  = get_site_transient( 'update_themes' );

	$core_pending = 0;
	if ( is_object( $core_updates ) && ! empty( $core_updates->updates ) && is_array( $core_updates->updates ) ) {
		foreach ( $core_updates->updates as $upd ) {
			if ( isset( $upd->response ) && 'upgrade' === $upd->response ) {
				++$core_pending;
			}
		}
	}

	$plugins_pending = ( is_object( $plugin_updates ) && ! empty( $plugin_updates->response ) && is_array( $plugin_updates->response ) )
		? array_keys( $plugin_updates->response )
		: array();

	// Exclude vendor-hardened krossbooking-wp-v6 from being flagged as urgent auto-update.
	$kross_pending = in_array( 'krossbooking-wp-v6/krossbooking-wp-v6.php', $plugins_pending, true );

	$themes_pending = ( is_object( $theme_updates ) && ! empty( $theme_updates->response ) && is_array( $theme_updates->response ) )
		? array_keys( $theme_updates->response )
		: array();

	$wp_version = get_bloginfo( 'version' );
	$evidence   = sprintf(
		'WordPress %s | Core pending=%d | Plugin pending=%d (%s) | Temi pending=%d (%s)',
		$wp_version,
		$core_pending,
		count( $plugins_pending ),
		empty( $plugins_pending ) ? 'nessuno' : implode( ', ', $plugins_pending ),
		count( $themes_pending ),
		empty( $themes_pending ) ? 'nessuno' : implode( ', ', $themes_pending )
	);

	if ( $core_pending > 0 ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'core_wp_updates',
				'category'    => 'core',
				'title'       => 'Aggiornamenti Core, Plugin & Temi',
				'status'      => 'fail',
				'severity'    => 'high',
				'summary'     => 'È disponibile un aggiornamento del core WordPress.',
				'evidence'    => $evidence,
				'remediation' => 'Esegui backup e aggiorna WordPress core da Bacheca → Aggiornamenti.',
				'ref'         => 'OWASP-A06',
			)
		);
	}

	if ( ! empty( $plugins_pending ) || ! empty( $themes_pending ) ) {
		$extra = $kross_pending ? ' (Attenzione: non sovrascrivere krossbooking-wp-v6 senza riapplicare le patch locali F-05/F-16).' : '';
		return mhs_sec_audit_result(
			array(
				'id'          => 'core_wp_updates',
				'category'    => 'core',
				'title'       => 'Aggiornamenti Core, Plugin & Temi',
				'status'      => 'warn',
				'severity'    => 'medium',
				'summary'     => sprintf(
					'Aggiornamenti disponibili: %d plugin, %d temi.%s',
					count( $plugins_pending ),
					count( $themes_pending ),
					$extra
				),
				'evidence'    => $evidence,
				'remediation' => 'Verifica i changelog e aggiorna plugin/temi pendenti da Bacheca → Aggiornamenti.',
				'ref'         => 'OWASP-A06',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'       => 'core_wp_updates',
			'category' => 'core',
			'title'    => 'Aggiornamenti Core, Plugin & Temi',
			'status'   => 'pass',
			'severity' => 'medium',
			'summary'  => sprintf( 'WordPress %s, plugin e temi risultano aggiornati.', $wp_version ),
			'evidence' => $evidence,
			'ref'      => 'OWASP-A06',
		)
	);
}

/**
 * Check 6: Inactive themes (highlights leftover `ipsum` theme from F-15).
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_inactive_themes(): array {
	$all_themes   = wp_get_themes();
	$active_theme = wp_get_theme();
	$keep_slugs   = array_filter(
		array(
			$active_theme->get_stylesheet(),
			$active_theme->get_template(),
		)
	);

	$inactive     = array();
	$has_ipsum    = false;

	foreach ( $all_themes as $slug => $theme ) {
		if ( in_array( $slug, $keep_slugs, true ) ) {
			continue;
		}
		$inactive[] = $slug . ' (' . $theme->get( 'Version' ) . ')';
		if ( 'ipsum' === $slug ) {
			$has_ipsum = true;
		}
	}

	if ( $has_ipsum ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'core_inactive_themes',
				'category'    => 'core',
				'title'       => 'Temi inattivi & pulizia (F-15)',
				'status'      => 'warn',
				'severity'    => 'low',
				'summary'     => 'Il tema inattivo `ipsum` è ancora installato sul server.',
				'evidence'    => 'Attivo: ' . implode( ', ', $keep_slugs ) . ' | Inattivi: ' . implode( ', ', $inactive ),
				'remediation' => 'Elimina il tema inattivo `ipsum` per ridurre la superficie di attacco.',
				'fix_id'      => 'delete_inactive_ipsum',
				'ref'         => 'F-15',
			)
		);
	}

	if ( count( $inactive ) > 1 ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'core_inactive_themes',
				'category'    => 'core',
				'title'       => 'Temi inattivi & pulizia (F-15)',
				'status'      => 'warn',
				'severity'    => 'low',
				'summary'     => sprintf( 'Sono presenti %d temi inattivi.', count( $inactive ) ),
				'evidence'    => 'Attivo: ' . implode( ', ', $keep_slugs ) . ' | Inattivi: ' . implode( ', ', $inactive ),
				'remediation' => 'Rimuovi i temi non usati da Aspetto → Temi (al massimo mantieni un solo tema di fallback recente).',
				'ref'         => 'F-15',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'       => 'core_inactive_themes',
			'category' => 'core',
			'title'    => 'Temi inattivi & pulizia (F-15)',
			'status'   => 'pass',
			'severity' => 'low',
			'summary'  => empty( $inactive )
				? 'Nessun tema inattivo superfluo presente.'
				: 'Presente un solo tema di fallback (' . $inactive[0] . ').',
			'evidence' => 'Attivo: ' . implode( ', ', $keep_slugs ) . ' | Inattivi: ' . ( empty( $inactive ) ? 'nessuno' : implode( ', ', $inactive ) ),
			'ref'      => 'F-15',
		)
	);
}

/**
 * Check 7: Inactive plugins.
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_inactive_plugins(): array {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	$all      = get_plugins();
	$active   = (array) get_option( 'active_plugins', array() );
	$inactive = array();

	foreach ( $all as $file => $meta ) {
		if ( ! in_array( $file, $active, true ) ) {
			$inactive[] = (string) ( $meta['Name'] ?? $file ) . ' (' . $file . ')';
		}
	}

	if ( ! empty( $inactive ) ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'core_inactive_plugins',
				'category'    => 'core',
				'title'       => 'Plugin inattivi',
				'status'      => 'warn',
				'severity'    => 'low',
				'summary'     => sprintf( 'Trovati %d plugin installati ma disattivati.', count( $inactive ) ),
				'evidence'    => implode( ' | ', $inactive ),
				'remediation' => 'Elimina i plugin che non servono più: anche se disattivati, i file PHP restano sul server.',
				'ref'         => 'OWASP-A05',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'       => 'core_inactive_plugins',
			'category' => 'core',
			'title'    => 'Plugin inattivi',
			'status'   => 'pass',
			'severity' => 'low',
			'summary'  => sprintf( 'Tutti i %d plugin installati sono attivi.', count( $all ) ),
			'evidence' => sprintf( 'Attivi: %d | Inattivi: 0', count( $active ) ),
			'ref'      => 'OWASP-A05',
		)
	);
}

/**
 * Check 8: Admin users hygiene, Application Passwords, and DB prefix.
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_admin_users_and_db(): array {
	global $wpdb;

	$admins       = get_users(
		array(
			'role'   => 'administrator',
			'fields' => array( 'ID', 'user_login' ),
		)
	);
	$weak_names   = array( 'admin', 'administrator', 'root', 'test', 'user', 'wordpress' );
	$found_weak   = array();
	$admin_count  = count( $admins );

	foreach ( $admins as $adm ) {
		$login = strtolower( (string) $adm->user_login );
		if ( in_array( $login, $weak_names, true ) ) {
			$found_weak[] = $adm->user_login;
		}
	}

	$app_pw_enabled = function_exists( 'wp_is_application_passwords_available' )
		? (bool) wp_is_application_passwords_available()
		: false;

	$default_prefix = ( 'wp_' === $wpdb->prefix );
	$evidence       = sprintf(
		'Admin=%d | Username deboli=%s | Application Passwords=%s | Prefisso DB=%s',
		$admin_count,
		empty( $found_weak ) ? 'nessuno' : implode( ', ', $found_weak ),
		$app_pw_enabled ? 'attive' : 'disabilitate',
		$default_prefix ? 'wp_ (default)' : 'personalizzato'
	);

	if ( ! empty( $found_weak ) ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'core_admin_users',
				'category'    => 'core',
				'title'       => 'Account amministratore & Application Passwords',
				'status'      => 'warn',
				'severity'    => 'medium',
				'summary'     => 'Presente uno username amministratore facilmente indovinabile (' . implode( ', ', $found_weak ) . ').',
				'evidence'    => $evidence,
				'remediation' => 'Crea un nuovo account amministratore con username non ovvio, trasferisci i contenuti e rimuovi il vecchio utente.',
				'ref'         => 'OWASP-A07',
			)
		);
	}

	if ( $app_pw_enabled ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'core_admin_users',
				'category'    => 'core',
				'title'       => 'Account amministratore & Application Passwords',
				'status'      => 'warn',
				'severity'    => 'low',
				'summary'     => 'Le Application Passwords di WordPress risultano abilitate.',
				'evidence'    => $evidence,
				'remediation' => 'Se non usi client REST autenticati, mantieni il filtro wp_is_application_passwords_available su __return_false.',
				'ref'         => 'OWASP-A07',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'       => 'core_admin_users',
			'category' => 'core',
			'title'    => 'Account amministratore & Application Passwords',
			'status'   => 'pass',
			'severity' => 'medium',
			'summary'  => sprintf( '%d amministratore/i con username non standard; Application Passwords disabilitate.', $admin_count ),
			'evidence' => $evidence,
			'ref'      => 'OWASP-A07',
		)
	);
}

/**
 * Check 9: wp-config.php filesystem permissions.
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_wp_config_perms(): array {
	$candidates = array(
		ABSPATH . 'wp-config.php',
		dirname( ABSPATH ) . '/wp-config.php',
	);
	$found_path = '';
	foreach ( $candidates as $path ) {
		if ( file_exists( $path ) ) {
			$found_path = $path;
			break;
		}
	}

	if ( '' === $found_path ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'core_wp_config_perms',
				'category' => 'core',
				'title'    => 'Permessi file wp-config.php',
				'status'   => 'skip',
				'severity' => 'medium',
				'summary'  => 'Impossibile individuare wp-config.php sul filesystem.',
				'evidence' => 'Nessun percorso standard trovato.',
				'ref'      => 'F-19',
			)
		);
	}

	if ( DIRECTORY_SEPARATOR === '\\' ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'core_wp_config_perms',
				'category' => 'core',
				'title'    => 'Permessi file wp-config.php',
				'status'   => 'skip',
				'severity' => 'medium',
				'summary'  => 'Permessi POSIX non significativi su Windows: la verifica dei permessi viene saltata.',
				'evidence' => 'Sistema operativo Windows (DIRECTORY_SEPARATOR=\\) | Percorso: ' . $found_path,
				'ref'      => 'F-19',
			)
		);
	}

	$perms_raw = fileperms( $found_path );
	if ( false === $perms_raw ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'core_wp_config_perms',
				'category' => 'core',
				'title'    => 'Permessi file wp-config.php',
				'status'   => 'skip',
				'severity' => 'medium',
				'summary'  => 'Impossibile leggere i permessi del file wp-config.php.',
				'evidence' => 'fileperms() non ha restituito un valore per ' . $found_path,
				'ref'      => 'F-19',
			)
		);
	}

	$perms    = $perms_raw & 0777;
	$mode     = sprintf( '%04o', $perms );
	$evidence = sprintf(
		'Percorso: %s | Permessi: %s | Dimensione: %d byte',
		$found_path,
		$mode,
		(int) filesize( $found_path )
	);

	if ( 0 !== ( $perms & 0x0004 ) ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'core_wp_config_perms',
				'category'    => 'core',
				'title'       => 'Permessi file wp-config.php',
				'status'      => 'fail',
				'severity'    => 'medium',
				'summary'     => sprintf( 'wp-config.php è leggibile da altri utenti del server (permessi %s).', $mode ),
				'evidence'    => $evidence,
				'remediation' => 'Applica il fix 1-click che imposta i permessi di wp-config.php a 0640: il file contiene le credenziali del database e non deve essere leggibile da terzi.',
				'verify'      => 'wp-config.php deve risultare 0640 (-rw-r-----) e il sito deve continuare a rispondere 200',
				'fix_id'      => 'chmod_wp_config_0640',
				'ref'         => 'F-19',
			)
		);
	}

	if ( in_array( $perms, array( 0600, 0640, 0400 ), true ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'core_wp_config_perms',
				'category' => 'core',
				'title'    => 'Permessi file wp-config.php',
				'status'   => 'pass',
				'severity' => 'medium',
				'summary'  => sprintf( 'wp-config.php ha permessi corretti (%s).', $mode ),
				'evidence' => $evidence,
				'ref'      => 'F-19',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'core_wp_config_perms',
			'category'    => 'core',
			'title'       => 'Permessi file wp-config.php',
			'status'      => 'warn',
			'severity'    => 'medium',
			'summary'     => sprintf( 'wp-config.php ha permessi non standard (%s): meglio restringere a 0640.', $mode ),
			'evidence'    => $evidence,
			'remediation' => 'Applica il fix 1-click che imposta wp-config.php a 0640, così il file resta leggibile dal solo proprietario e dal gruppo del web server.',
			'verify'      => 'wp-config.php deve risultare 0640 (-rw-r-----) e il sito deve continuare a rispondere 200',
			'fix_id'      => 'chmod_wp_config_0640',
			'ref'         => 'F-19',
		)
	);
}

/**
 * Check 10: .htaccess in uploads blocking script execution.
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_uploads_htaccess_file(): array {
	$path     = WP_CONTENT_DIR . '/uploads/.htaccess';
	$title    = 'Esecuzione script bloccata in uploads (F-19)';
	$exists   = file_exists( $path );
	$evidence = sprintf(
		'Percorso: %s | Dimensione: %d byte',
		$path,
		$exists ? (int) filesize( $path ) : 0
	);

	if ( ! $exists ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'core_uploads_htaccess',
				'category'    => 'core',
				'title'       => $title,
				'status'      => 'fail',
				'severity'    => 'medium',
				'summary'     => 'Manca il file .htaccess in uploads: un file PHP caricato nella cartella potrebbe essere eseguito.',
				'evidence'    => $evidence,
				'remediation' => 'Applica il fix 1-click che crea wp-content/uploads/.htaccess e blocca l’esecuzione di PHP e degli altri script nella cartella dei media.',
				'verify'      => 'Il file wp-content/uploads/.htaccess deve esistere e una richiesta a un eventuale .php in uploads deve restituire 403',
				'fix_id'      => 'write_uploads_htaccess',
				'ref'         => 'F-19',
			)
		);
	}

	$body      = strtolower( (string) file_get_contents( $path ) );
	$has_php   = false !== strpos( $body, 'php' );
	$has_block = false !== strpos( $body, '<filesmatch' )
		|| false !== strpos( $body, 'php_flag engine off' )
		|| false !== strpos( $body, 'removehandler' )
		|| false !== strpos( $body, 'deny from all' );

	if ( $has_php && $has_block ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'core_uploads_htaccess',
				'category' => 'core',
				'title'    => $title,
				'status'   => 'pass',
				'severity' => 'medium',
				'summary'  => 'Il file .htaccess in uploads blocca l’esecuzione di PHP e script.',
				'evidence' => $evidence,
				'ref'      => 'F-19',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'core_uploads_htaccess',
			'category'    => 'core',
			'title'       => $title,
			'status'      => 'warn',
			'severity'    => 'medium',
			'summary'     => 'Il file .htaccess in uploads esiste ma non blocca in modo esplicito l’esecuzione di PHP e script.',
			'evidence'    => $evidence,
			'remediation' => 'Applica il fix 1-click che riscrive wp-content/uploads/.htaccess con un blocco <FilesMatch> per i file eseguibili; verifica poi che le immagini continuino a caricarsi.',
			'verify'      => 'Il file wp-content/uploads/.htaccess deve contenere il blocco <FilesMatch> con SetHandler none e una richiesta a un eventuale .php in uploads deve restituire 403',
			'fix_id'      => 'write_uploads_htaccess',
			'ref'         => 'F-19',
		)
	);
}

/**
 * Check 11: root .htaccess hardening block.
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_root_htaccess_file(): array {
	$path     = ABSPATH . '.htaccess';
	$title    = 'Hardening .htaccess root (F-19)';
	$marker   = '# BEGIN MHS security';
	$exists   = file_exists( $path );
	$evidence = sprintf(
		'Percorso: %s | Dimensione: %d byte',
		$path,
		$exists ? (int) filesize( $path ) : 0
	);

	if ( ! $exists ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'core_root_htaccess',
				'category'    => 'core',
				'title'       => $title,
				'status'      => 'fail',
				'severity'    => 'medium',
				'summary'     => 'Manca il file .htaccess nella root del sito.',
				'evidence'    => $evidence,
				'remediation' => 'Applica il fix 1-click che aggiorna il .htaccess root con il blocco di hardening MHS (directory listing, xmlrpc.php e wp-config.php protetti).',
				'verify'      => 'Il file .htaccess nella root deve contenere il blocco # BEGIN MHS security e il sito deve continuare a rispondere 200',
				'fix_id'      => 'update_root_htaccess',
				'ref'         => 'F-19',
			)
		);
	}

	$body       = (string) file_get_contents( $path );
	$has_marker = false !== strpos( $body, $marker );
	$rules      = array();
	foreach ( array( 'Options -Indexes', 'xmlrpc.php', 'wp-config.php' ) as $rule ) {
		if ( false !== strpos( $body, $rule ) ) {
			$rules[] = $rule;
		}
	}

	$evidence .= ' | Blocco MHS: ' . ( $has_marker ? 'presente' : 'assente' )
		. ' | Regole trovate: ' . ( empty( $rules ) ? 'nessuna' : implode( ', ', $rules ) );

	if ( $has_marker && ! empty( $rules ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'core_root_htaccess',
				'category' => 'core',
				'title'    => $title,
				'status'   => 'pass',
				'severity' => 'medium',
				'summary'  => 'Il .htaccess root contiene il blocco di hardening MHS con le regole attese.',
				'evidence' => $evidence,
				'ref'      => 'F-19',
			)
		);
	}

	if ( $has_marker ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'core_root_htaccess',
				'category'    => 'core',
				'title'       => $title,
				'status'      => 'warn',
				'severity'    => 'medium',
				'summary'     => 'Il blocco MHS è presente nel .htaccess root ma le regole risultano incomplete.',
				'evidence'    => $evidence,
				'remediation' => 'Applica il fix 1-click che riscrive il blocco # BEGIN MHS security del .htaccess root: servono Options -Indexes e la protezione di xmlrpc.php e wp-config.php.',
				'verify'      => 'Il blocco # BEGIN MHS security deve contenere Options -Indexes, xmlrpc.php e wp-config.php, con il sito ancora raggiungibile',
				'fix_id'      => 'update_root_htaccess',
				'ref'         => 'F-19',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'core_root_htaccess',
			'category'    => 'core',
			'title'       => $title,
			'status'      => 'warn',
			'severity'    => 'medium',
			'summary'     => 'Il .htaccess root non contiene il blocco di hardening MHS.',
			'evidence'    => $evidence,
			'remediation' => 'Applica il fix 1-click che aggiorna il .htaccess root aggiungendo il blocco # BEGIN MHS security con le regole di hardening.',
			'verify'      => 'Il file .htaccess nella root deve contenere il blocco # BEGIN MHS security e il sito deve continuare a rispondere 200',
			'fix_id'      => 'update_root_htaccess',
			'ref'         => 'F-19',
		)
	);
}
