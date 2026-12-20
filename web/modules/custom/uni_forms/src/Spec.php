<?php
/**
 * Form definition parsing and validation (pure PHP, shared with uni-wordpress).
 *
 * Line format: type | label | required | option 1, option 2
 *
 * @package Drupal\uni_forms
 */

namespace Drupal\uni_forms;

final class Spec {

	public const TYPES = array( 'text', 'email', 'tel', 'number', 'date', 'textarea', 'select', 'radio', 'checkbox', 'file' );

	/** File types a form accepts as attachments (photo of a pothole, résumé, site plan). */
	public const FILE_TYPES = array( 'pdf', 'jpg', 'jpeg', 'png', 'gif', 'heic', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'txt', 'csv' );

	/** Largest attachment, in bytes (10 MB). */
	public const FILE_MAX = 10485760;

	/** @return array<int,array{type:string,label:string,name:string,required:bool,options:string[]}> */
	public static function parse( string $spec ): array {
		$fields = array();
		$names  = array();
		foreach ( preg_split( '/\R/', $spec ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( count( $parts ) < 2 || ! in_array( strtolower( $parts[0] ), self::TYPES, true ) || '' === $parts[1] ) {
				continue;
			}
			$type    = strtolower( $parts[0] );
			$options = array();
			if ( isset( $parts[3] ) ) {
				$options = array_values( array_filter( array_map( 'trim', explode( ',', $parts[3] ) ), 'strlen' ) );
			}
			if ( in_array( $type, array( 'select', 'radio' ), true ) && ! $options ) {
				continue;
			}
			$base = trim( preg_replace( '/[^a-z0-9]+/', '_', strtolower( $parts[1] ) ), '_' ) ?: 'field';
			$name = $base;
			$i    = 2;
			while ( isset( $names[ $name ] ) ) {
				$name = $base . '_' . $i;
				++$i;
			}
			$names[ $name ] = true;
			$fields[]       = array(
				'type'     => $type,
				'label'    => $parts[1],
				'name'     => $name,
				'required' => isset( $parts[2] ) && 'required' === strtolower( $parts[2] ),
				'options'  => $options,
			);
		}
		return $fields;
	}

	/**
	 * @return array{0:array<string,mixed>,1:array<string,string>} [clean values, errors keyed by field name]
	 */
	public static function validate( array $fields, array $raw ): array {
		$values = array();
		$errors = array();
		foreach ( $fields as $f ) {
			if ( 'file' === $f['type'] ) {
				continue; // Checked by upload_error() against the uploaded file.
			}
			$v = $raw[ $f['name'] ] ?? '';
			$v = is_array( $v ) ? '' : trim( (string) $v );
			$v = mb_substr( strip_tags( $v ), 0, 'textarea' === $f['type'] ? 5000 : 500 );

			if ( 'checkbox' === $f['type'] ) {
				$v = '' !== $v ? 'Yes' : '';
			}
			$values[ $f['name'] ] = $v;

			if ( '' === $v ) {
				if ( $f['required'] ) {
					$errors[ $f['name'] ] = sprintf( 'Enter %s', mb_strtolower( $f['label'] ) );
					if ( in_array( $f['type'], array( 'select', 'radio' ), true ) ) {
						$errors[ $f['name'] ] = sprintf( 'Choose %s', mb_strtolower( $f['label'] ) );
					}
					if ( 'checkbox' === $f['type'] ) {
						$errors[ $f['name'] ] = sprintf( 'Confirm: %s', $f['label'] );
					}
				}
				continue;
			}
			switch ( $f['type'] ) {
				case 'email':
					if ( ! filter_var( $v, FILTER_VALIDATE_EMAIL ) ) {
						$errors[ $f['name'] ] = 'Enter an email address in the correct format, like name@example.com';
					}
					break;
				case 'number':
					if ( ! is_numeric( $v ) ) {
						$errors[ $f['name'] ] = sprintf( '%s must be a number', $f['label'] );
					}
					break;
				case 'date':
					$d = \DateTimeImmutable::createFromFormat( '!Y-m-d', $v );
					if ( ! $d || $d->format( 'Y-m-d' ) !== $v ) {
						$errors[ $f['name'] ] = sprintf( '%s must be a real date', $f['label'] );
					}
					break;
				case 'tel':
					if ( ! preg_match( '/^[0-9+()\-.\s xX]{7,25}$/', $v ) ) {
						$errors[ $f['name'] ] = 'Enter a telephone number, like 555-123-4567';
					}
					break;
				case 'select':
				case 'radio':
					if ( ! in_array( $v, $f['options'], true ) ) {
						$errors[ $f['name'] ] = sprintf( 'Choose %s', mb_strtolower( $f['label'] ) );
					}
					break;
			}
		}
		return array( $values, $errors );
	}

	/**
	 * Recipients picked by an answer, for service requests that go to the right department.
	 *
	 * Routing lines look like "Pothole = streets@city.edu, roads@city.edu". The first
	 * line whose option equals one of the answers wins; otherwise the default list.
	 *
	 * @return string[] Valid email addresses.
	 */
	public static function route( string $routing, array $values, string $fallback ): array {
		$answers = array_map( static fn( $v ) => mb_strtolower( trim( (string) $v ) ), array_filter( $values, 'is_string' ) );
		foreach ( preg_split( '/\R/', $routing ) as $line ) {
			if ( ! str_contains( $line, '=' ) ) {
				continue;
			}
			list( $option, $emails ) = array_map( 'trim', explode( '=', $line, 2 ) );
			if ( '' !== $option && in_array( mb_strtolower( $option ), $answers, true ) ) {
				$to = self::emails( $emails );
				if ( $to ) {
					return $to;
				}
			}
		}
		return self::emails( $fallback );
	}

	/** @return string[] */
	public static function emails( string $addresses ): array {
		return array_values( array_filter( array_map( 'trim', explode( ',', $addresses ) ), static fn( $e ) => false !== filter_var( $e, FILTER_VALIDATE_EMAIL ) ) );
	}

	/**
	 * Values for a draft created from a submission (an event or listing suggested by the public):
	 * a field named "title" (or the first text field) becomes the title, "description" the body,
	 * and fields named like the content type's keys fill those fields.
	 *
	 * @param string[] $keys Field keys of the content type.
	 * @return array{title:string,body:string,fields:array<string,string>}
	 */
	public static function draft( array $fields, array $values, array $keys ): array {
		$title = '';
		$body  = '';
		$out   = array();
		foreach ( $fields as $f ) {
			$v = is_string( $values[ $f['name'] ] ?? null ) ? $values[ $f['name'] ] : '';
			if ( '' === $v ) {
				continue;
			}
			if ( in_array( $f['name'], array( 'title', 'name', 'event_name', 'event_title' ), true ) && '' === $title ) {
				$title = $v;
			} elseif ( in_array( $f['name'], array( 'description', 'details', 'about' ), true ) ) {
				$body = $v;
			} elseif ( in_array( $f['name'], $keys, true ) ) {
				$out[ $f['name'] ] = $v;
			}
		}
		if ( '' === $title ) {
			foreach ( $fields as $f ) {
				if ( 'text' === $f['type'] && '' !== (string) ( $values[ $f['name'] ] ?? '' ) ) {
					$title = (string) $values[ $f['name'] ];
					break;
				}
			}
		}
		return array(
			'title'  => mb_substr( $title, 0, 200 ),
			'body'   => $body,
			'fields' => $out,
		);
	}

	/**
	 * Checks one uploaded file for a "file" field.
	 *
	 * @param array      $f      Field from parse().
	 * @param array|null $upload ['name' => original name, 'size' => bytes, 'error' => PHP upload error] or null when none was sent.
	 * @return string Error message, or '' when the file (or its absence) is fine.
	 */
	public static function upload_error( array $f, ?array $upload ): string {
		$none = null === $upload || ( (int) ( $upload['error'] ?? 0 ) === 4 ) || '' === (string) ( $upload['name'] ?? '' );
		if ( $none ) {
			return $f['required'] ? sprintf( 'Attach %s', mb_strtolower( $f['label'] ) ) : '';
		}
		if ( (int) ( $upload['error'] ?? 0 ) !== 0 || (int) ( $upload['size'] ?? 0 ) > self::FILE_MAX ) {
			return sprintf( '%s must be smaller than 10 MB', $f['label'] );
		}
		$ext = strtolower( pathinfo( (string) $upload['name'], PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, self::FILE_TYPES, true ) ) {
			return sprintf( '%s must be a PDF, photo, Word, Excel or text file', $f['label'] );
		}
		return '';
	}

	/** A safe stored name for an upload: random prefix, plain characters, original extension. */
	public static function stored_name( string $original, string $random ): string {
		$ext  = strtolower( pathinfo( $original, PATHINFO_EXTENSION ) );
		$base = trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( pathinfo( $original, PATHINFO_FILENAME ) ) ), '-' ) ?: 'file';
		return substr( preg_replace( '/[^a-z0-9]/', '', strtolower( $random ) ), 0, 16 ) . '-' . substr( $base, 0, 40 ) . '.' . $ext;
	}

	/**
	 * Reference number for a stored submission, given to the resident so they can check its status.
	 * The check letters stop anyone from reading other requests by counting up.
	 */
	public static function ref( int $id, string $secret ): string {
		return $id . '-' . self::check( $id, $secret );
	}

	/** The submission id in a reference number, or 0 when the number is wrong. */
	public static function ref_id( string $ref, string $secret ): int {
		if ( ! preg_match( '/^\s*(\d{1,10})-([A-Za-z0-9]{4})\s*$/', $ref, $m ) ) {
			return 0;
		}
		return hash_equals( self::check( (int) $m[1], $secret ), strtoupper( $m[2] ) ) ? (int) $m[1] : 0;
	}

	private static function check( int $id, string $secret ): string {
		$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		$h        = hash_hmac( 'sha256', (string) $id, $secret, true );
		$out      = '';
		for ( $i = 0; $i < 4; $i++ ) {
			$out .= $alphabet[ ord( $h[ $i ] ) % 32 ];
		}
		return $out;
	}

	/**
	 * Whether a requested time overlaps a booking that is already confirmed.
	 *
	 * @param string                 $start    Requested start, "Y-m-d H:i" or "Y-m-dTH:i" (a date alone means the whole day).
	 * @param string                 $end      Requested end, may be ''.
	 * @param array<int,array{0:string,1:string}> $booked  Confirmed [start, end] pairs in the same format.
	 */
	public static function overlaps( string $start, string $end, array $booked ): bool {
		list( $a, $b ) = self::span( $start, $end );
		if ( null === $a ) {
			return false;
		}
		foreach ( $booked as $pair ) {
			list( $c, $d ) = self::span( (string) ( $pair[0] ?? '' ), (string) ( $pair[1] ?? '' ) );
			if ( null !== $c && $a < $d && $c < $b ) {
				return true;
			}
		}
		return false;
	}

	/** @return array{0:?int,1:?int} Unix seconds, end exclusive. */
	private static function span( string $start, string $end ): array {
		$start = str_replace( 'T', ' ', trim( $start ) );
		$end   = str_replace( 'T', ' ', trim( $end ) );
		if ( '' === $start ) {
			return array( null, null );
		}
		$whole = 10 === strlen( $start );
		$a     = strtotime( ( $whole ? $start . ' 00:00' : $start ) . ' UTC' );
		if ( false === $a ) {
			return array( null, null );
		}
		if ( '' === $end ) {
			$b = $whole ? $a + 86400 : $a + 3600;
		} else {
			$b = 10 === strlen( $end ) ? strtotime( $end . ' 00:00 UTC' ) + 86400 : strtotime( $end . ' UTC' );
		}
		return array( $a, false === $b || $b <= $a ? $a + 3600 : $b );
	}
}
