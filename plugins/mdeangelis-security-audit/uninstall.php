<?php
/**
 * Uninstall routine for MHS Security Audit.
 *
 * Cleans up stored plugin options, user dismissal metadata, and scheduled cron events.
 * Does NOT alter .htaccess files or themes on uninstall.
 *
 * @package MHS_Security_Audit
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'mhs_sec_audit_scheduled_scan' );

delete_option( 'mhs_sec_audit_settings' );
delete_option( 'mhs_sec_audit_last_report' );
delete_option( 'mhs_sec_audit_history' );
delete_option( 'mhs_sec_audit_htaccess_backup' );
delete_option( 'mhs_sec_audit_uploads_htaccess_backup' );

delete_metadata( 'user', 0, 'mhs_sec_audit_dismissed_notice', '', true );