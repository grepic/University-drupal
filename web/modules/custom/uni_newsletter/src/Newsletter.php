<?php
/**
 * Newsletter helpers (pure PHP, unit tested, shared with university-drupal):
 * list definitions and signed confirm/unsubscribe tokens.
 *
 * @package Drupal\uni_newsletter
 */

namespace Drupal\uni_newsletter;

final class Newsletter {

	/**
	 * Lists from "key | Label" lines.
	 *
	 * @return array<string,string>
	 */
	public static function lists( string $text ): array {
		$out = array();
		foreach ( preg_split( '/\R/', $text ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			$key   = preg_replace( '/[^a-z0-9_-]/', '', strtolower( $parts[0] ) );
			if ( '' !== $key ) {
				$out[ $key ] = $parts[1] ?? $parts[0];
			}
		}
		return $out;
	}

	/** Keeps only known list keys. */
	public static function pick( array $wanted, array $lists ): array {
		return array_values( array_intersect( array_map( 'strval', $wanted ), array_keys( $lists ) ) );
	}

	public static function token( string $action, string $email, string $secret ): string {
		return substr( hash_hmac( 'sha256', $action . '|' . strtolower( $email ), $secret ), 0, 32 );
	}

	public static function verify( string $action, string $email, string $token, string $secret ): bool {
		return '' !== $token && hash_equals( self::token( $action, $email, $secret ), $token );
	}

	/**
	 * Which topic a newly published item notifies: lines like "uni_news = news".
	 *
	 * @return array<string,string> content type => topic key
	 */
	public static function notify_map( string $text, array $topics ): array {
		$map = array();
		foreach ( preg_split( '/\R/', $text ) as $line ) {
			if ( ! str_contains( $line, '=' ) ) {
				continue;
			}
			list( $type, $topic ) = array_map( 'trim', explode( '=', $line, 2 ) );
			if ( preg_match( '/^[a-z0-9_]+$/', $type ) && isset( $topics[ $topic ] ) ) {
				$map[ $type ] = $topic;
			}
		}
		return $map;
	}

	/** Whether a subscriber's stored topics ("news,events") include a topic. */
	public static function wants( string $stored, string $topic ): bool {
		return in_array( $topic, array_map( 'trim', explode( ',', $stored ) ), true );
	}
}
