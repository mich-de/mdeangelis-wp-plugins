<?php
/**
 * TLS / SSL Certificate, CA/Browser Forum (200/100/47-day), NIST SP 800-52 / PQC,
 * Filesystem Permissions, Uploads PHP Guard, Salts/DB Prefix, Live Endpoints & Updater checks.
 *
 * Added in mdeangelis-security-audit 1.3.0.
 *
 * @package MHS_Security_Audit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Inspect the live TLS certificate and negotiated protocol for the site host.
 *
 * @return array<string, mixed>
 */
function mhs_sec_audit_inspect_tls(): array {
	static $cache = null;
	if ( is_array( $cache ) ) {
		return $cache;
	}

	$host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
	$port = (int) ( wp_parse_url( home_url( '/' ), PHP_URL_PORT ) ?: 443 );

	if ( '' === $host || ! function_exists( 'stream_socket_client' ) || ! function_exists( 'openssl_x509_parse' ) ) {
		$cache = array( 'ok' => false, 'error' => 'OpenSSL / stream_socket_client non disponibile.' );
		return $cache;
	}

	$ctx = stream_context_create(
		array(
			'ssl' => array(
				'capture_peer_cert'       => true,
				'capture_peer_cert_chain' => true,
				'verify_peer'             => true,
				'verify_peer_name'        => true,
				'SNI_enabled'             => true,
				'peer_name'               => $host,
			),
		)
	);

	$errno  = 0;
	$errstr = '';
	$stream = @stream_socket_client( // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		'ssl://' . $host . ':' . $port,
		$errno,
		$errstr,
		6,
		STREAM_CLIENT_CONNECT,
		$ctx
	);

	if ( ! is_resource( $stream ) ) {
		$cache = array(
			'ok'    => false,
			'host'  => $host,
			'error' => sprintf( 'Connessione TLS fallita (%d: %s)', $errno, $errstr ),
		);
		return $cache;
	}

	$params = stream_context_get_params( $stream );
	$meta   = stream_get_meta_data( $stream );
	$crypto = isset( $meta['crypto'] ) && is_array( $meta['crypto'] ) ? $meta['crypto'] : array();
	fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

	$cert_res = $params['options']['ssl']['peer_certificate'] ?? null;
	$chain    = $params['options']['ssl']['peer_certificate_chain'] ?? array();
	$parsed   = $cert_res ? openssl_x509_parse( $cert_res ) : false;

	if ( ! is_array( $parsed ) ) {
		$cache = array( 'ok' => false, 'host' => $host, 'error' => 'Impossibile leggere il certificato X.509.' );
		return $cache;
	}

	$pub      = $cert_res ? openssl_pkey_get_public( $cert_res ) : false;
	$pub_info = $pub ? openssl_pkey_get_details( $pub ) : array();
	$key_type = 'unknown';
	$key_bits = (int) ( $pub_info['bits'] ?? 0 );
	if ( defined( 'OPENSSL_KEYTYPE_RSA' ) && ( $pub_info['type'] ?? -1 ) === OPENSSL_KEYTYPE_RSA ) {
		$key_type = 'RSA';
	} elseif ( defined( 'OPENSSL_KEYTYPE_EC' ) && ( $pub_info['type'] ?? -1 ) === OPENSSL_KEYTYPE_EC ) {
		$key_type = 'ECDSA';
	}

	$valid_from = (int) ( $parsed['validFrom_time_t'] ?? 0 );
	$valid_to   = (int) ( $parsed['validTo_time_t'] ?? 0 );
	$now        = time();

	$cache = array(
		'ok'            => true,
		'host'          => $host,
		'issuer'        => (string) ( $parsed['issuer']['O'] ?? $parsed['issuer']['CN'] ?? 'Sconosciuto' ),
		'subject_cn'    => (string) ( $parsed['subject']['CN'] ?? '' ),
		'san'           => (string) ( $parsed['extensions']['subjectAltName'] ?? '' ),
		'valid_from'    => $valid_from,
		'valid_to'      => $valid_to,
		'days_left'     => $valid_to > 0 ? (int) floor( ( $valid_to - $now ) / DAY_IN_SECONDS ) : -1,
		'lifetime_days' => ( $valid_from > 0 && $valid_to > $valid_from ) ? (int) round( ( $valid_to - $valid_from ) / DAY_IN_SECONDS ) : 0,
		'sig_alg'       => (string) ( $parsed['signatureTypeSN'] ?? $parsed['signatureTypeLN'] ?? '' ),
		'key_type'      => $key_type,
		'key_bits'      => $key_bits,
		'chain_count'   => is_array( $chain ) ? count( $chain ) : 0,
		'protocol'      => (string) ( $crypto['protocol'] ?? '' ),
		'cipher'        => (string) ( $crypto['cipher_name'] ?? '' ),
	);

	return $cache;
}

