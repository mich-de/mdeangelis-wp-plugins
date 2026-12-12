=== mdeangelis-security-audit ===
Contributors: mdeangelis
Author URI: https://mdeangelis.me
Contact: mic.deangelis@gmail.com
Tags: security, audit, hardening, headers, csp, dns, site-health
Requires at least: 6.4
Tested up to: 6.8
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPL-2.0-or-later

Audit di sicurezza non distruttivo in WP-Admin con scansione schedulata, alert email, export Markdown/JSON e fix guidati 1-click con backup.

== Descrizione ==

**MHS Security Audit** porta dentro WordPress (voce principale **Security Audit** nel menu laterale e `Strumenti → Salute del sito`) i controlli di sicurezza e anti-regressione definiti nell'audit di `myhomesorrento.com`, restando compatibile anche con qualsiasi altra installazione WordPress.

### Controlli inclusi (26 verifiche non distruttive)

1. **Core, Configurazione & File**
   * HTTPS/SSL (`home_url`, `site_url`, `FORCE_SSL_ADMIN`)
   * Debug & esposizione errori (`WP_DEBUG`, `WP_DEBUG_DISPLAY`, `display_errors`, `debug.log`)
   * `DISALLOW_FILE_EDIT` / `DISALLOW_FILE_MODS`
   * Versione PHP e aggiornamenti pendenti Core / Plugin / Temi
   * Temi inattivi (evidenzia `ipsum` se residuo) e plugin inattivi
   * Igiene utenti admin & Application Passwords
   * Permessi `wp-config.php`
   * Presenza regole `wp-content/uploads/.htaccess` e `.htaccess` root
2. **Header HTTP, CSP & Superficie Esposta** (loopback same-origin non autenticato)
   * Header di sicurezza su homepage, REST API, `wp-login.php` e asset statici (`style.css`)
   * Content-Security-Policy (CSP) frontend
   * Blocco `xmlrpc.php`, `wp-config.php`, `readme.html`, `wp-config-sample.php`, `license.txt`
   * Protezione sorgenti/build del tema (`tools/build.mjs`, `package.json`, `src/`)
   * Blocco enumerazione utenti (`/wp/v2/users*`, `wp-sitemap-users-1.xml`, metadati autore oEmbed)
3. **Hardening Applicativo (MHS / Kross / MCP)**
   * Assenza hook `wp_ajax_nopriv_mhs_get_rental_title` (`F-01`)
   * Protezione cache `?fresh=true` su `/wp-json/mhs/v1/listings` (`F-03`)
   * Integrità patch locali e disattivazione auto-update su `krossbooking-wp-v6` (`F-05` / `F-16`)
   * Limiti anti-DoS batch JSON-RPC su `/mcp` (`F-07`)
   * Hardening runtime (`xmlrpc_enabled`, rate limiter atomico `F-14`, `mu-plugins/mhs-hardening.php`)
4. **DNS & Autenticazione Email** (`dns_get_record`)
   * Record SPF (`v=spf1`) e allineamento MX (es. Microsoft 365) (`F-08`)
   * Record DMARC (`_dmarc`) e presenza `rua=` (`F-08`)
   * Record CAA (`F-18`)

### Scansione automatica & Fix guidati 1-click

* **WP-Cron configurabile** (Settimanale / Giornaliera / Disattivata) con alert in bacheca e notifica email anti-spam solo su nuovi `FAIL` o calo punteggio.
* **Fix 1-click sicuri** (tutti protetti da `manage_options` + nonce POST + conferma):
  * Creazione/aggiornamento `wp-content/uploads/.htaccess` (con backup).
  * Inserimento blocco `# BEGIN MHS security` in `.htaccess` root tramite `insert_with_markers()` con backup completo, auto-test HTTP 5xx e pulsante **Ripristina .htaccess precedente**.
  * Disattivazione auto-update su `krossbooking-wp-v6`.
  * Eliminazione tema inattivo `ipsum` (solo se non attivo/parent).

== Installazione ==

1. Carica `mdeangelis-security-audit.zip` da **Plugin → Aggiungi nuovo → Carica plugin** (oppure deploya la cartella `mdeangelis-security-audit` in `wp-content/plugins/`).
2. Attiva il plugin.
3. Apri **Security Audit** nel menu laterale di WP-Admin e premi **Esegui scansione ora**.