<?php
/**
 * Crossword layout generator.
 *
 * Pure PHP with no WordPress calls, so it can be tested on its own.
 *
 * @package W3PIE_Games
 */

namespace W3PIE\Games\Crossword;

defined( 'ABSPATH' ) || exit;

/**
 * Builds an interlocking crossword from candidate words.
 */
final class Generator {

	/** @var int */
	private $max_size;

	/** @var int */
	private $attempts;

	/**
	 * @param int $max_size Largest grid width or height.
	 * @param int $attempts How many layouts to try before keeping the best.
	 */
	public function __construct( $max_size = 17, $attempts = 40 ) {
		$this->max_size = max( 5, (int) $max_size );
		$this->attempts = max( 1, (int) $attempts );
	}

	/**
	 * Build a layout.
	 *
	 * @param array $candidates Items with at least a 'grid' key (A-Z, 0-9). Other keys are passed through as 'item'.
	 * @param int   $target     Number of entries wanted.
	 * @param int   $seed       Seed for repeatable output.
	 * @return array{rows:int,cols:int,entries:array}
	 */
	public function generate( array $candidates, $target, $seed ) {
		$candidates = array_values(
			array_filter(
				$candidates,
				function ( $c ) {
					return isset( $c['grid'] ) && preg_match( '/^[A-Z0-9]{2,}$/', $c['grid'] ) && strlen( $c['grid'] ) <= $this->max_size;
				}
			)
		);
		if ( ! $candidates ) {
			return array(
				'rows'    => 0,
				'cols'    => 0,
				'entries' => array(),
			);
		}
		$rng  = new Random( $seed );
		$best = null;
		for ( $a = 0; $a < $this->attempts; $a++ ) {
			$layout = $this->attempt( $rng->shuffle( $candidates ), (int) $target, $rng );
			if ( null === $best || $this->better( $layout, $best ) ) {
				$best = $layout;
			}
		}
		return $this->finish( $best );
	}

	/**
	 * Is layout $a better than $b?
	 *
	 * @param array $a Layout.
	 * @param array $b Layout.
	 * @return bool
	 */
	private function better( array $a, array $b ) {
		$ca = count( $a['placed'] );
		$cb = count( $b['placed'] );
		if ( $ca !== $cb ) {
			return $ca > $cb;
		}
		$area_a = $this->area( $a );
		$area_b = $this->area( $b );
		if ( $area_a !== $area_b ) {
			return $area_a < $area_b;
		}
		return $a['crossings'] > $b['crossings'];
	}

	/**
	 * Bounding-box area, squared-up so long thin grids score worse.
	 *
	 * @param array $l Layout.
	 * @return int
	 */
	private function area( array $l ) {
		$h = $l['maxR'] - $l['minR'] + 1;
		$w = $l['maxC'] - $l['minC'] + 1;
		$s = max( $h, $w );
		return $s * $s;
	}

	/**
	 * One greedy layout attempt.
	 *
	 * @param array  $order  Candidates in try order.
	 * @param int    $target Entries wanted.
	 * @param Random $rng    Random source.
	 * @return array
	 */
	private function attempt( array $order, $target, Random $rng ) {
		$l = array(
			'cells'     => array(), // "r,c" => ['ch' => 'A', 'across' => bool, 'down' => bool].
			'byLetter'  => array(), // 'A' => ["r,c", ...].
			'placed'    => array(),
			'used'      => array(),
			'crossings' => 0,
			'minR'      => 0,
			'maxR'      => 0,
			'minC'      => 0,
			'maxC'      => 0,
		);

		// Start with a mid-length word so the grid has a spine.
		$first = 0;
		foreach ( $order as $i => $c ) {
			$len = strlen( $c['grid'] );
			if ( $len >= 7 && $len <= 12 ) {
				$first = $i;
				break;
			}
		}
		$start = $order[ $first ];
		unset( $order[ $first ] );
		$this->place( $l, $start, 0, 0, 'across', 0 );

		// Two passes: words skipped early may fit once the grid has grown.
		for ( $pass = 0; $pass < 2 && count( $l['placed'] ) < $target; $pass++ ) {
			foreach ( $order as $i => $c ) {
				if ( count( $l['placed'] ) >= $target ) {
					break;
				}
				if ( isset( $l['used'][ $c['grid'] ] ) ) {
					unset( $order[ $i ] );
					continue;
				}
				$spot = $this->best_spot( $l, $c['grid'], $rng );
				if ( $spot ) {
					$this->place( $l, $c, $spot[0], $spot[1], $spot[2], $spot[3] );
					unset( $order[ $i ] );
				}
			}
		}
		return $l;
	}

