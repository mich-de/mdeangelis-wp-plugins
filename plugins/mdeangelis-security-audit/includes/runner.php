<?php
/**
 * Audit runner: executes checks, computes weighted score, stores history, and builds MD/JSON reports.
 *
 * @package MHS_Security_Audit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Category metadata for display and reporting.
 *
 * @return array<string,array{label:string,description:string}>
 */
function mhs_sec_audit_categories(): array {
	return array(
		'core' => array(
			'label'       => 'Core, Configurazione & File',
			'description' => 'HTTPS, PHP, aggiornamenti WordPress, utenti admin, permessi e regole .htaccess locali.',
		),
		'http' => array(
			'label'       => 'Header HTTP, CSP & Superficie Esposta',
			'description' => 'Probe non distruttivi su header di sicurezza, CSP, file sensibili, XML-RPC ed enumerazione utenti.',
		),
		'mhs'  => array(
			'label'       => 'Hardening Applicativo (MHS / Kross / MCP)',
			'description' => 'Controlli anti-regressione specifici per My Home Sorrento (AJAX, REST cache, Kross bounds/v6, /mcp, rate limiter).',
		),
		'code' => array(
			'label'       => 'Analisi Statica Codice & Sinks Cyber (OWASP)',
			'description' => 'Scansione read-only di SSRF, DOM XSS (innerHTML), privilege escalation, path traversal, funzioni PHP pericolose e file PHP abusivi in uploads/.',
		),
		'dns'  => array(
			'label'       => 'DNS & Autenticazione Email',
			'description' => 'Verifica record pubblici SPF, DMARC, DKIM e CAA sul dominio del sito.',
		),
		'tls'  => array(
			'label'       => 'Certificati SSL/TLS, CA/B Forum & NIST',
			'description' => 'Ispezione live certificato X.509, scadenza, durata max 200→100→47 giorni (SC-081v3), TLS 1.3, chiavi e readiness NIST PQC.',
		),
	);
}

/**
 * Execute a full security audit and persist the report + rolling history.
 *
 * @param string $trigger Who initiated the scan ('manual', 'cron', 'fix', 'site-health').
 * @return array<string,mixed>
 */
function mhs_sec_audit_run_all( string $trigger = 'manual' ): array {
	$started_at = microtime( true );

	$checks = array_merge(
		mhs_sec_audit_run_core_checks(),
		mhs_sec_audit_run_http_checks(),
		mhs_sec_audit_run_mhs_checks(),
		mhs_sec_audit_run_code_checks(),
		mhs_sec_audit_run_dns_checks(),
		function_exists( 'mhs_sec_audit_run_tls_and_hardening_checks' ) ? mhs_sec_audit_run_tls_and_hardening_checks() : array()
	);

	$counts = array(
		'pass' => 0,
		'warn' => 0,
		'fail' => 0,
		'skip' => 0,
		'info' => 0,
	);

	// Weighted score: high=10, medium=6, low=3. PASS=100%, WARN=50%, FAIL=0%. SKIP/INFO excluded from denominator.
	$severity_weight = array(
		'high'   => 10,
		'medium' => 6,
		'low'    => 3,
		'info'   => 0,
	);

	$earned_points = 0.0;
	$max_points    = 0.0;
	$fail_ids      = array();

	foreach ( $checks as $check ) {
		$status = (string) ( $check['status'] ?? 'info' );
		if ( isset( $counts[ $status ] ) ) {
			++$counts[ $status ];
		}

		if ( 'fail' === $status ) {
			$fail_ids[] = (string) ( $check['id'] ?? '' );
		}

		$weight = $severity_weight[ (string) ( $check['severity'] ?? 'medium' ) ] ?? 6;
		if ( $weight <= 0 || in_array( $status, array( 'skip', 'info' ), true ) ) {
			continue;
		}

		$max_points += $weight;
		if ( 'pass' === $status ) {
			$earned_points += $weight;
		} elseif ( 'warn' === $status ) {
			$earned_points += ( $weight * 0.5 );
		}
	}

	$score = $max_points > 0 ? (int) round( ( $earned_points / $max_points ) * 100 ) : 100;

	if ( $counts['fail'] > 0 && $score > 84 ) {
		// Cap score below "A" grade whenever an active FAIL exists.
		$score = 84;
	}

	$grade = mhs_sec_audit_score_grade( $score, $counts['fail'] );

	$previous = mhs_sec_audit_get_last_report();
	$prev_ids = is_array( $previous ) && isset( $previous['fail_ids'] ) && is_array( $previous['fail_ids'] )
		? $previous['fail_ids']
		: array();

	$new_fails = array_values( array_diff( $fail_ids, $prev_ids ) );

	$report = array(
		'version'     => MHS_SEC_AUDIT_VERSION,
		'site_url'    => home_url( '/' ),
		'timestamp'   => time(),
		'iso_time'    => gmdate( 'c' ),
		'duration_ms' => (int) round( ( microtime( true ) - $started_at ) * 1000 ),
		'trigger'     => $trigger,
		'score'       => $score,
		'grade'       => $grade,
		'counts'      => $counts,
		'fail_ids'    => $fail_ids,
		'new_fails'   => $new_fails,
		'hash'        => substr( hash( 'sha256', wp_json_encode( $fail_ids ) . '|' . $score ), 0, 12 ),
		'checks'      => $checks,
	);

	update_option( MHS_SEC_AUDIT_OPT_LAST_REPORT, $report, false );
	mhs_sec_audit_append_history( $report );

	return $report;
}

