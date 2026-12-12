<?php
/**
 * Plugin Name:       mdeangelis-security-audit
 * Plugin URI:        https://mdeangelis.me
 * Description:       Audit di sicurezza non distruttivo in WP-Admin (configurazione, header HTTP/CSP, file esposti, analisi OWASP, hardening MHS/Kross/MCP, DNS/email), scansioni automatiche multi-email IT/EN, prompt pronto per agenti AI e fix guidati 1-click con backup.
 * Version:           1.3.0
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            mdeangelis
 * Author URI:        https://mdeangelis.me
 * Update URI:        https://github.com/mich-de/mdeangelis-wp-plugins
 * License:           GPL-2.0-or-later
 * Text Domain:       mhs-security-audit
 *
 * @package MHS_Security_Audit
 * @author  mdeangelis <mic.deangelis@gmail.com>
 * @link    https://mdeangelis.me
 */

defined( 'ABSPATH' ) || exit;

define( 'MHS_SEC_AUDIT_VERSION', '1.3.0' );
define( 'MHS_SEC_AUDIT_PAGE_SLUG', 'mdeangelis-security-audit' );
define( 'MHS_SEC_AUDIT_FILE', __FILE__ );
define( 'MHS_SEC_AUDIT_DIR', plugin_dir_path( __FILE__ ) );
define( 'MHS_SEC_AUDIT_URL', plugin_dir_url( __FILE__ ) );

define( 'MHS_SEC_AUDIT_OPT_SETTINGS', 'mhs_sec_audit_settings' );
define( 'MHS_SEC_AUDIT_OPT_LAST_REPORT', 'mhs_sec_audit_last_report' );
define( 'MHS_SEC_AUDIT_OPT_HISTORY', 'mhs_sec_audit_history' );
define( 'MHS_SEC_AUDIT_OPT_HTACCESS_BACKUP', 'mhs_sec_audit_htaccess_backup' );
define( 'MHS_SEC_AUDIT_OPT_UPLOADS_BACKUP', 'mhs_sec_audit_uploads_htaccess_backup' );
define( 'MHS_SEC_AUDIT_CRON_HOOK', 'mhs_sec_audit_scheduled_scan' );

require_once MHS_SEC_AUDIT_DIR . 'includes/checks-core.php';
require_once MHS_SEC_AUDIT_DIR . 'includes/checks-http.php';
require_once MHS_SEC_AUDIT_DIR . 'includes/checks-mhs.php';
require_once MHS_SEC_AUDIT_DIR . 'includes/checks-code.php';
require_once MHS_SEC_AUDIT_DIR . 'includes/checks-dns.php';
require_once MHS_SEC_AUDIT_DIR . 'includes/checks-tls.php';
require_once MHS_SEC_AUDIT_DIR . 'includes/runner.php';
require_once MHS_SEC_AUDIT_DIR . 'includes/fixes.php';
require_once MHS_SEC_AUDIT_DIR . 'includes/cron.php';
require_once MHS_SEC_AUDIT_DIR . 'includes/site-health.php';
require_once MHS_SEC_AUDIT_DIR . 'includes/admin.php';

/**
 * Canonical WP-Admin URL for the Security Audit dashboard.
 *
 * @return string
 */
function mhs_sec_audit_admin_url(): string {
	return admin_url( 'admin.php?page=' . MHS_SEC_AUDIT_PAGE_SLUG );
}

/**
 * Parse and sanitize a list of email addresses (separated by comma, semicolon, or newline).
 *
 * @param string $raw Raw user input string.
 * @return array<int,string> Deduplicated valid email addresses.
 */
function mhs_sec_audit_parse_emails( string $raw ): array {
	$parts = preg_split( '/[\s,;]+/', $raw );
	if ( ! is_array( $parts ) ) {
		return array();
	}

	$valid = array();
	foreach ( $parts as $item ) {
		$clean = sanitize_email( trim( $item ) );
		if ( '' !== $clean && is_email( $clean ) && ! in_array( $clean, $valid, true ) ) {
			$valid[] = $clean;
		}
	}

	return array_slice( $valid, 0, 20 );
}

