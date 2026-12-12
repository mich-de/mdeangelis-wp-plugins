<?php
/**
 * Category 3 checks: MHS / Kross / MCP / Theme-specific security regression checks.
 *
 * Designed around the audited My Home Sorrento stack (F-01 through F-16),
 * degrading cleanly to "info/skip" if a component is not active on another site.
 *
 * @package MHS_Security_Audit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Run all MHS & Application hardening checks.
 *
 * @return array<int,array<string,mixed>>
 */
function mhs_sec_audit_run_mhs_checks(): array {
	return array(
		mhs_sec_audit_check_mhs_ajax_nopriv(),
		mhs_sec_audit_check_mhs_rest_cache_guard(),
		mhs_sec_audit_check_kross_bounds(),
		mhs_sec_audit_check_kross_hardening(),
		mhs_sec_audit_check_mcp_limits(),
		mhs_sec_audit_check_runtime_hardening(),
	);
}

/**
 * Check 19: Verify wp_ajax_nopriv_mhs_get_rental_title is NOT registered (F-01).
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_mhs_ajax_nopriv(): array {
	$has_nopriv = (bool) has_action( 'wp_ajax_nopriv_mhs_get_rental_title' );
	$has_priv   = (bool) has_action( 'wp_ajax_mhs_get_rental_title' );

	if ( $has_nopriv ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'mhs_ajax_nopriv',
				'category'    => 'mhs',
				'title'       => 'Protezione endpoint AJAX interni (F-01)',
				'status'      => 'fail',
				'severity'    => 'high',
				'summary'     => 'L’hook pubblico wp_ajax_nopriv_mhs_get_rental_title è registrato!',
				'evidence'    => 'has_action(wp_ajax_nopriv_mhs_get_rental_title)=true',
				'remediation' => 'Rimuovi add_action(\'wp_ajax_nopriv_mhs_get_rental_title\', ...) in plugins/mdeangelis-rentals/includes/rest.php e verifica current_user_can(\'edit_posts\').',
				'ref'         => 'F-01',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'       => 'mhs_ajax_nopriv',
			'category' => 'mhs',
			'title'    => 'Protezione endpoint AJAX interni (F-01)',
			'status'   => 'pass',
			'severity' => 'high',
			'summary'  => 'Nessun hook nopriv esposto per mhs_get_rental_title.',
			'evidence' => sprintf( 'wp_ajax_nopriv=%s | wp_ajax=%s', 'false', $has_priv ? 'true' : 'false' ),
			'ref'      => 'F-01',
		)
	);
}

/**
 * Check 20: Verify /wp-json/mhs/v1/listings?fresh=true cannot bypass cache when unauthenticated (F-03).
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_mhs_rest_cache_guard(): array {
	$url = add_query_arg( 'fresh', 'true', rest_url( 'mhs/v1/listings' ) );
	$res = mhs_sec_audit_loopback_request( $url, array( 'method' => 'GET' ) );

	if ( is_wp_error( $res ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'mhs_rest_cache_guard',
				'category' => 'mhs',
				'title'    => 'Protezione cache REST /mhs/v1/listings (F-03)',
				'status'   => 'skip',
				'severity' => 'high',
				'summary'  => 'Impossibile interrogare /wp-json/mhs/v1/listings via loopback.',
				'evidence' => $res->get_error_message(),
				'ref'      => 'F-03',
			)
		);
	}

	$code = (int) wp_remote_retrieve_response_code( $res );
	if ( 404 === $code ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'mhs_rest_cache_guard',
				'category' => 'mhs',
				'title'    => 'Protezione cache REST /mhs/v1/listings (F-03)',
				'status'   => 'info',
				'severity' => 'info',
				'summary'  => 'Endpoint /wp-json/mhs/v1/listings non attivo su questo sito.',
				'evidence' => 'HTTP 404',
				'ref'      => 'F-03',
			)
		);
	}

	$cache_hdr = strtoupper( trim( mhs_sec_audit_get_header( $res, 'x-mhs-cache' ) ) );

	// Second request to ensure cache isn't bypassed even after a cold MISS.
	if ( 'MISS' === $cache_hdr ) {
		$res2 = mhs_sec_audit_loopback_request( $url, array( 'method' => 'GET' ) );
		if ( ! is_wp_error( $res2 ) ) {
			$cache_hdr = strtoupper( trim( mhs_sec_audit_get_header( $res2, 'x-mhs-cache' ) ) );
		}
	}

	if ( 'BYPASS' === $cache_hdr ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'mhs_rest_cache_guard',
				'category'    => 'mhs',
				'title'       => 'Protezione cache REST /mhs/v1/listings (F-03)',
				'status'      => 'fail',
				'severity'    => 'high',
				'summary'     => 'Un utente non autenticato può forzare il bypass della cache tramite ?fresh=true.',
				'evidence'    => sprintf( 'HTTP %d | X-MHS-Cache: %s', $code, $cache_hdr ),
				'remediation' => 'Richiedi current_user_can(\'edit_posts\') prima di onorare il parametro fresh in plugins/mdeangelis-rentals/includes/rest.php.',
				'ref'         => 'F-03',
			)
		);
	}

	if ( 'HIT' === $cache_hdr ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'mhs_rest_cache_guard',
				'category' => 'mhs',
				'title'    => 'Protezione cache REST /mhs/v1/listings (F-03)',
				'status'   => 'pass',
				'severity' => 'high',
				'summary'  => 'Il parametro ?fresh=true è ignorato per richieste non autenticate (cache HIT).',
				'evidence' => sprintf( 'HTTP %d | X-MHS-Cache: HIT', $code ),
				'ref'      => 'F-03',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'mhs_rest_cache_guard',
			'category'    => 'mhs',
			'title'       => 'Protezione cache REST /mhs/v1/listings (F-03)',
			'status'      => 'warn',
			'severity'    => 'medium',
			'summary'     => 'Header X-MHS-Cache non rilevato o stato imprevisto.',
			'evidence'    => sprintf( 'HTTP %d | X-MHS-Cache: %s', $code, '' === $cache_hdr ? '(assente)' : $cache_hdr ),
			'remediation' => 'Verifica che mhs-rentals sia aggiornato alla versione hardened con header X-MHS-Cache.',
			'ref'         => 'F-03',
		)
	);
}

/**
 * Check 21: krossbooking-wp-v6 local hardening integrity & auto-update governance (F-05, F-16).
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_kross_hardening(): array {
	$plugin_slug = 'krossbooking-wp-v6/krossbooking-wp-v6.php';
	$plugin_file = WP_PLUGIN_DIR . '/' . $plugin_slug;

	if ( ! file_exists( $plugin_file ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'mhs_kross_hardening',
				'category' => 'mhs',
				'title'    => 'Integrità & auto-update krossbooking-wp-v6 (F-05 / F-16)',
				'status'   => 'info',
				'severity' => 'info',
				'summary'  => 'Plugin krossbooking-wp-v6 non installato su questo sito.',
				'evidence' => 'File non presente.',
				'ref'      => 'F-05/F-16',
			)
		);
	}

	$src         = (string) file_get_contents( $plugin_file );
	$has_abspath = (bool) preg_match( '/defined\s*\(\s*[\'"]ABSPATH[\'"]\s*\)/', $src );
	$has_extract = (bool) preg_match( '/\bextract\s*\(/', $src );
	$has_tmpfile = (bool) preg_match( '/sys_get_temp_dir\s*\(/', $src ) && false !== strpos( $src, 'kross_cache' );

	$auto_updates    = (array) get_site_option( 'auto_update_plugins', array() );
	$autoupdate_on   = in_array( $plugin_slug, $auto_updates, true );

	$code_issues = array();
	if ( ! $has_abspath ) {
		$code_issues[] = 'manca guard ABSPATH';
	}
	if ( $has_extract ) {
		$code_issues[] = 'uso insicuro di extract()';
	}
	if ( $has_tmpfile ) {
		$code_issues[] = 'scrittura file temporaneo via ?kross_cache';
	}

	$evidence = sprintf(
		'ABSPATH=%s | no-extract=%s | no-temp-write=%s | auto-update=%s',
		$has_abspath ? 'ok' : 'MANCA',
		$has_extract ? 'NO' : 'ok',
		$has_tmpfile ? 'NO' : 'ok',
		$autoupdate_on ? 'ATTIVO (rischio sovrascrittura)' : 'disattivato'
	);

	if ( ! empty( $code_issues ) ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'mhs_kross_hardening',
				'category'    => 'mhs',
				'title'       => 'Integrità & auto-update krossbooking-wp-v6 (F-05 / F-16)',
				'status'      => 'fail',
				'severity'    => 'high',
				'summary'     => 'Le patch di sicurezza su krossbooking-wp-v6 risultano mancanti o sovrascritte: ' . implode( ', ', $code_issues ) . '.',
				'evidence'    => $evidence,
				'remediation' => 'Riapplica la versione hardened di plugins/krossbooking-wp-v6/krossbooking-wp-v6.php e disattiva gli aggiornamenti automatici per questo plugin.',
				'fix_id'      => $autoupdate_on ? 'disable_kross_autoupdate' : '',
				'ref'         => 'F-05/F-16',
			)
		);
	}

	if ( $autoupdate_on ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'mhs_kross_hardening',
				'category'    => 'mhs',
				'title'       => 'Integrità & auto-update krossbooking-wp-v6 (F-05 / F-16)',
				'status'      => 'warn',
				'severity'    => 'medium',
				'summary'     => 'Codice hardened integro, ma gli aggiornamenti automatici sono attivi su krossbooking-wp-v6 e potrebbero sovrascrivere le patch.',
				'evidence'    => $evidence,
				'remediation' => 'Usa il fix guidato 1-click per disabilitare gli auto-update di krossbooking-wp-v6.',
				'fix_id'      => 'disable_kross_autoupdate',
				'ref'         => 'F-05/F-16',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'       => 'mhs_kross_hardening',
			'category' => 'mhs',
			'title'    => 'Integrità & auto-update krossbooking-wp-v6 (F-05 / F-16)',
			'status'   => 'pass',
			'severity' => 'high',
			'summary'  => 'Patch locali F-05/F-16 intatte e aggiornamenti automatici disabilitati.',
			'evidence' => $evidence,
			'ref'      => 'F-05/F-16',
		)
	);
}

/**
 * Check 22: /mcp endpoint anti-DoS limits (F-07).
 *
 * Sends two tiny, non-destructive invalid batch probes ([] and 11-item batch)
 * expecting HTTP 400 + JSON-RPC error -32600.
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_mcp_limits(): array {
	if ( ! function_exists( 'sms_agent_mcp' ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'mhs_mcp_limits',
				'category' => 'mhs',
				'title'    => 'Limiti anti-DoS endpoint /mcp (F-07)',
				'status'   => 'info',
				'severity' => 'info',
				'summary'  => 'Endpoint /mcp del tema non attivo su questa installazione.',
				'evidence' => 'sms_agent_mcp() non definita.',
				'ref'      => 'F-07',
			)
		);
	}

	$mcp_url    = home_url( '/mcp' );
	$empty_res  = mhs_sec_audit_loopback_request(
		$mcp_url,
		array(
			'method'  => 'POST',
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => '[]',
		)
	);

	if ( is_wp_error( $empty_res ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'mhs_mcp_limits',
				'category' => 'mhs',
				'title'    => 'Limiti anti-DoS endpoint /mcp (F-07)',
				'status'   => 'skip',
				'severity' => 'medium',
				'summary'  => 'Impossibile testare /mcp via loopback.',
				'evidence' => $empty_res->get_error_message(),
				'ref'      => 'F-07',
			)
		);
	}

	$batch_11 = array();
	for ( $i = 1; $i <= 11; $i++ ) {
		$batch_11[] = array(
			'jsonrpc' => '2.0',
			'id'      => $i,
			'method'  => 'ping',
		);
	}

	$big_res = mhs_sec_audit_loopback_request(
		$mcp_url,
		array(
			'method'  => 'POST',
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( $batch_11 ),
		)
	);

	// 66 KB payload probe expecting HTTP 413 Payload Too Large (F-07).
	$oversize_res = mhs_sec_audit_loopback_request(
		$mcp_url,
		array(
			'method'  => 'POST',
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => '{"jsonrpc":"2.0","id":1,"method":"ping","params":{"pad":"' . str_repeat( 'A', 67000 ) . '"}}',
		)
	);

	$empty_code    = (int) wp_remote_retrieve_response_code( $empty_res );
	$empty_body    = (string) wp_remote_retrieve_body( $empty_res );
	$big_code      = is_wp_error( $big_res ) ? 0 : (int) wp_remote_retrieve_response_code( $big_res );
	$big_body      = is_wp_error( $big_res ) ? '' : (string) wp_remote_retrieve_body( $big_res );
	$oversize_code = is_wp_error( $oversize_res ) ? 0 : (int) wp_remote_retrieve_response_code( $oversize_res );

	$empty_ok    = ( 400 === $empty_code && false !== strpos( $empty_body, '-32600' ) );
	$big_ok      = ( 400 === $big_code && false !== strpos( $big_body, '-32600' ) );
	$oversize_ok = ( 413 === $oversize_code );

	$evidence = sprintf( 'Batch [] -> HTTP %d | Batch 11 -> HTTP %d | >64KB -> HTTP %d', $empty_code, $big_code, $oversize_code );

	if ( $empty_ok && $big_ok && $oversize_ok ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'mhs_mcp_limits',
				'category' => 'mhs',
				'title'    => 'Limiti anti-DoS endpoint /mcp (F-07)',
				'status'   => 'pass',
				'severity' => 'medium',
				'summary'  => 'Endpoint /mcp applica cap 64 KB (HTTP 413) e rifiuta batch vuoti o > 10 elementi (JSON-RPC -32600).',
				'evidence' => $evidence,
				'target'   => 'sorrento-modern/inc/agent.php (/mcp)',
				'ref'      => 'F-07',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'mhs_mcp_limits',
			'category'    => 'mhs',
			'title'       => 'Limiti anti-DoS endpoint /mcp (F-07)',
			'status'      => 'fail',
			'severity'    => 'medium',
			'summary'     => 'I limiti sui batch JSON-RPC di /mcp non hanno risposto come atteso.',
			'evidence'    => $evidence,
			'remediation' => 'Verifica il limite payload (64 KB -> 413) e il limite batch (1..10 -> -32600) in sorrento-modern/inc/agent.php.',
			'ref'         => 'F-07',
		)
	);
}

/**
 * Check 24: Runtime hardening controls (XML-RPC filter, atomic rate limiter, security module).
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_runtime_hardening(): array {
	$mu_file      = WPMU_PLUGIN_DIR . '/mhs-hardening.php';
	$mu_hardening = file_exists( $mu_file );
	$mu_size      = $mu_hardening ? (int) filesize( $mu_file ) : 0;
	$mu_nonempty  = $mu_size > 0;
	$mu_src       = $mu_nonempty ? (string) file_get_contents( $mu_file ) : '';

	$has_sec_hdrs  = function_exists( 'sms_security_headers' );
	$has_atomic_rl = function_exists( 'sms_rate_limit_increment' );

	// XML-RPC disabilitato tramite l’hook xmlrpc_enabled (F-14).
	$xmlrpc_hooked = (bool) has_filter( 'xmlrpc_enabled' );
	$xmlrpc_value  = (bool) apply_filters( 'xmlrpc_enabled', true );
	$xmlrpc_off    = $xmlrpc_hooked && ! $xmlrpc_value;

	// Rate limiter: hook registrato con nome riconoscibile o definizione nel mu-plugin (F-14).
	$rate_hits = array();
	global $wp_filter;
	if ( ! empty( $wp_filter ) && is_array( $wp_filter ) ) {
		foreach ( array_keys( $wp_filter ) as $hook_name ) {
			$hook_name = (string) $hook_name;
			if ( false !== strpos( $hook_name, 'rate_limit' ) || false !== strpos( $hook_name, 'mhs_rate' ) ) {
				$rate_hits[] = 'hook:' . $hook_name;
			}
		}
	}
	if ( '' !== $mu_src && preg_match( '/rate_limit|mhs_rate/i', $mu_src ) ) {
		$rate_hits[] = 'mu-plugin:mhs-hardening.php';
	}
	if ( $has_atomic_rl ) {
		$rate_hits[] = 'function:sms_rate_limit_increment';
	}
	$has_rate_limiter = ! empty( $rate_hits );

	$evidence = sprintf(
		'xmlrpc_enabled=%s (filtro: %s) | sms_security_headers=%s | rate limiter=%s | mu-plugins/mhs-hardening.php=%s (%d byte)',
		$xmlrpc_value ? 'true' : 'false',
		$xmlrpc_hooked ? 'registrato' : 'assente',
		$has_sec_hdrs ? 'ok' : 'no',
		$has_rate_limiter ? implode( ', ', array_slice( $rate_hits, 0, 3 ) ) : 'assente',
		$mu_hardening ? ( $mu_nonempty ? 'presente' : 'vuoto' ) : 'assente',
		$mu_size
	);

	// Nessun segnale ispezionabile: mu-plugin e filtri di hardening tutti assenti.
	if ( ! $mu_hardening && ! $xmlrpc_hooked && ! $has_rate_limiter && ! $has_sec_hdrs && ! $has_atomic_rl ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'mhs_runtime_hardening',
				'category' => 'mhs',
				'title'    => 'Hardening runtime: XML-RPC, rate limiter, mu-plugin (F-14)',
				'status'   => 'skip',
				'severity' => 'info',
				'summary'  => 'Nessun controllo runtime ispezionabile su questa installazione.',
				'evidence' => $evidence,
				'ref'      => 'F-14',
			)
		);
	}

	if ( ! $mu_hardening ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'mhs_runtime_hardening',
				'category'    => 'mhs',
				'title'       => 'Hardening runtime: XML-RPC, rate limiter, mu-plugin (F-14)',
				'status'      => 'fail',
				'severity'    => 'high',
				'summary'     => 'Il mu-plugin mhs-hardening.php è assente: i controlli runtime non sono attivi.',
				'evidence'    => $evidence,
				'remediation' => 'Installa wp-content/mu-plugins/mhs-hardening.php con disabilitazione XML-RPC, header di sicurezza e rate limiter atomico.',
				'ref'         => 'F-14',
			)
		);
	}

	$missing = array();
	if ( ! $xmlrpc_off ) {
		$missing[] = 'XML-RPC non disabilitato via filtro xmlrpc_enabled';
	}
	if ( ! $mu_nonempty ) {
		$missing[] = 'mu-plugin mhs-hardening.php vuoto';
	}
	if ( ! $has_rate_limiter ) {
		$missing[] = 'rate limiter non rilevato';
	}

	if ( empty( $missing ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'mhs_runtime_hardening',
				'category' => 'mhs',
				'title'    => 'Hardening runtime: XML-RPC, rate limiter, mu-plugin (F-14)',
				'status'   => 'pass',
				'severity' => 'high',
				'summary'  => 'XML-RPC disabilitato via filtro, mu-plugin mhs-hardening.php attivo e non vuoto, rate limiter registrato.',
				'evidence' => $evidence,
				'target'   => 'wp-content/mu-plugins/mhs-hardening.php',
				'ref'      => 'F-14',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'mhs_runtime_hardening',
			'category'    => 'mhs',
			'title'       => 'Hardening runtime: XML-RPC, rate limiter, mu-plugin (F-14)',
			'status'      => 'warn',
			'severity'    => 'medium',
			'summary'     => 'Controlli runtime incompleti: ' . implode( ', ', $missing ) . '.',
			'evidence'    => $evidence,
			'remediation' => 'Ripristina in wp-content/mu-plugins/mhs-hardening.php il filtro xmlrpc_enabled (false), il rate limiter atomico e assicurati che il file non sia vuoto.',
			'ref'         => 'F-14',
		)
	);
}

/**
 * Check 20: Bounds delle query del plugin di terze parti krossbooking-wp-v6 (F-17).
 *
 * Anti-regressione: cerca parametri di paginazione (posts_per_page, numberposts,
 * per_page, limit) senza clamp esplicito. È codice di terze parti, quindi al
 * massimo "warn". Scansione limitata (max 400 file, 500 righe per file,
 * vendor/ e node_modules/ esclusi).
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_kross_bounds(): array {
	$slug        = 'krossbooking-wp-v6';
	$target      = WP_PLUGIN_DIR . '/' . $slug;
	$target_norm = str_replace( '\\', '/', $target );

	if ( ! file_exists( $target ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'mhs_kross_bounds',
				'category' => 'mhs',
				'title'    => 'Bounds delle query krossbooking-wp-v6 (F-17)',
				'status'   => 'skip',
				'severity' => 'info',
				'summary'  => 'krossbooking-wp-v6 non installato: controllo non applicabile.',
				'evidence' => 'Directory ' . $slug . ' non presente in WP_PLUGIN_DIR.',
				'ref'      => 'F-17',
			)
		);
	}

	$marker_re = '/\b(?:posts_per_page|numberposts|per_page|limit)\b/i';
	$clamp_re  = '/\b(?:min|max|absint|intval|clamp)\s*\(|\(\s*int\s*\)|wp_parse_args/i';

	$max_files = 400;
	$max_lines = 500;
	$scanned   = 0;
	$unclamped = array();

	try {
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $target, FilesystemIterator::SKIP_DOTS )
		);
	} catch ( Exception $e ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'mhs_kross_bounds',
				'category' => 'mhs',
				'title'    => 'Bounds delle query krossbooking-wp-v6 (F-17)',
				'status'   => 'skip',
				'severity' => 'info',
				'summary'  => 'Impossibile scansionare krossbooking-wp-v6: ' . $slug . '.',
				'evidence' => $e->getMessage(),
				'ref'      => 'F-17',
			)
		);
	}

	foreach ( $iterator as $file ) {
		if ( $scanned >= $max_files ) {
			break;
		}
		if ( ! $file->isFile() ) {
			continue;
		}

		$file_path = str_replace( '\\', '/', $file->getPathname() );

		if ( 'php' !== strtolower( (string) $file->getExtension() ) ) {
			continue;
		}
		if ( false !== strpos( $file_path, '/vendor/' ) || false !== strpos( $file_path, '/node_modules/' ) ) {
			continue;
		}
		if ( ! is_readable( $file_path ) ) {
			continue;
		}

		$scanned++;
		$lines = file( $file_path, FILE_IGNORE_NEW_LINES );
		if ( ! is_array( $lines ) ) {
			continue;
		}

		$lines = array_slice( $lines, 0, $max_lines );
		foreach ( $lines as $index => $line ) {
			if ( ! preg_match( $marker_re, $line ) ) {
				continue;
			}
			if ( preg_match( $clamp_re, $line ) ) {
				continue;
			}

			$relative    = ltrim( str_replace( $target_norm . '/', '', $file_path ), '/' );
			$unclamped[] = sprintf(
				'%s:%d => %s',
				'' === $relative ? $file_path : $relative,
				$index + 1,
				substr( trim( (string) $line ), 0, 160 )
			);
		}
	}

	if ( 0 === $scanned ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'mhs_kross_bounds',
				'category' => 'mhs',
				'title'    => 'Bounds delle query krossbooking-wp-v6 (F-17)',
				'status'   => 'skip',
				'severity' => 'info',
				'summary'  => 'krossbooking-wp-v6 presente ma nessun file PHP scansionabile (vendor/node_modules esclusi).',
				'evidence' => 'file PHP scansionati=0',
				'ref'      => 'F-17',
			)
		);
	}

	if ( empty( $unclamped ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'mhs_kross_bounds',
				'category' => 'mhs',
				'title'    => 'Bounds delle query krossbooking-wp-v6 (F-17)',
				'status'   => 'pass',
				'severity' => 'medium',
				'summary'  => sprintf( 'Nessun parametro di paginazione non limitato: %d file PHP scansionati, tutte le occorrenze risultano limitate.', $scanned ),
				'evidence' => sprintf( 'file scansionati=%d | cap file=%d | righe per file=%d | occorrenze senza clamp=0', $scanned, $max_files, $max_lines ),
				'target'   => $target,
				'ref'      => 'F-17',
			)
		);
	}

	$more = count( $unclamped ) > 8 ? sprintf( "\n... e altre %d occorrenze", count( $unclamped ) - 8 ) : '';

	return mhs_sec_audit_result(
		array(
			'id'          => 'mhs_kross_bounds',
			'category'    => 'mhs',
			'title'       => 'Bounds delle query krossbooking-wp-v6 (F-17)',
			'status'      => 'warn',
			'severity'    => 'medium',
			'summary'     => sprintf( 'Rilevate %d query potenzialmente non limitate: la patch locale dei bounds manca o è stata sovrascritta.', count( $unclamped ) ),
			'evidence'    => implode( "\n", array_slice( $unclamped, 0, 8 ) ) . $more,
			'target'      => $target,
			'remediation' => 'Applica o ripristina la patch locale dei bounds (posts_per_page, numberposts, per_page, limit) oppure disattiva l’auto-update del plugin krossbooking-wp-v6 per evitare sovrascritture.',
			'fix_id'      => 'disable_kross_autoupdate',
			'ref'         => 'F-17',
		)
	);
}