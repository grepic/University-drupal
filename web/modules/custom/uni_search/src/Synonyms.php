<?php
/**
 * Synonym and best-bet parsing (pure PHP, unit tested).
 *
 * @package Grepic\Uni\Search
 */

namespace Drupal\uni_search;

final class Synonyms {

	public static function normalize( string $s ): string {
		return trim( preg_replace( '/\s+/u', ' ', mb_strtolower( $s ) ) );
	}

	/**
	 * "trash pickup, garbage = solid waste collection" => ['trash pickup' => 'solid waste collection', 'garbage' => ...]
	 *
	 * @return array<string,string>
	 */
	public static function parse( string $text ): array {
		$map = array();
		foreach ( preg_split( '/\R/', $text ) as $line ) {
			if ( false === strpos( $line, '=' ) ) {
				continue;
			}
			list( $from, $to ) = array_map( 'trim', explode( '=', $line, 2 ) );
			if ( '' === $to ) {
				continue;
			}
			foreach ( explode( ',', $from ) as $term ) {
				$term = self::normalize( $term );
				if ( '' !== $term ) {
					$map[ $term ] = $to;
				}
			}
		}
		return $map;
	}

	/** Replaces the whole query or any phrase inside it with the canonical term. */
	public static function rewrite( string $query, array $map ): string {
		$norm = self::normalize( $query );
		if ( isset( $map[ $norm ] ) ) {
			return $map[ $norm ];
		}
		uksort( $map, static fn( $a, $b ) => mb_strlen( $b ) <=> mb_strlen( $a ) );
		foreach ( $map as $from => $to ) {
			$pattern = '/(?<![\p{L}\p{N}])' . preg_quote( $from, '/' ) . '(?![\p{L}\p{N}])/u';
			if ( preg_match( $pattern, $norm ) ) {
				return trim( preg_replace( $pattern, $to, $norm, 1 ) );
			}
		}
		return $query;
	}

	/**
	 * "pay water bill = 42, 108" => ['pay water bill' => [42, 108]]
	 *
	 * @return array<string,int[]>
	 */
	public static function parse_best_bets( string $text ): array {
		$map = array();
		foreach ( preg_split( '/\R/', $text ) as $line ) {
			if ( false === strpos( $line, '=' ) ) {
				continue;
			}
			list( $q, $ids ) = array_map( 'trim', explode( '=', $line, 2 ) );
			$ids             = array_values( array_filter( array_map( 'intval', explode( ',', $ids ) ) ) );
			if ( '' !== self::normalize( $q ) && $ids ) {
				$map[ self::normalize( $q ) ] = $ids;
			}
		}
		return $map;
	}
}
