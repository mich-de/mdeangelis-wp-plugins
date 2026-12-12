<?php
/**
 * Scheduled WP-Cron audits, executive HTML bilingual (IT/EN) multi-recipient email reports, and admin notices.
 *
 * @package MHS_Security_Audit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Synchronize WP-Cron schedule with current plugin settings.
 */
function mhs_sec_audit_sync_schedule(): void {
	$settings  = mhs_sec_audit_get_settings();
	$frequency = (string) $settings['schedule'];

	$existing = wp_get_scheduled_event( MHS_SEC_AUDIT_CRON_HOOK );

	if ( 'disabled' === $frequency ) {
		wp_clear_scheduled_hook( MHS_SEC_AUDIT_CRON_HOOK );
		return;
	}

	if ( $existing && isset( $existing->schedule ) && $existing->schedule === $frequency ) {
		return;
	}

	wp_clear_scheduled_hook( MHS_SEC_AUDIT_CRON_HOOK );

	// Start first scheduled scan in ~1 hour so activation doesn't slow down the request.
	wp_schedule_event( time() + HOUR_IN_SECONDS, $frequency, MHS_SEC_AUDIT_CRON_HOOK );
}

/**
 * Translate a check category key into Italian or English for email reports.
 *
 * @param string $cat_key Category key.
 * @param string $lang    'it' or 'en'.
 * @return string
 */
function mhs_sec_audit_email_cat_label( string $cat_key, string $lang ): string {
	$labels = array(
		'it' => array(
			'core' => 'Core, Configurazione & File',
			'http' => 'Header HTTP, CSP & Superficie Esposta',
			'mhs'  => 'Hardening Applicativo (MHS / Kross / MCP)',
			'code' => 'Analisi Statica Codice & OWASP',
			'dns'  => 'DNS & Autenticazione Email',
		),
		'en' => array(
			'core' => 'WordPress Core, Config & Filesystem',
			'http' => 'HTTP Headers, CSP & Exposed Surface',
			'mhs'  => 'Application Hardening (MHS / Kross / MCP)',
			'code' => 'Static Code Analysis & OWASP Sinks',
			'dns'  => 'DNS & Email Authentication',
		),
	);

	return $labels[ $lang ][ $cat_key ] ?? strtoupper( $cat_key );
}

/**
 * Render one detailed FAIL or WARN finding card in inline-styled email HTML.
 *
 * @param array<string,mixed> $item Check result array.
 * @param string              $lang 'it' or 'en'.
 * @return string
 */