/**
 * Map numeric score + fail count to letter grade.
 *
 * @param int $score Numeric score 0..100.
 * @param int $fails Number of FAIL checks.
 * @return string
 */
function mhs_sec_audit_score_grade( int $score, int $fails ): string {
	if ( $score >= 92 && 0 === $fails ) {
		return 'A';
	}
	if ( $score >= 80 ) {
		return 'B';
	}
	if ( $score >= 65 ) {
		return 'C';
	}
	if ( $score >= 50 ) {
		return 'D';
	}
	return 'F';
}

/**
 * Retrieve the most recently stored audit report, or null if none exists yet.
 *
 * @return array<string,mixed>|null
 */
function mhs_sec_audit_get_last_report(): ?array {
	$report = get_option( MHS_SEC_AUDIT_OPT_LAST_REPORT, null );
	return is_array( $report ) && isset( $report['checks'] ) ? $report : null;
}

/**
 * Append a compact snapshot to the rolling scan history (last 10 scans).
 *
 * @param array<string,mixed> $report Full scan report.
 */
function mhs_sec_audit_append_history( array $report ): void {
	$history = get_option( MHS_SEC_AUDIT_OPT_HISTORY, array() );
	if ( ! is_array( $history ) ) {
		$history = array();
	}

	array_unshift(
		$history,
		array(
			'timestamp' => (int) ( $report['timestamp'] ?? time() ),
			'trigger'   => (string) ( $report['trigger'] ?? 'manual' ),
			'score'     => (int) ( $report['score'] ?? 0 ),
			'grade'     => (string) ( $report['grade'] ?? '?' ),
			'counts'    => $report['counts'] ?? array(),
		)
	);

	$history = array_slice( $history, 0, 10 );
	update_option( MHS_SEC_AUDIT_OPT_HISTORY, $history, false );
}

/**
 * Retrieve rolling scan history.
 *
 * @return array<int,array<string,mixed>>
 */
function mhs_sec_audit_get_history(): array {
	$history = get_option( MHS_SEC_AUDIT_OPT_HISTORY, array() );
	return is_array( $history ) ? $history : array();
}

/**
 * Render an audit report as clean GitHub-Flavored Markdown.
 *
 * @param array<string,mixed> $report Audit report array.
 * @return string
 */
function mhs_sec_audit_format_markdown( array $report ): string {
	$counts = (array) ( $report['counts'] ?? array() );
	$lines  = array(
		'# MHS Security Audit Report',
		'',
		sprintf( '- **Sito**: %s', (string) ( $report['site_url'] ?? home_url( '/' ) ) ),
		sprintf( '- **Data (UTC)**: %s', (string) ( $report['iso_time'] ?? gmdate( 'c' ) ) ),
		sprintf( '- **Trigger**: %s', (string) ( $report['trigger'] ?? 'manual' ) ),
		sprintf( '- **Punteggio**: %d/100 (Grado %s)', (int) ( $report['score'] ?? 0 ), (string) ( $report['grade'] ?? '?' ) ),
		sprintf(
			'- **Riepilogo**: %d PASS | %d WARN | %d FAIL | %d SKIP | %d INFO',
			(int) ( $counts['pass'] ?? 0 ),
			(int) ( $counts['warn'] ?? 0 ),
			(int) ( $counts['fail'] ?? 0 ),
			(int) ( $counts['skip'] ?? 0 ),
			(int) ( $counts['info'] ?? 0 )
		),
		'',
	);

	$categories = mhs_sec_audit_categories();
	$checks     = is_array( $report['checks'] ?? null ) ? $report['checks'] : array();

	foreach ( $categories as $cat_key => $cat_meta ) {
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

		$lines[] = '## ' . $cat_meta['label'];
		$lines[] = '';
		$lines[] = '| Stato | Sev | Controllo | Rif | Sintesi | Evidenza |';
		$lines[] = '|---|---|---|---|---|---|';

		foreach ( $cat_checks as $c ) {
			$lines[] = sprintf(
				'| **%s** | %s | %s | %s | %s | %s |',
				strtoupper( (string) ( $c['status'] ?? '' ) ),
				strtoupper( (string) ( $c['severity'] ?? '' ) ),
				mhs_sec_audit_md_cell( (string) ( $c['title'] ?? '' ) ),
				mhs_sec_audit_md_cell( (string) ( $c['ref'] ?? '-' ) ),
				mhs_sec_audit_md_cell( (string) ( $c['summary'] ?? '' ) ),
				mhs_sec_audit_md_cell( (string) ( $c['evidence'] ?? '' ) )
			);
		}

		$lines[] = '';
	}

	$actions = array_values(
		array_filter(
			$checks,
			static function ( $c ): bool {
				return in_array( $c['status'] ?? '', array( 'fail', 'warn' ), true ) && '' !== (string) ( $c['remediation'] ?? '' );
			}
		)
	);

	if ( ! empty( $actions ) ) {
		$lines[] = '## Azioni consigliate';
		$lines[] = '';
		foreach ( $actions as $act ) {
			$lines[] = sprintf(
				'- **[%s] %s**: %s',
				strtoupper( (string) ( $act['status'] ?? '' ) ),
				(string) ( $act['title'] ?? '' ),
				(string) ( $act['remediation'] ?? '' )
			);
		}
		$lines[] = '';
	}

	return implode( "\n", $lines );
}