	/**
	 * Best legal spot for a word, or null.
	 *
	 * @param array  $l    Layout.
	 * @param string $word Grid letters.
	 * @param Random $rng  Random source.
	 * @return array|null [row, col, direction, crossings]
	 */
	private function best_spot( array $l, $word, Random $rng ) {
		$best       = null;
		$best_score = null;
		$len        = strlen( $word );
		for ( $i = 0; $i < $len; $i++ ) {
			$ch = $word[ $i ];
			if ( empty( $l['byLetter'][ $ch ] ) ) {
				continue;
			}
			foreach ( $l['byLetter'][ $ch ] as $key ) {
				list( $r, $c ) = array_map( 'intval', explode( ',', $key ) );
				foreach ( array( 'across', 'down' ) as $dir ) {
					if ( $l['cells'][ $key ][ $dir ] ) {
						continue;
					}
					$sr = 'down' === $dir ? $r - $i : $r;
					$sc = 'across' === $dir ? $c - $i : $c;
					$x  = $this->fits( $l, $word, $sr, $sc, $dir );
					if ( $x < 1 ) {
						continue;
					}
					$er    = 'down' === $dir ? $sr + $len - 1 : $sr;
					$ec    = 'across' === $dir ? $sc + $len - 1 : $sc;
					$min_r = min( $l['minR'], $sr );
					$max_r = max( $l['maxR'], $er );
					$min_c = min( $l['minC'], $sc );
					$max_c = max( $l['maxC'], $ec );
					$h     = $max_r - $min_r + 1;
					$w     = $max_c - $min_c + 1;
					if ( $h > $this->max_size || $w > $this->max_size ) {
						continue;
					}
					// More crossings first, then a squarer, smaller grid, then chance.
					$score = $x * 10000 - max( $h, $w ) * 100 - abs( $h - $w ) * 10 + $rng->below( 10 );
					if ( null === $best_score || $score > $best_score ) {
						$best_score = $score;
						$best       = array( $sr, $sc, $dir, $x );
					}
				}
			}
		}
		return $best;
	}

	/**
	 * Crossings if the word fits at this spot, or 0 when it doesn't.
	 *
	 * @param array  $l    Layout.
	 * @param string $word Grid letters.
	 * @param int    $r    Start row.
	 * @param int    $c    Start column.
	 * @param string $dir  across or down.
	 * @return int
	 */
	private function fits( array $l, $word, $r, $c, $dir ) {
		$dr  = 'down' === $dir ? 1 : 0;
		$dc  = 'across' === $dir ? 1 : 0;
		$len = strlen( $word );
		$cel = $l['cells'];

		// Cells just before and after the word must be empty.
		if ( isset( $cel[ ( $r - $dr ) . ',' . ( $c - $dc ) ] ) || isset( $cel[ ( $r + $dr * $len ) . ',' . ( $c + $dc * $len ) ] ) ) {
			return 0;
		}
		$crossings = 0;
		for ( $i = 0; $i < $len; $i++ ) {
			$rr  = $r + $dr * $i;
			$cc  = $c + $dc * $i;
			$key = $rr . ',' . $cc;
			if ( isset( $cel[ $key ] ) ) {
				if ( $cel[ $key ]['ch'] !== $word[ $i ] || $cel[ $key ][ $dir ] ) {
					return 0;
				}
				++$crossings;
				continue;
			}
			// A new letter may not touch letters on either side across the word.
			if ( isset( $cel[ ( $rr + $dc ) . ',' . ( $cc + $dr ) ] ) || isset( $cel[ ( $rr - $dc ) . ',' . ( $cc - $dr ) ] ) ) {
				return 0;
			}
		}
		return $crossings > 0 && $crossings < $len ? $crossings : 0;
	}

