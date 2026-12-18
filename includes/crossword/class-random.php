<?php
/**
 * Small seeded random number generator (xorshift32).
 *
 * The same seed gives the same puzzle on any server, so a week's puzzle can
 * be rebuilt and tested.
 *
 * @package W3PIE_Games
 */

namespace W3PIE\Games\Crossword;

defined( 'ABSPATH' ) || exit;

/**
 * Deterministic random numbers.
 */
final class Random {

	/** @var int */
	private $state;

	/**
	 * @param int $seed Any integer.
	 */
	public function __construct( $seed ) {
		$state       = ( (int) $seed ) & 0xFFFFFFFF;
		$this->state = 0 === $state ? 0x9E3779B9 : $state;
	}

	/**
	 * Next 32-bit value.
	 *
	 * @return int
	 */
	public function next() {
		$x           = $this->state;
		$x          ^= ( $x << 13 ) & 0xFFFFFFFF;
		$x          ^= ( $x >> 17 );
		$x          ^= ( $x << 5 ) & 0xFFFFFFFF;
		$this->state = $x & 0xFFFFFFFF;
		return $this->state;
	}

	/**
	 * Integer from 0 to $max - 1.
	 *
	 * @param int $max Upper bound, exclusive.
	 * @return int
	 */
	public function below( $max ) {
		return $max > 0 ? $this->next() % $max : 0;
	}

	/**
	 * Shuffled copy of a list.
	 *
	 * @param array $items List to shuffle.
	 * @return array
	 */
	public function shuffle( array $items ) {
		$items = array_values( $items );
		for ( $i = count( $items ) - 1; $i > 0; $i-- ) {
			$j           = $this->below( $i + 1 );
			$tmp         = $items[ $i ];
			$items[ $i ] = $items[ $j ];
			$items[ $j ] = $tmp;
		}
		return $items;
	}
}