/**
 * Default plugin settings.
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_default_settings(): array {
	$admin_email = sanitize_email( (string) get_option( 'admin_email', '' ) );

	return array(
		'schedule'         => 'weekly',
		'email_alerts'     => true,
		'alert_emails'     => '' !== $admin_email ? array( $admin_email ) : array(),
		'alert_lang'       => 'it',
		'alert_only_fails' => true,
	);
}

/**
 * Retrieve sanitized plugin settings merged with defaults.
 *
 * Keeps backward compatibility with legacy single `alert_email` option.
 *
 * @return array<string,mixed>
 */
function mhs_sec_audit_get_settings(): array {
	$saved = get_option( MHS_SEC_AUDIT_OPT_SETTINGS, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}

	$merged = array_merge( mhs_sec_audit_default_settings(), $saved );

	if ( ! in_array( $merged['schedule'], array( 'disabled', 'daily', 'weekly' ), true ) ) {
		$merged['schedule'] = 'weekly';
	}

	$merged['email_alerts']     = ! empty( $merged['email_alerts'] );
	$merged['alert_only_fails'] = ! empty( $merged['alert_only_fails'] );
	$merged['alert_lang']       = in_array( $merged['alert_lang'], array( 'it', 'en' ), true ) ? $merged['alert_lang'] : 'it';

	$emails = array();
	if ( isset( $saved['alert_emails'] ) && is_array( $saved['alert_emails'] ) ) {
		$emails = mhs_sec_audit_parse_emails( implode( "\n", array_map( 'strval', $saved['alert_emails'] ) ) );
	} elseif ( isset( $saved['alert_emails'] ) && is_string( $saved['alert_emails'] ) ) {
		$emails = mhs_sec_audit_parse_emails( $saved['alert_emails'] );
	} elseif ( ! empty( $saved['alert_email'] ) ) {
		$emails = mhs_sec_audit_parse_emails( (string) $saved['alert_email'] );
	}

	if ( empty( $emails ) ) {
		$fallback = sanitize_email( (string) get_option( 'admin_email', '' ) );
		if ( '' !== $fallback && is_email( $fallback ) ) {
			$emails = array( $fallback );
		}
	}

	$merged['alert_emails'] = $emails;

	return $merged;
}

/**
 * Plugin activation: persist defaults and schedule weekly audit.
 */
function mhs_sec_audit_activate(): void {
	if ( false === get_option( MHS_SEC_AUDIT_OPT_SETTINGS, false ) ) {
		add_option( MHS_SEC_AUDIT_OPT_SETTINGS, mhs_sec_audit_default_settings(), '', false );
	}

	mhs_sec_audit_sync_schedule();
}
register_activation_hook( __FILE__, 'mhs_sec_audit_activate' );

/**
 * Plugin deactivation: remove scheduled cron event.
 */
function mhs_sec_audit_deactivate(): void {
	wp_clear_scheduled_hook( MHS_SEC_AUDIT_CRON_HOOK );
}
register_deactivation_hook( __FILE__, 'mhs_sec_audit_deactivate' );

/**
 * Add direct link to the audit screen from Plugins list.
 *
 * @param array<int,string> $links Existing action links.
 * @return array<int,string>
 */
function mhs_sec_audit_plugin_action_links( array $links ): array {
	if ( ! current_user_can( 'manage_options' ) ) {
		return $links;
	}

	array_unshift(
		$links,
		'<a href="' . esc_url( mhs_sec_audit_admin_url() ) . '">' . esc_html__( 'Apri Security Audit', 'mhs-security-audit' ) . '</a>'
	);

	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'mhs_sec_audit_plugin_action_links' );

/**
 * Show author email link in WP-Admin Plugins list.
 *
 * @param array<int,string> $links Existing row meta links.
 * @param string            $file  Plugin basename.
 * @return array<int,string>
 */
function mdeangelis_security_audit_row_meta( array $links, string $file ): array {
	if ( plugin_basename( __FILE__ ) === $file ) {
		$links[] = '<a href="' . esc_url( 'mailto:mic.deangelis@gmail.com', array( 'mailto' ) ) . '">mic.deangelis@gmail.com</a>';
	}
	return $links;
}
add_filter( 'plugin_row_meta', 'mdeangelis_security_audit_row_meta', 10, 2 );

require_once __DIR__ . '/includes/github-updater.php';
mdeangelis_github_updater_register( __FILE__, 'mdeangelis-security-audit', '1.3.0' );
