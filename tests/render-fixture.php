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
echo ( new Crossword( w3pie_test_bank(), new Settings() ) )->render( 9 );