function mhs_sec_audit_email_finding_card( array $item, string $lang ): string {
	$status    = (string) ( $item['status'] ?? 'warn' );
	$is_fail   = 'fail' === $status;
	$border    = $is_fail ? '#dc2626' : '#d97706';
	$bg        = $is_fail ? '#fff7f7' : '#fffdf4';
	$badge_bg  = $is_fail ? '#fee2e2' : '#fef3c7';
	$badge_fg  = $is_fail ? '#991b1b' : '#92400e';
	$sev       = strtoupper( (string) ( $item['severity'] ?? 'medium' ) );
	$ref       = (string) ( $item['ref'] ?? '' );
	$title     = (string) ( $item['title'] ?? '' );
	$summary   = (string) ( $item['summary'] ?? '' );
	$evidence  = (string) ( $item['evidence'] ?? '' );
	$target    = (string) ( $item['target'] ?? '' );
	$remedy    = (string) ( $item['remediation'] ?? '' );

	$lbl_ev   = 'en' === $lang ? 'Evidence:' : 'Evidenza:';
	$lbl_tgt  = 'en' === $lang ? 'Target:' : 'Target / File:';
	$lbl_rem  = 'en' === $lang ? 'Recommended action:' : 'Azione consigliata:';

	$html  = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 12px 0;border:1px solid #e2e8f0;border-left:4px solid ' . $border . ';border-radius:6px;background:' . $bg . ';">';
	$html .= '<tr><td style="padding:12px 14px;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;">';

	$html .= '<div style="margin:0 0 6px 0;">';
	$html .= '<span style="display:inline-block;padding:2px 8px;border-radius:12px;font-size:11px;font-weight:700;background:' . $badge_bg . ';color:' . $badge_fg . ';margin-right:6px;">' . esc_html( strtoupper( $status ) ) . '</span>';
	$html .= '<span style="display:inline-block;padding:2px 6px;border-radius:4px;font-size:10px;font-weight:700;background:#e2e8f0;color:#334155;margin-right:6px;">' . esc_html( $sev ) . '</span>';
	if ( '' !== $ref ) {
		$html .= '<span style="font-size:11px;color:#64748b;font-family:Consolas,Menlo,monospace;">' . esc_html( $ref ) . '</span>';
	}
	$html .= '</div>';

	$html .= '<div style="font-size:14px;font-weight:700;color:#0f172a;margin:0 0 4px 0;">' . esc_html( $title ) . '</div>';
	$html .= '<div style="font-size:13px;line-height:1.45;color:#334155;margin:0 0 8px 0;">' . esc_html( $summary ) . '</div>';

	if ( '' !== $evidence ) {
		$html .= '<div style="font-size:12px;line-height:1.45;color:#475569;margin:0 0 5px 0;"><strong>' . esc_html( $lbl_ev ) . '</strong> <code style="background:#f1f5f9;padding:2px 5px;border-radius:3px;font-family:Consolas,Menlo,monospace;font-size:11px;color:#0f172a;">' . esc_html( $evidence ) . '</code></div>';
	}

	if ( '' !== $target ) {
		$html .= '<div style="font-size:12px;line-height:1.45;color:#475569;margin:0 0 5px 0;"><strong>' . esc_html( $lbl_tgt ) . '</strong> <code style="background:#f1f5f9;padding:2px 5px;border-radius:3px;font-family:Consolas,Menlo,monospace;font-size:11px;color:#0f172a;">' . esc_html( $target ) . '</code></div>';
	}

	if ( '' !== $remedy ) {
		$html .= '<div style="font-size:12.5px;line-height:1.45;color:#0f172a;margin:6px 0 0 0;padding-top:6px;border-top:1px dashed #cbd5e1;"><strong>' . esc_html( $lbl_rem ) . '</strong> ' . esc_html( $remedy ) . '</div>';
	}

	$html .= '</td></tr></table>';

	return $html;
}

/**
 * Build an executive, email-client-safe HTML security report in Italian or English.
 *
 * @param array<string,mixed> $report  Audit report array.
 * @param string              $lang    'it' or 'en'.
 * @param bool                $is_test Whether this is a test notification.
 * @return string
 */
