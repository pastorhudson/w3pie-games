<?php
use W3PIE\Games\Crossword\Generator;
use W3PIE\Games\Question_Bank;

/**
 * Rebuild the letter grid from entries and check it is a real crossword.
 *
 * @return string[] Problems found.
 */
function w3pie_check_layout( array $layout ) {
	$problems = array();
	$grid     = array();
	$owner    = array();
	foreach ( $layout['entries'] as $i => $e ) {
		$len = strlen( $e['answer'] );
		for ( $k = 0; $k < $len; $k++ ) {
			$r = 'down' === $e['direction'] ? $e['row'] + $k : $e['row'];
			$c = 'across' === $e['direction'] ? $e['col'] + $k : $e['col'];
			if ( $r < 0 || $c < 0 || $r >= $layout['rows'] || $c >= $layout['cols'] ) {
				$problems[] = "entry $i leaves the grid";
				continue;
			}
			$key = "$r,$c";
			if ( isset( $grid[ $key ] ) && $grid[ $key ] !== $e['answer'][ $k ] ) {
				$problems[] = "letter clash at $key";
			}
			$grid[ $key ]    = $e['answer'][ $k ];
			$owner[ $key ][] = $i;
		}
	}

	// Every run of 2+ letters in a row or column must be exactly one entry.
	$runs = array();
	foreach ( array( 'across', 'down' ) as $dir ) {
		$outer = 'across' === $dir ? $layout['rows'] : $layout['cols'];
		$inner = 'across' === $dir ? $layout['cols'] : $layout['rows'];
		for ( $a = 0; $a < $outer; $a++ ) {
			$start = null;
			for ( $b = 0; $b <= $inner; $b++ ) {
				$key  = 'across' === $dir ? "$a,$b" : "$b,$a";
				$fill = $b < $inner && isset( $grid[ $key ] );
				if ( $fill && null === $start ) {
					$start = $b;
				} elseif ( ! $fill && null !== $start ) {
					if ( $b - $start >= 2 ) {
						$runs[] = 'across' === $dir ? "across:$a,$start:" . ( $b - $start ) : "down:$start,$a:" . ( $b - $start );
					}
					$start = null;
				}
			}
		}
	}
	$entry_runs = array();
	foreach ( $layout['entries'] as $e ) {
		$entry_runs[] = $e['direction'] . ':' . $e['row'] . ',' . $e['col'] . ':' . strlen( $e['answer'] );
	}
	sort( $runs );
	sort( $entry_runs );
	if ( $runs !== $entry_runs ) {
		$problems[] = 'stray letter runs: ' . implode( ' ', array_diff( $runs, $entry_runs ) ) . ' / missing: ' . implode( ' ', array_diff( $entry_runs, $runs ) );
	}

	// All entries connected.
	$n    = count( $layout['entries'] );
	$adj  = array_fill( 0, $n, array() );
	foreach ( $owner as $list ) {
		if ( count( $list ) === 2 ) {
			$adj[ $list[0] ][] = $list[1];
			$adj[ $list[1] ][] = $list[0];
		}
	}
	$seen  = array( 0 => true );
	$queue = array( 0 );
	while ( $queue ) {
		$i = array_shift( $queue );
		foreach ( $adj[ $i ] as $j ) {
			if ( ! isset( $seen[ $j ] ) ) {
				$seen[ $j ] = true;
				$queue[]    = $j;
			}
		}
	}
	if ( $n && count( $seen ) !== $n ) {
		$problems[] = 'grid is not connected';
	}

	// Numbers rise in reading order and are shared by across/down starting together.
	$by_cell = array();
	foreach ( $layout['entries'] as $e ) {
		$by_cell[ $e['row'] * 1000 + $e['col'] ][] = $e['number'];
	}
	ksort( $by_cell );
	$expect = 1;
	foreach ( $by_cell as $nums ) {
		foreach ( $nums as $num ) {
			if ( $num !== $expect ) {
				$problems[] = "numbering expected $expect got $num";
			}
		}
		++$expect;
	}

	$answers = array_column( $layout['entries'], 'answer' );
	if ( count( $answers ) !== count( array_unique( $answers ) ) ) {
		$problems[] = 'repeated answer';
	}
	return $problems;
}

return array(
	'layouts are valid crosswords at every level' => function () {
		foreach ( Question_Bank::LEVELS as $level ) {
			$candidates = w3pie_test_bank()->crossword_candidates( $level );
			for ( $seed = 1; $seed <= 8; $seed++ ) {
				$layout   = ( new Generator() )->generate( $candidates, 20, $seed * 7919 );
				$problems = w3pie_check_layout( $layout );
				T::same( array(), $problems, "$level seed $seed" );
				T::same( 20, count( $layout['entries'] ), "$level seed $seed entry count" );
				T::ok( $layout['rows'] <= 17 && $layout['cols'] <= 17, "$level seed $seed size {$layout['rows']}x{$layout['cols']}" );
			}
		}
	},

	'same seed gives the same layout' => function () {
		$c = w3pie_test_bank()->crossword_candidates( 'general' );
		$a = ( new Generator() )->generate( $c, 20, 12345 );
		$b = ( new Generator() )->generate( $c, 20, 12345 );
		T::same( json_encode( $a ), json_encode( $b ), 'deterministic' );
		$d = ( new Generator() )->generate( $c, 20, 54321 );
		T::ok( json_encode( $a ) !== json_encode( $d ), 'different seed differs' );
	},

	'smaller word counts and tiny inputs work' => function () {
		$c      = w3pie_test_bank()->crossword_candidates( 'technician' );
		$layout = ( new Generator() )->generate( $c, 10, 99 );
		T::same( 10, count( $layout['entries'] ), 'ten words' );
		T::same( array(), w3pie_check_layout( $layout ), 'ten-word grid valid' );
		$empty = ( new Generator() )->generate( array(), 20, 1 );
		T::same( 0, count( $empty['entries'] ), 'no candidates' );
		$one = ( new Generator() )->generate( array( array( 'grid' => 'ANTENNA' ) ), 20, 1 );
		T::same( 1, count( $one['entries'] ), 'single word' );
	},
);
