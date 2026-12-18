<?php
/**
 * Week keys and level rotation. Pure PHP, no WordPress calls.
 *
 * @package W3PIE_Games
 */

namespace W3PIE\Games\Crossword;

defined( 'ABSPATH' ) || exit;

/**
 * Works out which week it is and which level that week gets.
 */
final class Schedule {

	/** Monday of the first rotation week (ISO 2026-W02). Changing it shifts every level. */
	const ANCHOR = '2026-01-05';

	/**
	 * Monday 00:00 of the ISO week that holds $when, in $when's time zone.
	 *
	 * @param \DateTimeImmutable $when Any moment.
	 * @return \DateTimeImmutable
	 */
	public static function week_start( \DateTimeImmutable $when ) {
		return $when->setISODate( (int) $when->format( 'o' ), (int) $when->format( 'W' ), 1 )->setTime( 0, 0, 0 );
	}

	/**
	 * ISO week key such as 2026-W51.
	 *
	 * @param \DateTimeImmutable $when Any moment.
	 * @return string
	 */
	public static function week_key( \DateTimeImmutable $when ) {
		return $when->format( 'o-\WW' );
	}

	/**
	 * Whole weeks from the anchor week to the week of $when.
	 *
	 * @param \DateTimeImmutable $when Any moment.
	 * @return int
	 */
	public static function week_index( \DateTimeImmutable $when ) {
		$start  = self::week_start( $when );
		$anchor = new \DateTimeImmutable( self::ANCHOR, $when->getTimezone() );
		$days   = (int) $anchor->diff( $start )->format( '%r%a' );
		return (int) floor( $days / 7 );
	}

	/**
	 * Level for the week of $when.
	 *
	 * @param \DateTimeImmutable $when   Any moment.
	 * @param string[]           $levels Rotation order.
	 * @return string
	 */
	public static function level_for( \DateTimeImmutable $when, array $levels ) {
		$levels = array_values( $levels );
		if ( ! $levels ) {
			$levels = array( 'technician' );
		}
		$n = count( $levels );
		$i = self::week_index( $when ) % $n;
		return $levels[ ( $i + $n ) % $n ];
	}

	/**
	 * Seed for a week and level, so rebuilding a week gives the same grid.
	 *
	 * @param string $week_key Week key.
	 * @param string $level    Level slug.
	 * @param int    $salt     Changes the puzzle when an editor asks for a new one.
	 * @return int
	 */
	public static function seed( $week_key, $level, $salt = 0 ) {
		return (int) sprintf( '%u', crc32( 'w3pie-crossword|' . $week_key . '|' . $level . '|' . (int) $salt ) );
	}
}