function mhs_sec_audit_build_html_email( array $report, string $lang, bool $is_test = false ): string {
	$en        = 'en' === $lang;
	$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$site_url  = (string) ( $report['site_url'] ?? home_url( '/' ) );
	$host      = (string) wp_parse_url( $site_url, PHP_URL_HOST );
	$score     = (int) ( $report['score'] ?? 0 );
	$grade     = (string) ( $report['grade'] ?? '?' );
	$pass      = (int) ( $report['counts']['pass'] ?? 0 );
	$warns     = (int) ( $report['counts']['warn'] ?? 0 );
	$fails     = (int) ( $report['counts']['fail'] ?? 0 );
	$checks    = is_array( $report['checks'] ?? null ) ? $report['checks'] : array();
	$total     = count( $checks );
	$dash_url  = mhs_sec_audit_admin_url();
	$date_fmt  = $en ? wp_date( 'Y-m-d H:i T', (int) ( $report['timestamp'] ?? time() ) ) : wp_date( 'd/m/Y H:i T', (int) ( $report['timestamp'] ?? time() ) );
	$wp_ver    = get_bloginfo( 'version' );
	$theme     = wp_get_theme();
	$theme_str = $theme->get_stylesheet() . ' ' . $theme->get( 'Version' );

	$score_bg  = $fails > 0 ? '#dc2626' : ( $score >= 90 ? '#16a34a' : '#d97706' );
	$status_tx = $fails > 0
		? ( $en ? 'Action Required — Urgent Issues Detected' : 'Azione richiesta — Rilevati errori urgenti' )
		: ( $warns > 0
			? ( $en ? 'Good Security Posture — Recommended Improvements Available' : 'Buono stato di sicurezza — Miglioramenti consigliati disponibili' )
			: ( $en ? 'Excellent — All Security Checks Passed' : 'Eccellente — Tutti i controlli di sicurezza superati' ) );

	$sev_order = array( 'high' => 1, 'medium' => 2, 'low' => 3, 'info' => 4 );
	$sorter    = static function ( array $a, array $b ) use ( $sev_order ): int {
		$sa = $sev_order[ (string) ( $a['severity'] ?? 'medium' ) ] ?? 2;
		$sb = $sev_order[ (string) ( $b['severity'] ?? 'medium' ) ] ?? 2;
		return $sa !== $sb ? ( $sa <=> $sb ) : strcmp( (string) ( $a['id'] ?? '' ), (string) ( $b['id'] ?? '' ) );
	};

	$fail_items = array_values( array_filter( $checks, static function ( $c ): bool { return 'fail' === ( $c['status'] ?? '' ); } ) );
	$warn_items = array_values( array_filter( $checks, static function ( $c ): bool { return 'warn' === ( $c['status'] ?? '' ); } ) );
	$pass_items = array_values( array_filter( $checks, static function ( $c ): bool { return 'pass' === ( $c['status'] ?? '' ); } ) );
	usort( $fail_items, $sorter );
	usort( $warn_items, $sorter );

	// Category aggregation.
	$cat_keys = array( 'core', 'http', 'mhs', 'code', 'dns' );
	$cat_rows = '';
	foreach ( $cat_keys as $ck ) {
		$items = array_values( array_filter( $checks, static function ( $c ) use ( $ck ): bool { return ( $c['category'] ?? '' ) === $ck; } ) );
		if ( empty( $items ) ) {
			continue;
		}
		$cp = count( array_filter( $items, static function ( $c ): bool { return 'pass' === ( $c['status'] ?? '' ); } ) );
		$cw = count( array_filter( $items, static function ( $c ): bool { return 'warn' === ( $c['status'] ?? '' ); } ) );
		$cf = count( array_filter( $items, static function ( $c ): bool { return 'fail' === ( $c['status'] ?? '' ); } ) );

		$pill_bg = $cf > 0 ? '#fee2e2' : ( $cw > 0 ? '#fef3c7' : '#dcfce7' );
		$pill_fg = $cf > 0 ? '#991b1b' : ( $cw > 0 ? '#92400e' : '#166534' );
		$pill_tx = $cf > 0 ? ( $cf . ' FAIL' ) : ( $cw > 0 ? ( $cw . ' WARN' ) : 'OK' );

		$cat_rows .= '<tr>'
			. '<td style="padding:8px 10px;border-bottom:1px solid #f1f5f9;font-size:13px;color:#0f172a;font-weight:600;">' . esc_html( mhs_sec_audit_email_cat_label( $ck, $lang ) ) . '</td>'
			. '<td style="padding:8px 10px;border-bottom:1px solid #f1f5f9;font-size:12px;color:#475569;text-align:center;">' . esc_html( $cp . ' / ' . count( $items ) ) . '</td>'
			. '<td style="padding:8px 10px;border-bottom:1px solid #f1f5f9;text-align:right;"><span style="display:inline-block;padding:2px 8px;border-radius:12px;font-size:11px;font-weight:700;background:' . $pill_bg . ';color:' . $pill_fg . ';">' . esc_html( $pill_tx ) . '</span></td>'
			. '</tr>';
	}

	$preheader = sprintf(
		'%s %d/100 (%s) — %d FAIL, %d WARN, %d PASS — %s',
		$en ? 'Security Score' : 'Punteggio sicurezza',
		$score,
		$grade,
		$fails,
		$warns,
		$pass,
		$host
	);

	ob_start();
	?>
<!doctype html>
<html lang="<?php echo esc_attr( $lang ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?php echo esc_html( $site_name ); ?> — Security Audit</title>
</head>
<body style="margin:0;padding:0;background:#f1f5f9;color:#0f172a;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;"><?php echo esc_html( $preheader ); ?></div>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;padding:24px 12px;">
<tr><td align="center">

<table role="presentation" width="660" cellpadding="0" cellspacing="0" style="max-width:660px;width:100%;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e2e8f0;box-shadow:0 4px 16px rgba(15,23,42,0.06);">

	<!-- Dark Executive Header -->
	<tr>
		<td style="background:#0f172a;padding:24px 28px;color:#f8fafc;">
			<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
				<tr>
					<td style="vertical-align:top;">
						<div style="font-size:11px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;color:#38bdf8;margin:0 0 6px 0;">
							mdeangelis-security-audit<?php echo $is_test ? ' · TEST' : ''; ?>
						</div>
						<div style="font-size:21px;font-weight:800;color:#ffffff;line-height:1.25;margin:0 0 6px 0;">
							<?php echo esc_html( $en ? 'Website Security Audit Report' : 'Report Sicurezza del Sito' ); ?>
						</div>
						<div style="font-size:13px;color:#cbd5e1;margin:0 0 8px 0;">
							<?php echo esc_html( $site_name ); ?> · <a href="<?php echo esc_url( $site_url ); ?>" style="color:#7dd3fc;text-decoration:none;"><?php echo esc_html( $host ); ?></a>
						</div>
						<div style="font-size:11.5px;color:#94a3b8;">
							<?php echo esc_html( $date_fmt ); ?> · WP <?php echo esc_html( $wp_ver ); ?> · PHP <?php echo esc_html( PHP_VERSION ); ?> · <?php echo esc_html( $theme_str ); ?>
						</div>
					</td>
					<td align="right" style="vertical-align:middle;width:110px;padding-left:14px;">
						<div style="width:92px;height:92px;border-radius:50%;background:<?php echo esc_attr( $score_bg ); ?>;text-align:center;color:#ffffff;display:inline-block;">
							<div style="font-size:30px;font-weight:800;line-height:1;padding-top:20px;"><?php echo esc_html( $grade ); ?></div>
							<div style="font-size:12px;font-weight:700;margin-top:4px;"><?php echo esc_html( $score . '/100' ); ?></div>
						</div>
					</td>
				</tr>
			</table>
		</td>
	</tr>

	<!-- Status Banner -->
	<tr>
		<td style="background:#f8fafc;padding:12px 28px;border-bottom:1px solid #e2e8f0;font-size:13px;font-weight:600;color:#1e293b;">
			<?php echo esc_html( $status_tx ); ?>
		</td>
	</tr>

	<!-- KPI Strip -->
	<tr>
		<td style="padding:20px 28px 10px 28px;">
			<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
				<tr>
					<td width="25%" style="padding:0 5px 0 0;">
						<div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:12px 8px;text-align:center;">
							<div style="font-size:22px;font-weight:800;color:#15803d;line-height:1.1;"><?php echo esc_html( (string) $pass ); ?></div>
							<div style="font-size:10.5px;font-weight:700;color:#166534;letter-spacing:0.05em;margin-top:3px;">PASS</div>
						</div>
					</td>
					<td width="25%" style="padding:0 5px;">
						<div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:12px 8px;text-align:center;">
							<div style="font-size:22px;font-weight:800;color:#b45309;line-height:1.1;"><?php echo esc_html( (string) $warns ); ?></div>
							<div style="font-size:10.5px;font-weight:700;color:#92400e;letter-spacing:0.05em;margin-top:3px;">WARN</div>
						</div>
					</td>
					<td width="25%" style="padding:0 5px;">
						<div style="background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:12px 8px;text-align:center;">
							<div style="font-size:22px;font-weight:800;color:#b91c1c;line-height:1.1;"><?php echo esc_html( (string) $fails ); ?></div>
							<div style="font-size:10.5px;font-weight:700;color:#991b1b;letter-spacing:0.05em;margin-top:3px;">FAIL</div>
						</div>
					</td>
					<td width="25%" style="padding:0 0 0 5px;">
						<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px 8px;text-align:center;">
							<div style="font-size:22px;font-weight:800;color:#0f172a;line-height:1.1;"><?php echo esc_html( (string) $total ); ?></div>
							<div style="font-size:10.5px;font-weight:700;color:#475569;letter-spacing:0.05em;margin-top:3px;"><?php echo esc_html( $en ? 'CHECKS' : 'CONTROLLI' ); ?></div>
						</div>
					</td>
				</tr>
			</table>
		</td>
	</tr>

	<!-- Category Breakdown -->
	<tr>
		<td style="padding:14px 28px 10px 28px;">
			<div style="font-size:14px;font-weight:700;color:#0f172a;margin:0 0 8px 0;">
				<?php echo esc_html( $en ? 'Category Breakdown' : 'Riepilogo per Categoria' ); ?>
			</div>
			<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e2e8f0;border-radius:8px;overflow:hidden;">
				<tr style="background:#f8fafc;">
					<th align="left" style="padding:8px 10px;font-size:11px;text-transform:uppercase;letter-spacing:0.04em;color:#64748b;border-bottom:1px solid #e2e8f0;"><?php echo esc_html( $en ? 'Area' : 'Area' ); ?></th>
					<th align="center" style="padding:8px 10px;font-size:11px;text-transform:uppercase;letter-spacing:0.04em;color:#64748b;border-bottom:1px solid #e2e8f0;"><?php echo esc_html( $en ? 'Passed' : 'Superati' ); ?></th>
					<th align="right" style="padding:8px 10px;font-size:11px;text-transform:uppercase;letter-spacing:0.04em;color:#64748b;border-bottom:1px solid #e2e8f0;"><?php echo esc_html( $en ? 'Status' : 'Stato' ); ?></th>
				</tr>
				<?php
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every cell inside $cat_rows is escaped above.
				echo $cat_rows;
				?>
			</table>
		</td>
	</tr>

	<!-- Urgent FAIL Section -->
	<tr>
		<td style="padding:14px 28px 6px 28px;">
			<div style="font-size:15px;font-weight:700;color:#991b1b;margin:0 0 10px 0;">
				<?php echo esc_html( $en ? '1. Urgent Issues (FAIL)' : '1. Errori Urgenti da Risolvere (FAIL)' ); ?>
			</div>
			<?php if ( empty( $fail_items ) ) : ?>
				<div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:6px;padding:12px 14px;font-size:13px;color:#166534;">
					<?php echo esc_html( $en ? 'No urgent security failures detected on this scan (0 FAIL).' : 'Nessun errore critico o urgente rilevato in questa scansione (0 FAIL).' ); ?>
				</div>
			<?php else : ?>
				<?php
				foreach ( $fail_items as $fi ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside mhs_sec_audit_email_finding_card().
					echo mhs_sec_audit_email_finding_card( $fi, $lang );
				}
				?>
			<?php endif; ?>
		</td>
	</tr>

	<!-- Recommended WARN Section -->
	<?php if ( ! empty( $warn_items ) ) : ?>
		<tr>
			<td style="padding:14px 28px 6px 28px;">
				<div style="font-size:15px;font-weight:700;color:#92400e;margin:0 0 10px 0;">
					<?php echo esc_html( $en ? '2. Recommended Improvements (WARN)' : '2. Miglioramenti Consigliati (WARN)' ); ?>
				</div>
				<?php
				foreach ( $warn_items as $wi ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside mhs_sec_audit_email_finding_card().
					echo mhs_sec_audit_email_finding_card( $wi, $lang );
				}
				?>
			</td>
		</tr>
	<?php endif; ?>

	<!-- Compact Passed Checks Summary -->
	<?php if ( ! empty( $pass_items ) ) : ?>
		<tr>
			<td style="padding:14px 28px 6px 28px;">
				<div style="font-size:14px;font-weight:700;color:#166534;margin:0 0 8px 0;">
					<?php
					echo esc_html(
						sprintf(
							$en ? 'Passed Security Controls (%d)' : 'Controlli Superati (%d)',
							count( $pass_items )
						)
					);
					?>
				</div>
				<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:10px 14px;font-size:12px;line-height:1.65;color:#334155;">
					<?php foreach ( $pass_items as $pi ) : ?>
						<div>&#10003; <?php echo esc_html( (string) ( $pi['title'] ?? '' ) ); ?></div>
					<?php endforeach; ?>
				</div>
			</td>
		</tr>
	<?php endif; ?>

	<!-- CTA Button -->
	<tr>
		<td style="padding:20px 28px 24px 28px;text-align:center;">
			<a href="<?php echo esc_url( $dash_url ); ?>" style="display:inline-block;background:#0284c7;color:#ffffff;text-decoration:none;font-size:14px;font-weight:700;padding:12px 24px;border-radius:8px;">
				<?php echo esc_html( $en ? 'Open Security Audit Dashboard & AI Prompt →' : 'Apri Dashboard Security Audit & Prompt AI →' ); ?>
			</a>
			<div style="font-size:11.5px;color:#64748b;margin-top:8px;">
				<?php echo esc_html( $en ? 'Includes 1-click guided fixes, full JSON/Markdown export, and ready-to-paste AI remediation prompt.' : 'Include fix guidati 1-click con backup, export JSON/Markdown e prompt pronto per agente AI.' ); ?>
			</div>
		</td>
	</tr>

	<!-- Footer -->
	<tr>
		<td style="background:#f8fafc;border-top:1px solid #e2e8f0;padding:16px 28px;text-align:center;font-size:11.5px;color:#64748b;line-height:1.5;">
			<?php
			echo esc_html(
				sprintf(
					$en
						? 'Automated security report generated by mdeangelis-security-audit v%s for %s.'
						: 'Report di sicurezza generato automaticamente da mdeangelis-security-audit v%s per %s.',
					MHS_SEC_AUDIT_VERSION,
					$host
				)
			);
			?>
			<br>
			Developed by <a href="https://mdeangelis.me" style="color:#0284c7;text-decoration:none;">mdeangelis</a> · <a href="mailto:mic.deangelis@gmail.com" style="color:#0284c7;text-decoration:none;">mic.deangelis@gmail.com</a>
		</td>
	</tr>

</table>

</td></tr>
</table>
</body>
</html>
	<?php

	return (string) ob_get_clean();
}

