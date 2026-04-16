<?php
/**
 * GitHub Releases auto-updater.
 * Checks the GitHub API for new releases and integrates with WordPress's
 * built-in plugin update mechanism.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BRBRS_LF_Updater {

	private string $plugin_file;
	private string $plugin_slug;
	private string $version;
	private string $github_user;
	private string $github_repo;
	private string $api_url;

	public function __construct( string $plugin_file, string $version ) {
		$this->plugin_file  = $plugin_file;
		$this->plugin_slug  = plugin_basename( $plugin_file );
		$this->version      = $version;
		$this->github_user  = 'andreibarburas';
		$this->github_repo  = 'local-fonts-for-gdpr';
		$this->api_url      = "https://api.github.com/repos/{$this->github_user}/{$this->github_repo}/releases/latest";
	}

	public function init(): void {
		add_filter( 'pre_set_site_transient_update_plugins', [ $this, 'check_for_update' ] );
		add_filter( 'plugins_api',                           [ $this, 'plugin_info' ], 10, 3 );
		add_filter( 'upgrader_post_install',                 [ $this, 'after_install' ], 10, 3 );
	}

	/**
	 * Inject update info into WordPress's plugin update transient.
	 */
	public function check_for_update( object $transient ): object {
		if ( empty( $transient->checked ) ) {
			return $transient;
		}

		$release = $this->get_latest_release();

		if ( null === $release ) {
			return $transient;
		}

		$remote_version = ltrim( $release['tag_name'], 'v' );

		if ( version_compare( $this->version, $remote_version, '<' ) ) {
			$transient->response[ $this->plugin_slug ] = (object) [
				'slug'        => dirname( $this->plugin_slug ),
				'plugin'      => $this->plugin_slug,
				'new_version' => $remote_version,
				'url'         => "https://github.com/{$this->github_user}/{$this->github_repo}",
				'package'     => $this->get_zip_url( $release ),
				'icons'       => [],
				'banners'     => [],
				'tested'      => get_bloginfo( 'version' ),
				'requires_php' => '8.0',
			];
		}

		return $transient;
	}

	/**
	 * Provide plugin info for the "View details" modal in the updates screen.
	 */
	public function plugin_info( mixed $result, string $action, object $args ): mixed {
		if ( 'plugin_information' !== $action ) {
			return $result;
		}

		if ( dirname( $this->plugin_slug ) !== $args->slug ) {
			return $result;
		}

		$release = $this->get_latest_release();

		if ( null === $release ) {
			return $result;
		}

		$remote_version = ltrim( $release['tag_name'], 'v' );

		return (object) [
			'name'          => 'Local Fonts for GDPR',
			'slug'          => dirname( $this->plugin_slug ),
			'version'       => $remote_version,
			'author'        => '<a href="https://barburas.com">andrei BARBURAS</a>',
			'homepage'      => "https://github.com/{$this->github_user}/{$this->github_repo}",
			'download_link' => $this->get_zip_url( $release ),
			'requires'      => '6.0',
			'requires_php'  => '8.0',
			'tested'        => get_bloginfo( 'version' ),
			'last_updated'  => $release['published_at'] ?? '',
			'sections'      => [
				'description' => 'Downloads Google Fonts locally to keep your site GDPR compliant.',
				'changelog'   => nl2br( $release['body'] ?? '' ),
			],
		];
	}

	/**
	 * Ensure the plugin folder name is preserved after update.
	 * WordPress unpacks the zip into a temp folder named after the zip file;
	 * this moves it back to the correct plugin directory.
	 */
	public function after_install( bool|WP_Error $response, array $hook_extra, array $result ): array {
		if ( ! isset( $hook_extra['plugin'] ) || $hook_extra['plugin'] !== $this->plugin_slug ) {
			return $result;
		}

		global $wp_filesystem;

		$plugin_dir  = WP_PLUGIN_DIR . '/' . dirname( $this->plugin_slug );
		$wp_filesystem->move( $result['destination'], $plugin_dir, true );
		$result['destination'] = $plugin_dir;

		return $result;
	}

	/**
	 * Fetch the latest release from GitHub, cached for 12 hours.
	 */
	private function get_latest_release(): ?array {
		$cache_key = 'brbrs_lf_github_release';
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			return $cached ?: null;
		}

		$response = wp_remote_get( $this->api_url, [
			'timeout' => 10,
			'headers' => [
				'Accept'     => 'application/vnd.github+json',
				'User-Agent' => 'WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url(),
			],
		] );

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			// Cache failure briefly so we don't hammer the API on errors.
			set_transient( $cache_key, [], HOUR_IN_SECONDS );
			return null;
		}

		$release = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( empty( $release['tag_name'] ) ) {
			set_transient( $cache_key, [], HOUR_IN_SECONDS );
			return null;
		}

		set_transient( $cache_key, $release, 12 * HOUR_IN_SECONDS );

		return $release;
	}

	/**
	 * Find the plugin zip URL in the release assets.
	 * Falls back to the zipball URL if no asset is found.
	 */
	private function get_zip_url( array $release ): string {
		if ( ! empty( $release['assets'] ) ) {
			foreach ( $release['assets'] as $asset ) {
				if ( str_ends_with( $asset['name'], '.zip' ) ) {
					return $asset['browser_download_url'];
				}
			}
		}

		return $release['zipball_url'] ?? '';
	}
}
