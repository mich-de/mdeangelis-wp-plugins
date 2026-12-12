<?php
/**
 * Category 5 checks: Static Code Analysis & OWASP Cyber Sinks on active theme and custom plugins.
 *
 * Mirrors SPEC.md §6.1 regression contracts (F-02, F-11, F-12, F-17) plus OWASP A03/A05
 * dangerous PHP function and rogue upload PHP scanners — strictly read-only.
 *
 * @package MHS_Security_Audit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Run all Static Code & Cyber Sinks checks.
 *
 * @return array<int,array<string,mixed>>
 */
function mhs_sec_audit_run_code_checks(): array {
	return array(
		mhs_sec_audit_check_code_ssrf_guard(),
		mhs_sec_audit_check_code_dom_xss_sinks(),
		mhs_sec_audit_check_code_privilege_escalation(),
		mhs_sec_audit_check_code_importer_path_guard(),
		mhs_sec_audit_check_code_dangerous_php_sinks(),
		mhs_sec_audit_check_uploads_rogue_php(),
	);
}

/**
 * Locate a custom plugin file across either mdeangelis-* or legacy mhs-* folder slugs.
 *
 * @param string $suffix   Plugin suffix after prefix (e.g. 'rentals', 'kross').
 * @param string $rel_path Relative file path inside plugin folder.
 * @return string Full file path or empty string if not installed.
 */
function mhs_sec_audit_locate_custom_file( string $suffix, string $rel_path ): string {
	$candidates = array(
		WP_PLUGIN_DIR . '/mdeangelis-' . $suffix . '/' . ltrim( $rel_path, '/' ),
		WP_PLUGIN_DIR . '/mhs-' . $suffix . '/' . ltrim( $rel_path, '/' ),
	);

	foreach ( $candidates as $path ) {
		if ( file_exists( $path ) && is_readable( $path ) ) {
			return $path;
		}
	}

	return '';
}

