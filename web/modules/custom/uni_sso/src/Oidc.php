<?php
/**
 * OpenID Connect helpers (pure PHP, unit tested, shared with university-drupal).
 *
 * The ID token is taken straight from the token endpoint over TLS, so per
 * OpenID Connect Core 3.1.3.7 the TLS server validation stands in for the
 * signature check; issuer, audience, expiry and nonce are still verified.
 *
 * @package Drupal\uni_sso
 */

namespace Drupal\uni_sso;

final class Oidc {

	/** @return array{0:string,1:string} [verifier, S256 challenge] */
	public static function pkce(): array {
		$verifier  = self::b64( random_bytes( 32 ) );
		$challenge = self::b64( hash( 'sha256', $verifier, true ) );
		return array( $verifier, $challenge );
	}

	public static function random(): string {
		return self::b64( random_bytes( 24 ) );
	}

	public static function b64( string $bin ): string {
		return rtrim( strtr( base64_encode( $bin ), '+/', '-_' ), '=' ); 
	}

	/** Builds the authorization request URL. */
	public static function authorize_url( string $endpoint, string $client_id, string $redirect, string $state, string $nonce, string $challenge, string $scope = 'openid email profile' ): string {
		$sep = str_contains( $endpoint, '?' ) ? '&' : '?';
		return $endpoint . $sep . http_build_query(
			array(
				'response_type'         => 'code',
				'client_id'             => $client_id,
				'redirect_uri'          => $redirect,
				'scope'                 => $scope,
				'state'                 => $state,
				'nonce'                 => $nonce,
				'code_challenge'        => $challenge,
				'code_challenge_method' => 'S256',
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
	}

	/** Payload of a compact JWT, or null if it is not one. */
	public static function payload( string $jwt ): ?array {
		$parts = explode( '.', $jwt );
		if ( 3 !== count( $parts ) ) {
			return null;
		}
		$json = base64_decode( strtr( $parts[1], '-_', '+/' ), true ); 
		$data = false === $json ? null : json_decode( $json, true );
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Checks the ID token claims.
	 *
	 * @return string[] Problems; empty when the token is acceptable.
	 */
	public static function check_claims( array $c, string $issuer, string $client_id, string $nonce, int $now, int $leeway = 60 ): array {
		$errors = array();
		if ( rtrim( (string) ( $c['iss'] ?? '' ), '/' ) !== rtrim( $issuer, '/' ) ) {
			$errors[] = 'issuer';
		}
		$aud = $c['aud'] ?? null;
		$aud = is_array( $aud ) ? $aud : array( $aud );
		if ( ! in_array( $client_id, $aud, true ) ) {
			$errors[] = 'audience';
		}
		if ( count( $aud ) > 1 && ( $c['azp'] ?? '' ) !== $client_id ) {
			$errors[] = 'azp';
		}
		if ( ! isset( $c['exp'] ) || (int) $c['exp'] + $leeway < $now ) {
			$errors[] = 'expired';
		}
		if ( isset( $c['iat'] ) && (int) $c['iat'] - $leeway > $now ) {
			$errors[] = 'issued_in_future';
		}
		if ( '' === $nonce || ! hash_equals( $nonce, (string) ( $c['nonce'] ?? '' ) ) ) {
			$errors[] = 'nonce';
		}
		if ( empty( $c['sub'] ) ) {
			$errors[] = 'subject';
		}
		return $errors;
	}

	/** Verified email from claims, or ''. */
	public static function email( array $c ): string {
		$email = strtolower( trim( (string) ( $c['email'] ?? '' ) ) );
		$ok    = ! array_key_exists( 'email_verified', $c ) || true === $c['email_verified'] || 'true' === $c['email_verified'];
		return $ok && filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : '';
	}

	/** Whether the email's domain is in a comma/newline separated allow list (empty list allows none). */
	public static function domain_allowed( string $email, string $domains ): bool {
		$list   = array_filter( array_map( static fn( $d ) => strtolower( trim( $d, " \t@" ) ), preg_split( '/[\s,]+/', $domains ) ) );
		$domain = strtolower( substr( strrchr( $email, '@' ) ?: '', 1 ) );
		return '' !== $domain && in_array( $domain, $list, true );
	}

	/**
	 * Roles from identity-provider groups. Mapping lines: "group = role".
	 *
	 * @param string[] $groups
	 * @return string[]
	 */
	public static function roles( array $groups, string $mapping, string $fallback ): array {
		$roles = array();
		foreach ( preg_split( '/\R/', $mapping ) as $line ) {
			$parts = array_map( 'trim', explode( '=', $line, 2 ) );
			if ( 2 === count( $parts ) && '' !== $parts[0] && '' !== $parts[1] && in_array( $parts[0], $groups, true ) ) {
				$roles[] = $parts[1];
			}
		}
		if ( ! $roles && '' !== $fallback ) {
			$roles[] = $fallback;
		}
		return array_values( array_unique( $roles ) );
	}
}
