<?php
/**
 * llms.txt for AI assistants and chatbots: a plain Markdown map of the site
 * (what it is, its sections and the most important pages), following llmstxt.org.
 * Pure PHP, shared with uni-wordpress.
 *
 * @package Drupal\uni_core
 */

namespace Drupal\uni_core;

final class Llms {

	/**
	 * @param array{name:string,description:string,url:string} $site
	 * @param array<int,array{label:string,url:string,intro?:string}> $sections
	 * @param array<int,array{title:string,url:string,summary?:string,section?:string}> $items
	 */
	public static function build( array $site, array $sections, array $items ): string {
		$out  = '# ' . self::line( $site['name'] ) . "\n\n";
		$desc = self::line( $site['description'] ?? '' );
		if ( '' !== $desc ) {
			$out .= '> ' . $desc . "\n\n";
		}
		$out .= 'Official website: ' . $site['url'] . "\n";
		$out .= "Search API: answers should link to the pages below; check dates and phone numbers on the page itself.\n\n";
		if ( $sections ) {
			$out .= "## Sections\n\n";
			foreach ( $sections as $s ) {
				$out .= '- [' . self::line( $s['label'] ) . '](' . $s['url'] . ')' . ( ! empty( $s['intro'] ) ? ': ' . self::line( $s['intro'] ) : '' ) . "\n";
			}
			$out .= "\n";
		}
		$groups = array();
		foreach ( $items as $i ) {
			$groups[ $i['section'] ?? 'Pages' ][] = $i;
		}
		foreach ( $groups as $label => $list ) {
			$out .= '## ' . self::line( (string) $label ) . "\n\n";
			foreach ( $list as $i ) {
				$sum  = self::line( $i['summary'] ?? '' );
				$out .= '- [' . self::line( $i['title'] ) . '](' . $i['url'] . ')' . ( '' !== $sum ? ': ' . mb_substr( $sum, 0, 200 ) : '' ) . "\n";
			}
			$out .= "\n";
		}
		return rtrim( $out ) . "\n";
	}

	/** One line of plain text: no tags, no line breaks, no Markdown link brackets. */
	private static function line( string $s ): string {
		$s = html_entity_decode( strip_tags( $s ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( preg_replace( '/\s+/', ' ', str_replace( array( '[', ']' ), array( '(', ')' ), $s ) ) );
	}
}
