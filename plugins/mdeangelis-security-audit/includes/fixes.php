<?php
/**
 * Safe, whitelisted 1-click guided remediations with automatic backup & rollback.
 *
 * Every fix requires manage_options + verified POST nonce (enforced by admin.php)
 * and operates only on explicitly whitelisted targets.
 *
 * @package MHS_Security_Audit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Catalogue of allowed 1-click fixes and their user-facing labels/confirmations.
 *
 * @return array<string,array{label:string,confirm:string,description:string}>
 */
function mhs_sec_audit_available_fixes(): array {
	return array(
		'write_uploads_htaccess'  => array(
			'label'       => 'Crea wp-content/uploads/.htaccess',
			'confirm'     => 'Creare/aggiornare wp-content/uploads/.htaccess per bloccare l’esecuzione di script PHP negli upload? Verrà salvato un backup automatico se il file esiste già.',
			'description' => 'Blocca .php/.phtml/.phar/script nella cartella uploads mantenendo invariate immagini, PDF e media.',
		),
		'update_root_htaccess'    => array(
			'label'       => 'Applica hardening .htaccess root',
			'confirm'     => 'Inserire il blocco "# BEGIN MHS security" nel .htaccess root? Le regole WordPress e Hostinger restano intatte e verrà salvato un backup ripristinabile con 1 click.',
			'description' => 'Aggiunge Options -Indexes, blocco xmlrpc.php/wp-config.php/readme.html e header di sicurezza per file statici.',
		),
		'restore_root_htaccess'   => array(
			'label'       => 'Ripristina backup .htaccess root',
			'confirm'     => 'Ripristinare la versione precedente del file .htaccess salvata prima dell’ultimo fix?',
			'description' => 'Ripristina esattamente il contenuto del .htaccess root salvato prima della modifica.',
		),
		'disable_kross_autoupdate' => array(
			'label'       => 'Disattiva auto-update krossbooking-wp-v6',
			'confirm'     => 'Disattivare gli aggiornamenti automatici per krossbooking-wp-v6 così da preservare le patch di sicurezza locali (F-05 / F-16)?',
			'description' => 'Rimuove krossbooking-wp-v6 dall’opzione auto_update_plugins.',
		),
		'delete_inactive_ipsum'   => array(
			'label'       => 'Elimina tema inattivo ipsum',
			'confirm'     => 'Eliminare definitivamente il tema inattivo "ipsum" dal server?',
			'description' => 'Rimuove il tema inattivo ipsum (F-15) solo se non è attivo né parent theme.',
		),
		'chmod_wp_config_0640'    => array(
			'label'       => 'Imposta permessi 0640 su wp-config.php',
			'confirm'     => 'Stringere i permessi di wp-config.php a 0640? Se il web server restituisse errore 5xx, il plugin ripristina automaticamente 0644.',
			'description' => 'Rimuove il permesso di lettura agli altri utenti locali (F-19) con verifica immediata.',
		),
	);
}

/**
 * Execute a whitelisted remediation action.
 *
 * @param string $fix_id Whitelisted fix identifier.
 * @return array{ok:bool,message:string}
 */
function mhs_sec_audit_apply_fix( string $fix_id ): array {
	if ( ! current_user_can( 'manage_options' ) ) {
		return array(
			'ok'      => false,
			'message' => 'Permessi insufficienti per applicare il fix.',
		);
	}

	switch ( $fix_id ) {
		case 'write_uploads_htaccess':
			return mhs_sec_audit_fix_write_uploads_htaccess();

		case 'update_root_htaccess':
			return mhs_sec_audit_fix_update_root_htaccess();

		case 'restore_root_htaccess':
			return mhs_sec_audit_fix_restore_root_htaccess();

		case 'disable_kross_autoupdate':
			return mhs_sec_audit_fix_disable_kross_autoupdate();

		case 'delete_inactive_ipsum':
			return mhs_sec_audit_fix_delete_inactive_ipsum();

		case 'chmod_wp_config_0640':
			return mhs_sec_audit_fix_chmod_wp_config();

		default:
			return array(
				'ok'      => false,
				'message' => 'Azione di fix non riconosciuta.',
			);
	}
}