	/**
	 * Put a word on the layout.
	 *
	 * @param array  $l         Layout, changed in place.
	 * @param array  $item      Candidate.
	 * @param int    $r         Start row.
	 * @param int    $c         Start column.
	 * @param string $dir       across or down.
	 * @param int    $crossings Crossings made.
	 */
	private function place( array &$l, array $item, $r, $c, $dir, $crossings ) {
		$word = $item['grid'];
		$dr   = 'down' === $dir ? 1 : 0;
		$dc   = 'across' === $dir ? 1 : 0;
		$len  = strlen( $word );
		for ( $i = 0; $i < $len; $i++ ) {
			$key = ( $r + $dr * $i ) . ',' . ( $c + $dc * $i );
			if ( ! isset( $l['cells'][ $key ] ) ) {
				$l['cells'][ $key ]                = array(
					'ch'     => $word[ $i ],
					'across' => false,
					'down'   => false,
				);
				$l['byLetter'][ $word[ $i ] ][] = $key;
			}
			$l['cells'][ $key ][ $dir ] = true;
		}
		if ( $l['placed'] ) {
			$l['minR'] = min( $l['minR'], $r );
			$l['minC'] = min( $l['minC'], $c );
		} else {
			$l['minR'] = $r;
			$l['minC'] = $c;
			$l['maxR'] = $r;
			$l['maxC'] = $c;
		}
		$l['maxR']           = max( $l['maxR'], $r + $dr * ( $len - 1 ) );
		$l['maxC']           = max( $l['maxC'], $c + $dc * ( $len - 1 ) );
		$l['used'][ $word ]  = true;
		$l['crossings']     += $crossings;
		$l['placed'][]       = array(
			'row'       => $r,
			'col'       => $c,
			'direction' => $dir,
			'item'      => $item,
		);
	}

	/**
	 * Move the layout to start at 0,0 and number the entries.
	 *
	 * @param array $l Layout.
	 * @return array{rows:int,cols:int,entries:array}
	 */
	private function finish( array $l ) {
		$starts = array();
		foreach ( $l['placed'] as $p ) {
			$r                       = $p['row'] - $l['minR'];
			$c                       = $p['col'] - $l['minC'];
			$starts[ $r ][ $c ][]    = array_merge(
				$p,
				array(
					'row' => $r,
					'col' => $c,
				)
			);
		}
		ksort( $starts );
		$number  = 0;
		$entries = array();
		foreach ( $starts as $r => $cols ) {
			ksort( $cols );
			foreach ( $cols as $c => $list ) {
				++$number;
				foreach ( $list as $p ) {
					$entries[] = array(
						'number'    => $number,
						'direction' => $p['direction'],
						'row'       => $r,
						'col'       => $c,
						'answer'    => $p['item']['grid'],
						'item'      => $p['item'],
					);
				}
			}
		}
		usort(
			$entries,
			function ( $a, $b ) {
				if ( $a['direction'] !== $b['direction'] ) {
					return 'across' === $a['direction'] ? -1 : 1;
				}
				return $a['number'] - $b['number'];
			}
		);
		return array(
			'rows'    => $l['maxR'] - $l['minR'] + 1,
			'cols'    => $l['maxC'] - $l['minC'] + 1,
			'entries' => $entries,
		);
	}
}
