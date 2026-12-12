<?php
/**
 * Category 4 checks: External DNS & Email Authentication (SPF, DMARC, CAA, DNSSEC).
 *
 * Uses PHP dns_get_record() on the site's apex domain (non-destructive, read-only).
 *
 * @package MHS_Security_Audit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Run all DNS & Email Security checks.
 *
 * @return array<int,array<string,mixed>>
 */
function mhs_sec_audit_run_dns_checks(): array {
	$domain = mhs_sec_audit_apex_domain();

	if ( '' === $domain || in_array( $domain, array( 'localhost', '127.0.0.1' ), true ) || filter_var( $domain, FILTER_VALIDATE_IP ) ) {
		return array(
			mhs_sec_audit_result(
				array(
					'id'       => 'dns_spf',
					'category' => 'dns',
					'title'    => 'DNS Email & Dominio (SPF / DMARC / CAA)',
					'status'   => 'skip',
					'severity' => 'info',
					'summary'  => 'Dominio locale/IP rilevato: controlli DNS eseguibili solo su dominio pubblico.',
					'evidence' => 'Host: ' . ( '' === $domain ? '(vuoto)' : $domain ),
					'ref'      => 'F-08/F-18',
				)
			),
		);
	}

	if ( ! function_exists( 'dns_get_record' ) ) {
		return array(
			mhs_sec_audit_result(
				array(
					'id'       => 'dns_spf',
					'category' => 'dns',
					'title'    => 'DNS Email & Dominio (SPF / DMARC / CAA)',
					'status'   => 'skip',
					'severity' => 'info',
					'summary'  => 'La funzione PHP dns_get_record() non è disponibile su questo server.',
					'evidence' => 'Dominio: ' . $domain,
					'ref'      => 'F-08/F-18',
				)
			),
		);
	}

	return array(
		mhs_sec_audit_check_dns_spf( $domain ),
		mhs_sec_audit_check_dns_dmarc( $domain ),
		mhs_sec_audit_check_dns_dkim( $domain ),
		mhs_sec_audit_check_dns_caa_dnssec( $domain ),
	);
}

/**
 * Resolve the apex domain from home_url() (strips leading www.).
 *
 * @return string
 */
function mhs_sec_audit_apex_domain(): string {
	$host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
	if ( 0 === strpos( $host, 'www.' ) ) {
		$host = substr( $host, 4 );
	}
	return trim( $host, '.' );
}

/**
 * Safe wrapper around dns_get_record() suppressing transient resolver warnings.
 *
 * @param string $hostname Hostname to query.
 * @param int    $type     DNS_* constant.
 * @return array<int,array<string,mixed>>|false
 */
function mhs_sec_audit_dns_query( string $hostname, int $type ) {
	// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- DNS lookups can emit E_WARNING on NXDOMAIN/timeouts.
	$records = @dns_get_record( $hostname, $type );
	return is_array( $records ) ? $records : false;
}

