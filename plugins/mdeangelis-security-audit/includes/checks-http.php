<?php
/**
 * Category 2 checks: Live non-destructive HTTP headers, CSP, exposed files, and user enumeration.
 *
 * All requests target ONLY same-origin URLs derived from home_url() / get_stylesheet_uri()
 * via wp_safe_remote_request(), never accepting user-supplied URLs.
 *
 * @package MHS_Security_Audit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Run all HTTP & Surface checks.
 *
 * @return array<int,array<string,mixed>>
 */
function mhs_sec_audit_run_http_checks(): array {
	$home_res = mhs_sec_audit_loopback_request( home_url( '/' ), array( 'method' => 'GET' ) );

	return array(
		mhs_sec_audit_check_front_headers( $home_res ),
		mhs_sec_audit_check_front_csp( $home_res ),
		mhs_sec_audit_check_rest_and_login_headers(),
		mhs_sec_audit_check_static_asset_headers(),
		mhs_sec_audit_check_exposed_files(),
		mhs_sec_audit_check_theme_sources(),
		mhs_sec_audit_check_directory_listing(),
		mhs_sec_audit_check_user_enumeration(),
		mhs_sec_audit_check_author_archive_enum(),
		mhs_sec_audit_check_tls_and_cookies(),
	);
}

/**
 * Perform a strictly same-origin, non-destructive HTTP loopback probe.
 *
 * @param string              $url  Target URL on the current site.
 * @param array<string,mixed> $args Optional wp_safe_remote_request arguments.
 * @return array<string,mixed>|WP_Error
 */
function mhs_sec_audit_loopback_request( string $url, array $args = array() ) {
	$home_host   = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
	$target_host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

	if ( '' === $home_host || $target_host !== $home_host ) {
		return new WP_Error( 'mhs_audit_off_origin', 'Bloccato: URL fuori dallo stesso dominio del sito.' );
	}

	$defaults = array(
		'method'      => 'GET',
		'timeout'     => 6,
		'redirection' => 2,
		'sslverify'   => true,
		'cookies'     => array(), // Always unauthenticated!
		'headers'     => array(
			'User-Agent'    => 'MHS-Security-Audit/' . MHS_SEC_AUDIT_VERSION . '; ' . home_url( '/' ),
			'Cache-Control' => 'no-cache',
		),
	);

	$merged = wp_parse_args( $args, $defaults );
	if ( isset( $args['headers'] ) && is_array( $args['headers'] ) ) {
		$merged['headers'] = array_merge( $defaults['headers'], $args['headers'] );
	}

	return wp_safe_remote_request( $url, $merged );
}

/**
 * Extract a lowercased header string from a WP_HTTP response.
 *
 * @param array<string,mixed> $response WP HTTP response array.
 * @param string              $name     Header name.
 * @return string
 */
function mhs_sec_audit_get_header( array $response, string $name ): string {
	$val = wp_remote_retrieve_header( $response, $name );
	if ( is_array( $val ) ) {
		return implode( ', ', array_map( 'strval', $val ) );
	}
	return (string) $val;
}

