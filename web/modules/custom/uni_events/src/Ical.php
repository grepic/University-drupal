<?php
/**
 * Minimal RFC 5545 iCalendar writer (pure PHP, unit tested).
 *
 * @package Grepic\Uni\Events
 */

namespace Drupal\uni_events;

final class Ical {

	/**
	 * @param array  $events   Each: uid, title, start (Y-m-d\TH:i), end, location, url, description, modified (unix).
	 * @param string $calname  Calendar name.
	 * @param string $tz       IANA timezone of the stored times.
	 */
	public static function build( array $events, string $calname, string $tz ): string {
		$lines = array( 'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Grepic//uni-events//EN', 'CALSCALE:GREGORIAN', 'X-WR-CALNAME:' . self::text( $calname ), 'X-WR-TIMEZONE:' . $tz );
		foreach ( $events as $e ) {
			$start = self::dt( $e['start'] ?? '' );
			if ( '' === $start ) {
				continue;
			}
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:' . self::text( (string) $e['uid'] );
			$lines[] = 'DTSTAMP:' . gmdate( 'Ymd\THis\Z', (int) ( $e['modified'] ?? time() ) );
			$lines[] = 'DTSTART;TZID=' . $tz . ':' . $start;
			$end     = self::dt( $e['end'] ?? '' );
			if ( '' !== $end ) {
				$lines[] = 'DTEND;TZID=' . $tz . ':' . $end;
			}
			$lines[] = 'SUMMARY:' . self::text( (string) $e['title'] );
			foreach ( array( 'location' => 'LOCATION', 'description' => 'DESCRIPTION' ) as $k => $prop ) {
				if ( ! empty( $e[ $k ] ) ) {
					$lines[] = $prop . ':' . self::text( (string) $e[ $k ] );
				}
			}
			if ( ! empty( $e['url'] ) ) {
				$lines[] = 'URL:' . $e['url'];
			}
			$lines[] = 'END:VEVENT';
		}
		$lines[] = 'END:VCALENDAR';
		return implode( "\r\n", array_map( array( self::class, 'fold' ), $lines ) ) . "\r\n";
	}

	/** Y-m-d\TH:i -> YmdTHis (local time). */
	public static function dt( string $value ): string {
		$d = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $value );
		return $d ? $d->format( 'Ymd\THis' ) : '';
	}

	/** Escapes TEXT values. */
	public static function text( string $value ): string {
		$value = str_replace( array( '\\', ';', ',', "\r\n", "\n", "\r" ), array( '\\\\', '\;', '\,', '\n', '\n', '\n' ), $value );
		return $value;
	}

	/** Folds lines longer than 75 octets. */
	public static function fold( string $line ): string {
		if ( strlen( $line ) <= 75 ) {
			return $line;
		}
		$out   = '';
		$limit = 75; // The first line holds 75 octets, continuation lines 74 plus the leading space.
		while ( strlen( $line ) > $limit ) {
			$cut = $limit;
			// Do not split a multibyte UTF-8 character.
			while ( $cut > 0 && ( ord( $line[ $cut ] ) & 0xC0 ) === 0x80 ) {
				--$cut;
			}
			$out  .= substr( $line, 0, $cut ) . "\r\n ";
			$line  = substr( $line, $cut );
			$limit = 74;
		}
		return $out . $line;
	}
}
