<?php
/**
 * Simple line icons for quick links ("I want to…" tiles). Own drawings, 24×24, stroke only.
 * Pure PHP, shared with uni-wordpress.
 *
 * @package Drupal\uni_core
 */

namespace Drupal\uni_core;

final class Icons {

	public const PATHS = array(
		'pay'       => 'M3 6h18a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1zM2 10h20M6 15h4',
		'report'    => 'M12 3l10 18H2L12 3zM12 10v5M12 18v.5',
		'permit'    => 'M6 2h9l5 5v15H6zM15 2v5h5M9 15l2 2 4-4',
		'trash'     => 'M4 6h16M9 6V3h6v3M6 6l1 15h10l1-15M10 10v8M14 10v8',
		'water'     => 'M12 3c3.5 5 6 8 6 11a6 6 0 0 1-12 0c0-3 2.5-6 6-11z',
		'calendar'  => 'M4 5h16v16H4zM4 10h16M8 3v4M16 3v4',
		'meeting'   => 'M8 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM16 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM2 20c0-3 3-5 6-5s6 2 6 5M14 15c3 0 8 1 8 5',
		'jobs'      => 'M3 8h18v12H3zM9 8V5h6v3M3 13h18',
		'map'       => 'M12 22s7-7 7-12a7 7 0 0 0-14 0c0 5 7 12 7 12zM12 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
		'police'    => 'M12 2l8 3v6c0 5-3.5 9-8 11-4.5-2-8-6-8-11V5l8-3z',
		'fire'      => 'M12 22c4 0 7-3 7-7 0-4-3-6-4-10-2 2-2 4-3 5-1-2-2-3-3-4-1 3-4 5-4 9 0 4 3 7 7 7z',
		'parks'     => 'M12 2l6 9h-3l4 6H5l4-6H6l6-9zM12 17v5',
		'library'   => 'M4 4h6a2 2 0 0 1 2 2v14a2 2 0 0 0-2-2H4zM20 4h-6a2 2 0 0 0-2 2v14a2 2 0 0 1 2-2h6z',
		'court'     => 'M3 9l9-6 9 6M5 9v9M10 9v9M14 9v9M19 9v9M3 21h18',
		'documents' => 'M6 2h9l5 5v15H6zM15 2v5h5M9 12h6M9 16h6',
		'contact'   => 'M5 3h4l2 5-3 2a11 11 0 0 0 6 6l2-3 5 2v4a2 2 0 0 1-2 2A17 17 0 0 1 3 5a2 2 0 0 1 2-2z',
		'apply'     => 'M4 20h4L19 9l-4-4L4 16zM14 6l4 4',
		'visit'     => 'M5 21V4M5 4h11l-2 4 2 4H5',
		'give'      => 'M12 21s-8-5-8-11a4.5 4.5 0 0 1 8-3 4.5 4.5 0 0 1 8 3c0 6-8 11-8 11z',
		'search'    => 'M10.5 18a7.5 7.5 0 1 0 0-15 7.5 7.5 0 0 0 0 15zM16 16l5 5',
		'bus'       => 'M5 4h14v13H5zM5 11h14M8 20v-3M16 20v-3M8 14h.5M15.5 14h.5',
		'home'      => 'M3 11l9-8 9 8M5 9v12h14V9M10 21v-6h4v6',
		'business'  => 'M3 9l2-5h14l2 5M4 9v12h16V9M3 9h18M10 21v-6h4v6',
		'alert'     => 'M6 16V11a6 6 0 0 1 12 0v5l2 2H4l2-2zM10 21h4',
		'info'      => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM12 11v6M12 7.5v.5',
		'school'    => 'M2 9l10-5 10 5-10 5-10-5zM6 11v5c3 3 9 3 12 0v-5M22 9v6',
	);

	/** Inline SVG for an icon name (decorative: the link text says what it is). */
	public static function svg( string $name, int $size = 32 ): string {
		$d = self::PATHS[ $name ] ?? self::PATHS['info'];
		return '<svg class="uni-icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="' . $d . '"/></svg>';
	}
}
