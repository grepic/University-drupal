<?php
/**
 * Static content checker for the most common WCAG failures that editors
 * introduce. Pure PHP (DOMDocument), unit tested.
 *
 * @package Grepic\Uni\Accessibility
 */

namespace Drupal\uni_accessibility;

final class Checker {

	private const GENERIC_LINK_TEXT = array( 'click here', 'here', 'read more', 'more', 'learn more', 'link', 'this page', 'click' );

	private const DOCUMENT_EXT = array( 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx' );

	/**
	 * @return array<int,array{code:string,context:string}>
	 */
	public static function check( string $html ): array {
		$html = trim( $html );
		if ( '' === $html ) {
			return array();
		}
		$doc = new \DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><div id="uni-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$x      = new \DOMXPath( $doc );
		$issues = array();

		foreach ( $x->query( '//img' ) as $img ) {
			/** @var \DOMElement $img */
			if ( ! $img->hasAttribute( 'alt' ) && 'presentation' !== $img->getAttribute( 'role' ) ) {
				$issues[] = self::issue( 'img-alt-missing', basename( (string) parse_url( $img->getAttribute( 'src' ), PHP_URL_PATH ) ) );
			}
		}

		foreach ( $x->query( '//a[@href]' ) as $a ) {
			/** @var \DOMElement $a */
			$text = self::accessible_name( $a );
			$href = $a->getAttribute( 'href' );
			if ( '' === $text ) {
				$issues[] = self::issue( 'link-empty', $href );
				continue;
			}
			if ( in_array( strtolower( trim( $text, " .:!\u{a0}" ) ), self::GENERIC_LINK_TEXT, true ) ) {
				$issues[] = self::issue( 'link-generic', $text );
			}
			if ( '_blank' === $a->getAttribute( 'target' ) && ! preg_match( '/new (tab|window)|opens in/i', $text ) ) {
				$issues[] = self::issue( 'link-new-window', $text );
			}
			$ext = strtolower( pathinfo( (string) parse_url( $href, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
			if ( in_array( $ext, self::DOCUMENT_EXT, true ) && false === stripos( $text, $ext ) ) {
				$issues[] = self::issue( 'link-document-format', $text );
			}
		}

		$last = 1; // The page title is the h1.
		foreach ( $x->query( '//h1|//h2|//h3|//h4|//h5|//h6' ) as $h ) {
			$level = (int) substr( $h->nodeName, 1 );
			if ( '' === trim( $h->textContent ) ) {
				$issues[] = self::issue( 'heading-empty', $h->nodeName );
			}
			if ( 1 === $level ) {
				$issues[] = self::issue( 'heading-h1', trim( $h->textContent ) );
			} elseif ( $level > $last + 1 ) {
				$issues[] = self::issue( 'heading-skip', 'h' . $last . ' → ' . $h->nodeName . ': ' . trim( $h->textContent ) );
			}
			$last = $level;
		}

		foreach ( $x->query( '//table' ) as $table ) {
			if ( 0 === $x->query( './/th', $table )->length ) {
				$issues[] = self::issue( 'table-no-headers', '' );
			}
		}

		foreach ( $x->query( '//iframe' ) as $iframe ) {
			/** @var \DOMElement $iframe */
			if ( '' === trim( $iframe->getAttribute( 'title' ) ) ) {
				$issues[] = self::issue( 'iframe-title', (string) parse_url( $iframe->getAttribute( 'src' ), PHP_URL_HOST ) );
			}
		}

		foreach ( $x->query( '//video' ) as $video ) {
			if ( 0 === $x->query( './/track[@kind="captions" or @kind="subtitles"]', $video )->length ) {
				$issues[] = self::issue( 'video-captions', '' );
			}
		}

		return $issues;
	}

	/** Text a screen reader would announce for a link. */
	private static function accessible_name( \DOMElement $el ): string {
		$label = trim( $el->getAttribute( 'aria-label' ) );
		if ( '' !== $label ) {
			return $label;
		}
		$text = trim( preg_replace( '/\s+/u', ' ', $el->textContent ) );
		if ( '' !== $text ) {
			return $text;
		}
		foreach ( $el->getElementsByTagName( 'img' ) as $img ) {
			$alt = trim( $img->getAttribute( 'alt' ) );
			if ( '' !== $alt ) {
				return $alt;
			}
		}
		return '';
	}

	private static function issue( string $code, string $context ): array {
		return array(
			'code'    => $code,
			'context' => mb_substr( $context, 0, 80 ),
		);
	}

	public static function message( string $code ): string {
		$messages = array(
			'img-alt-missing'      => 'Image has no alternative text. Describe it, or mark it decorative (empty alt).',
			'link-empty'           => 'Link has no text, so screen readers cannot announce it.',
			'link-generic'         => 'Link text does not say where it goes. Avoid "click here" or "read more".',
			'link-new-window'      => 'Link opens a new window without saying so. Add "(opens in a new tab)" or remove the target.',
			'link-document-format' => 'Link to a document should name the format, e.g. "Budget 2027 (PDF)".',
			'heading-empty'        => 'Empty heading.',
			'heading-h1'           => 'Use Heading 2 or lower inside the content; the page title is Heading 1.',
			'heading-skip'         => 'Heading levels skip a level.',
			'table-no-headers'     => 'Table has no header cells.',
			'iframe-title'         => 'Embedded frame has no title.',
			'video-captions'       => 'Video has no captions track.',
		);
		$msg = $messages[ $code ] ?? $code;
		return $msg;
	}
}