/**
 * Send an executive HTML security audit notification email to all configured recipients in IT or EN.
 *
 * @param array<string,mixed> $report  Audit report array.
 * @param bool                $is_test Whether this is a manual test email.
 * @return array{ok:bool,sent_to:array<int,string>,lang:string}
 */
function mhs_sec_audit_send_alert_email( array $report, bool $is_test = false ): array {
	$settings   = mhs_sec_audit_get_settings();
	$recipients = is_array( $settings['alert_emails'] ?? null ) ? $settings['alert_emails'] : array();
	$lang       = ( 'en' === ( $settings['alert_lang'] ?? 'it' ) ) ? 'en' : 'it';

	if ( empty( $recipients ) ) {
		return array(
			'ok'      => false,
			'sent_to' => array(),
			'lang'    => $lang,
		);
	}

	$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$score     = (int) ( $report['score'] ?? 0 );
	$grade     = (string) ( $report['grade'] ?? '?' );
	$warns     = (int) ( $report['counts']['warn'] ?? 0 );
	$fails     = (int) ( $report['counts']['fail'] ?? 0 );
	$prefix    = $is_test ? '[TEST] ' : '';

	$subject = 'en' === $lang
		? sprintf( '%s[%s] Security Audit Report — Score %d/100 (Grade %s) | %d FAIL, %d WARN', $prefix, $site_name, $score, $grade, $fails, $warns )
		: sprintf( '%s[%s] Report Sicurezza — Punteggio %d/100 (Grado %s) | %d FAIL, %d WARN', $prefix, $site_name, $score, $grade, $fails, $warns );

	$html    = mhs_sec_audit_build_html_email( $report, $lang, $is_test );
	$headers = array(
		'Content-Type: text/html; charset=UTF-8',
	);

	$sent = wp_mail( $recipients, $subject, $html, $headers );

	return array(
		'ok'      => (bool) $sent,
		'sent_to' => $recipients,
		'lang'    => $lang,
	);
}

