<?php
/**
 * Share links and profile names (pure PHP, shared with uni-wordpress).
 *
 * @package Drupal\uni_social
 */

namespace Drupal\uni_social;

final class Share {

	private const NAMES = array(
		'facebook.com'  => 'Facebook',
		'instagram.com' => 'Instagram',
		'x.com'         => 'X',
		'twitter.com'   => 'X',
		'youtube.com'   => 'YouTube',
		'linkedin.com'  => 'LinkedIn',
		'nextdoor.com'  => 'Nextdoor',
		'tiktok.com'    => 'TikTok',
		'threads.net'   => 'Threads',
		'bsky.app'      => 'Bluesky',
	);

	/** @return array<int,array{name:string,url:string}> */
	public static function links( string $url, string $title ): array {
		$u = rawurlencode( $url );
		$t = rawurlencode( $title );
		return array(
			array(
				'name' => 'Email',
				'url'  => 'mailto:?subject=' . $t . '&body=' . $u,
			),
			array(
				'name' => 'Facebook',
				'url'  => 'https://www.facebook.com/sharer/sharer.php?u=' . $u,
			),
			array(
				'name' => 'X',
				'url'  => 'https://x.com/intent/post?url=' . $u . '&text=' . $t,
			),
			array(
				'name' => 'LinkedIn',
				'url'  => 'https://www.linkedin.com/sharing/share-offsite/?url=' . $u,
			),
			array(
				'name' => 'Nextdoor',
				'url'  => 'https://nextdoor.com/sharekit/?source=' . $u . '&body=' . $t,
			),
		);
	}

	/** @return array<int,array{name:string,url:string}> Profiles from "one https URL per line". */
	public static function profiles( string $text ): array {
		$out = array();
		foreach ( preg_split( '/\R/', $text ) as $line ) {
			$line = trim( $line );
			if ( ! preg_match( '#^https://#i', $line ) ) {
				continue;
			}
			$host  = strtolower( (string) parse_url( $line, PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
			$host  = preg_replace( '/^(www\.|m\.)/', '', $host );
			$out[] = array(
				'name' => self::NAMES[ $host ] ?? $host,
				'url'  => $line,
			);
		}
		return $out;
	}
}
