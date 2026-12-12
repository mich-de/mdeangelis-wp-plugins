# mdeangelis WordPress Plugins

Suite di plugin WordPress `mdeangelis-*` con **auto-aggiornamento nativo da GitHub** (`Update URI` + `update_plugins_github.com`, WordPress 5.8+).

## Plugin inclusi

| Plugin | Descrizione |
|---|---|
| `mdeangelis-security-audit` | Audit di sicurezza WP-Admin (SSL/TLS live, CA/Browser Forum 200→100→47gg, NIST SP 800-52 / PQC, permessi file/cartelle, uploads PHP guard, Salt/DB prefix, HTTP/CSP/XML-RPC/REST, OWASP, DNS email) |
| `mdeangelis-rentals` | Gestione alloggi bilingue, importatore, REST API e luoghi nei dintorni |
| `mdeangelis-home-blocks` | Blocchi Gutenberg personalizzati per la homepage |
| `mdeangelis-hero-carousel` | Carosello hero configurabile da WP-Admin |
| `mdeangelis-navigation` | Gestione menu di navigazione e footer |
| `mdeangelis-print-studio` | Studio Stampa & PDF (biglietti da visita, brochure, preventivi) |
| `mdeangelis-kross` | Integrazione server-side Kross Booking (disponibilità e prezzi live) |

## Come funzionano gli aggiornamenti automatici

1. Ogni push su `main` (su `plugins/**` o `shared/**`) avvia la GitHub Action `.github/workflows/release-plugins.yml`.
2. Il workflow genera automaticamente gli archivi `.zip` di tutti i 7 plugin, aggiorna `updates.json` (con versione e SHA-256) e pubblica una **GitHub Release**.
3. Ogni plugin installato su WordPress controlla `updates.json` automaticamente e mostra il pulsante nativo **Aggiorna ora** (e supporta gli **aggiornamenti automatici** di WordPress in *Bacheca → Plugin*).
