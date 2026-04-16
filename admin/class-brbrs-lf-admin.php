<?php
/**
 * Admin page: settings, scan, download, status.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BRBRS_LF_Admin {

	private BRBRS_LF_Downloader $downloader;
	private BRBRS_LF_Scanner    $scanner;

	public function __construct() {
		$this->downloader = new BRBRS_LF_Downloader();
		$this->scanner    = new BRBRS_LF_Scanner();
	}

	public function init(): void {
		add_action( 'admin_menu',             [ $this, 'register_menu' ] );
		add_action( 'admin_enqueue_scripts',  [ $this, 'enqueue_assets' ] );
		add_action( 'wp_ajax_brbrs_lf_scan',     [ $this, 'ajax_scan' ] );
		add_action( 'wp_ajax_brbrs_lf_download', [ $this, 'ajax_download' ] );
		add_action( 'wp_ajax_brbrs_lf_clear',    [ $this, 'ajax_clear' ] );
		add_action( 'admin_init',             [ $this, 'register_settings' ] );
	}

	public function register_menu(): void {
		add_options_page(
			__( 'Local Fonts for GDPR', 'local-fonts-for-gdpr' ),
			__( 'Local Fonts', 'local-fonts-for-gdpr' ),
			'manage_options',
			'local-fonts-for-gdpr',
			[ $this, 'render_page' ]
		);
	}

	public function register_settings(): void {
		register_setting( 'brbrs_lf_settings_group', 'brbrs_lf_settings', [
			'sanitize_callback' => [ $this, 'sanitize_settings' ],
		] );
	}

	public function sanitize_settings( array $input ): array {
		return [
			'mode'         => in_array( $input['mode'] ?? '', [ 'auto', 'manual', 'disabled' ], true )
			                  ? $input['mode']
			                  : 'manual',
			'auto_rewrite' => ! empty( $input['auto_rewrite'] ),
		];
	}

	public function enqueue_assets( string $hook ): void {
		if ( 'settings_page_local-fonts-for-gdpr' !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'brbrs-lf-admin',
			BRBRS_LF_PLUGIN_URL . 'assets/css/admin.css',
			[],
			BRBRS_LF_VERSION
		);
		wp_enqueue_script(
			'brbrs-lf-admin',
			BRBRS_LF_PLUGIN_URL . 'assets/js/admin.js',
			[ 'jquery' ],
			BRBRS_LF_VERSION,
			true
		);
		wp_localize_script( 'brbrs-lf-admin', 'brbrsLF', [
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'brbrs_lf_nonce' ),
			'i18n'    => [
				'scanning'    => __( 'Scanning…', 'local-fonts-for-gdpr' ),
				'downloading' => __( 'Downloading…', 'local-fonts-for-gdpr' ),
				'clearing'    => __( 'Clearing…', 'local-fonts-for-gdpr' ),
				'done'        => __( 'Done!', 'local-fonts-for-gdpr' ),
				'error'       => __( 'An error occurred. Please try again.', 'local-fonts-for-gdpr' ),
			],
		] );
	}

	// -----------------------------------------------------------------------
	// AJAX handlers
	// -----------------------------------------------------------------------

	public function ajax_scan(): void {
		check_ajax_referer( 'brbrs_lf_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => 'Unauthorized' ], 403 );
		}

		$url  = sanitize_url( $_POST['scan_url'] ?? home_url( '/' ) );
		$urls = $this->scanner->scan( $url );

		// Scanner signals a login wall with a sentinel value.
		if ( $urls === [ '__login_wall__' ] ) {
			wp_send_json_error( [
				'message' => __( 'The scanner could not access this URL - the site redirects unauthenticated visitors to the login page. Try a different URL, or check your site access settings.', 'local-fonts-for-gdpr' ),
			] );
		}

		$results = array_map( static function ( string $u ): array {
			return [
				'url'         => $u,
				'description' => BRBRS_LF_Scanner::describe_url( $u ),
			];
		}, $urls );

		wp_send_json_success( [ 'fonts' => $results, 'count' => count( $results ) ] );
	}

	public function ajax_download(): void {
		check_ajax_referer( 'brbrs_lf_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => 'Unauthorized' ], 403 );
		}

		$google_url = sanitize_url( $_POST['google_url'] ?? '' );
		if ( empty( $google_url ) ) {
			wp_send_json_error( [ 'message' => 'No URL provided.' ] );
		}

		$local_url = $this->downloader->force_localize( $google_url );

		if ( null === $local_url ) {
			wp_send_json_error( [ 'message' => __( 'Download failed. Check your server\'s ability to reach fonts.googleapis.com.', 'local-fonts-for-gdpr' ) ] );
		}

		wp_send_json_success( [
			'local_url'   => $local_url,
			'google_url'  => $google_url,
			'description' => BRBRS_LF_Scanner::describe_url( $google_url ),
		] );
	}

	public function ajax_clear(): void {
		check_ajax_referer( 'brbrs_lf_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => 'Unauthorized' ], 403 );
		}

		$this->downloader->clear_all();
		wp_send_json_success( [ 'message' => __( 'All local fonts cleared.', 'local-fonts-for-gdpr' ) ] );
	}

	// -----------------------------------------------------------------------
	// Page render
	// -----------------------------------------------------------------------

	public function render_page(): void {
		$settings       = get_option( 'brbrs_lf_settings', [ 'mode' => 'manual', 'auto_rewrite' => true ] );
		$mode           = $settings['mode'] ?? 'manual';
		$downloaded     = $this->downloader->get_downloaded_fonts();
		$log            = array_reverse( get_option( 'brbrs_lf_log', [] ) );
		?>
		<div class="wrap brbrs-lf-wrap">

			<div class="brbrs-lf-header">
				<h1><?php esc_html_e( 'Local Fonts for GDPR', 'local-fonts-for-gdpr' ); ?></h1>
				<p class="brbrs-lf-tagline"><?php esc_html_e( 'Download Google Fonts to your server — no third-party requests, fully GDPR compliant.', 'local-fonts-for-gdpr' ); ?></p>
			</div>

			<?php settings_errors( 'brbrs_lf_settings_group' ); ?>

			<div class="brbrs-lf-grid">

				<!-- Settings card -->
				<div class="brbrs-lf-card">
					<h2><?php esc_html_e( 'Settings', 'local-fonts-for-gdpr' ); ?></h2>
					<form method="post" action="options.php">
						<?php settings_fields( 'brbrs_lf_settings_group' ); ?>

						<fieldset>
							<legend><?php esc_html_e( 'Mode', 'local-fonts-for-gdpr' ); ?></legend>

							<label class="brbrs-lf-radio <?php echo ( 'auto' === $mode ) ? 'is-selected' : ''; ?>">
								<input type="radio" name="brbrs_lf_settings[mode]" value="auto" <?php checked( $mode, 'auto' ); ?>>
								<span class="brbrs-lf-radio-title"><?php esc_html_e( 'Auto', 'local-fonts-for-gdpr' ); ?></span>
								<span class="brbrs-lf-radio-desc"><?php esc_html_e( 'Automatically intercept and localize Google Fonts on every page load. Fonts are downloaded on first encounter.', 'local-fonts-for-gdpr' ); ?></span>
							</label>

							<label class="brbrs-lf-radio <?php echo ( 'manual' === $mode ) ? 'is-selected' : ''; ?>">
								<input type="radio" name="brbrs_lf_settings[mode]" value="manual" <?php checked( $mode, 'manual' ); ?>>
								<span class="brbrs-lf-radio-title"><?php esc_html_e( 'Manual', 'local-fonts-for-gdpr' ); ?></span>
								<span class="brbrs-lf-radio-desc"><?php esc_html_e( 'Scan your site for Google Fonts URLs, then download them explicitly. Recommended for production.', 'local-fonts-for-gdpr' ); ?></span>
							</label>

							<label class="brbrs-lf-radio <?php echo ( 'disabled' === $mode ) ? 'is-selected' : ''; ?>">
								<input type="radio" name="brbrs_lf_settings[mode]" value="disabled" <?php checked( $mode, 'disabled' ); ?>>
								<span class="brbrs-lf-radio-title"><?php esc_html_e( 'Disabled', 'local-fonts-for-gdpr' ); ?></span>
								<span class="brbrs-lf-radio-desc"><?php esc_html_e( 'Plugin inactive. Google Fonts load remotely as normal.', 'local-fonts-for-gdpr' ); ?></span>
							</label>
						</fieldset>

						<?php submit_button( __( 'Save Settings', 'local-fonts-for-gdpr' ) ); ?>
					</form>
				</div>

				<!-- Manual scan card -->
				<div class="brbrs-lf-card">
					<h2><?php esc_html_e( 'Scan & Download', 'local-fonts-for-gdpr' ); ?></h2>
					<p><?php esc_html_e( 'Enter a URL to scan for Google Fonts, then download each font set locally.', 'local-fonts-for-gdpr' ); ?></p>

					<div class="brbrs-lf-scan-row">
						<input type="url" id="brbrs-lf-scan-url" class="regular-text" value="<?php echo esc_url( home_url( '/' ) ); ?>" placeholder="<?php echo esc_url( home_url( '/' ) ); ?>">
						<button type="button" id="brbrs-lf-scan-btn" class="button button-primary">
							<?php esc_html_e( 'Scan', 'local-fonts-for-gdpr' ); ?>
						</button>
					</div>

					<div id="brbrs-lf-scan-results" class="brbrs-lf-scan-results" style="display:none;">
						<h3><?php esc_html_e( 'Fonts found', 'local-fonts-for-gdpr' ); ?></h3>
						<ul id="brbrs-lf-fonts-list"></ul>
					</div>

					<div id="brbrs-lf-no-fonts" style="display:none;" class="brbrs-lf-notice brbrs-lf-notice-info">
						<?php esc_html_e( 'No Google Fonts detected on this URL.', 'local-fonts-for-gdpr' ); ?>
					</div>
				</div>

				<!-- Downloaded fonts card -->
				<div class="brbrs-lf-card brbrs-lf-card-full">
					<div class="brbrs-lf-card-header-row">
						<h2><?php esc_html_e( 'Downloaded Fonts', 'local-fonts-for-gdpr' ); ?></h2>
						<?php if ( ! empty( $downloaded ) ) : ?>
							<button type="button" id="brbrs-lf-clear-btn" class="button button-secondary">
								<?php esc_html_e( 'Clear All', 'local-fonts-for-gdpr' ); ?>
							</button>
						<?php endif; ?>
					</div>

					<?php if ( empty( $downloaded ) ) : ?>
						<p class="brbrs-lf-empty"><?php esc_html_e( 'No fonts downloaded yet. Use the scanner above or enable Auto mode.', 'local-fonts-for-gdpr' ); ?></p>
					<?php else : ?>
						<table class="widefat brbrs-lf-table" id="brbrs-lf-downloaded-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Local CSS', 'local-fonts-for-gdpr' ); ?></th>
									<th><?php esc_html_e( 'Files', 'local-fonts-for-gdpr' ); ?></th>
									<th><?php esc_html_e( 'Size', 'local-fonts-for-gdpr' ); ?></th>
									<th><?php esc_html_e( 'Last Updated', 'local-fonts-for-gdpr' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $downloaded as $font ) : ?>
									<tr>
										<td><a href="<?php echo esc_url( $font['css_url'] ); ?>" target="_blank"><?php echo esc_html( basename( dirname( $font['css_url'] ) ) ); ?></a></td>
										<td><?php echo esc_html( $font['font_count'] ); ?> .woff2</td>
										<td><?php echo esc_html( size_format( $font['size_bytes'] ) ); ?></td>
										<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $font['modified'] ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>

				<!-- Log card -->
				<?php if ( ! empty( $log ) ) : ?>
					<div class="brbrs-lf-card brbrs-lf-card-full">
						<h2><?php esc_html_e( 'Activity Log', 'local-fonts-for-gdpr' ); ?></h2>
						<div class="brbrs-lf-log">
							<?php foreach ( array_slice( $log, 0, 20 ) as $entry ) : ?>
								<div class="brbrs-lf-log-entry brbrs-lf-log-<?php echo esc_attr( $entry['level'] ); ?>">
									<span class="brbrs-lf-log-time"><?php echo esc_html( $entry['time'] ); ?></span>
									<span class="brbrs-lf-log-msg"><?php echo esc_html( $entry['message'] ); ?></span>
								</div>
							<?php endforeach; ?>
						</div>
					</div>
				<?php endif; ?>

			</div><!-- .brbrs-lf-grid -->

		</div><!-- .wrap -->
		<?php
	}
}