/**
 * Cron callback: run full audit and send email notification if alert criteria match.
 */
function mhs_sec_audit_cron_callback(): void {
	$previous = mhs_sec_audit_get_last_report();
	$report   = mhs_sec_audit_run_all( 'cron' );
	$settings = mhs_sec_audit_get_settings();

	if ( empty( $settings['email_alerts'] ) || empty( $settings['alert_emails'] ) ) {
		return;
	}

	$fails      = (int) ( $report['counts']['fail'] ?? 0 );
	$new_fails  = is_array( $report['new_fails'] ?? null ) ? $report['new_fails'] : array();
	$prev_score = is_array( $previous ) ? (int) ( $previous['score'] ?? 100 ) : 100;
	$score_drop = (int) ( $report['score'] ?? 100 ) < $prev_score;

	if ( ! empty( $settings['alert_only_fails'] ) ) {
		if ( 0 === $fails ) {
			return;
		}
		// Avoid repeating identical email every week if nothing changed since last report.
		if ( is_array( $previous ) && empty( $new_fails ) && ! $score_drop && ( $previous['hash'] ?? '' ) === ( $report['hash'] ?? '' ) ) {
			return;
		}
	}

	mhs_sec_audit_send_alert_email( $report, false );
}
add_action( MHS_SEC_AUDIT_CRON_HOOK, 'mhs_sec_audit_cron_callback' );

