<?php

namespace Drupal\uni_redirects;

/**
 * Redirect path normalization and CSV parsing (pure PHP, shared with the WordPress starter).
 */
final class Normalizer {

	/**
	 * Old municipal sites are often IIS/ASP.NET with case-insensitive URLs,
	 * so paths are compared lowercased, without trailing slash or fragment.
	 * The query string is kept only when it identifies a page (?id=, ?page=, ?nid=).
	 * Pure function (unit tested).
	 */
	public static function normalize( string $uri ): string {
		$parts = parse_url( $uri );
		$path  = rawurldecode( $parts['path'] ?? '/' );
		$path  = '/' . trim( strtolower( $path ), '/' );
		$path  = preg_replace( '#/+#', '/', $path );
		$path  = preg_replace( '#/(index|default)\.(html?|aspx?|php)$#', '', $path );
		$path  = '' === $path ? '/' : $path;
		if ( ! empty( $parts['query'] ) ) {
			parse_str( $parts['query'], $q );
			$keep = array_intersect_key( array_change_key_case( $q ), array_flip( array( 'id', 'page', 'pageid', 'nid', 'p' ) ) );
			if ( $keep ) {
				ksort( $keep );
				$path .= '?' . http_build_query( $keep );
			}
		}
		return $path;
	}

	/**
	 * Parses "source,target,code" lines; header row and bad rows are skipped.
	 * Pure function (unit tested).
	 *
	 * @return array<int,array{source:string,target:string,code:int}>
	 */
	public static function parse_csv( string $csv ): array {
		$rows = array();
		foreach ( preg_split( '/\R/', trim( $csv ) ) as $line ) {
			$cols = str_getcsv( $line, ',', '"', '\\' );
			if ( count( $cols ) < 2 ) {
				continue;
			}
			$source = trim( $cols[0] );
			$target = trim( $cols[1] );
			if ( 'source' === strtolower( $source ) || '' === $source || '' === $target ) {
				continue;
			}
			if ( ! preg_match( '#^(/|https?://)#i', $target ) ) {
				continue;
			}
			$code   = isset( $cols[2] ) && in_array( (int) $cols[2], array( 301, 302, 307, 308, 410 ), true ) ? (int) $cols[2] : 301;
			$rows[] = array(
				'source' => self::normalize( $source ),
				'target' => $target,
				'code'   => $code,
			);
		}
		return $rows;
	}

}