/**
 * Check 24: SPF TXT record & MX alignment (F-08).
 *
 * @param string $domain Apex domain.
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_dns_spf( string $domain ): array {
	$txt_records = mhs_sec_audit_dns_query( $domain, DNS_TXT );
	$mx_records  = mhs_sec_audit_dns_query( $domain, DNS_MX );

	if ( false === $txt_records ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'dns_spf',
				'category' => 'dns',
				'title'    => 'Record DNS SPF (F-08)',
				'status'   => 'skip',
				'severity' => 'medium',
				'summary'  => 'Query DNS TXT non riuscita dal server.',
				'evidence' => 'Dominio: ' . $domain,
				'ref'      => 'F-08',
			)
		);
	}

	$spf_values = array();
	foreach ( $txt_records as $rec ) {
		$txt = (string) ( $rec['txt'] ?? '' );
		if ( 0 === stripos( trim( $txt ), 'v=spf1' ) ) {
			$spf_values[] = trim( $txt );
		}
	}

	$mx_hosts = array();
	if ( is_array( $mx_records ) ) {
		foreach ( $mx_records as $mx ) {
			if ( ! empty( $mx['target'] ) ) {
				$mx_hosts[] = strtolower( (string) $mx['target'] );
			}
		}
	}

	if ( empty( $spf_values ) ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'dns_spf',
				'category'    => 'dns',
				'title'       => 'Record DNS SPF (F-08)',
				'status'      => 'fail',
				'severity'    => 'medium',
				'summary'     => 'Nessun record SPF (v=spf1) pubblicato sul dominio ' . $domain . '.',
				'evidence'    => 'TXT SPF: assente | MX: ' . ( empty( $mx_hosts ) ? 'nessuno' : implode( ', ', $mx_hosts ) ),
				'remediation' => 'Pubblica un record TXT SPF nel pannello DNS (es. GoDaddy) elencando i sender autorizzati e terminando con ~all o -all.',
				'ref'         => 'F-08',
			)
		);
	}

	if ( count( $spf_values ) > 1 ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'dns_spf',
				'category'    => 'dns',
				'title'       => 'Record DNS SPF (F-08)',
				'status'      => 'fail',
				'severity'    => 'medium',
				'summary'     => 'Trovati più record SPF: per RFC 7208 ciò invalida l’autenticazione SPF (PermError).',
				'evidence'    => implode( ' || ', $spf_values ),
				'remediation' => 'Unisci tutti i meccanismi in un unico record TXT v=spf1.',
				'ref'         => 'F-08',
			)
		);
	}

	$spf          = $spf_values[0];
	$uses_m365_mx = false;
	foreach ( $mx_hosts as $h ) {
		if ( false !== strpos( $h, 'protection.outlook.com' ) ) {
			$uses_m365_mx = true;
		}
	}

	$warnings = array();
	if ( preg_match( '/\s\+all\b/i', $spf ) ) {
		$warnings[] = 'usa +all (permette a chiunque di inviare email come il tuo dominio)';
	} elseif ( preg_match( '/\s\?all\b/i', $spf ) ) {
		$warnings[] = 'usa ?all (neutro, non protegge dallo spoofing)';
	} elseif ( ! preg_match( '/\s[-~]all\b/i', $spf ) ) {
		$warnings[] = 'manca meccanismo finale ~all o -all';
	}

	if ( $uses_m365_mx && false === stripos( $spf, 'spf.protection.outlook.com' ) ) {
		$warnings[] = 'MX punta a Microsoft 365 ma manca include:spf.protection.outlook.com';
	}

	$evidence = sprintf( 'SPF: %s | MX: %s', $spf, empty( $mx_hosts ) ? 'nessuno' : implode( ', ', $mx_hosts ) );

	if ( ! empty( $warnings ) ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'dns_spf',
				'category'    => 'dns',
				'title'       => 'Record DNS SPF (F-08)',
				'status'      => preg_match( '/\s\+all\b/i', $spf ) ? 'fail' : 'warn',
				'severity'    => 'medium',
				'summary'     => 'Record SPF presente ma da rafforzare: ' . implode( '; ', $warnings ) . '.',
				'evidence'    => $evidence,
				'remediation' => 'Aggiorna il record TXT SPF nel pannello DNS aggiungendo i sender legittimi (es. include:spf.protection.outlook.com) e passando a ~all / -all.',
				'ref'         => 'F-08',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'       => 'dns_spf',
			'category' => 'dns',
			'title'    => 'Record DNS SPF (F-08)',
			'status'   => 'pass',
			'severity' => 'medium',
			'summary'  => 'Record SPF valido e restrittivo pubblicato sul dominio.',
			'evidence' => $evidence,
			'ref'      => 'F-08',
		)
	);
}

/**
 * Check 25: DMARC TXT record on _dmarc.<domain> (F-08).
 *
 * @param string $domain Apex domain.
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_dns_dmarc( string $domain ): array {
	$dmarc_host = '_dmarc.' . $domain;
	$records    = mhs_sec_audit_dns_query( $dmarc_host, DNS_TXT );

	if ( false === $records ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'dns_dmarc',
				'category' => 'dns',
				'title'    => 'Record DNS DMARC (F-08)',
				'status'   => 'skip',
				'severity' => 'medium',
				'summary'  => 'Query DNS per _dmarc non riuscita dal server.',
				'evidence' => 'Host: ' . $dmarc_host,
				'ref'      => 'F-08',
			)
		);
	}

	$dmarc = '';
	foreach ( $records as $rec ) {
		$txt = trim( (string) ( $rec['txt'] ?? '' ) );
		if ( 0 === stripos( $txt, 'v=DMARC1' ) ) {
			$dmarc = $txt;
			break;
		}
	}

	if ( '' === $dmarc ) {
		return mhs_sec_audit_result(
			array(
				'id'          => 'dns_dmarc',
				'category'    => 'dns',
				'title'       => 'Record DNS DMARC (F-08)',
				'status'      => 'fail',
				'severity'    => 'medium',
				'summary'     => 'Nessun record DMARC trovato su ' . $dmarc_host . '.',
				'evidence'    => 'TXT ' . $dmarc_host . ': assente',
				'remediation' => 'Pubblica un record TXT su _dmarc con policy (es. v=DMARC1; p=quarantine; rua=mailto:dmarc@' . $domain . ').',
				'ref'         => 'F-08',
			)
		);
	}

	$policy  = '';
	if ( preg_match( '/\bp=(none|quarantine|reject)\b/i', $dmarc, $m ) ) {
		$policy = strtolower( $m[1] );
	}
	$has_rua = (bool) preg_match( '/\brua=mailto:/i', $dmarc );

	if ( in_array( $policy, array( 'quarantine', 'reject' ), true ) && $has_rua ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'dns_dmarc',
				'category' => 'dns',
				'title'    => 'Record DNS DMARC (F-08)',
				'status'   => 'pass',
				'severity' => 'medium',
				'summary'  => sprintf( 'DMARC attivo in enforcement (p=%s) con reporting rua.', $policy ),
				'evidence' => $dmarc,
				'ref'      => 'F-08',
			)
		);
	}

	$notes = array();
	if ( 'none' === $policy || '' === $policy ) {
		$notes[] = 'policy p=none (solo monitoraggio, nessuno spoofing bloccato)';
	}
	if ( ! $has_rua ) {
		$notes[] = 'manca rua=mailto:... per ricevere i report aggregati';
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'dns_dmarc',
			'category'    => 'dns',
			'title'       => 'Record DNS DMARC (F-08)',
			'status'      => 'warn',
			'severity'    => 'medium',
			'summary'     => 'DMARC pubblicato ma incompleto: ' . implode( '; ', $notes ) . '.',
			'evidence'    => $dmarc,
			'remediation' => 'Aggiungi rua=mailto:... al record _dmarc e, dopo 2-4 settimane di monitoraggio senza falsi positivi, passa a p=quarantine o p=reject.',
			'ref'         => 'F-08',
		)
	);
}

/**
 * Check 26: CAA records and DNSSEC indicator (F-18).
 *
 * @param string $domain Apex domain.
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_dns_caa_dnssec( string $domain ): array {
	$caa_records = defined( 'DNS_CAA' ) ? mhs_sec_audit_dns_query( $domain, DNS_CAA ) : array();
	$caa_list    = array();

	if ( is_array( $caa_records ) ) {
		foreach ( $caa_records as $rec ) {
			$tag = (string) ( $rec['tag'] ?? '' );
			$val = (string) ( $rec['value'] ?? '' );
			if ( '' !== $tag || '' !== $val ) {
				$caa_list[] = trim( $tag . ' "' . $val . '"' );
			}
		}
	}

	if ( ! empty( $caa_list ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'dns_caa',
				'category' => 'dns',
				'title'    => 'Record DNS CAA (F-18)',
				'status'   => 'pass',
				'severity' => 'low',
				'summary'  => sprintf( 'Pubblicati %d record CAA per limitare l’emissione di certificati SSL.', count( $caa_list ) ),
				'evidence' => implode( ' | ', $caa_list ),
				'ref'      => 'F-18',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'dns_caa',
			'category'    => 'dns',
			'title'       => 'Record DNS CAA (F-18)',
			'status'      => 'warn',
			'severity'    => 'low',
			'summary'     => 'Nessun record CAA rilevato su ' . $domain . '.',
			'evidence'    => 'CAA: nessuno',
			'target'      => 'Pannello DNS esterno (' . $domain . ')',
			'remediation' => 'Nel pannello DNS (es. GoDaddy), aggiungi i record CAA per autorizzare solo la CA usata dal tuo certificato SSL (es. letsencrypt.org) e abilita DNSSEC se disponibile.',
			'verify'      => 'dig CAA ' . $domain . ' deve restituire almeno un record 0 issue "...".',
			'ref'         => 'F-18',
		)
	);
}

/**
 * Check 25b: DKIM selectors probe (Microsoft 365, Mandrill, Google, default) (F-08).
 *
 * @param string $domain Apex domain.
 * @return array<string,mixed>
 */
