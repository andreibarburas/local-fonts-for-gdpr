<?php
/**
 * Output buffer rewriter.
 * Catches Google Fonts <link> tags hardcoded directly in template HTML
 * (i.e. not registered via wp_enqueue_style) and rewrites them to local URLs.
 * Also strips preconnect/dns-prefetch hints to Google Fonts domains, which
 * leak the visitor's IP to Google and are pointless once fonts are local.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BRBRS_LF_Rewriter {

	private BRBRS_LF_Downloader $downloader;
	private string $mode;

	public function __construct( string $mode = 'manual' ) {
		$this->downloader = new BRBRS_LF_Downloader();
		$this->mode       = $mode;
	}

	public function init(): void {
		add_action( 'template_redirect', [ $this, 'start_buffer' ] );
	}

	public function start_buffer(): void {
		ob_start( [ $this, 'rewrite_html' ] );
	}

	/**
	 * Called by ob_end_flush — receives the full page HTML, strips Google
	 * Fonts preconnect hints, and rewrites font stylesheet hrefs to local URLs.
	 */
	public function rewrite_html( string $html ): string {
		if ( empty( $html ) ) {
			return $html;
		}

		// 1. Remove preconnect / dns-prefetch hints to Google Fonts domains.
		//    These cause the browser to open a connection to Google's servers,
		//    sending the visitor's IP — a GDPR violation even if no font is loaded.
		//    They are also redundant once fonts are served locally.
		$html = preg_replace(
			'%<link[^>]+href=[\'"]https?://(fonts\.googleapis\.com|fonts\.gstatic\.com)[\'"][^>]*>\s*%i',
			'',
			$html
		);

		// 2. Rewrite font stylesheet hrefs pointing to fonts.googleapis.com.
		$html = preg_replace_callback(
			'%(href=[\'"])((https?:)?//fonts\.googleapis\.com[^\'"]+)([\'"])%i',
			function ( array $matches ): string {
				$open_quote  = $matches[1];
				$google_url  = $matches[2];
				$close_quote = $matches[4];

				// Normalise protocol-relative URLs.
				if ( str_starts_with( $google_url, '//' ) ) {
					$google_url = 'https:' . $google_url;
				}

				$local_url = $this->localize( $google_url );

				if ( null === $local_url ) {
					return $matches[0]; // Not downloaded yet — leave as-is.
				}

				return $open_quote . $local_url . $close_quote;
			},
			$html
		);

		return $html;
	}

	/**
	 * Resolve a Google Fonts URL to a local URL.
	 * Auto mode:   download on first encounter.
	 * Manual mode: return local URL only if already downloaded.
	 */
	private function localize( string $google_url ): ?string {
		if ( 'auto' === $this->mode ) {
			return $this->downloader->localize( $google_url );
		}

		return $this->downloader->get_local_url_if_exists( $google_url );
	}
}
