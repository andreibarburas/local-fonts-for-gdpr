<?php
/**
 * Intercepts Google Fonts enqueues on the frontend and replaces them
 * with locally hosted versions.
 *
 * In Auto mode:   downloads on first encounter, then serves locally.
 * In Manual mode: only rewrites URLs that have already been downloaded.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BRBRS_LF_Interceptor {

	private BRBRS_LF_Downloader $downloader;
	private string $mode;

	public function __construct( string $mode = 'manual' ) {
		$this->downloader = new BRBRS_LF_Downloader();
		$this->mode       = $mode;
	}

	public function init(): void {
		// Hook late so all themes/plugins have had time to enqueue.
		add_action( 'wp_print_styles', [ $this, 'intercept_styles' ], PHP_INT_MAX );

		// Also catch URLs passed through the style_loader_src filter.
		add_filter( 'style_loader_src', [ $this, 'filter_style_src' ], 10, 2 );
	}

	/**
	 * Walk the global styles queue and swap Google Fonts handles.
	 */
	public function intercept_styles(): void {
		global $wp_styles;

		if ( empty( $wp_styles->queue ) ) {
			return;
		}

		foreach ( $wp_styles->queue as $handle ) {
			$this->maybe_localize_style( $handle );
		}
	}

	/**
	 * Filter applied to each style src as it is output.
	 * Catches handles whose src is set dynamically after enqueue.
	 */
	public function filter_style_src( string $src, string $handle ): string {
		if ( ! $this->is_google_fonts_url( $src ) ) {
			return $src;
		}

		$local = $this->localize( $src );
		return $local ?? $src;
	}

	/**
	 * Attempt to localize a single registered style handle.
	 */
	private function maybe_localize_style( string $handle ): void {
		global $wp_styles;

		if ( ! isset( $wp_styles->registered[ $handle ] ) ) {
			return;
		}

		$src = $wp_styles->registered[ $handle ]->src ?? '';

		if ( ! $this->is_google_fonts_url( $src ) ) {
			return;
		}

		$local_url = $this->localize( $src );

		if ( null !== $local_url ) {
			$wp_styles->registered[ $handle ]->src   = $local_url;
			$wp_styles->registered[ $handle ]->extra = [];
		}
	}

	/**
	 * Resolve a Google Fonts URL to a local URL.
	 *
	 * Auto mode:   download if not cached, then return local URL.
	 * Manual mode: return local URL only if already downloaded; skip otherwise.
	 */
	private function localize( string $src ): ?string {
		if ( 'auto' === $this->mode ) {
			return $this->downloader->localize( $src );
		}

		// Manual mode — only serve what has already been downloaded.
		return $this->downloader->get_local_url_if_exists( $src );
	}

	/**
	 * Check whether a URL points to Google Fonts.
	 */
	public static function is_google_fonts_url( string $url ): bool {
		return (
			str_contains( $url, 'fonts.googleapis.com' ) ||
			str_contains( $url, 'fonts.gstatic.com' )
		);
	}
}
