<?php
/**
 * Manual mode: scans the site's enqueued styles (by simulating a frontend
 * request via wp_remote_get) and collects Google Fonts URLs found.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BRBRS_LF_Scanner {

	/**
	 * Scan a URL for Google Fonts URLs.
	 * Passes the current user's auth cookies so the request gets through
	 * login walls, maintenance pages, and members-only sites.
	 * Returns an array of unique Google Fonts CSS URLs found.
	 */
	public function scan( string $url = '' ): array {
		if ( empty( $url ) ) {
			$url = home_url( '/' );
		}

		$args = [
			'timeout'    => 20,
			'sslverify'  => true,
			'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
		];

		// Forward the current admin's cookies so the request is authenticated.
		// This lets the scanner see the real frontend even on login-protected sites.
		if ( isset( $_COOKIE ) && ! empty( $_COOKIE ) ) {
			$cookie_pairs = [];
			foreach ( $_COOKIE as $name => $value ) {
				// Only forward WordPress auth/session cookies.
				if (
					str_starts_with( $name, 'wordpress_' ) ||
					str_starts_with( $name, 'wp-settings' ) ||
					str_starts_with( $name, 'wordpressuser_' ) ||
					str_starts_with( $name, 'wordpresspass_' )
				) {
					$cookie_pairs[] = rawurlencode( $name ) . '=' . rawurlencode( $value );
				}
			}
			if ( ! empty( $cookie_pairs ) ) {
				$args['headers']['Cookie'] = implode( '; ', $cookie_pairs );
			}
		}

		$response = wp_remote_get( $url, $args );

		if ( is_wp_error( $response ) ) {
			return [];
		}

		// If we still got redirected to the login page, bail with a clear signal.
		$body = wp_remote_retrieve_body( $response );
		if ( str_contains( $body, 'action=login' ) || str_contains( $body, 'name="log"' ) ) {
			return [ '__login_wall__' ];
		}

		return $this->extract_google_fonts_urls( $body );
	}

	/**
	 * Scan multiple URLs and merge the results.
	 */
	public function scan_multiple( array $urls ): array {
		$found = [];
		foreach ( $urls as $url ) {
			$found = array_merge( $found, $this->scan( $url ) );
		}
		return array_unique( $found );
	}

	/**
	 * Extract Google Fonts CSS URLs from raw HTML.
	 */
	private function extract_google_fonts_urls( string $html ): array {
		$urls = [];

		// Strip HTML comments first so fonts inside conditional comments
		// (or accidentally commented-out markup) don't get missed or confuse
		// the tag-level regexes. We keep the content so @import inside
		// <style> comment blocks is still caught below.
		$stripped = preg_replace( '/<!--.*?-->/s', ' ', $html );

		// 1. Any <link> tag that carries a fonts.googleapis.com URL in href,
		//    regardless of attribute order or extra attributes.
		preg_match_all(
			'/<link\b[^>]*\bhref=[\'"]([^\'"]*fonts\.googleapis\.com[^\'"]*)[\'"][^>]*>/i',
			$stripped,
			$link_matches
		);
		if ( ! empty( $link_matches[1] ) ) {
			$urls = array_merge( $urls, $link_matches[1] );
		}

		// 2. Unquoted href (rare but seen in hand-crafted themes):
		//    href=https://fonts.googleapis.com/...  (ends at whitespace or >)
		preg_match_all(
			'/<link\b[^>]*\bhref=(https:\/\/fonts\.googleapis\.com[^\s>]+)/i',
			$stripped,
			$link_unquoted
		);
		if ( ! empty( $link_unquoted[1] ) ) {
			$urls = array_merge( $urls, $link_unquoted[1] );
		}

		// 3. @import url("https://fonts.googleapis.com/...") inside <style> blocks.
		preg_match_all(
			'/@import\s+url\(\s*[\'"]?(https:\/\/fonts\.googleapis\.com[^\'")\s]+)[\'"]?\s*\)/i',
			$html,
			$import_url_matches
		);
		if ( ! empty( $import_url_matches[1] ) ) {
			$urls = array_merge( $urls, $import_url_matches[1] );
		}

		// 4. @import "https://fonts.googleapis.com/..." (no url() wrapper)
		preg_match_all(
			'/@import\s+[\'"]([^\'"]*fonts\.googleapis\.com[^\'"]*)[\'"];/i',
			$html,
			$import_bare_matches
		);
		if ( ! empty( $import_bare_matches[1] ) ) {
			$urls = array_merge( $urls, $import_bare_matches[1] );
		}

		// 5. Protocol-relative: //fonts.googleapis.com/...
		preg_match_all(
			'/[\'"]\/\/fonts\.googleapis\.com([^\'"]+)[\'"]/i',
			$html,
			$proto_relative
		);
		if ( ! empty( $proto_relative[0] ) ) {
			foreach ( $proto_relative[0] as $match ) {
				$urls[] = 'https://fonts.googleapis.com' . trim( $match, '\'"' );
			}
		}

		// Normalise: decode entities, ensure https://, strip trailing junk.
		$urls = array_map( static function ( string $u ): string {
			$u = html_entity_decode( $u, ENT_QUOTES, 'UTF-8' );
			$u = trim( $u );
			if ( str_starts_with( $u, '//' ) ) {
				$u = 'https:' . $u;
			}
			$u = strtok( $u, ' ' );
			return $u;
		}, $urls );

		return array_values( array_unique( array_filter( $urls ) ) );
	}

	/**
	 * Get a human-readable summary from a Google Fonts URL.
	 * e.g. "Barlow Semi Condensed, Barlow"
	 */
	public static function describe_url( string $url ): string {
		$query = parse_url( $url, PHP_URL_QUERY );
		if ( empty( $query ) ) {
			return $url;
		}

		parse_str( $query, $params );

		if ( isset( $params['family'] ) ) {
			$families = explode( '|', $params['family'] );
			$names    = array_map( static function ( string $f ): string {
				return str_replace( '+', ' ', explode( ':', $f )[0] );
			}, $families );
			return implode( ', ', $names );
		}

		return $url;
	}
}
