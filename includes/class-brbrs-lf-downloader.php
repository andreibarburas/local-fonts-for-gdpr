<?php
/**
 * Core download engine.
 * Fetches Google Fonts CSS, parses it, downloads .woff2 files,
 * writes a local CSS file, and returns the local URL.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BRBRS_LF_Downloader {

	/**
	 * User-Agent that tells Google to serve woff2 format.
	 */
	private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

	private string $fonts_dir;
	private string $fonts_url;

	public function __construct() {
		$upload_dir      = wp_upload_dir();
		$this->fonts_dir = trailingslashit( $upload_dir['basedir'] ) . 'local-fonts-for-gdpr';
		$this->fonts_url = trailingslashit( $upload_dir['baseurl'] ) . 'local-fonts-for-gdpr';
	}

	/**
	 * Main entry point. Given a Google Fonts CSS URL, returns a local CSS URL.
	 * Returns null on failure.
	 */
	public function localize( string $google_url ): ?string {
		$cache_key  = 'brbrs_lf_' . md5( $google_url );
		$cached_url = get_transient( $cache_key );

		if ( false !== $cached_url ) {
			// Verify the local CSS file still exists.
			$local_file = $this->url_to_path( $cached_url );
			if ( file_exists( $local_file ) ) {
				return $cached_url;
			}
			delete_transient( $cache_key );
		}

		$result = $this->process( $google_url );

		if ( null !== $result ) {
			// Cache for 30 days.
			set_transient( $cache_key, $result, 30 * DAY_IN_SECONDS );
			$this->log( 'Localized: ' . $google_url . ' → ' . $result );
		} else {
			$this->log( 'Failed to localize: ' . $google_url, 'error' );
		}

		return $result;
	}

	/**
	 * Return the local URL for a Google Fonts URL only if it has already
	 * been downloaded. Does not trigger a download. Returns null if not found.
	 */
	public function get_local_url_if_exists( string $google_url ): ?string {
		$cache_key  = 'brbrs_lf_' . md5( $google_url );
		$cached_url = get_transient( $cache_key );

		if ( false === $cached_url ) {
			return null;
		}

		// Verify the local CSS file still exists on disk.
		$local_file = $this->url_to_path( $cached_url );
		if ( ! file_exists( $local_file ) ) {
			delete_transient( $cache_key );
			return null;
		}

		return $cached_url;
	}

	/**
	 * Force re-download regardless of cache.
	 */
	public function force_localize( string $google_url ): ?string {
		$cache_key = 'brbrs_lf_' . md5( $google_url );
		delete_transient( $cache_key );
		return $this->localize( $google_url );
	}

	/**
	 * Do the actual work: fetch CSS → parse → download fonts → write local CSS.
	 */
	private function process( string $google_url ): ?string {
		// 1. Fetch the Google Fonts CSS with a modern UA to get woff2.
		$css = $this->fetch_css( $google_url );
		if ( null === $css ) {
			return null;
		}

		// 2. Parse @font-face blocks.
		$font_faces = $this->parse_font_faces( $css );
		if ( empty( $font_faces ) ) {
			return null;
		}

		// 3. Build a slug for this font set.
		$slug = md5( $google_url );

		// 4. Ensure subdirectory exists.
		$font_subdir = $this->fonts_dir . '/' . $slug;
		if ( ! file_exists( $font_subdir ) ) {
			wp_mkdir_p( $font_subdir );
		}

		// 5. Download each font file and rewrite src URLs.
		$local_css = '';
		foreach ( $font_faces as $face ) {
			$rewritten = $this->download_font_files( $face, $font_subdir, $slug );
			if ( null !== $rewritten ) {
				$local_css .= $rewritten . "\n\n";
			}
		}

		if ( empty( $local_css ) ) {
			return null;
		}

		// 6. Write the local CSS file.
		$css_file = $font_subdir . '/fonts.css';
		if ( false === file_put_contents( $css_file, $local_css ) ) {
			return null;
		}

		return $this->fonts_url . '/' . $slug . '/fonts.css';
	}

	/**
	 * Fetch CSS from Google with spoofed UA.
	 */
	private function fetch_css( string $url ): ?string {
		$response = wp_remote_get( $url, [
			'user-agent' => self::UA,
			'timeout'    => 15,
			'sslverify'  => true,
		] );

		if ( is_wp_error( $response ) ) {
			$this->log( 'HTTP error fetching CSS: ' . $response->get_error_message(), 'error' );
			return null;
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== (int) $code ) {
			$this->log( 'Non-200 response (' . $code . ') fetching CSS.', 'error' );
			return null;
		}

		return wp_remote_retrieve_body( $response );
	}

	/**
	 * Parse @font-face blocks from CSS string.
	 * Returns array of raw @font-face blocks.
	 */
	private function parse_font_faces( string $css ): array {
		preg_match_all( '/@font-face\s*\{[^}]+\}/s', $css, $matches );
		return $matches[0] ?? [];
	}

	/**
	 * Download font files referenced in a @font-face block.
	 * Returns the rewritten @font-face CSS or null on failure.
	 */
	private function download_font_files( string $font_face, string $subdir, string $slug ): ?string {
		// Extract all src URLs (woff2 preferred, fallback to woff).
		preg_match_all( '/url\((https:\/\/fonts\.gstatic\.com[^)]+)\)\s+format\([\'"]?([\w\d-]+)[\'"]?\)/i', $font_face, $matches, PREG_SET_ORDER );

		if ( empty( $matches ) ) {
			return null;
		}

		$rewritten = $font_face;

		foreach ( $matches as $match ) {
			$remote_url = $match[1];
			$format     = $match[2];
			$filename   = $this->url_to_filename( $remote_url, $format );
			$local_path = $subdir . '/' . $filename;
			$local_url  = $this->fonts_url . '/' . $slug . '/' . $filename;

			if ( ! file_exists( $local_path ) ) {
				$downloaded = $this->download_file( $remote_url, $local_path );
				if ( ! $downloaded ) {
					continue;
				}
			}

			$rewritten = str_replace( $remote_url, $local_url, $rewritten );
		}

		return $rewritten;
	}

	/**
	 * Download a single font file to disk.
	 */
	private function download_file( string $url, string $dest_path ): bool {
		$response = wp_remote_get( $url, [
			'user-agent' => self::UA,
			'timeout'    => 30,
			'sslverify'  => true,
		] );

		if ( is_wp_error( $response ) ) {
			$this->log( 'Failed to download font file: ' . $url . ' — ' . $response->get_error_message(), 'error' );
			return false;
		}

		$body = wp_remote_retrieve_body( $response );
		if ( empty( $body ) ) {
			return false;
		}

		return false !== file_put_contents( $dest_path, $body );
	}

	/**
	 * Derive a safe local filename from a gstatic URL.
	 */
	private function url_to_filename( string $url, string $format ): string {
		$path = parse_url( $url, PHP_URL_PATH );
		$name = sanitize_file_name( basename( $path ) );

		// Ensure extension matches format.
		$ext = pathinfo( $name, PATHINFO_EXTENSION );
		if ( empty( $ext ) ) {
			$name .= '.' . $format;
		}

		return $name;
	}

	/**
	 * Convert a local CSS URL back to a filesystem path.
	 */
	private function url_to_path( string $url ): string {
		return str_replace( $this->fonts_url, $this->fonts_dir, $url );
	}

	/**
	 * Return info about all locally downloaded font sets.
	 */
	public function get_downloaded_fonts(): array {
		$results = [];
		$entries = glob( $this->fonts_dir . '/*/fonts.css' );

		if ( empty( $entries ) ) {
			return $results;
		}

		foreach ( $entries as $css_file ) {
			$slug      = basename( dirname( $css_file ) );
			$css_url   = $this->fonts_url . '/' . $slug . '/fonts.css';
			$font_files = glob( dirname( $css_file ) . '/*.woff2' );

			$results[] = [
				'slug'        => $slug,
				'css_url'     => $css_url,
				'css_path'    => $css_file,
				'font_count'  => count( $font_files ),
				'size_bytes'  => $this->dir_size( dirname( $css_file ) ),
				'modified'    => filemtime( $css_file ),
			];
		}

		return $results;
	}

	/**
	 * Delete all downloaded fonts and clear transients.
	 */
	public function clear_all(): bool {
		$entries = glob( $this->fonts_dir . '/*', GLOB_ONLYDIR );

		foreach ( $entries as $dir ) {
			$this->rrmdir( $dir );
		}

		// Clear all plugin transients.
		global $wpdb;
		$wpdb->query(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_brbrs_lf_%'"
		);
		$wpdb->query(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_brbrs_lf_%'"
		);

		return true;
	}

	private function dir_size( string $dir ): int {
		$size  = 0;
		$files = glob( $dir . '/*.*' );
		foreach ( $files as $f ) {
			$size += filesize( $f );
		}
		return $size;
	}

	private function rrmdir( string $dir ): void {
		foreach ( glob( $dir . '/*' ) as $file ) {
			if ( is_dir( $file ) ) {
				$this->rrmdir( $file );
			} else {
				unlink( $file );
			}
		}
		rmdir( $dir );
	}

	private function log( string $message, string $level = 'info' ): void {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( '[BRBRS Local Fonts][' . strtoupper( $level ) . '] ' . $message );
		}

		// Append to our own log option (last 50 entries).
		$log   = get_option( 'brbrs_lf_log', [] );
		$log[] = [
			'time'    => current_time( 'mysql' ),
			'level'   => $level,
			'message' => $message,
		];
		$log = array_slice( $log, -50 );
		update_option( 'brbrs_lf_log', $log );
	}
}
