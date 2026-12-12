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