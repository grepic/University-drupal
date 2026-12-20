<?php
/**
 * Moving content from an old website (CivicPlus, Granicus, Revize, Joomla, Elementor…):
 * reads its sitemap, takes the main text of each page and keeps the old address for a redirect.
 * Pure PHP (DOM), shared with the Drupal starter.
 *
 * @package Drupal\uni_core
 */

namespace Drupal\uni_core;

final class Importer {

	/**
	 * Page and child-sitemap addresses in a sitemap.xml or sitemap index.
	 *
	 * @return array{pages:string[],sitemaps:string[]}
	 */
	public static function sitemap( string $xml ): array {
		$out = array(
			'pages'    => array(),
			'sitemaps' => array(),
		);
		if ( '' === trim( $xml ) ) {
			return $out;
		}
		$prev = libxml_use_internal_errors( true );
		$doc  = simplexml_load_string( $xml, 'SimpleXMLElement', LIBXML_NONET );
		libxml_use_internal_errors( $prev );
		if ( false === $doc ) {
			return $out;
		}
		$key = 'sitemapindex' === $doc->getName() ? 'sitemaps' : 'pages';
		foreach ( $doc->children() as $node ) {
			$loc = trim( (string) $node->loc );
			if ( preg_match( '#^https?://#i', $loc ) ) {
				$out[ $key ][] = $loc;
			}
		}
		$out['pages']    = array_values( array_unique( $out['pages'] ) );
		$out['sitemaps'] = array_values( array_unique( $out['sitemaps'] ) );
		return $out;
	}

	/**
	 * Title, description and the main content of one old page, without menus, scripts and forms.
	 *
	 * @return array{title:string,description:string,html:string,path:string}
	 */
	public static function extract( string $html, string $url ): array {
		$path = (string) ( parse_url( $url, PHP_URL_PATH ) ?: '/' );
		$out  = array(
			'title'       => '',
			'description' => '',
			'html'        => '',
			'path'        => $path,
		);
		if ( '' === trim( $html ) ) {
			return $out;
		}
		$doc  = new \DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_use_internal_errors( $prev );
		$xp = new \DOMXPath( $doc );

		foreach ( array( '//script', '//style', '//noscript', '//iframe[not(contains(@src,"youtube") or contains(@src,"vimeo"))]', '//form', '//nav', '//header', '//footer', '//aside', '//*[@role="navigation"]', '//*[contains(@class,"breadcrumb")]', '//*[contains(@class,"skip")]' ) as $q ) {
			foreach ( iterator_to_array( $xp->query( $q ) ) as $n ) {
				$n->parentNode && $n->parentNode->removeChild( $n );
			}
		}
		$h1    = $xp->query( '//h1' )->item( 0 );
		$title = $h1 ? trim( $h1->textContent ) : '';
		if ( '' === $title ) {
			$t     = $xp->query( '//title' )->item( 0 );
			$title = $t ? trim( preg_replace( '/\s*[|\-–—]\s*[^|\-–—]*$/u', '', trim( $t->textContent ) ) ) : '';
		}
		$meta               = $xp->query( '//meta[@name="description"]/@content' )->item( 0 );
		$out['description'] = $meta ? trim( $meta->nodeValue ) : '';

		$main = null;
		foreach ( array( '//main', '//*[@role="main"]', '//article', '//*[@id="content"]', '//*[@id="main"]', '//*[contains(@class,"content")]', '//body' ) as $q ) {
			$main = $xp->query( $q )->item( 0 );
			if ( $main && '' !== trim( $main->textContent ) ) {
				break;
			}
		}
		$body = '';
		if ( $main ) {
			if ( $h1 && $h1->parentNode && self::inside( $h1, $main ) ) {
				$h1->parentNode->removeChild( $h1 );
			}
			foreach ( $main->childNodes as $child ) {
				$body .= $doc->saveHTML( $child );
			}
		}
		$out['title'] = mb_substr( preg_replace( '/\s+/', ' ', $title ), 0, 200 );
		$out['html']  = self::clean( $body, $url );
		return $out;
	}

	private static function inside( \DOMNode $node, \DOMNode $container ): bool {
		for ( $n = $node; $n; $n = $n->parentNode ) {
			if ( $n->isSameNode( $container ) ) {
				return true;
			}
		}
		return false;
	}

	/** Drops attributes the new site should not keep (styles, classes, handlers) and makes links absolute. */
	private static function clean( string $html, string $base ): string {
		$html = preg_replace( '/\s(?:class|style|id|on[a-z]+|data-[a-z0-9\-]+)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html );
		$host = (string) parse_url( $base, PHP_URL_SCHEME ) . '://' . (string) parse_url( $base, PHP_URL_HOST );
		$html = preg_replace_callback(
			'/\s(href|src)\s*=\s*"(\/[^"\/][^"]*|\/)"/i',
			static fn( $m ) => ' ' . $m[1] . '="' . $host . $m[2] . '"',
			$html
		);
		$html = preg_replace( '/<(div|span|section)>\s*<\/\1>/i', '', $html );
		return trim( preg_replace( "/\n{3,}/", "\n\n", $html ) );
	}

	/** Address on the new site for an old one: the last part of the path, cleaned. */
	public static function slug( string $path ): string {
		$path  = trim( (string) preg_replace( '/\.(aspx?|php|html?|cfm|jsp)$/i', '', rtrim( $path, '/' ) ), '/' );
		$parts = explode( '/', $path );
		$last  = '' === $path ? 'home' : (string) end( $parts );
		return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( rawurldecode( $last ) ) ), '-' ) ?: 'page';
	}
}