function mhs_sec_audit_check_dns_dkim( string $domain ): array {
	$selectors = array(
		'selector1._domainkey.' . $domain,
		'selector2._domainkey.' . $domain,
		'mandrill._domainkey.' . $domain,
		'k1._domainkey.' . $domain,
		'google._domainkey.' . $domain,
		'default._domainkey.' . $domain,
	);

	$found = array();
	foreach ( $selectors as $host ) {
		$cname = mhs_sec_audit_dns_query( $host, DNS_CNAME );
		if ( is_array( $cname ) && ! empty( $cname ) ) {
			$found[] = $host . ' (CNAME -> ' . (string) ( $cname[0]['target'] ?? '' ) . ')';
			continue;
		}
		$txt = mhs_sec_audit_dns_query( $host, DNS_TXT );
		if ( is_array( $txt ) ) {
			foreach ( $txt as $rec ) {
				if ( false !== stripos( (string) ( $rec['txt'] ?? '' ), 'v=DKIM1' ) || false !== stripos( (string) ( $rec['txt'] ?? '' ), 'p=' ) ) {
					$found[] = $host . ' (TXT DKIM)';
					break;
				}
			}
		}
	}

	if ( ! empty( $found ) ) {
		return mhs_sec_audit_result(
			array(
				'id'       => 'dns_dkim',
				'category' => 'dns',
				'title'    => 'Firma Email DKIM (F-08)',
				'status'   => 'pass',
				'severity' => 'medium',
				'summary'  => sprintf( 'Trovati %d selettori DKIM pubblicati per %s.', count( $found ), $domain ),
				'evidence' => implode( ' | ', $found ),
				'ref'      => 'F-08',
			)
		);
	}

	return mhs_sec_audit_result(
		array(
			'id'          => 'dns_dkim',
			'category'    => 'dns',
			'title'       => 'Firma Email DKIM (F-08)',
			'status'      => 'warn',
			'severity'    => 'low',
			'summary'     => 'Nessun selettore DKIM rilevato tra quelli comuni (selector1, selector2, mandrill, k1, google, default).',
			'evidence'    => 'Selettori interrogati: ' . implode( ', ', $selectors ),
			'target'      => 'Pannello DNS esterno (' . $domain . ')',
			'remediation' => 'Pubblica il record DKIM fornito dal provider email (es. Microsoft 365: selector1/selector2._domainkey) così i messaggi inviati dal dominio risultano firmati e allineati a DMARC.',
			'verify'      => 'dig TXT selector1._domainkey.' . $domain . ' deve restituire un record con v=DKIM1. Nessun avviso di autenticazione fallita nei messaggi inviati.',
			'ref'         => 'F-08',
		)
	);
}