/**
 * Run all v1.3.0 TLS/NIST, permissions, uploads, salts, endpoint & updater checks.
 *
 * @return array<int, array<string, mixed>>
 */
function mhs_sec_audit_run_tls_and_hardening_checks(): array {
	$checks = array();
	$tls    = mhs_sec_audit_inspect_tls();

	// 1. Live SSL/TLS Certificate validity, SAN & chain.
	if ( empty( $tls['ok'] ) ) {
		$checks[] = mhs_sec_audit_result(
			array(
				'id'          => 'tls_cert_validity',
				'category'    => 'tls',
				'title'       => 'Certificato SSL/TLS live (scadenza, SAN e catena)',
				'status'      => 'fail',
				'severity'    => 'high',
				'summary'     => (string) ( $tls['error'] ?? 'Verifica TLS fallita.' ),
				'evidence'    => 'Impossibile completare la verifica del certificato HTTPS dal server.',
				'remediation' => 'Verifica la configurazione SSL su Hostinger / Cloudflare e che il certificato copra il dominio principale.',
				'ref'         => 'TLS-01',
			)
		);
	} else {
		$days   = (int) $tls['days_left'];
		$status = 'pass';
		$sev    = 'info';
		if ( $days < 14 ) {
			$status = 'fail';
			$sev    = 'high';
		} elseif ( $days < 30 ) {
			$status = 'warn';
			$sev    = 'medium';
		}

		$checks[] = mhs_sec_audit_result(
			array(
				'id'          => 'tls_cert_validity',
				'category'    => 'tls',
				'title'       => 'Certificato SSL/TLS live (scadenza, SAN e catena)',
				'status'      => $status,
				'severity'    => $sev,
				'summary'     => sprintf(
					'Emesso da %s · scade tra %d giorni (%s) · catena: %d cert.',
					$tls['issuer'],
					$days,
					gmdate( 'Y-m-d', (int) $tls['valid_to'] ),
					(int) $tls['chain_count']
				),
				'evidence'    => sprintf( 'Host: %s | CN: %s | SAN: %s', $tls['host'], $tls['subject_cn'], $tls['san'] ),
				'remediation' => $days < 30 ? 'Rinnova subito il certificato SSL e verifica il rinnovo automatico ACME/Let’s Encrypt.' : '',
				'ref'         => 'TLS-01',
			)
		);

		// 2. CA/Browser Forum SC-081v3 progressive lifetime compliance (200 -> 100 -> 47 days).
		$life = (int) $tls['lifetime_days'];
		$now  = time();
		if ( $now >= strtotime( '2029-03-15' ) ) {
			$max_allowed = 47;
			$phase       = 'Fase 2029 (max 47 giorni)';
		} elseif ( $now >= strtotime( '2027-03-15' ) ) {
			$max_allowed = 100;
			$phase       = 'Fase 2027 (max 100 giorni)';
		} else {
			$max_allowed = 200;
			$phase       = 'Fase 2026 (max 200 giorni)';
		}

		$life_status = 'pass';
		$life_sev    = 'info';
		$life_fix    = '';
		if ( $life > $max_allowed ) {
			$life_status = 'warn';
			$life_sev    = 'medium';
			$life_fix    = 'Passa a certificati brevi con rinnovo automatico ACME (≤ 90 giorni, pronto per il limite di 47 giorni del 2029).';
		} elseif ( $life > 100 ) {
			$life_status = 'warn';
			$life_sev    = 'low';
			$life_fix    = 'Dal 15 marzo 2027 il limite scende a 100 giorni (47 giorni dal 2029): verifica che il rinnovo ACME sia automatico.';
		}

		$checks[] = mhs_sec_audit_result(
			array(
				'id'          => 'tls_cert_lifetime_cabf',
				'category'    => 'tls',
				'title'       => 'Durata certificato SSL (CA/Browser Forum 200→100→47 gg)',
				'status'      => $life_status,
				'severity'    => $life_sev,
				'summary'     => sprintf( 'Durata certificato: %d giorni (%s · soglia attuale ≤ %d gg).', $life, $phase, $max_allowed ),
				'evidence'    => 'Roadmap CA/Browser Forum SC-081v3: 200 gg (mar 2026) → 100 gg (mar 2027) → 47 gg (mar 2029). Certificati ≤ 90 gg con ACME automatico sono già pronti.',
				'remediation' => $life_fix,
				'ref'         => 'TLS-02',
			)
		);

		// 3. NIST SP 800-52 Rev. 2 / SP 800-131A / Post-Quantum readiness.
		$proto    = (string) $tls['protocol'];
		$key_type = (string) $tls['key_type'];
		$key_bits = (int) $tls['key_bits'];
		$sig_alg  = (string) $tls['sig_alg'];
		$is_tls13 = false !== stripos( $proto, '1.3' );
		$weak_sig = false !== stripos( $sig_alg, 'sha1' ) || false !== stripos( $sig_alg, 'md5' );
		$weak_key = ( 'RSA' === $key_type && $key_bits < 2048 ) || ( 'ECDSA' === $key_type && $key_bits < 256 );

		$nist_status = 'pass';
		$nist_sev    = 'info';
		$nist_fix    = '';
		if ( $weak_sig || $weak_key ) {
			$nist_status = 'fail';
			$nist_sev    = 'high';
			$nist_fix    = 'Rigenera il certificato con firma SHA-256/384 e chiave ECDSA P-256/P-384 o RSA ≥ 2048 bit.';
		} elseif ( ! $is_tls13 ) {
			$nist_status = 'warn';
			$nist_sev    = 'low';
			$nist_fix    = 'Abilita TLS 1.3 sul server/CDN (Hostinger/Cloudflare) secondo NIST SP 800-52 Rev. 2.';
		}

		$checks[] = mhs_sec_audit_result(
			array(
				'id'          => 'tls_protocol_nist',
				'category'    => 'tls',
				'title'       => 'Crittografia TLS & NIST (TLS 1.3, chiavi e PQC readiness)',
				'status'      => $nist_status,
				'severity'    => $nist_sev,
				'summary'     => sprintf(
					'Protocollo: %s · Chiave: %s %d-bit · Firma: %s · Cipher: %s',
					'' !== $proto ? $proto : 'TLS',
					$key_type,
					$key_bits,
					'' !== $sig_alg ? $sig_alg : 'n/d',
					(string) $tls['cipher']
				),
				'evidence'    => 'Conformità NIST SP 800-52 Rev. 2 / SP 800-131A (TLS 1.2/1.3, no SHA-1, ECDSA ≥ 256 o RSA ≥ 2048). Transizione NIST PQC (FIPS 203/204/205) 2030–2035.',
				'remediation' => $nist_fix,
				'ref'         => 'TLS-03',
			)
		);
	}

	// 4. Full filesystem permissions audit (.htaccess, wp-content, uploads, plugins, themes).
	$paths_to_check = array(
		'.htaccess'          => array( 'path' => ABSPATH . '.htaccess', 'max' => 0644 ),
		'wp-content/'        => array( 'path' => WP_CONTENT_DIR, 'max' => 0755 ),
		'wp-content/uploads' => array( 'path' => WP_CONTENT_DIR . '/uploads', 'max' => 0755 ),
		'wp-content/plugins' => array( 'path' => WP_PLUGIN_DIR, 'max' => 0755 ),
		'wp-content/themes'  => array( 'path' => get_theme_root(), 'max' => 0755 ),
	);

	$bad_perms = array();
	$perm_log  = array();
	foreach ( $paths_to_check as $label => $cfg ) {
		if ( ! file_exists( $cfg['path'] ) ) {
			continue;
		}
		$perms = @fileperms( $cfg['path'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $perms ) {
			continue;
		}
		$mode       = $perms & 0777;
		$perm_log[] = sprintf( '%s (%04o)', $label, $mode );
		if ( ( $mode & 0002 ) !== 0 || $mode > $cfg['max'] ) {
			$bad_perms[] = sprintf( '%s è %04o (atteso ≤ %04o)', $label, $mode, $cfg['max'] );
		}
	}

	$checks[] = mhs_sec_audit_result(
		array(
			'id'          => 'core_filesystem_perms',
			'category'    => 'core',
			'title'       => 'Permessi file e cartelle (.htaccess, wp-content, uploads, plugin, temi)',
			'status'      => empty( $bad_perms ) ? 'pass' : 'fail',
			'severity'    => empty( $bad_perms ) ? 'info' : 'high',
			'summary'     => empty( $bad_perms )
				? 'Tutti i permessi controllati sono corretti (nessun file o cartella scrivibile da tutti).'
				: 'Permessi troppo aperti: ' . implode( '; ', $bad_perms ),
			'evidence'    => implode( ' · ', $perm_log ),
			'remediation' => empty( $bad_perms ) ? '' : 'Imposta 0755 sulle cartelle e 0644 su .htaccess (mai 0777 o 0666).',
			'ref'         => 'FS-01',
		)
	);

	// 5. Suspicious PHP files inside wp-content/uploads/.
	$upload_dir     = wp_get_upload_dir();
	$uploads_base   = isset( $upload_dir['basedir'] ) ? (string) $upload_dir['basedir'] : ( WP_CONTENT_DIR . '/uploads' );
	$php_in_uploads = array();
	if ( is_dir( $uploads_base ) && class_exists( 'RecursiveDirectoryIterator' ) ) {
		try {
			$it = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $uploads_base, FilesystemIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::SELF_FIRST
			);
			$it->setMaxDepth( 3 );
			$scanned = 0;
			foreach ( $it as $file ) {
				if ( ++$scanned > 2000 ) {
					break;
				}
				if ( $file->isFile() ) {
					$ext = strtolower( pathinfo( $file->getFilename(), PATHINFO_EXTENSION ) );
					if ( in_array( $ext, array( 'php', 'phtml', 'phar', 'php5', 'php7' ), true ) ) {
						$php_in_uploads[] = str_replace( $uploads_base, 'uploads', $file->getPathname() );
						if ( count( $php_in_uploads ) >= 10 ) {
							break;
						}
					}
				}
			}
		} catch ( Exception $e ) {
			// Ignore unreadable subdirs.
		}
	}

	$checks[] = mhs_sec_audit_result(
		array(
			'id'          => 'core_uploads_php_guard',
			'category'    => 'core',
			'title'       => 'File PHP eseguibili dentro wp-content/uploads/',
			'status'      => empty( $php_in_uploads ) ? 'pass' : 'fail',
			'severity'    => empty( $php_in_uploads ) ? 'info' : 'high',
			'summary'     => empty( $php_in_uploads )
				? 'Nessun file .php/.phtml/.phar trovato in wp-content/uploads/.'
				: sprintf( 'Trovati %d file PHP sospetti in uploads/: %s', count( $php_in_uploads ), implode( ', ', $php_in_uploads ) ),
			'evidence'    => 'Scansione ricorsiva (profondità 3) in ' . basename( $uploads_base ) . '/.',
			'remediation' => empty( $php_in_uploads ) ? '' : 'Ispeziona e rimuovi immediatamente i file PHP da uploads/ e blocca l’esecuzione PHP via uploads/.htaccess.',
			'ref'         => 'FS-02',
		)
	);

	// 6. WordPress Security Salts & Database Prefix.
	global $wpdb;
	$salt_names = array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' );
	$weak_salts = array();
	$seen_salts = array();
	foreach ( $salt_names as $const ) {
		$val = defined( $const ) ? (string) constant( $const ) : '';
		if ( '' === $val || strlen( $val ) < 32 || false !== stripos( $val, 'put your unique phrase here' ) || isset( $seen_salts[ $val ] ) ) {
			$weak_salts[] = $const;
		} else {
			$seen_salts[ $val ] = true;
		}
	}

	$prefix_default = isset( $wpdb->prefix ) && 'wp_' === $wpdb->prefix;
	$salt_status    = 'pass';
	$salt_sev       = 'info';
	if ( ! empty( $weak_salts ) ) {
		$salt_status = 'fail';
		$salt_sev    = 'high';
	} elseif ( $prefix_default ) {
		$salt_status = 'warn';
		$salt_sev    = 'low';
	}

	$checks[] = mhs_sec_audit_result(
		array(
			'id'          => 'core_salts_and_db_prefix',
			'category'    => 'core',
			'title'       => 'Chiavi/Salt wp-config.php e prefisso tabelle DB',
			'status'      => $salt_status,
			'severity'    => $salt_sev,
			'summary'     => ! empty( $weak_salts )
				? 'Salt mancanti o deboli: ' . implode( ', ', $weak_salts )
				: ( $prefix_default ? 'Tutte le 8 chiavi Salt sono robuste; prefisso DB ancora "wp_".' : 'Tutte le 8 chiavi Salt sono robuste e il prefisso DB è personalizzato.' ),
			'evidence'    => sprintf( 'Prefisso tabelle: %s | Salt valide: %d/8', isset( $wpdb->prefix ) ? $wpdb->prefix : 'n/d', 8 - count( $weak_salts ) ),
			'remediation' => ! empty( $weak_salts ) ? 'Rigenera le 8 chiavi da https://api.wordpress.org/secret-key/1.1/salt/ in wp-config.php.' : '',
			'ref'         => 'CORE-10',
		)
	);

	// 7. Live HTTP hardening check: XML-RPC & REST users enumeration.
	$issues = array();
	$xmlrpc = wp_remote_post(
		home_url( '/xmlrpc.php' ),
		array(
			'timeout'   => 5,
			'sslverify' => false,
			'body'      => '<?xml version="1.0"?><methodCall><methodName>system.listMethods</methodName></methodCall>',
		)
	);
	if ( ! is_wp_error( $xmlrpc ) ) {
		$code = (int) wp_remote_retrieve_response_code( $xmlrpc );
		$body = (string) wp_remote_retrieve_body( $xmlrpc );
		if ( 200 === $code && false !== strpos( $body, 'methodResponse' ) && false === strpos( $body, 'faultCode' ) ) {
			$issues[] = 'xmlrpc.php accetta chiamate attive (HTTP 200)';
		}
	}

	$users_rest = wp_remote_get(
		home_url( '/wp-json/wp/v2/users' ),
		array(
			'timeout'   => 5,
			'sslverify' => false,
		)
	);
	if ( ! is_wp_error( $users_rest ) && 200 === (int) wp_remote_retrieve_response_code( $users_rest ) ) {
		$decoded = json_decode( (string) wp_remote_retrieve_body( $users_rest ), true );
		if ( is_array( $decoded ) && ! empty( $decoded ) ) {
			$issues[] = sprintf( '/wp-json/wp/v2/users espone %d utenti pubblicamente', count( $decoded ) );
		}
	}

	$checks[] = mhs_sec_audit_result(
		array(
			'id'          => 'http_endpoints_hardening',
			'category'    => 'http',
			'title'       => 'Hardening endpoint sensibili (XML-RPC e REST users)',
			'status'      => empty( $issues ) ? 'pass' : 'warn',
			'severity'    => empty( $issues ) ? 'info' : 'medium',
			'summary'     => empty( $issues )
				? 'XML-RPC bloccato e lista utenti REST non esposta pubblicamente.'
				: implode( ' · ', $issues ),
			'evidence'    => 'Probe HTTP non autenticato su /xmlrpc.php e /wp-json/wp/v2/users.',
			'remediation' => empty( $issues ) ? '' : 'Blocca xmlrpc.php via .htaccess/tema e limita /wp-json/wp/v2/users agli utenti autenticati.',
			'ref'         => 'HTTP-07',
		)
	);

	// 8. WP-Cron health & GitHub Auto-Updater readiness.
	$crons   = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
	$overdue = 0;
	$cutoff  = time() - DAY_IN_SECONDS;
	if ( is_array( $crons ) ) {
		foreach ( $crons as $ts => $hooks ) {
			if ( (int) $ts < $cutoff ) {
				$overdue += is_array( $hooks ) ? count( $hooks ) : 1;
			}
		}
	}

	$gh_active = function_exists( 'mdeangelis_github_updater_registry' ) ? count( mdeangelis_github_updater_registry() ) : 0;
	$checks[]  = mhs_sec_audit_result(
		array(
			'id'          => 'core_cron_and_updater',
			'category'    => 'core',
			'title'       => 'Stato WP-Cron e auto-aggiornamento GitHub mdeangelis-*',
			'status'      => $overdue > 0 ? 'warn' : 'pass',
			'severity'    => $overdue > 0 ? 'low' : 'info',
			'summary'     => sprintf(
				'WP-Cron: %s · Plugin mdeangelis-* collegati a GitHub Updates: %d.',
				$overdue > 0 ? sprintf( '%d eventi in ritardo > 24h', $overdue ) : 'regolare',
				$gh_active
			),
			'evidence'    => 'Repository aggiornamenti: https://github.com/mich-de/mdeangelis-wp-plugins',
			'remediation' => $overdue > 0 ? 'Verifica che il cron di sistema su Hostinger richiami wp-cron.php regolarmente.' : '',
			'ref'         => 'CORE-11',
		)
	);

	return $checks;
}