/**
 * Fix 1: Create or harden wp-content/uploads/.htaccess (F-10).
 *
 * @return array{ok:bool,message:string}
 */
function mhs_sec_audit_fix_write_uploads_htaccess(): array {
	$uploads  = wp_upload_dir();
	$base_dir = isset( $uploads['basedir'] ) ? (string) $uploads['basedir'] : WP_CONTENT_DIR . '/uploads';

	if ( ! is_dir( $base_dir ) || ! wp_is_writable( $base_dir ) ) {
		return array(
			'ok'      => false,
			'message' => 'La cartella wp-content/uploads non è scrivibile da PHP: applica il file manualmente via File Manager.',
		);
	}

	$path = trailingslashit( $base_dir ) . '.htaccess';

	if ( file_exists( $path ) ) {
		$prev = file_get_contents( $path );
		if ( false !== $prev ) {
			update_option(
				MHS_SEC_AUDIT_OPT_UPLOADS_BACKUP,
				array(
					'saved_at' => time(),
					'content'  => $prev,
				),
				false
			);
		}
	}

	if ( ! function_exists( 'insert_with_markers' ) ) {
		require_once ABSPATH . 'wp-admin/includes/misc.php';
	}

	$rules = array(
		'# Blocca esecuzione PHP e script dentro wp-content/uploads',
		'<FilesMatch "\.(?i:php[0-9]?|phtml|phar|pl|py|jsp|asp|aspx|sh|cgi)$">',
		"\t<IfModule mod_authz_core.c>",
		"\t\tRequire all denied",
		"\t</IfModule>",
		"\t<IfModule !mod_authz_core.c>",
		"\t\tOrder allow,deny",
		"\t\tDeny from all",
		"\t</IfModule>",
		'</FilesMatch>',
		'<IfModule mod_php.c>',
		"\tphp_flag engine off",
		'</IfModule>',
	);

	$written = insert_with_markers( $path, 'MHS uploads security', $rules );
	if ( ! $written ) {
		return array(
			'ok'      => false,
			'message' => 'Impossibile scrivere wp-content/uploads/.htaccess. Verifica i permessi della cartella.',
		);
	}

	return array(
		'ok'      => true,
		'message' => 'File wp-content/uploads/.htaccess aggiornato con successo (esecuzione PHP/script bloccata).',
	);
}

/**
 * Fix 2: Insert/update the "# BEGIN MHS security" marker block in ABSPATH/.htaccess.
 *
 * Uses WordPress insert_with_markers() so WordPress and Hostinger/Hotlink blocks
 * are preserved untouched, and stores a full pre-change backup in wp_options (autoload=false).
 *
 * @return array{ok:bool,message:string}
 */
