<?php

declare(strict_types=1);
/**
 * Pure helpers for sending form answers to a CRM (Slate, Salesforce, HubSpot…).
 *
 * Shared with the WordPress plugin (University-wordpress uni-crm).
 */

namespace Drupal\uni_crm;

/** Field mapping and payloads; no WordPress calls, so it is unit-tested. */
final class Crm {

	/** UTM and click ids kept from the visitor's landing page. */
	public const TRACKING = array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid' );

	/**
	 * Parses "our_field = crm_field" lines.
	 *
	 * @return array<string,string>
	 */
	public static function mapping( string $text ): array {
		$out = array();
		foreach ( preg_split( '/\R/', $text ) as $line ) {
			if ( ! str_contains( $line, '=' ) ) {
				continue;
			}
			list( $ours, $theirs ) = array_map( 'trim', explode( '=', $line, 2 ) );
			if ( preg_match( '/^[a-z0-9_]{1,60}$/', $ours ) && preg_match( '/^[A-Za-z0-9_.:\-]{1,80}$/', $theirs ) ) {
				$out[ $ours ] = $theirs;
			}
		}
		return $out;
	}

	/**
	 * Builds what is sent: mapped answers (unmapped ones keep their name), tracking values and context.
	 *
	 * @param array<string,mixed>  $values   Form answers.
	 * @param array<string,string> $map      Mapping.
	 * @param array<string,string> $tracking Tracking values.
	 * @param array<string,string> $context  form, page, program.
	 * @return array<string,string>
	 */
	public static function payload( array $values, array $map, array $tracking, array $context ): array {
		$out = array();
		foreach ( $values as $k => $v ) {
			$out[ $map[ $k ] ?? $k ] = is_array( $v ) ? implode( ';', array_map( 'strval', $v ) ) : (string) $v;
		}
		foreach ( self::TRACKING as $k ) {
			if ( isset( $tracking[ $k ] ) && '' !== $tracking[ $k ] ) {
				$out[ $map[ $k ] ?? $k ] = mb_substr( (string) $tracking[ $k ], 0, 200 );
			}
		}
		foreach ( $context as $k => $v ) {
			if ( '' !== $v ) {
				$out[ $map[ $k ] ?? $k ] = $v;
			}
		}
		return $out;
	}

	/**
	 * Keeps only known tracking keys with plain values.
	 *
	 * @param mixed $raw Posted tracking array.
	 * @return array<string,string>
	 */
	public static function tracking( $raw ): array {
		$out = array();
		foreach ( self::TRACKING as $k ) {
			$v = is_array( $raw ) && isset( $raw[ $k ] ) && is_string( $raw[ $k ] ) ? $raw[ $k ] : '';
			if ( '' !== $v && preg_match( '/^[\w .:+\/-]{1,200}$/u', $v ) ) {
				$out[ $k ] = $v;
			}
		}
		return $out;
	}
}