/**
 * Sanitize a string for safe inclusion inside a Markdown table cell.
 *
 * @param string $value Raw cell text.
 * @return string
 */
function mhs_sec_audit_md_cell( string $value ): string {
	$clean = str_replace( array( "\r\n", "\r", "\n" ), ' ', $value );
	return str_replace( '|', '\\|', $clean );
}

/**
 * Build a detailed, structured remediation prompt ready to hand off to an AI coding/security agent.
 *
 * Groups FAIL items as Urgent and WARN items as Recommended, ordered by severity
 * (HIGH -> MEDIUM -> LOW), with live evidence, target paths, exact remediations,
 * verification criteria, and safe execution constraints.
 *
 * @param array<string,mixed> $report       Audit report array.
 * @param bool                $include_warn Whether to include recommended WARN items.
 * @return string
 */
function mhs_sec_audit_build_ai_prompt( array $report, bool $include_warn = true ): string {
	$checks = is_array( $report['checks'] ?? null ) ? $report['checks'] : array();
	$counts = is_array( $report['counts'] ?? null ) ? $report['counts'] : array();

	$sev_order = array(
		'high'   => 1,
		'medium' => 2,
		'low'    => 3,
		'info'   => 4,
	);

	$sort_by_sev = static function ( array $a, array $b ) use ( $sev_order ): int {
		$sa = $sev_order[ (string) ( $a['severity'] ?? 'medium' ) ] ?? 2;
		$sb = $sev_order[ (string) ( $b['severity'] ?? 'medium' ) ] ?? 2;
		if ( $sa !== $sb ) {
			return $sa <=> $sb;
		}
		return strcmp( (string) ( $a['id'] ?? '' ), (string) ( $b['id'] ?? '' ) );
	};

	$fails = array_values(
		array_filter(
			$checks,
			static function ( $c ): bool {
				return 'fail' === ( $c['status'] ?? '' );
			}
		)
	);
	usort( $fails, $sort_by_sev );

	$warns = array_values(
		array_filter(
			$checks,
			static function ( $c ): bool {
				return 'warn' === ( $c['status'] ?? '' );
			}
		)
	);
	usort( $warns, $sort_by_sev );

	$site_url   = (string) ( $report['site_url'] ?? home_url( '/' ) );
	$wp_version = get_bloginfo( 'version' );
	$theme      = wp_get_theme();
	$theme_name = $theme->get_stylesheet() . ' (' . $theme->get( 'Version' ) . ')';

	$lines = array(
		'Agisci come Senior WordPress & Application Security Engineer (OWASP / hardening PHP / LiteSpeed / DNS).',
		sprintf( 'Analizza e risolvi i problemi di sicurezza rilevati da mdeangelis-security-audit su %s.', $site_url ),
		'',
		'## Contesto Ambiente',
		sprintf( '- **Sito**: %s', $site_url ),
		sprintf( '- **WordPress**: %s | **PHP**: %s | **Tema attivo**: %s', $wp_version, PHP_VERSION, $theme_name ),
		sprintf( '- **Data scansione (UTC)**: %s', (string) ( $report['iso_time'] ?? gmdate( 'c' ) ) ),
		sprintf(
			'- **Esito attuale**: Punteggio %d/100 (Grado %s) — %d FAIL (urgenti) | %d WARN (consigliati) | %d PASS',
			(int) ( $report['score'] ?? 0 ),
			(string) ( $report['grade'] ?? '?' ),
			count( $fails ),
			count( $warns ),
			(int) ( $counts['pass'] ?? 0 )
		),
		'',
	);

	if ( empty( $fails ) && ( ! $include_warn || empty( $warns ) ) ) {
		$lines[] = '## Esito';
		$lines[] = 'Nessun errore urgente (FAIL)' . ( $include_warn ? ' né avviso consigliato (WARN)' : '' ) . ' rilevato in questa scansione. Non sono richieste modifiche immediate.';
		return implode( "\n", $lines );
	}

	$lines[] = '## 1. ERRORI URGENTI DA RISOLVERE SUBITO (FAIL)';
	if ( empty( $fails ) ) {
		$lines[] = 'Nessun errore critico/urgente (0 FAIL).';
	} else {
		foreach ( $fails as $idx => $item ) {
			$lines = array_merge( $lines, mhs_sec_audit_format_prompt_item( $idx + 1, $item, 'URGENTE' ) );
		}
	}
	$lines[] = '';

	if ( $include_warn ) {
		$lines[] = '## 2. MIGLIORAMENTI CONSIGLIATI (WARN)';
		if ( empty( $warns ) ) {
			$lines[] = 'Nessun miglioramento consigliato (0 WARN).';
		} else {
			foreach ( $warns as $idx => $item ) {
				$lines = array_merge( $lines, mhs_sec_audit_format_prompt_item( $idx + 1, $item, 'CONSIGLIATO' ) );
			}
		}
		$lines[] = '';
	}

	$lines[] = '## 3. VINCOLI DI ESECUZIONE';
	$lines[] = '- Applica solo modifiche minime, mirate e reversibili; nessuna disattivazione di plugin o tema se non esplicitamente richiesta.';
	$lines[] = '- Non modificare wp-config.php, il .htaccess root o il database senza un backup preventivo e senza indicare come ripristinarlo.';
	$lines[] = '- Non introdurre credenziali, token o URL privati nel codice o in file versionati.';
	$lines[] = '- Al termine, rilancia la scansione da WP-Admin → Security Audit e conferma che gli ID FAIL elencati sopra risultino PASS o SKIP motivato.';
	$lines[] = '';

	return implode( "\n", $lines );
}