function mhs_sec_audit_fix_update_root_htaccess(): array {
	$path = ABSPATH . '.htaccess';

	if ( file_exists( $path ) && ! wp_is_writable( $path ) ) {
		return array(
			'ok'      => false,
			'message' => 'Il file .htaccess root non è scrivibile da PHP: applicalo manualmente da Hostinger File Manager.',
		);
	}

	if ( ! file_exists( $path ) && ! wp_is_writable( ABSPATH ) ) {
		return array(
			'ok'      => false,
			'message' => 'La directory root non è scrivibile da PHP.',
		);
	}

	if ( file_exists( $path ) ) {
		$current = file_get_contents( $path );
		if ( false === $current ) {
			return array(
				'ok'      => false,
				'message' => 'Impossibile leggere il .htaccess corrente per creare il backup preventivo.',
			);
		}

		update_option(
			MHS_SEC_AUDIT_OPT_HTACCESS_BACKUP,
			array(
				'saved_at' => time(),
				'content'  => $current,
			),
			false
		);
	}

	if ( ! function_exists( 'insert_with_markers' ) ) {
		require_once ABSPATH . 'wp-admin/includes/misc.php';
	}

	$rules = array(
		'Options -Indexes',
		'',
		'# Blocca XML-RPC, wp-config, readme/license e file di esempio',
		'<FilesMatch "^(xmlrpc\.php|wp-config\.php|wp-config-sample\.php|readme\.html|license\.txt)$">',
		"\t<IfModule mod_authz_core.c>",
		"\t\tRequire all denied",
		"\t</IfModule>",
		"\t<IfModule !mod_authz_core.c>",
		"\t\tOrder allow,deny",
		"\t\tDeny from all",
		"\t</IfModule>",
		'</FilesMatch>',
		'',
		'# Header di sicurezza (non-CSP) anche per asset statici e wp-login.php',
		'<IfModule mod_headers.c>',
		"\tHeader always set X-Content-Type-Options \"nosniff\"",
		"\tHeader always set Referrer-Policy \"strict-origin-when-cross-origin\"",
		"\tHeader always set X-Frame-Options \"SAMEORIGIN\"",
		"\tHeader always set Permissions-Policy \"camera=(), microphone=(), geolocation=(), interest-cohort=()\"",
		"\tHeader always set Strict-Transport-Security \"max-age=31536000\" env=HTTPS",
		'</IfModule>',
	);

	$written = insert_with_markers( $path, 'MHS security', $rules );
	if ( ! $written ) {
		return array(
			'ok'      => false,
			'message' => 'Scrittura del blocco MHS security nel .htaccess root non riuscita.',
		);
	}

	// Self-test homepage after writing .htaccess; automatically roll back if server returns 500!
	$probe = mhs_sec_audit_loopback_request( home_url( '/' ), array( 'method' => 'GET' ) );
	if ( ! is_wp_error( $probe ) && (int) wp_remote_retrieve_response_code( $probe ) >= 500 ) {
		mhs_sec_audit_fix_restore_root_htaccess();
		return array(
			'ok'      => false,
			'message' => 'Il web server ha risposto con errore 5xx dopo la modifica: il .htaccess precedente è stato ripristinato automaticamente.',
		);
	}

	return array(
		'ok'      => true,
		'message' => 'Blocco "# BEGIN MHS security" applicato al .htaccess root e verificato (backup salvato e ripristinabile).',
	);
}

/**
 * Rollback: restore the stored root .htaccess backup.
 *
 * @return array{ok:bool,message:string}
 */
function mhs_sec_audit_fix_restore_root_htaccess(): array {
	$backup = get_option( MHS_SEC_AUDIT_OPT_HTACCESS_BACKUP, null );
	if ( ! is_array( $backup ) || ! isset( $backup['content'] ) ) {
		return array(
			'ok'      => false,
			'message' => 'Nessun backup del .htaccess root disponibile.',
		);
	}

	$path = ABSPATH . '.htaccess';
	if ( file_exists( $path ) && ! wp_is_writable( $path ) ) {
		return array(
			'ok'      => false,
			'message' => 'Il file .htaccess root non è scrivibile.',
		);
	}

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Restoring exact pre-change backup with atomic lock.
	$bytes = file_put_contents( $path, (string) $backup['content'], LOCK_EX );
	if ( false === $bytes ) {
		return array(
			'ok'      => false,
			'message' => 'Impossibile ripristinare il backup del .htaccess root.',
		);
	}

	return array(
		'ok'      => true,
		'message' => 'Backup precedente del .htaccess root ripristinato correttamente.',
	);
}

/**
 * Fix 3: Disable auto-updates for vendor-hardened krossbooking-wp-v6 (F-05 / F-16).
 *
 * @return array{ok:bool,message:string}
 */
