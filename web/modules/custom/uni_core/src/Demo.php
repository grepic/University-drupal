<?php
/**
 * Demo content files: one JSON file fills a fresh site with pages, news, events,
 * forms and the rest, so a template can be shown to a client in minutes.
 * The same file works for the WordPress and Drupal starters and the Next.js frontend.
 *
 * {
 *   "site":     {"name": "…", "tagline": "…", "description": "…"},
 *   "features": ["uni-news", "uni-events", …],
 *   "quick_links": [{"label": "Pay a bill", "url": "/services/pay-a-bill", "icon": "pay"}],
 *   "items": [
 *     {"type": "uni_news", "slug": "…", "title": "…", "summary": "…", "body": "<p>…</p>",
 *      "fields": {"department": "@public-works", "start": "2027-01-15T18:00"},
 *      "terms": {"uni_news_category": ["Announcements"]}}
 *   ]
 * }
 *
 * A field value that starts with "@" points to the item with that slug.
 * Dates can be relative, so a demo never goes stale: "today+3 18:30", "today-10", "today".
 * Pure PHP, shared with uni-wordpress.
 *
 * @package Drupal\uni_core
 */

namespace Drupal\uni_core;

final class Demo {

	public const ICONS = array( 'pay', 'report', 'permit', 'trash', 'water', 'calendar', 'meeting', 'jobs', 'map', 'police', 'fire', 'parks', 'library', 'court', 'documents', 'contact', 'apply', 'visit', 'give', 'search', 'bus', 'home', 'business', 'alert', 'info', 'school' );

	/**
	 * Reads and checks a demo file.
	 *
	 * @return array{0:array,1:string[]} [data, problems]
	 */
	public static function parse( string $json ): array {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			return array( array(), array( 'The file is not valid JSON.' ) );
		}
		$errors = array();
		$slugs  = array();
		$data  += array(
			'site'        => array(),
			'features'    => array(),
			'quick_links' => array(),
			'items'       => array(),
		);
		foreach ( $data['items'] as $i => $item ) {
			$n = $i + 1;
			if ( ! is_array( $item ) || empty( $item['type'] ) || ! preg_match( '/^[a-z0-9_]+$/', (string) $item['type'] ) ) {
				$errors[] = "Item $n has no valid type.";
				continue;
			}
			if ( '' === trim( (string) ( $item['title'] ?? '' ) ) ) {
				$errors[] = "Item $n ({$item['type']}) has no title.";
			}
			$slug = self::slug( $item );
			if ( isset( $slugs[ $item['type'] . '/' . $slug ] ) ) {
				$errors[] = "Item $n repeats the slug \"$slug\".";
			}
			$slugs[ $item['type'] . '/' . $slug ] = true;
			$data['items'][ $i ]['slug']          = $slug;
		}
		foreach ( $data['items'] as $i => $item ) {
			foreach ( (array) ( $item['fields'] ?? array() ) as $key => $value ) {
				$ref = self::ref( $value );
				if ( null !== $ref && ! self::has_slug( $data['items'], $ref ) ) {
					$errors[] = 'Item ' . ( $i + 1 ) . " field \"$key\" points to \"@$ref\", which is not in the file.";
				}
			}
		}
		foreach ( (array) $data['quick_links'] as $i => $l ) {
			if ( empty( $l['label'] ) || empty( $l['url'] ) ) {
				$errors[] = 'Quick link ' . ( $i + 1 ) . ' needs a label and a url.';
			} elseif ( ! empty( $l['icon'] ) && ! in_array( $l['icon'], self::ICONS, true ) ) {
				$errors[] = 'Quick link ' . ( $i + 1 ) . ' has an unknown icon "' . $l['icon'] . '".';
			}
		}
		return array( $data, $errors );
	}

	/** The slug an item gets: its own, or made from its title. */
	public static function slug( array $item ): string {
		$s = (string) ( $item['slug'] ?? '' );
		if ( '' === $s ) {
			$s = (string) ( $item['title'] ?? '' );
		}
		$s = strtolower( (string) preg_replace( '/[^A-Za-z0-9]+/', '-', $s ) );
		return trim( $s, '-' ) ?: 'item';
	}

	/** A relative date ("today+3 18:30") as "Y-m-d" or "Y-m-dTH:i"; other values unchanged. */
	public static function when( $value, \DateTimeImmutable $now ) {
		if ( ! is_string( $value ) || ! preg_match( '/^today(?:([+-])(\d{1,4}))?(?:\s+(\d{1,2}):(\d{2}))?$/', trim( $value ), $m ) ) {
			return $value;
		}
		$days = isset( $m[2] ) && '' !== $m[2] ? (int) $m[2] * ( '-' === $m[1] ? -1 : 1 ) : 0;
		$d    = $now->setTime( 0, 0 )->modify( ( $days >= 0 ? '+' : '' ) . $days . ' days' );
		return isset( $m[3] ) ? $d->format( 'Y-m-d' ) . 'T' . sprintf( '%02d:%02d', (int) $m[3], (int) $m[4] ) : $d->format( 'Y-m-d' );
	}

	/** The slug a field value points to ("@city-hall"), or null for a plain value. */
	public static function ref( $value ): ?string {
		return is_string( $value ) && preg_match( '/^@([a-z0-9\-]+)$/', $value, $m ) ? $m[1] : null;
	}

	private static function has_slug( array $items, string $slug ): bool {
		foreach ( $items as $item ) {
			if ( ( $item['slug'] ?? '' ) === $slug ) {
				return true;
			}
		}
		return false;
	}
}