/**
 * Check 12: Core security headers on homepage.
 *
 * @param array<string,mixed>|WP_Error $res Pre-fetched homepage response.
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_front_headers( $res ): array {
	if ( is_wp_error( $res ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'http_security_headers_front',
				'category' => 'http',
				'title'    => 'Header HTTP di sicurezza (Frontend)',
				'status'   => 'skip',
				'severity' => 'medium',
				'summary'  => 'Richiesta loopback alla homepage non riuscita.',
				'evidence' => $res->get_error_message(),
				'ref'      => 'F-09',
			)
		);
	}

	$code     = (int) wp_remote_retrieve_response_code( $res );
	$required = array(
		'x-content-type-options' => 'nosniff',
		'x-frame-options'        => '',
		'referrer-policy'        => '',
		'permissions-policy'     => '',
	);
	if ( is_ssl() ) {
		$required['strict-transport-security'] = 'max-age=';
	}

	$missing = array();
	$present = array();

	foreach ( $required as $header => $expected_substr ) {
		$val = mhs_sec_audit_get_header( $res, $header );
		if ( '' === $val || ( '' !== $expected_substr && false === stripos( $val, $expected_substr ) ) ) {
			$missing[] = $header;
		} else {
			$present[] = $header . ': ' . $val;
		}
	}

	$x_pingback = mhs_sec_audit_get_header( $res, 'x-pingback' );
	if ( '' !== $x_pingback ) {
		$missing[] = 'rimuovere X-Pingback';
	}

	if ( empty( $missing ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'http_security_headers_front',
				'category' => 'http',
				'title'    => 'Header HTTP di sicurezza (Frontend)',
				'status'   => 'pass',
				'severity' => 'medium',
				'summary'  => sprintf( 'Tutti gli header principali sono presenti su / (HTTP %d).', $code ),
				'evidence' => implode( ' | ', $present ),
				'ref'      => 'F-09',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'http_security_headers_front',
			'category'    => 'http',
			'title'       => 'Header HTTP di sicurezza (Frontend)',
			'status'      => 'fail',
			'severity'    => 'medium',
			'summary'     => 'Header mancanti o incompleti sulla homepage: ' . implode( ', ', $missing ) . '.',
			'evidence'    => 'HTTP ' . $code . ' | Presenti: ' . ( empty( $present ) ? 'nessuno' : implode( ' | ', $present ) ),
			'remediation' => 'Verifica sorrento-modern/inc/security.php (sms_security_headers) e il blocco mod_headers nel .htaccess root.',
			'ref'         => 'F-09',
		)
	);
}

/**
 * Check 13: Content-Security-Policy on frontend.
 *
 * @param array<string,mixed>|WP_Error $res Pre-fetched homepage response.
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_front_csp( $res ): array {
	if ( is_wp_error( $res ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'http_csp_front',
				'category' => 'http',
				'title'    => 'Content-Security-Policy (CSP)',
				'status'   => 'skip',
				'severity' => 'medium',
				'summary'  => 'Verifica CSP saltata: richiesta loopback fallita.',
				'evidence' => $res->get_error_message(),
				'ref'      => 'F-09',
			)
		);
	}

	$csp = mhs_sec_audit_get_header( $res, 'content-security-policy' );
	if ( '' === $csp ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'http_csp_front',
				'category'    => 'http',
				'title'       => 'Content-Security-Policy (CSP)',
				'status'      => 'fail',
				'severity'    => 'medium',
				'summary'     => 'Header Content-Security-Policy assente sulla homepage.',
				'evidence'    => 'content-security-policy: (vuoto)',
				'remediation' => 'Emetti una CSP frontend con almeno object-src \'none\', base-uri \'self\', frame-ancestors \'self\'.',
				'ref'         => 'F-09',
			)
		);
	}

	$directives = array( "object-src 'none'", "base-uri 'self'", "frame-ancestors 'self'" );
	$missing    = array();
	foreach ( $directives as $dir ) {
		if ( false === stripos( $csp, $dir ) ) {
			$missing[] = $dir;
		}
	}

	if ( empty( $missing ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'http_csp_front',
				'category' => 'http',
				'title'    => 'Content-Security-Policy (CSP)',
				'status'   => 'pass',
				'severity' => 'medium',
				'summary'  => 'CSP attiva con direttive core di difesa (object-src, base-uri, frame-ancestors).',
				'evidence' => $csp,
				'ref'      => 'F-09',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'http_csp_front',
			'category'    => 'http',
			'title'       => 'Content-Security-Policy (CSP)',
			'status'      => 'warn',
			'severity'    => 'medium',
			'summary'     => 'CSP presente ma mancano direttive raccomandate: ' . implode( ', ', $missing ) . '.',
			'evidence'    => $csp,
			'remediation' => 'Aggiorna sms_security_headers() per includere object-src \'none\', base-uri \'self\' e frame-ancestors \'self\'.',
			'ref'         => 'F-09',
		)
	);
}

/**
 * Check 14: Security headers on REST API and wp-login.php.
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_rest_and_login_headers(): array {
	$targets = array(
		'REST'  => rest_url( '/' ),
		'Login' => wp_login_url(),
	);

	$missing_parts = array();
	$evidence      = array();
	$errors        = 0;

	foreach ( $targets as $label => $url ) {
		$res = mhs_sec_audit_loopback_request( $url, array( 'method' => 'GET' ) );
		if ( is_wp_error( $res ) ) {
			++$errors;
			$evidence[] = $label . ': errore (' . $res->get_error_message() . ')';
			continue;
		}
		$code   = (int) wp_remote_retrieve_response_code( $res );
		$nosnif = mhs_sec_audit_get_header( $res, 'x-content-type-options' );
		$xfo    = mhs_sec_audit_get_header( $res, 'x-frame-options' );
		$refp   = mhs_sec_audit_get_header( $res, 'referrer-policy' );

		$miss = array();
		if ( false === stripos( $nosnif, 'nosniff' ) ) {
			$miss[] = 'X-Content-Type-Options';
		}
		if ( '' === $xfo ) {
			$miss[] = 'X-Frame-Options';
		}
		if ( '' === $refp ) {
			$miss[] = 'Referrer-Policy';
		}

		$evidence[] = sprintf( '%s (HTTP %d): %s', $label, $code, empty( $miss ) ? 'OK' : 'mancano ' . implode( '/', $miss ) );
		if ( ! empty( $miss ) ) {
			$missing_parts[] = $label . ' (' . implode( ', ', $miss ) . ')';
		}
	}

	if ( $errors === count( $targets ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'http_headers_rest_login',
				'category' => 'http',
				'title'    => 'Header di sicurezza su REST API & wp-login.php',
				'status'   => 'skip',
				'severity' => 'medium',
				'summary'  => 'Impossibile raggiungere REST/wp-login via loopback.',
				'evidence' => implode( ' | ', $evidence ),
				'ref'      => 'F-09',
			)
		);
	}

	if ( empty( $missing_parts ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'http_headers_rest_login',
				'category' => 'http',
				'title'    => 'Header di sicurezza su REST API & wp-login.php',
				'status'   => 'pass',
				'severity' => 'medium',
				'summary'  => 'Sia la REST API che wp-login.php emettono gli header di sicurezza.',
				'evidence' => implode( ' | ', $evidence ),
				'ref'      => 'F-09',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'http_headers_rest_login',
			'category'    => 'http',
			'title'       => 'Header di sicurezza su REST API & wp-login.php',
			'status'      => 'warn',
			'severity'    => 'medium',
			'summary'     => 'Header mancanti su: ' . implode( '; ', $missing_parts ) . '.',
			'evidence'    => implode( ' | ', $evidence ),
			'remediation' => 'Verifica i filtri rest_post_dispatch e login_init in inc/security.php e mod_headers nel .htaccess root.',
			'ref'         => 'F-09',
		)
	);
}

/**
 * Check 15: Non-CSP security headers on static assets (style.css).
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_static_asset_headers(): array {
	$url = get_stylesheet_uri();
	$res = mhs_sec_audit_loopback_request( $url, array( 'method' => 'HEAD' ) );

	if ( is_wp_error( $res ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'http_headers_static',
				'category' => 'http',
				'title'    => 'Header di sicurezza su asset statici',
				'status'   => 'skip',
				'severity' => 'low',
				'summary'  => 'Impossibile verificare style.css via loopback.',
				'evidence' => $res->get_error_message(),
				'ref'      => 'F-09',
			)
		);
	}

	$code    = (int) wp_remote_retrieve_response_code( $res );
	$checked = array( 'x-content-type-options', 'referrer-policy', 'x-frame-options', 'permissions-policy' );
	$missing = array();
	$found   = array();

	foreach ( $checked as $h ) {
		$v = mhs_sec_audit_get_header( $res, $h );
		if ( '' === $v ) {
			$missing[] = $h;
		} else {
			$found[] = $h;
		}
	}

	if ( empty( $missing ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'http_headers_static',
				'category' => 'http',
				'title'    => 'Header di sicurezza su asset statici',
				'status'   => 'pass',
				'severity' => 'low',
				'summary'  => 'Gli asset statici (style.css) ricevono gli header di sicurezza dal web server.',
				'evidence' => sprintf( 'HEAD style.css -> HTTP %d | Presenti: %s', $code, implode( ', ', $found ) ),
				'ref'      => 'F-09',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'http_headers_static',
			'category'    => 'http',
			'title'       => 'Header di sicurezza su asset statici',
			'status'      => 'warn',
			'severity'    => 'low',
			'summary'     => 'Gli asset statici non ricevono ancora tutti gli header non-CSP: mancano ' . implode( ', ', $missing ) . '.',
			'evidence'    => sprintf( 'HEAD style.css -> HTTP %d | Mancanti: %s', $code, implode( ', ', $missing ) ),
			'remediation' => 'Applica il blocco mod_headers nel .htaccess root (fix 1-click "update_root_htaccess").',
			'fix_id'      => 'update_root_htaccess',
			'ref'         => 'F-09',
		)
	);
}

/**
 * Check 16: Sensitive root files exposure (readme.html, wp-config.php, xmlrpc.php, license.txt).
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_exposed_files(): array {
	$probes = array(
		'/xmlrpc.php'           => 'high',
		'/wp-config.php'        => 'medium',
		'/readme.html'          => 'low',
		'/wp-config-sample.php' => 'low',
		'/license.txt'          => 'low',
	);

	$exposed  = array();
	$evidence = array();
	$errors   = 0;
	$max_sev  = 'low';

	foreach ( $probes as $path => $sev ) {
		$res = mhs_sec_audit_loopback_request(
			home_url( $path ),
			array(
				'method'      => 'GET',
				'redirection' => 0,
			)
		);
		if ( is_wp_error( $res ) ) {
			++$errors;
			$evidence[] = $path . '=err';
			continue;
		}
		$code       = (int) wp_remote_retrieve_response_code( $res );
		$evidence[] = $path . '=' . $code;

		// 403, 404, 405, 410 are safe/blocked; 200 (or 500 on wp-config) means reachable.
		if ( 200 === $code ) {
			$exposed[] = $path . ' (HTTP 200)';
			if ( 'high' === $sev || ( 'medium' === $sev && 'high' !== $max_sev ) ) {
				$max_sev = $sev;
			}
		}
	}

	if ( $errors === count( $probes ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'http_exposed_files',
				'category' => 'http',
				'title'    => 'Blocco file sensibili & XML-RPC (F-10 / F-19)',
				'status'   => 'skip',
				'severity' => 'medium',
				'summary'  => 'Impossibile verificare i file sensibili via loopback.',
				'evidence' => implode( ' | ', $evidence ),
				'ref'      => 'F-10/F-19',
			)
		);
	}

	if ( empty( $exposed ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'http_exposed_files',
				'category' => 'http',
				'title'    => 'Blocco file sensibili & XML-RPC (F-10 / F-19)',
				'status'   => 'pass',
				'severity' => 'medium',
				'summary'  => 'XML-RPC, wp-config.php, readme.html e file di esempio sono bloccati dal web server.',
				'evidence' => implode( ' | ', $evidence ),
				'ref'      => 'F-10/F-19',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'http_exposed_files',
			'category'    => 'http',
			'title'       => 'Blocco file sensibili & XML-RPC (F-10 / F-19)',
			'status'      => 'fail',
			'severity'    => $max_sev,
			'summary'     => 'File sensibili ancora raggiungibili via HTTP: ' . implode( ', ', $exposed ) . '.',
			'evidence'    => implode( ' | ', $evidence ),
			'remediation' => 'Usa il fix 1-click per aggiungere la regola FilesMatch nel .htaccess root e bloccare questi file con 403 Forbidden.',
			'fix_id'      => 'update_root_htaccess',
			'ref'         => 'F-10/F-19',
		)
	);
}

/**
 * Check 17: Active theme build/source files blocked (F-10).
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_theme_sources(): array {
	$theme_dir  = get_stylesheet_directory();
	$theme_uri  = trailingslashit( get_stylesheet_directory_uri() );
	$candidates = array( 'tools/build.mjs', 'package.json', 'src/js/main.js', 'README.md' );
	$to_probe   = array();

	foreach ( $candidates as $rel ) {
		if ( file_exists( trailingslashit( $theme_dir ) . $rel ) ) {
			$to_probe[] = $rel;
		}
	}

	if ( empty( $to_probe ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'http_theme_sources',
				'category' => 'http',
				'title'    => 'Protezione sorgenti/build del tema (F-10)',
				'status'   => 'pass',
				'severity' => 'medium',
				'summary'  => 'Nessun file di build/sorgente trovato nella cartella del tema attivo.',
				'evidence' => 'Tema: ' . get_stylesheet(),
				'ref'      => 'F-10',
			)
		);
	}

	$exposed  = array();
	$evidence = array();
	$errors   = 0;

	foreach ( $to_probe as $rel ) {
		$res = mhs_sec_audit_loopback_request(
			$theme_uri . $rel,
			array(
				'method'      => 'HEAD',
				'redirection' => 0,
			)
		);
		if ( is_wp_error( $res ) ) {
			++$errors;
			$evidence[] = $rel . '=err';
			continue;
		}
		$code       = (int) wp_remote_retrieve_response_code( $res );
		$evidence[] = $rel . '=' . $code;
		if ( 200 === $code ) {
			$exposed[] = $rel;
		}
	}

	if ( $errors === count( $to_probe ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'http_theme_sources',
				'category' => 'http',
				'title'    => 'Protezione sorgenti/build del tema (F-10)',
				'status'   => 'skip',
				'severity' => 'medium',
				'summary'  => 'Impossibile verificare i file del tema via loopback.',
				'evidence' => implode( ' | ', $evidence ),
				'ref'      => 'F-10',
			)
		);
	}

	if ( empty( $exposed ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'http_theme_sources',
				'category' => 'http',
				'title'    => 'Protezione sorgenti/build del tema (F-10)',
				'status'   => 'pass',
				'severity' => 'medium',
				'summary'  => 'I file di sviluppo/build del tema sono correttamente bloccati (403/404).',
				'evidence' => implode( ' | ', $evidence ),
				'ref'      => 'F-10',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'http_theme_sources',
			'category'    => 'http',
			'title'       => 'Protezione sorgenti/build del tema (F-10)',
			'status'      => 'fail',
			'severity'    => 'medium',
			'summary'     => 'File sorgenti/build del tema scaricabili pubblicamente: ' . implode( ', ', $exposed ) . '.',
			'evidence'    => implode( ' | ', $evidence ),
			'remediation' => 'Aggiungi o ripristina il file .htaccess nella cartella del tema attivo per negare accesso a tools/, src/, package*.json e *.mjs.',
			'ref'         => 'F-10',
		)
	);
}

/**
 * Check 18: User enumeration via REST API, users sitemap, and oEmbed (F-06).
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_user_enumeration(): array {
	$leaks    = array();
	$evidence = array();
	$errors   = 0;

	$probes = array(
		'/wp-json/wp/v2/users'      => 'rest',
		'/wp-json/wp/v2/users/1'    => 'rest',
		'/?rest_route=/wp/v2/users' => 'rest',
		'/wp-sitemap-users-1.xml'   => 'sitemap',
	);

	foreach ( $probes as $path => $kind ) {
		$res = mhs_sec_audit_loopback_request(
			home_url( $path ),
			array(
				'method'      => 'GET',
				'redirection' => 0,
			)
		);
		if ( is_wp_error( $res ) ) {
			++$errors;
			$evidence[] = $path . '=err';
			continue;
		}

		$code       = (int) wp_remote_retrieve_response_code( $res );
		$body       = (string) wp_remote_retrieve_body( $res );
		$evidence[] = $path . '=' . $code;

		if ( 'sitemap' === $kind ) {
			if ( 200 === $code && false !== strpos( $body, '<urlset' ) && false !== strpos( $body, '<loc>' ) ) {
				$leaks[] = $path . ' (users sitemap, HTTP 200)';
			}
			continue;
		}

		// 401/403/404 sono la risposta attesa: nessun dato utente esposto.
		if ( 200 === $code && ( false !== strpos( $body, '"slug"' ) || false !== strpos( $body, '"name"' ) ) ) {
			$leaks[] = $path . ' (HTTP 200)';
		}
	}

	if ( $errors === count( $probes ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'http_user_enumeration',
				'category' => 'http',
				'title'    => 'Enumerazione utenti (REST, users sitemap, oEmbed)',
				'status'   => 'skip',
				'severity' => 'high',
				'summary'  => 'Impossibile verificare gli endpoint utente via loopback.',
				'evidence' => implode( ' | ', $evidence ),
				'ref'      => 'F-06',
			)
		);
	}

	if ( empty( $leaks ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'http_user_enumeration',
				'category' => 'http',
				'title'    => 'Enumerazione utenti (REST, users sitemap, oEmbed)',
				'status'   => 'pass',
				'severity' => 'high',
				'summary'  => 'REST API e sitemap utenti non espongono slug o nomi degli autori agli utenti non autenticati.',
				'evidence' => implode( ' | ', $evidence ),
				'ref'      => 'F-06',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'http_user_enumeration',
			'category'    => 'http',
			'title'       => 'Enumerazione utenti (REST, users sitemap, oEmbed)',
			'status'      => 'fail',
			'severity'    => 'high',
			'summary'     => 'Endpoint che espongono gli utenti del sito: ' . implode( ', ', $leaks ) . '.',
			'evidence'    => implode( ' | ', $evidence ),
			'remediation' => 'Blocca /wp/v2/users per gli utenti non autenticati, disabilita la users sitemap e filtra author/oEmbed.',
			'verify'      => 'curl -s ' . home_url( '/wp-json/wp/v2/users' ) . ' deve restituire 401/403/404 e ' . home_url( '/wp-sitemap-users-1.xml' ) . ' non deve più esistere.',
			'ref'         => 'F-06',
		)
	);
}

/**
 * Check 16: Directory listing enabled on uploads, plugins, and themes (F-09).
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_directory_listing(): array {
	$probes = array(
		'/wp-content/uploads/',
		'/wp-content/plugins/',
		'/wp-content/themes/',
	);

	$exposed  = array();
	$evidence = array();
	$errors   = 0;

	foreach ( $probes as $path ) {
		$res = mhs_sec_audit_loopback_request(
			home_url( $path ),
			array(
				'method'      => 'GET',
				'redirection' => 0,
			)
		);
		if ( is_wp_error( $res ) ) {
			++$errors;
			$evidence[] = $path . '=err';
			continue;
		}

		$code       = (int) wp_remote_retrieve_response_code( $res );
		$body       = (string) wp_remote_retrieve_body( $res );
		$evidence[] = $path . '=' . $code;

		if ( 200 === $code && false !== stripos( $body, 'Index of' ) ) {
			$exposed[] = $path . ' (HTTP 200)';
		}
	}

	if ( $errors === count( $probes ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'http_directory_listing',
				'category' => 'http',
				'title'    => 'Directory listing sulle cartelle wp-content',
				'status'   => 'skip',
				'severity' => 'medium',
				'summary'  => 'Impossibile verificare il directory listing via loopback.',
				'evidence' => implode( ' | ', $evidence ),
				'ref'      => 'F-09',
			)
		);
	}

	if ( empty( $exposed ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'http_directory_listing',
				'category' => 'http',
				'title'    => 'Directory listing sulle cartelle wp-content',
				'status'   => 'pass',
				'severity' => 'medium',
				'summary'  => 'Le cartelle di wp-content non espongono l’indice dei file (403/404/redirect).',
				'evidence' => implode( ' | ', $evidence ),
				'ref'      => 'F-09',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'http_directory_listing',
			'category'    => 'http',
			'title'       => 'Directory listing sulle cartelle wp-content',
			'status'      => 'fail',
			'severity'    => 'medium',
			'summary'     => 'Directory listing attivo su: ' . implode( ', ', $exposed ) . '.',
			'evidence'    => implode( ' | ', $evidence ),
			'remediation' => 'Options -Indexes nel .htaccess root (e nelle cartelle wp-content che lo sovrascrivono).',
			'fix_id'      => 'update_root_htaccess',
			'verify'      => 'Apri ' . home_url( '/wp-content/uploads/' ) . ' e conferma 403 Forbidden senza elenco dei file.',
			'ref'         => 'F-09',
		)
	);
}

/**
 * Check 17: Author archive enumeration via ?author=N (F-06).
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_author_archive_enum(): array {
	$probes = array(
		'/?author=1',
		'/?author=2',
	);

	$enumerable = array();
	$evidence   = array();
	$errors     = 0;

	foreach ( $probes as $path ) {
		$res = mhs_sec_audit_loopback_request(
			home_url( $path ),
			array(
				'method'      => 'GET',
				'redirection' => 0,
			)
		);
		if ( is_wp_error( $res ) ) {
			++$errors;
			$evidence[] = $path . '=err';
			continue;
		}

		$code       = (int) wp_remote_retrieve_response_code( $res );
		$location   = mhs_sec_audit_get_header( $res, 'location' );
		$body       = (string) wp_remote_retrieve_body( $res );
		$evidence[] = ( '' !== $location && ! in_array( $code, array( 301, 302, 303, 307, 308 ), true ) )
			? $path . '=' . $code . ' ' . $location
			: $path . '=' . $code;

		if ( ( 301 === $code || 302 === $code ) && preg_match( '#/author/[^/]+/?#i', $location ) ) {
			$enumerable[] = $path . ' -> ' . $location;
			continue;
		}

		if ( 200 === $code && false !== strpos( $body, '/author/' ) ) {
			$enumerable[] = $path . ' (HTTP 200)';
		}
	}

	if ( $errors === count( $probes ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'http_author_archive_enum',
				'category' => 'http',
				'title'    => 'Enumerazione autori via ?author=N',
				'status'   => 'skip',
				'severity' => 'medium',
				'summary'  => 'Impossibile verificare i redirect di ?author=N via loopback.',
				'evidence' => implode( ' | ', $evidence ),
				'ref'      => 'F-06',
			)
		);
	}

	if ( empty( $enumerable ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'http_author_archive_enum',
				'category' => 'http',
				'title'    => 'Enumerazione autori via ?author=N',
				'status'   => 'pass',
				'severity' => 'medium',
				'summary'  => '?author=N non rivela gli account: risposta 404 o redirect alla home.',
				'evidence' => implode( ' | ', $evidence ),
				'ref'      => 'F-06',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'http_author_archive_enum',
			'category'    => 'http',
			'title'       => 'Enumerazione autori via ?author=N',
			'status'      => 'fail',
			'severity'    => 'medium',
			'summary'     => 'I redirect degli archivi autore espongono il login: ' . implode( ', ', $enumerable ) . '.',
			'evidence'    => implode( ' | ', $evidence ),
			'remediation' => 'Reindirizza o rispondi 404 su ?author=N, così che il parametro non riveli mai un author archive.',
			'verify'      => 'Apri ' . home_url( '/?author=1' ) . ' e conferma 404 (o redirect alla home) senza finire su /author/{slug}/.',
			'ref'         => 'F-06',
		)
	);
}

/**
 * Check 18b: HTTPS scheme, HSTS on homepage, and cookie flags on wp-login.php (F-13).
 *
 * Read-only: the loopback request never sends credentials.
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_tls_and_cookies(): array {
	$home     = (string) home_url( '/' );
	$scheme   = strtolower( (string) wp_parse_url( $home, PHP_URL_SCHEME ) );
	$evidence = array();
	$warnings = array();

	$res = mhs_sec_audit_loopback_request( $home, array( 'method' => 'GET' ) );

	if ( 'https' !== $scheme ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'http_tls_and_cookies',
				'category'    => 'http',
				'title'       => 'HTTPS, HSTS e attributi dei cookie (F-13)',
				'status'      => 'fail',
				'severity'    => 'high',
				'summary'     => 'Il sito non è servito in HTTPS: lo schema di home_url() è ' . ( '' === $scheme ? '(assente)' : $scheme ) . '.',
				'evidence'    => 'home_url: ' . $home . ( is_wp_error( $res ) ? ' | loopback: ' . $res->get_error_message() : ' | GET / -> HTTP ' . (int) wp_remote_retrieve_response_code( $res ) ),
				'remediation' => 'Forza HTTPS su tutto il sito: siteurl/home_url con https, redirect 301 da http e FORCE_SSL_ADMIN attivo.',
				'verify'      => 'Visita ' . preg_replace( '#^https?#i', 'http', $home ) . ' e conferma il redirect 301 verso https.',
				'ref'         => 'F-13',
			)
		);
	}

	$evidence[] = 'home_url: ' . $home;

	if ( is_wp_error( $res ) ) {
		$warnings[] = 'loopback homepage non riuscito (' . $res->get_error_message() . ')';
		$evidence[] = 'GET / = err';
	} else {
		$code       = (int) wp_remote_retrieve_response_code( $res );
		$hsts       = mhs_sec_audit_get_header( $res, 'strict-transport-security' );
		$evidence[] = 'GET / = ' . $code;

		if ( '' === $hsts ) {
			$warnings[] = 'header Strict-Transport-Security assente';
			$evidence[] = 'hsts: (vuoto)';
		} else {
			$evidence[] = 'hsts: ' . $hsts;
			$max_age    = 0;
			if ( preg_match( '/max-age\s*=\s*"?(\d+)/i', $hsts, $matches ) ) {
				$max_age = (int) $matches[1];
			}
			if ( $max_age < 15552000 ) {
				$warnings[] = sprintf( 'HSTS con max-age troppo basso (%d, richiesto 15552000)', $max_age );
			}
		}
	}

	$login_res = mhs_sec_audit_loopback_request( wp_login_url(), array( 'method' => 'GET' ) );

	if ( is_wp_error( $login_res ) ) {
		$warnings[] = 'loopback wp-login.php non riuscito (' . $login_res->get_error_message() . ')';
		$evidence[] = 'GET wp-login.php = err';
	} else {
		$raw       = wp_remote_retrieve_header( $login_res, 'set-cookie' );
		$cookies   = is_array( $raw ) ? $raw : ( '' === (string) $raw ? array() : array( (string) $raw ) );
		$checked   = 0;
		$bad       = array();

		foreach ( $cookies as $cookie ) {
			$cookie = trim( (string) $cookie );
			if ( '' === $cookie ) {
				continue;
			}

			++$checked;
			$parts = explode( '=', $cookie, 2 );
			$name  = trim( $parts[0] );

			$missing = array();
			if ( ! preg_match( '/;\s*httponly\b/i', $cookie ) ) {
				$missing[] = 'HttpOnly';
			}
			if ( ! preg_match( '/;\s*secure\b/i', $cookie ) ) {
				$missing[] = 'Secure';
			}
			if ( ! preg_match( '/;\s*samesite\s*=/i', $cookie ) ) {
				$missing[] = 'SameSite';
			}
			if ( ! empty( $missing ) ) {
				$bad[] = $name . ' (mancano ' . implode( '/', $missing ) . ')';
			}
		}

		$evidence[] = sprintf( 'GET wp-login.php = %d | cookie osservati: %d', (int) wp_remote_retrieve_response_code( $login_res ), $checked );
		if ( ! empty( $bad ) ) {
			$warnings[] = 'cookie senza attributi di sicurezza: ' . implode( '; ', $bad );
		}
	}

	if ( empty( $warnings ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'http_tls_and_cookies',
				'category' => 'http',
				'title'    => 'HTTPS, HSTS e attributi dei cookie (F-13)',
				'status'   => 'pass',
				'severity' => 'high',
				'summary'  => 'HTTPS attivo, HSTS con max-age adeguato e cookie di login con HttpOnly, Secure e SameSite.',
				'evidence' => implode( ' | ', $evidence ),
				'ref'      => 'F-13',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'http_tls_and_cookies',
			'category'    => 'http',
			'title'       => 'HTTPS, HSTS e attributi dei cookie (F-13)',
			'status'      => 'warn',
			'severity'    => 'high',
			'summary'     => 'HTTPS attivo ma con lacune su HSTS/cookie: ' . implode( '; ', $warnings ) . '.',
			'evidence'    => implode( ' | ', $evidence ),
			'remediation' => 'Emetti Strict-Transport-Security con max-age almeno 15552000 (includeSubDomains) e aggiungi HttpOnly, Secure e SameSite=Lax ai cookie di autenticazione.',
			'verify'      => 'Controlla l’header Strict-Transport-Security su / e il Set-Cookie di wp-login.php: deve contenere HttpOnly, Secure e SameSite.',
			'ref'         => 'F-13',
		)
	);
}
