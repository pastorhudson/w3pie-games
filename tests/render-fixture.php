<?php
/**
 * Prints the crossword markup for a fixed puzzle. Used by tests/js.
 * Run from the plugin folder: php tests/render-fixture.php
 */

require __DIR__ . '/bootstrap.php';

use W3PIE\Games\Crossword\Crossword;
use W3PIE\Games\Crossword\Puzzle_Builder;
use W3PIE\Games\Settings;

$puzzle = ( new Puzzle_Builder( w3pie_test_bank() ) )->build( 'general', '2026-W52', '2026-12-21', 20, 777 );

$GLOBALS['w3pie_test']['posts'] = array(
	9 => array(
		'post_type'   => Crossword::POST_TYPE,
		'post_status' => 'publish',
		'meta'        => array( Crossword::META_PUZZLE => json_encode( $puzzle ) ),
	),
);
// The puzzle is for the week of Monday 2026-12-21, which ends at midnight on 2026-12-28.
// Pass "current" for a time inside that week, "ending" for one second before it ends,
// or nothing for a time after it.
$times = array(
	'past'    => '2027-01-05 12:00:00',
	'current' => '2026-12-23 12:00:00',
	'ending'  => '2026-12-27 23:59:59',
);
$mode = isset( $argv[1], $times[ $argv[1] ] ) ? $argv[1] : 'past';
$now  = new DateTimeImmutable( $times[ $mode ], wp_timezone() );
echo ( new Crossword( w3pie_test_bank(), new Settings() ) )->render( 9, $now );