function mhs_sec_audit_fix_disable_kross_autoupdate(): array {
	$slug    = 'krossbooking-wp-v6/krossbooking-wp-v6.php';
	$current = (array) get_site_option( 'auto_update_plugins', array() );
	$updated = array_values( array_diff( $current, array( $slug ) ) );

	update_site_option( 'auto_update_plugins', $updated );

	return array(
		'ok'      => true,
		'message' => 'Aggiornamenti automatici disabilitati per krossbooking-wp-v6.',
	);
}

/**
 * Fix 4: Delete inactive `ipsum` theme (F-15) only if installed and NOT active/parent.
 *
 * @return array{ok:bool,message:string}
 */
function mhs_sec_audit_fix_delete_inactive_ipsum(): array {
	$slug         = 'ipsum';
	$theme        = wp_get_theme( $slug );
	$active_theme = wp_get_theme();

	if ( ! $theme->exists() ) {
		return array(
			'ok'      => true,
			'message' => 'Il tema `ipsum` non è più installato.',
		);
	}

	if ( $active_theme->get_stylesheet() === $slug || $active_theme->get_template() === $slug ) {
		return array(
			'ok'      => false,
			'message' => 'Operazione bloccata: il tema `ipsum` risulta attivo o parent theme.',
		);
	}

	if ( ! function_exists( 'delete_theme' ) ) {
		require_once ABSPATH . 'wp-admin/includes/theme.php';
	}
	if ( ! function_exists( 'request_filesystem_credentials' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}

	$deleted = delete_theme( $slug );
	if ( is_wp_error( $deleted ) ) {
		return array(
			'ok'      => false,
			'message' => 'Impossibile eliminare `ipsum`: ' . $deleted->get_error_message(),
		);
	}

	if ( true !== $deleted ) {
		return array(
			'ok'      => false,
			'message' => 'Eliminazione di `ipsum` non riuscita (verifica i permessi filesystem o rimuovilo da Aspetto → Temi).',
		);
	}

	return array(
		'ok'      => true,
		'message' => 'Tema inattivo `ipsum` eliminato definitivamente.',
	);
}

/**
 * Fix 5: Tighten wp-config.php permissions to 0640 with automatic rollback if homepage fails (F-19).
 *
 * @return array{ok:bool,message:string}
 */
function mhs_sec_audit_fix_chmod_wp_config(): array {
	if ( DIRECTORY_SEPARATOR === '\\' ) {
		return array(
			'ok'      => false,
			'message' => 'Operazione POSIX chmod disponibile solo su server Linux.',
		);
	}

	$candidates = array(
		ABSPATH . 'wp-config.php',
		dirname( ABSPATH ) . '/wp-config.php',
	);
	$path = '';
	foreach ( $candidates as $candidate ) {
		if ( file_exists( $candidate ) ) {
			$path = $candidate;
			break;
		}
	}

	if ( '' === $path ) {
		return array(
			'ok'      => false,
			'message' => 'File wp-config.php non trovato.',
		);
	}

	$prev_perms = fileperms( $path );
	$prev_mode  = false !== $prev_perms ? ( $prev_perms & 0777 ) : 0644;

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Targeted permission hardening on wp-config.php.
	if ( ! @chmod( $path, 0640 ) ) {
		return array(
			'ok'      => false,
			'message' => 'Impossibile eseguire chmod 0640 su wp-config.php da PHP: impostalo manualmente da Hostinger hPanel → File Manager.',
		);
	}

	clearstatcache( true, $path );

	$probe = mhs_sec_audit_loopback_request( home_url( '/' ), array( 'method' => 'GET' ) );
	if ( ! is_wp_error( $probe ) && (int) wp_remote_retrieve_response_code( $probe ) >= 500 ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Immediate rollback on 5xx.
		@chmod( $path, $prev_mode );
		return array(
			'ok'      => false,
			'message' => 'Il server ha restituito errore 5xx con 0640: permessi ripristinati automaticamente al valore precedente.',
		);
	}

	return array(
		'ok'      => true,
		'message' => 'Permessi di wp-config.php impostati a 0640 e verificati con successo.',
	);
}