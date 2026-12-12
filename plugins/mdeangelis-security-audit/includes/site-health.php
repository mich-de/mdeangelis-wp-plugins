<?php
/**
 * WordPress Tools -> Site Health integration.
 *
 * Surfaces the latest mdeangelis-security-audit status inside WordPress native Site Health
 * without adding extra loopback overhead unless no scan has run yet.
 *
 * @package MHS_Security_Audit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register the Security Audit test in Site Health.
 *
 * @param array<string,mixed> $tests Registered Site Health tests.
 * @return array<string,mixed>
 */
function mhs_sec_audit_register_site_health_test( array $tests ): array {
	$tests['direct']['mhs_security_audit_summary'] = array(
		'label' => __( 'mdeangelis-security-audit', 'mhs-security-audit' ),
		'test'  => 'mhs_sec_audit_site_health_callback',
	);

	return $tests;
}
add_filter( 'site_status_tests', 'mhs_sec_audit_register_site_health_test' );

/**
 * Render the Site Health test result from the latest audit report.
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_site_health_callback(): array {
	$report = mhs_sec_audit_get_last_report();
	if ( ! is_array( $report ) ) {
		$report = mhs_sec_audit_run_all( 'site-health' );
	}

	$score = (int) ( $report['score'] ?? 0 );
	$grade = (string) ( $report['grade'] ?? '?' );
	$fails = (int) ( $report['counts']['fail'] ?? 0 );
	$warns = (int) ( $report['counts']['warn'] ?? 0 );
	$pass  = (int) ( $report['counts']['pass'] ?? 0 );
	$url   = mhs_sec_audit_admin_url();

	if ( $fails > 0 ) {
		$status = 'critical';
		$color  = 'red';
		$label  = sprintf(
			/* translators: 1: fails count, 2: score. */
			__( 'mdeangelis-security-audit: %1$d controllo/i FAIL (punteggio %2$d/100)', 'mhs-security-audit' ),
			$fails,
			$score
		);
	} elseif ( $warns > 0 ) {
		$status = 'recommended';
		$color  = 'orange';
		$label  = sprintf(
			/* translators: 1: warns count, 2: score. */
			__( 'mdeangelis-security-audit: 0 FAIL, %1$d avvisi (punteggio %2$d/100)', 'mhs-security-audit' ),
			$warns,
			$score
		);
	} else {
		$status = 'good';
		$color  = 'green';
		$label  = sprintf(
			/* translators: 1: score, 2: grade. */
			__( 'mdeangelis-security-audit superato (%1$d/100 — Grado %2$s)', 'mhs-security-audit' ),
			$score,
			$grade
		);
	}

	$description = sprintf(
		'<p>%s</p>',
		esc_html(
			sprintf(
				'Ultimo controllo: %s — %d PASS, %d WARN, %d FAIL.',
				wp_date( 'd/m/Y H:i', (int) ( $report['timestamp'] ?? time() ) ),
				$pass,
				$warns,
				$fails
			)
		)
	);

	return array(
		'label'       => $label,
		'status'      => $status,
		'badge'       => array(
			'label' => __( 'Sicurezza', 'mhs-security-audit' ),
			'color' => $color,
		),
		'description' => $description,
		'actions'     => sprintf(
			'<p><a class="button button-primary" href="%s">%s</a></p>',
			esc_url( $url ),
			esc_html__( 'Apri dashboard mdeangelis-security-audit', 'mhs-security-audit' )
		),
		'test'        => 'mhs_security_audit_summary',
	);
}