/**
 * Show a dismissible admin notice when the latest scan has one or more FAIL results.
 */
function mhs_sec_audit_admin_fail_notice(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( $screen && 'toplevel_page_' . MHS_SEC_AUDIT_PAGE_SLUG === $screen->id ) {
		return;
	}

	$report = mhs_sec_audit_get_last_report();
	if ( ! is_array( $report ) ) {
		return;
	}

	$fails = (int) ( $report['counts']['fail'] ?? 0 );
	if ( $fails <= 0 ) {
		return;
	}

	$hash      = (string) ( $report['hash'] ?? '' );
	$dismissed = (string) get_user_meta( get_current_user_id(), 'mhs_sec_audit_dismissed_notice', true );
	if ( '' !== $hash && $dismissed === $hash ) {
		return;
	}

	$audit_url   = mhs_sec_audit_admin_url();
	$dismiss_url = wp_nonce_url(
		add_query_arg(
			array(
				'action' => 'mhs_sec_audit_dismiss_notice',
				'hash'   => $hash,
			),
			admin_url( 'admin-post.php' )
		),
		'mhs_sec_audit_dismiss_' . $hash
	);
	?>
	<div class="notice notice-error">
		<p>
			<strong><?php esc_html_e( 'mdeangelis-security-audit:', 'mhs-security-audit' ); ?></strong>
			<?php
			printf(
				/* translators: 1: number of failed checks, 2: numeric score. */
				esc_html__( 'l’ultima scansione ha rilevato %1$d controllo/i in stato FAIL (punteggio %2$d/100).', 'mhs-security-audit' ),
				$fails,
				(int) ( $report['score'] ?? 0 )
			);
			?>
			<a href="<?php echo esc_url( $audit_url ); ?>" style="margin-left:8px;">
				<?php esc_html_e( 'Apri Security Audit', 'mhs-security-audit' ); ?>
			</a>
			<a href="<?php echo esc_url( $dismiss_url ); ?>" style="margin-left:12px;color:#646970;">
				<?php esc_html_e( 'Nascondi avviso', 'mhs-security-audit' ); ?>
			</a>
		</p>
	</div>
	<?php
}
add_action( 'admin_notices', 'mhs_sec_audit_admin_fail_notice' );

/**
 * Handle per-user dismissal of the FAIL admin notice for the current report hash.
 */
function mhs_sec_audit_handle_dismiss_notice(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permessi insufficienti.', 'mhs-security-audit' ), 403 );
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified immediately via check_admin_referer below.
	$hash = isset( $_GET['hash'] ) ? sanitize_key( (string) wp_unslash( $_GET['hash'] ) ) : '';
	check_admin_referer( 'mhs_sec_audit_dismiss_' . $hash );

	if ( '' !== $hash ) {
		update_user_meta( get_current_user_id(), 'mhs_sec_audit_dismissed_notice', $hash );
	}

	wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
	exit;
}
add_action( 'admin_post_mhs_sec_audit_dismiss_notice', 'mhs_sec_audit_handle_dismiss_notice' );