/**
 * Check C-01: SSRF redirect & safe remote request guards (F-02 / F-04).
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_code_ssrf_guard(): array {
	$places = mhs_sec_audit_locate_custom_file( 'rentals', 'includes/places.php' );
	$engine = mhs_sec_audit_locate_custom_file( 'kross', 'includes/engine.php' );

	if ( '' === $places && '' === $engine ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'code_ssrf_guard',
				'category' => 'code',
				'title'    => 'Protezione SSRF su chiamate HTTP in uscita (F-02 / F-04)',
				'status'   => 'info',
				'severity' => 'info',
				'summary'  => 'File places.php / engine.php non presenti in questa installazione.',
				'evidence' => 'Nessun file custom rilevato.',
				'ref'      => 'F-02/F-04',
			)
		);
	}

	$issues   = array();
	$evidence = array();

	if ( '' !== $places ) {
		$src      = (string) file_get_contents( $places );
		$safe_hd  = false !== strpos( $src, 'wp_safe_remote_head' );
		$raw_hd   = (bool) preg_match( '/\bwp_remote_head\s*\(/', $src );
		$evidence[] = sprintf( 'places.php: wp_safe_remote_head=%s, unsafe_wp_remote_head=%s', $safe_hd ? 'ok' : 'no', $raw_hd ? 'SI' : 'no' );
		if ( ! $safe_hd || $raw_hd ) {
			$issues[] = 'places.php usa wp_remote_head() invece di wp_safe_remote_head() con allowlist host HTTPS';
		}
	}

	if ( '' !== $engine ) {
		$src      = (string) file_get_contents( $engine );
		$safe_get = false !== strpos( $src, 'wp_safe_remote_get' );
		$raw_get  = (bool) preg_match( '/\bwp_remote_get\s*\(/', $src );
		$evidence[] = sprintf( 'engine.php: wp_safe_remote_get=%s, unsafe_wp_remote_get=%s', $safe_get ? 'ok' : 'no', $raw_get ? 'SI' : 'no' );
		if ( ! $safe_get || $raw_get ) {
			$issues[] = 'engine.php usa wp_remote_get() invece di wp_safe_remote_get()';
		}
	}

	if ( empty( $issues ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'code_ssrf_guard',
				'category' => 'code',
				'title'    => 'Protezione SSRF su chiamate HTTP in uscita (F-02 / F-04)',
				'status'   => 'pass',
				'severity' => 'high',
				'summary'  => 'places.php e engine.php usano esclusivamente wp_safe_remote_* contro SSRF.',
				'evidence' => implode( ' | ', $evidence ),
				'target'   => 'plugins/mdeangelis-rentals/includes/places.php, plugins/mdeangelis-kross/includes/engine.php',
				'ref'      => 'F-02/F-04',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'code_ssrf_guard',
			'category'    => 'code',
			'title'       => 'Protezione SSRF su chiamate HTTP in uscita (F-02 / F-04)',
			'status'      => 'fail',
			'severity'    => 'high',
			'summary'     => 'Possibile regressione SSRF: ' . implode( '; ', $issues ) . '.',
			'evidence'    => implode( ' | ', $evidence ),
			'target'      => 'plugins/mdeangelis-rentals/includes/places.php, plugins/mdeangelis-kross/includes/engine.php',
			'remediation' => 'Sostituisci wp_remote_head/get con wp_safe_remote_head/get e valida schema https + allowlist host ad ogni hop redirect.',
			'verify'      => 'Conferma assenza di wp_remote_head/get non sicuri e presenza di wp_safe_remote_* in places.php e engine.php.',
			'ref'         => 'F-02/F-04',
		)
	);
}

/**
 * Check C-02: DOM XSS sinks (innerHTML / outerHTML / document.write) in theme & custom plugins JS (F-12).
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_code_dom_xss_sinks(): array {
	$js_files = array();

	$theme_js_paths = array(
		get_stylesheet_directory() . '/src/js/main.js',
		get_stylesheet_directory() . '/assets/js/admin.js',
	);
	foreach ( $theme_js_paths as $p ) {
		if ( file_exists( $p ) && is_readable( $p ) ) {
			$js_files[ 'theme/' . basename( $p ) ] = $p;
		}
	}

	$dist_js = glob( get_stylesheet_directory() . '/assets/dist/main*.js' );
	if ( is_array( $dist_js ) ) {
		foreach ( $dist_js as $p ) {
			if ( is_readable( $p ) ) {
				$js_files[ 'theme/dist/' . basename( $p ) ] = $p;
			}
		}
	}

	$plugin_js = array(
		'rentals/admin.js'       => mhs_sec_audit_locate_custom_file( 'rentals', 'assets/admin.js' ),
		'hero-carousel/admin.js' => mhs_sec_audit_locate_custom_file( 'hero-carousel', 'assets/admin.js' ),
		'navigation/admin.js'    => mhs_sec_audit_locate_custom_file( 'navigation', 'assets/admin.js' ),
		'home-blocks/blocks.js'  => mhs_sec_audit_locate_custom_file( 'home-blocks', 'assets/blocks.js' ),
	);
	foreach ( $plugin_js as $label => $p ) {
		if ( '' !== $p ) {
			$js_files[ $label ] = $p;
		}
	}

	$hits = array();
	foreach ( $js_files as $label => $path ) {
		$src = (string) file_get_contents( $path );
		// Flag direct innerHTML / outerHTML assignments with non-empty strings or template interpolation, and document.write.
		if ( preg_match( '/\.innerHTML\s*=\s*(?!\s*[\'"]\s*[\'"])/', $src ) ) {
			// Allow static SVG/safe clears only if no interpolation (`${` or `+`).
			if ( preg_match( '/\.innerHTML\s*=\s*[^;\n]*(\$\{|\+)/', $src ) ) {
				$hits[] = $label . ' (innerHTML dinamico)';
			}
		}
		if ( preg_match( '/\bdocument\.write\s*\(/', $src ) ) {
			$hits[] = $label . ' (document.write)';
		}
	}

	if ( empty( $hits ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'code_dom_xss_sinks',
				'category' => 'code',
				'title'    => 'Analisi sink DOM XSS nei file JS (F-12)',
				'status'   => 'pass',
				'severity' => 'medium',
				'summary'  => sprintf( 'Nessun sink innerHTML dinamico o document.write rilevato nei %d file JS controllati.', count( $js_files ) ),
				'evidence' => 'File scansionati: ' . implode( ', ', array_keys( $js_files ) ),
				'target'   => 'sorrento-modern/src/js/main.js, plugins/mdeangelis-*/assets/*.js',
				'ref'      => 'F-12',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'code_dom_xss_sinks',
			'category'    => 'code',
			'title'       => 'Analisi sink DOM XSS nei file JS (F-12)',
			'status'      => 'fail',
			'severity'    => 'medium',
			'summary'     => 'Rilevati sink DOM potenzialmente vulnerabili a XSS: ' . implode( ', ', $hits ) . '.',
			'evidence'    => implode( ' | ', $hits ),
			'target'      => 'sorrento-modern/src/js/main.js, plugins/mdeangelis-*/assets/*.js',
			'remediation' => 'Sostituisci le assegnazioni innerHTML con API DOM sicure (document.createElement, textContent, setAttribute) e ricompila con npm run build.',
			'verify'      => 'Verifica zero innerHTML con concatenazione/+/${} nei sorgenti e nei bundle assets/dist/*.js.',
			'ref'         => 'F-12',
		)
	);
}

/**
 * Check C-03: Capability check on global places option (F-11).
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_code_privilege_escalation(): array {
	$path = mhs_sec_audit_locate_custom_file( 'rentals', 'includes/admin-places.php' );
	if ( '' === $path ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'code_privilege_escalation',
				'category' => 'code',
				'title'    => 'Controllo privilegi opzioni globali Nei Dintorni (F-11)',
				'status'   => 'info',
				'severity' => 'info',
				'summary'  => 'File admin-places.php non presente.',
				'evidence' => 'Saltato.',
				'ref'      => 'F-11',
			)
		);
	}

	$src            = (string) file_get_contents( $path );
	$has_manage     = false !== strpos( $src, 'manage_options' );
	$has_edit_posts = (bool) preg_match( '/current_user_can\s*\(\s*[\'"]edit_posts[\'"]\s*\)/', $src );
	$has_http_only  = (bool) preg_match( '/esc_url_raw\s*\([^;]+[\'"]https[\'"]/', $src );

	$issues = array();
	if ( ! $has_manage || $has_edit_posts ) {
		$issues[] = 'manage_options non applicato coerentemente (o edit_posts ancora presente)';
	}
	if ( ! $has_http_only ) {
		$issues[] = 'esc_url_raw con schemi http/https non rilevato';
	}

	if ( empty( $issues ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'code_privilege_escalation',
				'category' => 'code',
				'title'    => 'Controllo privilegi opzioni globali Nei Dintorni (F-11)',
				'status'   => 'pass',
				'severity' => 'medium',
				'summary'  => 'La gestione di mhs_global_places è riservata a manage_options con filtro URL http/https.',
				'evidence' => 'manage_options=ok | no-edit_posts=ok | http/https scheme filter=ok',
				'target'   => 'plugins/mdeangelis-rentals/includes/admin-places.php',
				'ref'      => 'F-11',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'code_privilege_escalation',
			'category'    => 'code',
			'title'       => 'Controllo privilegi opzioni globali Nei Dintorni (F-11)',
			'status'      => 'fail',
			'severity'    => 'medium',
			'summary'     => 'Privilegi insufficientemente ristretti in admin-places.php: ' . implode( '; ', $issues ) . '.',
			'evidence'    => sprintf( 'manage_options=%s | edit_posts=%s | http_filter=%s', $has_manage ? 'ok' : 'no', $has_edit_posts ? 'SI' : 'no', $has_http_only ? 'ok' : 'no' ),
			'target'      => 'plugins/mdeangelis-rentals/includes/admin-places.php',
			'remediation' => 'Richiedi manage_options su menu, render e save di mhs_global_places e forza esc_url_raw($url, [\'http\', \'https\']).',
			'verify'      => 'Verifica che un utente Contributor/Author riceva 403 sulla pagina Nei Dintorni.',
			'ref'         => 'F-11',
		)
	);
}

/**
 * Check C-04: Importer bundle path confinement & page template validation (F-17).
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_code_importer_path_guard(): array {
	$path = mhs_sec_audit_locate_custom_file( 'rentals', 'includes/importer.php' );
	if ( '' === $path ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'code_importer_path_guard',
				'category' => 'code',
				'title'    => 'Confinamento path importer & template pagina (F-17)',
				'status'   => 'info',
				'severity' => 'info',
				'summary'  => 'File importer.php non presente.',
				'evidence' => 'Saltato.',
				'ref'      => 'F-17',
			)
		);
	}

	$src           = (string) file_get_contents( $path );
	$has_realpath  = false !== strpos( $src, 'realpath' );
	$has_validate  = false !== strpos( $src, 'validate_file' ) || false !== strpos( $src, 'get_page_templates' );

	if ( $has_realpath && $has_validate ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'code_importer_path_guard',
				'category' => 'code',
				'title'    => 'Confinamento path importer & template pagina (F-17)',
				'status'   => 'pass',
				'severity' => 'low',
				'summary'  => 'Il bundle importer valida il percorso via realpath() e verifica _wp_page_template.',
				'evidence' => 'realpath=ok | template_validation=ok',
				'target'   => 'plugins/mdeangelis-rentals/includes/importer.php',
				'ref'      => 'F-17',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'code_importer_path_guard',
			'category'    => 'code',
			'title'       => 'Confinamento path importer & template pagina (F-17)',
			'status'      => 'warn',
			'severity'    => 'low',
			'summary'     => 'Controlli path traversal o validazione template incompleti in importer.php.',
			'evidence'    => sprintf( 'realpath=%s | template_validation=%s', $has_realpath ? 'ok' : 'no', $has_validate ? 'ok' : 'no' ),
			'target'      => 'plugins/mdeangelis-rentals/includes/importer.php',
			'remediation' => 'Vincola il percorso bundle web dentro wp-content/uploads tramite realpath() e valida _wp_page_template con validate_file() + get_page_templates().',
			'verify'      => 'Testa che un percorso "../" venga rifiutato dall’importer.',
			'ref'         => 'F-17',
		)
	);
}

/**
 * Check C-05: Scan active theme & custom mdeangelis-* plugins for dangerous PHP execution sinks (OWASP A03).
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_code_dangerous_php_sinks(): array {
	$roots = array( get_stylesheet_directory() );
	$dirs  = glob( WP_PLUGIN_DIR . '/mdeangelis-*', GLOB_ONLYDIR );
	if ( is_array( $dirs ) ) {
		foreach ( $dirs as $d ) {
			// Skip this security scanner itself to avoid self-matching regex literals.
			if ( realpath( $d ) === realpath( untrailingslashit( MHS_SEC_AUDIT_DIR ) ) ) {
				continue;
			}
			$roots[] = $d;
		}
	}

	$danger_pattern = '/\b(eval|assert|shell_exec|passthru|proc_open|popen|pcntl_exec|create_function)\s*\(/i';
	$input_pattern  = '/\$_(?:GET|POST|REQUEST|COOKIE|SERVER|FILES)\s*\[/';
	$hits           = array();
	$risky          = 0;
	$total_sinks    = 0;
	$scanned        = 0;

	foreach ( $roots as $root ) {
		if ( ! is_dir( $root ) || ! is_readable( $root ) ) {
			continue;
		}
		try {
			$it = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS )
			);
			foreach ( $it as $file ) {
				if ( ! $file->isFile() || 'php' !== strtolower( $file->getExtension() ) ) {
					continue;
				}
				++$scanned;
				$src = (string) file_get_contents( $file->getPathname() );
				if ( preg_match_all( $danger_pattern, $src, $m, PREG_OFFSET_CAPTURE ) ) {
					$rel   = str_replace( ABSPATH, '', $file->getPathname() );
					$sinks = array();
					foreach ( $m[0] as $idx => $match ) {
						$func    = strtolower( (string) $m[1][ $idx ][0] );
						$line    = 1 + substr_count( substr( $src, 0, (int) $match[1] ), "\n" );
						$sinks[] = $rel . ':' . $line . ':' . $func;
					}
					$unsafe = (bool) preg_match( $input_pattern, $src ) || false !== strpos( $src, 'base64_decode' );
					if ( $unsafe ) {
						++$risky;
					}
					$total_sinks += count( $sinks );
					$hits[]       = array(
						'sinks'  => implode( ', ', array_unique( $sinks ) ),
						'unsafe' => $unsafe,
					);
				}
			}
		} catch ( Exception $e ) {
			continue;
		}
	}

	if ( empty( $hits ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'code_php_dangerous_sinks',
				'category' => 'code',
				'title'    => 'Scansione funzioni PHP pericolose / backdoor (OWASP A03)',
				'status'   => 'pass',
				'severity' => 'high',
				'summary'  => sprintf( 'Nessuna chiamata a eval/shell_exec/passthru/proc_open nei %d file PHP di tema e plugin custom.', $scanned ),
				'evidence' => sprintf( 'File PHP scansionati: %d (tema %s + plugin mdeangelis-*).', $scanned, basename( get_stylesheet_directory() ) ),
				'target'   => 'wp-content/themes/<tema attivo>, wp-content/plugins/mdeangelis-*',
				'ref'      => 'F-11',
			)
		);
	}

	$evidence = array();
	foreach ( array_slice( $hits, 0, 10 ) as $hit ) {
		$evidence[] = $hit['sinks'] . ( $hit['unsafe'] ? ' [input utente / base64_decode]' : '' );
	}

	if ( $risky > 0 ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'code_php_dangerous_sinks',
				'category'    => 'code',
				'title'       => 'Scansione funzioni PHP pericolose / backdoor (OWASP A03)',
				'status'      => 'fail',
				'severity'    => 'high',
				'summary'     => sprintf( 'Rilevate %d chiamate a funzioni PHP pericolose in %d file, di cui %d accoppiate a input utente o base64_decode: possibile backdoor o esecuzione di codice non autorizzata.', $total_sinks, count( $hits ), $risky ),
				'evidence'    => implode( ' | ', $evidence ),
				'target'      => 'wp-content/themes/<tema attivo>, wp-content/plugins/mdeangelis-*',
				'remediation' => 'Elimina eval/assert/create_function e le chiamate shell_exec/passthru/proc_open/popen: usa le API WordPress (wp_safe_remote_*, WP_Filesystem) e sanifica ogni input con sanitize_* o absint prima di passarlo al sistema.',
				'verify'      => 'Ripeti la scansione dopo la bonifica: nessuna occorrenza di eval, shell_exec, passthru, proc_open o base64_decode nei file PHP di tema e plugin custom.',
				'ref'         => 'F-11',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'code_php_dangerous_sinks',
			'category'    => 'code',
			'title'       => 'Scansione funzioni PHP pericolose / backdoor (OWASP A03)',
			'status'      => 'warn',
			'severity'    => 'high',
			'summary'     => sprintf( 'Rilevate %d chiamate a funzioni PHP pericolose in %d file, senza input utente diretto: verificare manualmente se sono falsi positivi.', $total_sinks, count( $hits ) ),
			'evidence'    => implode( ' | ', $evidence ),
			'target'      => 'wp-content/themes/<tema attivo>, wp-content/plugins/mdeangelis-*',
			'remediation' => 'Sostituisci o incapsula le chiamate a eval/assert/shell_exec/passthru/proc_open; se sono legittime, documentale e limita gli argomenti a valori interni non manipolabili.',
			'verify'      => 'Ispeziona i file elencati e conferma che nessun argomento dipenda da richieste HTTP dell’utente.',
			'ref'         => 'F-11',
		)
	);
}

/**
 * Check C-06: Rogue PHP files dropped inside wp-content/uploads (webshell / upload non filtrato).
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_uploads_rogue_php(): array {
	$uploads   = WP_CONTENT_DIR . '/uploads';
	$max_files = 2000;
	$max_depth = 5;
	$exts      = array( 'php', 'phtml', 'phar', 'php5', 'php7', 'pht' );

	if ( ! is_dir( $uploads ) || ! is_readable( $uploads ) || ! class_exists( 'RecursiveDirectoryIterator' ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'code_uploads_rogue_php',
				'category' => 'code',
				'title'    => 'File PHP abusivi dentro wp-content/uploads (C-06)',
				'status'   => 'skip',
				'severity' => 'high',
				'summary'  => 'Cartella wp-content/uploads assente o non leggibile: scansione non eseguibile.',
				'evidence' => 'Percorso verificato: ' . $uploads,
				'target'   => 'wp-content/uploads',
				'ref'      => 'F-11',
			)
		);
	}

	$hits    = array();
	$scanned = 0;

	// Read-only scan: the files are only listed, never executed or included.
	try {
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $uploads, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::SELF_FIRST
		);
		$it->setMaxDepth( $max_depth );
		foreach ( $it as $file ) {
			if ( ++$scanned > $max_files ) {
				break;
			}
			$rel = str_replace( $uploads, '', str_replace( '\\', '/', (string) $file->getPathname() ) );
			if ( preg_match( '#(^|/)(cache|\.git)(/|$)#', $rel ) ) {
				continue;
			}
			if ( ! $file->isFile() ) {
				continue;
			}
			$ext = strtolower( pathinfo( $file->getFilename(), PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, $exts, true ) ) {
				continue;
			}
			$hits[] = sprintf( 'uploads%s (%d byte)', $rel, (int) $file->getSize() );
		}
	} catch ( Exception $e ) {
		// Sottocartelle non leggibili: si prosegue con quanto raccolto.
	}

	if ( empty( $hits ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'code_uploads_rogue_php',
				'category' => 'code',
				'title'    => 'File PHP abusivi dentro wp-content/uploads (C-06)',
				'status'   => 'pass',
				'severity' => 'high',
				'summary'  => sprintf( 'Nessun file PHP eseguibile trovato nei %d file scansionati in wp-content/uploads (profondità massima %d).', $scanned, $max_depth ),
				'evidence' => 'Estensioni controllate: ' . implode( ', ', $exts ) . '. Cartelle cache e .git escluse.',
				'target'   => 'wp-content/uploads',
				'ref'      => 'F-11',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'code_uploads_rogue_php',
			'category'    => 'code',
			'title'       => 'File PHP abusivi dentro wp-content/uploads (C-06)',
			'status'      => 'fail',
			'severity'    => 'high',
			'summary'     => sprintf( 'Trovati %d file eseguibili (php/phtml/phar/php5/php7/pht) in wp-content/uploads su %d file scansionati: possibile webshell o upload non filtrato.', count( $hits ), $scanned ),
			'evidence'    => implode( ' | ', array_slice( $hits, 0, 10 ) ),
			'target'      => 'wp-content/uploads',
			'remediation' => 'Blocca l’esecuzione PHP in uploads/ applicando il fix write_uploads_htaccess e rimuovi manualmente i file elencati dopo averne ispezionato il contenuto.',
			'verify'      => 'Dopo il fix richiedi /wp-content/uploads/<file>.php e verifica la risposta 403, poi rilancia l’audit e conferma zero file PHP in uploads/.',
			'fix_id'      => 'write_uploads_htaccess',
			'ref'         => 'F-11',
		)
	);
}