/**
 * Format a single FAIL/WARN check as a block of instruction lines for an AI agent.
 *
 * @param int                  $idx  Progressive number inside its block (1-based).
 * @param array<string,mixed>  $item Check result array.
 * @param string               $kind Block label, e.g. 'URGENTE' or 'CONSIGLIATO'.
 * @return array<int,string>
 */
function mhs_sec_audit_format_prompt_item( int $idx, array $item, string $kind ): array {
	$title    = trim( wp_strip_all_tags( (string) ( $item['title'] ?? '' ) ) );
	$summary  = trim( wp_strip_all_tags( (string) ( $item['summary'] ?? '' ) ) );
	$evidence = trim( wp_strip_all_tags( (string) ( $item['evidence'] ?? '' ) ) );
	$target   = trim( (string) ( $item['target'] ?? '' ) );
	$fix      = trim( (string) ( $item['remediation'] ?? '' ) );
	$verify   = trim( (string) ( $item['verify'] ?? '' ) );
	$ref      = trim( (string) ( $item['ref'] ?? '' ) );
	$fix_id   = trim( (string) ( $item['fix_id'] ?? '' ) );

	$lines   = array();
	$lines[] = sprintf(
		'### %s %d — %s',
		$kind,
		$idx,
		'' !== $title ? $title : 'Controllo senza titolo'
	);
	$lines[] = sprintf(
		'- **ID controllo**: `%s` | **Severità**: %s | **Stato**: %s',
		(string) ( $item['id'] ?? '-' ),
		strtoupper( (string) ( $item['severity'] ?? 'medium' ) ),
		strtoupper( (string) ( $item['status'] ?? '' ) )
	);

	if ( '' !== $ref ) {
		$lines[] = sprintf( '- **Riferimento audit**: %s', $ref );
	}

	if ( '' !== $summary ) {
		$lines[] = sprintf( '- **Problema**: %s', mhs_sec_audit_md_cell( $summary ) );
	}

	if ( '' !== $evidence ) {
		$lines[] = sprintf( '- **Evidenza live**: %s', mhs_sec_audit_md_cell( $evidence ) );
	}

	if ( '' !== $target ) {
		$lines[] = sprintf( '- **Target**: `%s`', $target );
	}

	if ( '' !== $fix_id ) {
		$lines[] = sprintf( '- **Fix 1-click disponibile**: `%s` (WP-Admin → Security Audit)', $fix_id );
	}

	if ( '' !== $fix ) {
		$lines[] = sprintf( '- **Azione richiesta**: %s', $fix );
	}

	if ( '' !== $verify ) {
		$lines[] = sprintf( '- **Criterio di verifica**: %s', $verify );
	}

	$lines[] = '';

	return $lines;
}