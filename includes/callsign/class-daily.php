<?php
/**
 * Picks the day's member and scores guesses. Pure functions, used by tests.
 *
 * @package W3PIE_Games
 */

namespace W3PIE\Games\Callsign;

use W3PIE\Games\Crossword\Random;

defined( 'ABSPATH' ) || exit;

/**
 * The day's puzzle.
 */
final class Daily {

	/** Day 0 for counting days. Any fixed date works; changing it reshuffles every day. */
	const EPOCH = '2026-01-01';

	/** Tile results. */
	const RIGHT = 'right'; // Right character in the right place.
	const PLACE = 'place'; // In the call sign, somewhere else.
	const NONE  = 'none';  // Not in the call sign (or not again).

	/**
	 * Days from EPOCH to a date.
	 *
	 * @param string $date Y-m-d.
	 * @return int|null Null for a bad date.
	 */
	public static function day_number( $date ) {
		if ( ! is_string( $date ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return null;
		}
		$utc  = new \DateTimeZone( 'UTC' );
		$day  = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, $utc );
		$zero = \DateTimeImmutable::createFromFormat( '!Y-m-d', self::EPOCH, $utc );
		if ( ! $day || $day->format( 'Y-m-d' ) !== $date ) {
			return null;
		}
		return (int) floor( ( $day->getTimestamp() - $zero->getTimestamp() ) / 86400 );
	}

	/**
	 * The member for a date. Everyone gets the same one on the same day.
	 *
	 * Members are put in call sign order, then shuffled once per round, and
	 * one is used each day. Every member comes up once before anyone comes up
	 * twice, and the same member never shows two days running. Adding or
	 * removing members changes the order from then on; the order the lines
	 * are typed in doesn't matter.
	 *
	 * @param array  $members Clean member list.
	 * @param string $date    Y-m-d in the site's time zone.
	 * @return array|null [ 'name' => ..., 'call' => ... ] or null with no members.
	 */
	public static function pick( array $members, $date ) {
		$day = self::day_number( $date );
		$n   = count( $members );
		if ( null === $day || 0 === $n ) {
			return null;
		}
		usort(
			$members,
			function ( $a, $b ) {
				return strcmp( $a['call'], $b['call'] );
			}
		);
		if ( $n <= 2 ) {
			return $members[ ( ( $day % $n ) + $n ) % $n ];
		}
		$round = (int) floor( $day / $n );
		$order = self::round_order( $members, $round );
		if ( $round > 0 ) {
			$before = self::round_order( $members, $round - 1 );
			if ( $order[0]['call'] === $before[ $n - 1 ]['call'] ) {
				// The last of one round and the first of the next would match.
				$tmp      = $order[0];
				$order[0] = $order[1];
				$order[1] = $tmp;
			}
		}
		return $order[ $day - $round * $n ];
	}

	/**
	 * One round's shuffled order.
	 *
	 * @param array $sorted Members in call sign order.
	 * @param int   $round  Round number.
	 * @return array
	 */
	private static function round_order( array $sorted, $round ) {
		$rng = new Random( crc32( 'w3pie-callsign:' . $round . ':' . count( $sorted ) ) );
		return $rng->shuffle( $sorted );
	}

	/**
	 * Score a guess the usual way: right place first, then characters found
	 * elsewhere, each one used only as often as it appears in the answer.
	 *
	 * @param string $guess  Guess, same length as the answer.
	 * @param string $answer Answer.
	 * @return string[] One of RIGHT, PLACE, NONE per character.
	 */
	public static function score( $guess, $answer ) {
		$guess  = strtoupper( $guess );
		$answer = strtoupper( $answer );
		$len    = strlen( $answer );
		$out    = array_fill( 0, $len, self::NONE );
		$left   = array();
		for ( $i = 0; $i < $len; $i++ ) {
			if ( isset( $guess[ $i ] ) && $guess[ $i ] === $answer[ $i ] ) {
				$out[ $i ] = self::RIGHT;
			} else {
				$left[ $answer[ $i ] ] = isset( $left[ $answer[ $i ] ] ) ? $left[ $answer[ $i ] ] + 1 : 1;
			}
		}
		for ( $i = 0; $i < $len; $i++ ) {
			if ( self::RIGHT === $out[ $i ] || ! isset( $guess[ $i ] ) ) {
				continue;
			}
			$ch = $guess[ $i ];
			if ( ! empty( $left[ $ch ] ) ) {
				$out[ $i ] = self::PLACE;
				--$left[ $ch ];
			}
		}
		return $out;
	}

	/**
	 * Hide the answer from a quick look at the page source. This is not
	 * security: call signs are public, and anyone can undo it.
	 *
	 * @param string $answer Answer.
	 * @param string $date   Y-m-d.
	 * @return string
	 */
	public static function encode( $answer, $date ) {
		return base64_encode( self::xor_raw( (string) $answer, (string) $date ) );
	}

	/**
	 * Undo encode().
	 *
	 * @param string $code Encoded answer.
	 * @param string $date Y-m-d.
	 * @return string
	 */
	public static function decode( $code, $date ) {
		return self::xor_raw( (string) base64_decode( (string) $code ), (string) $date );
	}

	/**
	 * @param string $raw  Bytes.
	 * @param string $date Key.
	 * @return string
	 */
	private static function xor_raw( $raw, $date ) {
		$out = '';
		$len = strlen( $date );
		if ( 0 === $len ) {
			return $raw;
		}
		for ( $i = 0; $i < strlen( $raw ); $i++ ) {
			$out .= chr( ord( $raw[ $i ] ) ^ ord( $date[ $i % $len ] ) );
		}
		return $out;
	}
}
