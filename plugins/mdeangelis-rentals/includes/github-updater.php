<?php
/**
 * Native WordPress GitHub Auto-Updater for mdeangelis-* plugins.
 *
 * Uses WordPress 5.8+ `Update URI: https://github.com/mich-de/mdeangelis-wp-plugins`
 * and the `update_plugins_github.com` filter to check a central `updates.json`
 * manifest on GitHub (cached 6 hours, invalidated on manual update checks).
 *
 * Zero external dependencies. Safe to bundle inside every mdeangelis-* plugin.
 *
 * @package Mdeangelis_WP_Updater
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'mdeangelis_github_updater_register' ) ) {

	/**
	 * Manifest URL on GitHub (public repo, raw main branch).
	 */
	if ( ! defined( 'MDEANGELIS_UPDATER_MANIFEST_URL' ) ) {
		define( 'MDEANGELIS_UPDATER_MANIFEST_URL', 'https://raw.githubusercontent.com/mich-de/mdeangelis-wp-plugins/main/updates.json' );
	}
	if ( ! defined( 'MDEANGELIS_UPDATER_CACHE_KEY' ) ) {
		define( 'MDEANGELIS_UPDATER_CACHE_KEY', 'mdeangelis_wp_plugins_manifest_v1' );
	}
	if ( ! defined( 'MDEANGELIS_UPDATER_CACHE_TTL' ) ) {
		define( 'MDEANGELIS_UPDATER_CACHE_TTL', 6 * HOUR_IN_SECONDS );
	}

	/**
	 * Registry of plugins that opted into the shared GitHub updater.
	 *
	 * @return array<string, array{slug: string, file: string, version: string}>
	 */
	function &mdeangelis_github_updater_registry(): array {
		static $registry = array();
		return $registry;
	}

	/**
	 * Fetch and cache the remote updates.json manifest from GitHub.
	 *
	 * @param bool $force Bypass transient cache when true.
	 * @return array<string, mixed>|null
	 */
	function mdeangelis_github_updater_manifest( bool $force = false ): ?array {
		if ( ! $force ) {
			$cached = get_site_transient( MDEANGELIS_UPDATER_CACHE_KEY );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$response = wp_remote_get(
			MDEANGELIS_UPDATER_MANIFEST_URL,
			array(
				'timeout' => 8,
				'headers' => array(
					'Accept'     => 'application/json',
					'User-Agent' => 'WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url( '/' ),
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $decoded ) || empty( $decoded['plugins'] ) || ! is_array( $decoded['plugins'] ) ) {
			return null;
		}

		set_site_transient( MDEANGELIS_UPDATER_CACHE_KEY, $decoded, MDEANGELIS_UPDATER_CACHE_TTL );
		return $decoded;
	}

	/**
	 * Clear cached manifest when the user clicks "Check again" in WP-Admin Updates.
	 */
	function mdeangelis_github_updater_maybe_flush(): void {
		if ( is_admin() && isset( $_GET['force-check'] ) && current_user_can( 'update_plugins' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			delete_site_transient( MDEANGELIS_UPDATER_CACHE_KEY );
		}
	}
	add_action( 'admin_init', 'mdeangelis_github_updater_maybe_flush', 1 );

	/**
	 * Supply update metadata to WordPress core via `update_plugins_github.com`.
	 *
	 * @param array|false $update      Existing update data or false.
	 * @param array       $plugin_data Plugin header data.
	 * @param string      $plugin_file Plugin basename (e.g. slug/slug.php).
	 * @param string[]    $locales     Installed locales.
	 * @return array|false
	 */
	function mdeangelis_github_updater_check( $update, array $plugin_data, string $plugin_file, array $locales ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		$registry = mdeangelis_github_updater_registry();
		if ( ! isset( $registry[ $plugin_file ] ) ) {
			return $update;
		}

		$info     = $registry[ $plugin_file ];
		$slug     = $info['slug'];
		$manifest = mdeangelis_github_updater_manifest();

		if ( ! is_array( $manifest ) || empty( $manifest['plugins'][ $slug ] ) || ! is_array( $manifest['plugins'][ $slug ] ) ) {
			return $update;
		}

		$remote         = $manifest['plugins'][ $slug ];
		$remote_version = (string) ( $remote['version'] ?? '' );
		$package_url    = (string) ( $remote['package'] ?? '' );
		$current        = (string) ( $plugin_data['Version'] ?? $info['version'] );

		if ( '' === $remote_version || '' === $package_url ) {
			return $update;
		}

		if ( ! version_compare( $remote_version, $current, '>' ) ) {
			return array(
				'id'          => 'https://github.com/mich-de/mdeangelis-wp-plugins#' . $slug,
				'slug'        => $slug,
				'version'     => $current,
				'url'         => (string) ( $remote['homepage'] ?? 'https://github.com/mich-de/mdeangelis-wp-plugins' ),
				'package'     => '',
				'tested'      => (string) ( $remote['tested'] ?? get_bloginfo( 'version' ) ),
				'requires'    => (string) ( $remote['requires'] ?? '6.4' ),
				'requires_php'=> (string) ( $remote['requires_php'] ?? '8.0' ),
			);
		}

		return array(
			'id'           => 'https://github.com/mich-de/mdeangelis-wp-plugins#' . $slug,
			'slug'         => $slug,
			'version'      => $remote_version,
			'url'          => (string) ( $remote['homepage'] ?? 'https://github.com/mich-de/mdeangelis-wp-plugins' ),
			'package'      => esc_url_raw( $package_url ),
			'tested'       => (string) ( $remote['tested'] ?? get_bloginfo( 'version' ) ),
			'requires'     => (string) ( $remote['requires'] ?? '6.4' ),
			'requires_php' => (string) ( $remote['requires_php'] ?? '8.0' ),
		);
	}
	add_filter( 'update_plugins_github.com', 'mdeangelis_github_updater_check', 10, 4 );

	/**
	 * Populate the "View version details" modal in WP-Admin -> Plugins.
	 *
	 * @param false|object|array $result Current result.
	 * @param string             $action API action.
	 * @param object             $args   Request arguments.
	 * @return false|object|array
	 */
	function mdeangelis_github_updater_plugins_api( $result, string $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || empty( $args->slug ) ) {
			return $result;
		}

		$slug     = sanitize_key( (string) $args->slug );
		$registry = mdeangelis_github_updater_registry();
		$matched  = false;

		foreach ( $registry as $item ) {
			if ( $item['slug'] === $slug ) {
				$matched = true;
				break;
			}
		}

		if ( ! $matched ) {
			return $result;
		}

		$manifest = mdeangelis_github_updater_manifest();
		if ( ! is_array( $manifest ) || empty( $manifest['plugins'][ $slug ] ) ) {
			return $result;
		}

		$remote = $manifest['plugins'][ $slug ];

		return (object) array(
			'name'          => (string) ( $remote['name'] ?? $slug ),
			'slug'          => $slug,
			'version'       => (string) ( $remote['version'] ?? '1.0.0' ),
			'author'        => '<a href="https://mdeangelis.me">mdeangelis</a>',
			'homepage'      => (string) ( $remote['homepage'] ?? 'https://github.com/mich-de/mdeangelis-wp-plugins' ),
			'requires'      => (string) ( $remote['requires'] ?? '6.4' ),
			'tested'        => (string) ( $remote['tested'] ?? get_bloginfo( 'version' ) ),
			'requires_php'  => (string) ( $remote['requires_php'] ?? '8.0' ),
			'last_updated'  => (string) ( $remote['last_updated'] ?? '' ),
			'download_link' => (string) ( $remote['package'] ?? '' ),
			'sections'      => array(
				'description' => wp_kses_post( (string) ( $remote['description'] ?? 'Plugin della suite mdeangelis aggiornato automaticamente via GitHub Releases.' ) ),
				'changelog'   => wp_kses_post( (string) ( $remote['changelog'] ?? '<p>Vedi le release su GitHub per il changelog completo.</p>' ) ),
			),
		);
	}
	add_filter( 'plugins_api', 'mdeangelis_github_updater_plugins_api', 20, 3 );

	/**
	 * Register a plugin with the shared GitHub updater.
	 *
	 * @param string $plugin_file Absolute path to the plugin main file (__FILE__).
	 * @param string $slug        Plugin folder slug (e.g. mdeangelis-security-audit).
	 * @param string $version     Current installed plugin version.
	 */
	function mdeangelis_github_updater_register( string $plugin_file, string $slug, string $version ): void {
		$registry                            = &mdeangelis_github_updater_registry();
		$registry[ plugin_basename( $plugin_file ) ] = array(
			'slug'    => sanitize_key( $slug ),
			'file'    => $plugin_file,
			'version' => $version,
		);

		// "Verifica aggiornamenti" link in the plugin row (Plugins screen):
		// clears the manifest cache and forces a fresh update check.
		add_filter(
			'plugin_action_links_' . plugin_basename( $plugin_file ),
			static function ( array $links ): array {
				if ( current_user_can( 'update_plugins' ) ) {
					$url     = wp_nonce_url( self_admin_url( 'update-core.php?force-check=1' ), 'upgrade-core' );
					$links[] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Verifica aggiornamenti', 'mdeangelis-updater' ) . '</a>';
				}
				return $links;
			}
		);
	}
}
